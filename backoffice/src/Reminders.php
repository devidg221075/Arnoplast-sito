<?php
declare(strict_types=1);

namespace Backoffice;

use function Backoffice\Emails\waitingList;

/**
 * Promemoria e riepilogo giornaliero delle richieste che aspettano una nostra risposta.
 *
 * «In attesa» = richiesta nuova o in lavorazione in cui l'ultima parola è del cliente (o nessun collega ha ancora risposto).
 * I giorni si contano lavorativi (lun–ven, senza festività). Funziona solo dopo che l'amministratore ha salvato la pagina «Notifiche».
 * Da lanciare con una pianificazione (cron) una volta all'ora: `bin/notify.php`.
 */
final class Reminders
{
    private const DIGEST_FROM_HOUR = 8;

    /** Giorni lavorativi (lun–ven) trascorsi tra due momenti. */
    public static function workingDays(string $since, string $now): int
    {
        $d = (new \DateTimeImmutable($since))->setTime(0, 0);
        $end = (new \DateTimeImmutable($now))->setTime(0, 0);
        $n = 0;
        while ($d < $end) {
            $d = $d->modify('+1 day');
            if ((int) $d->format('N') <= 5) {
                $n++;
            }
        }
        return $n;
    }

    /** @return list<array{id:int, ref:string, name:string, assigned_to:?int, since:string, reminded_at:?string, days:int}> dalla più vecchia */
    public static function waiting(string $now): array
    {
        $pdo = App::db();
        $out = [];
        foreach ($pdo->query("SELECT id, ref, name, assigned_to, reminded_at, created_at FROM requests WHERE status IN ('nuova','in_lavorazione')") as $r) {
            $st = $pdo->prepare("SELECT MAX(created_at) FROM messages WHERE request_id = ? AND direction = 'out' AND user_id IS NOT NULL");
            $st->execute([$r['id']]);
            $lastStaff = $st->fetchColumn() ?: null;
            if ($lastStaff === null) {
                $since = (string) $r['created_at'];
            } else {
                $st = $pdo->prepare("SELECT MIN(created_at) FROM messages WHERE request_id = ? AND direction = 'in' AND created_at > ?");
                $st->execute([$r['id'], $lastStaff]);
                $since = $st->fetchColumn() ?: null;
                if ($since === null) {
                    continue;   // abbiamo risposto noi per ultimi
                }
            }
            $out[] = ['id' => (int) $r['id'], 'ref' => (string) $r['ref'], 'name' => (string) $r['name'], 'assigned_to' => $r['assigned_to'] ? (int) $r['assigned_to'] : null,
                'since' => (string) $since, 'reminded_at' => $r['reminded_at'] ?: null, 'days' => self::workingDays((string) $since, $now)];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['since'], $b['since']));
        return $out;
    }

    /** Invia i promemoria per le richieste ferme da troppo. Una richiesta si ricorda una volta sola, finché il cliente non scrive ancora. Restituisce [richieste, e-mail]. */
    public static function remind(string $now): array
    {
        $cfg = Notify::config();
        if (!$cfg['configured']) {
            return [0, 0];
        }
        $due = array_values(array_filter(self::waiting($now), static fn (array $w): bool => $w['days'] >= $cfg['days']
            && ($w['reminded_at'] === null || $w['reminded_at'] < $w['since'])));
        if (!$due) {
            return [0, 0];
        }
        $staff = [];
        foreach (Notify::staff() as $u) {
            $staff[(int) $u['id']] = $u;
        }
        $perAddress = [];   // indirizzo => [nome, [richieste]]
        $add = static function (string $email, string $name, array $w) use (&$perAddress): void {
            $perAddress[mb_strtolower($email)][0] = $name;
            $perAddress[mb_strtolower($email)][1][$w['id']] = $w;
        };
        foreach ($due as $w) {
            foreach ($cfg['cover'] as $c) {
                $add($c, '', $w);
            }
            $owner = $w['assigned_to'];
            if ($owner !== null && isset($staff[$owner])) {
                if (in_array('remind', $cfg['users'][$owner] ?? [], true)) {
                    $add((string) $staff[$owner]['email'], (string) $staff[$owner]['name'], $w);
                }
                continue;
            }
            foreach ($cfg['users'] as $id => $events) {
                if (isset($staff[$id]) && in_array('remind', $events, true)) {
                    $add((string) $staff[$id]['email'], (string) $staff[$id]['name'], $w);
                }
            }
        }
        $mails = self::send('remind', $perAddress, $staff, $cfg['days']);
        if ($perAddress === [] || $mails > 0) {   // se nessuna e-mail è partita, si riprova al giro dopo
            $mark = App::db()->prepare('UPDATE requests SET reminded_at = ? WHERE id = ?');
            foreach ($due as $w) {
                $mark->execute([$now, $w['id']]);
            }
        }
        return [count($due), $mails];
    }

    /** Riepilogo del mattino (giorni feriali, dopo le 8), una sola volta al giorno. Restituisce il numero di e-mail. */
    public static function digest(string $now): int
    {
        $cfg = Notify::config();
        $day = substr($now, 0, 10);
        $t = new \DateTimeImmutable($now);
        if (!$cfg['configured'] || (int) $t->format('N') > 5 || (int) $t->format('G') < self::DIGEST_FROM_HOUR || App::setting('notify_digest_day', '') === $day) {
            return 0;
        }
        App::setSetting('notify_digest_day', $day);
        $waiting = self::waiting($now);
        if (!$waiting) {
            return 0;
        }
        $staff = [];
        foreach (Notify::staff() as $u) {
            $staff[(int) $u['id']] = $u;
        }
        $perAddress = [];
        foreach ($cfg['cover'] as $c) {
            $perAddress[mb_strtolower($c)] = ['', array_column($waiting, null, 'id')];
        }
        foreach ($cfg['users'] as $id => $events) {
            if (!isset($staff[$id]) || !in_array('digest', $events, true)) {
                continue;
            }
            $mine = array_filter($waiting, static fn (array $w): bool => $w['assigned_to'] === null || $w['assigned_to'] === $id);
            if ($mine) {
                $perAddress[mb_strtolower((string) $staff[$id]['email'])] = [(string) $staff[$id]['name'], array_column($mine, null, 'id')];
            }
        }
        return self::send('digest', $perAddress, $staff, $cfg['days']);
    }

    /** @param array<string, array{0:string, 1:array<int, array>}> $perAddress */
    private static function send(string $kind, array $perAddress, array $staff, int $threshold): int
    {
        $admin = rtrim((string) App::config('admin_url'), '/') . '/index.php';
        $sent = 0;
        foreach ($perAddress as $email => [$name, $items]) {
            $rows = [];
            foreach ($items as $w) {
                $rows[] = ['ref' => $w['ref'], 'name' => $w['name'], 'days' => $w['days'], 'url' => $admin . '?p=request&id=' . $w['id'],
                    'owner' => $w['assigned_to'] !== null && isset($staff[$w['assigned_to']]) ? 'responsabile: ' . $staff[$w['assigned_to']]['name'] : 'senza responsabile'];
            }
            $mail = waitingList($kind, $name !== '' ? $name : 'a tutti', $rows, $admin . '?p=requests', $threshold, (string) App::config('site_url'));
            [$ok, $error] = Mailer::send([$email], $mail, $kind === 'digest' ? 'riepilogo' : 'promemoria');
            if ($ok) {
                $sent++;
            } else {
                App::log(null, 'email.errore', $kind, (string) $error);
            }
        }
        return $sent;
    }
}
