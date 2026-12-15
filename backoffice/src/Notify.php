<?php
declare(strict_types=1);

namespace Backoffice;

use function Backoffice\Emails\assignmentNotice;

/**
 * Chi riceve gli avvisi e-mail e chi è responsabile di una richiesta.
 *
 * Finché l'amministratore non salva la pagina «Notifiche» vale il comportamento di prima: gli avvisi vanno agli
 * indirizzi di `mail.notify_to` (file di configurazione). Dopo il primo salvataggio decidono le scelte per persona.
 */
final class Notify
{
    public const EVENTS = ['new' => 'Nuove richieste', 'reply' => 'Risposte dei clienti', 'assign' => 'Richieste assegnate a me',
        'remind' => 'Promemoria (senza risposta)', 'digest' => 'Riepilogo giornaliero',
        'failed' => 'Invii e-mail falliti', 'accepted' => 'Preventivi accettati'];
    public const DEFAULT_DAYS = 5;
    private const KEY = 'notify';

    /** @return array{configured: bool, cover: list<string>, users: array<int, list<string>>, days: int} */
    public static function config(): array
    {
        $raw = json_decode(App::setting(self::KEY, ''), true);
        if (!is_array($raw) || !isset($raw['users'])) {
            return ['configured' => false, 'cover' => self::legacy(), 'users' => [], 'days' => self::DEFAULT_DAYS];
        }
        $users = [];
        foreach ((array) $raw['users'] as $id => $ev) {
            $users[(int) $id] = array_values(array_intersect(array_keys(self::EVENTS), (array) $ev));
        }
        return ['configured' => true, 'cover' => array_values(array_filter((array) ($raw['cover'] ?? []), 'is_string')), 'users' => $users,
            'days' => max(1, min(60, (int) ($raw['days'] ?? self::DEFAULT_DAYS)))];
    }

    /** @return list<string> */
    private static function legacy(): array
    {
        return array_values(array_filter((array) App::config('mail.notify_to', []), 'is_string'));
    }

    /** Utenti attivi che possono lavorare sulle richieste (e quindi essere responsabili o ricevere avvisi). */
    public static function staff(): array
    {
        $out = [];
        foreach (App::db()->query('SELECT id, email, name, role FROM users WHERE active = 1 ORDER BY name') as $u) {
            if (Auth::can($u, 'requests')) {
                $out[] = $u;
            }
        }
        return $out;
    }

    /** Salva le scelte. $post: `u[<id>][<evento>]` = 1 e `cover` (un indirizzo per riga). Restituisce gli errori. */
    public static function save(array $post, ?int $userId): array
    {
        $errors = [];
        $cover = [];
        foreach (preg_split('/[\r\n,;]+/', (string) ($post['cover'] ?? '')) ?: [] as $a) {
            $a = mb_strtolower(trim($a));
            if ($a === '') {
                continue;
            }
            if (!filter_var($a, FILTER_VALIDATE_EMAIL) || mb_strlen($a) > 190) {
                $errors[] = 'Indirizzo di copertura non valido: «' . mb_substr($a, 0, 60) . '».';
                continue;
            }
            $cover[$a] = $a;
        }
        $users = [];
        $ids = array_column(self::staff(), 'id');
        foreach (is_array($post['u'] ?? null) ? $post['u'] : [] as $id => $ev) {
            if (!in_array((int) $id, array_map('intval', $ids), true) || !is_array($ev)) {
                continue;
            }
            $users[(int) $id] = array_values(array_intersect(array_keys(self::EVENTS), array_keys($ev)));
        }
        $days = (int) ($post['days'] ?? self::DEFAULT_DAYS);
        if ($days < 1 || $days > 60) {
            $errors[] = 'I giorni lavorativi per il promemoria vanno da 1 a 60.';
        }
        if ($errors) {
            return $errors;
        }
        App::setSetting(self::KEY, json_encode(['cover' => array_values($cover), 'users' => $users, 'days' => $days], JSON_UNESCAPED_UNICODE));
        App::log($userId, 'notifiche.salvate', '', count($users) . ' persone, ' . count($cover) . ' indirizzi di copertura');
        return [];
    }

    /**
     * Indirizzi che ricevono un avviso. Nuova richiesta: chi ha scelto «nuove richieste». Risposta del cliente, invio fallito, preventivo accettato: il
     * responsabile, se c'è; altrimenti chi ha scelto quell'avviso. Gli indirizzi di copertura ricevono sempre.
     *
     * @return list<string>
     */
    public static function recipients(string $event, ?array $request): array
    {
        $cfg = self::config();
        if (!$cfg['configured']) {
            return in_array($event, ['new', 'reply'], true) ? self::legacy() : [];   // i nuovi avvisi partono solo dopo aver salvato la pagina Notifiche
        }
        $to = array_fill_keys(array_map('mb_strtolower', $cfg['cover']), true);
        $staff = self::staff();
        $assigned = $request !== null && !empty($request['assigned_to']) ? (int) $request['assigned_to'] : null;
        $byId = [];
        foreach ($staff as $u) {
            $byId[(int) $u['id']] = $u;
        }
        if (in_array($event, ['reply', 'failed', 'accepted'], true) && $assigned !== null && isset($byId[$assigned])) {
            if (in_array($event, $cfg['users'][$assigned] ?? [], true)) {
                $to[mb_strtolower((string) $byId[$assigned]['email'])] = true;
            }
        } else {
            foreach ($cfg['users'] as $id => $events) {
                if (isset($byId[$id]) && in_array($event, $events, true)) {
                    $to[mb_strtolower((string) $byId[$id]['email'])] = true;
                }
            }
        }
        return array_keys($to);
    }

    /** Assegna (o toglie, con null) la responsabilità di una richiesta e avvisa la persona scelta. Vero se è cambiato qualcosa. */
    public static function assign(array $request, ?int $assignee, ?array $by): bool
    {
        $current = !empty($request['assigned_to']) ? (int) $request['assigned_to'] : null;
        if ($assignee === $current) {
            return false;
        }
        $target = null;
        if ($assignee !== null) {
            foreach (self::staff() as $u) {
                if ((int) $u['id'] === $assignee) {
                    $target = $u;
                }
            }
            if ($target === null) {
                return false;   // utente inesistente, disattivato o senza accesso alle richieste
            }
        }
        App::db()->prepare('UPDATE requests SET assigned_to = ?, updated_at = ? WHERE id = ?')->execute([$assignee, App::now(), $request['id']]);
        App::log($by['id'] ?? null, 'richiesta.assegnata', (string) $request['ref'], $target ? (string) $target['email'] : 'nessuno');
        if ($target !== null && (int) $target['id'] !== (int) ($by['id'] ?? 0)
            && in_array('assign', self::config()['users'][(int) $target['id']] ?? ['assign'], true)) {
            $mail = assignmentNotice((string) $target['name'], (string) ($by['name'] ?? ''), (string) $request['name'], (string) $request['ref'],
                rtrim((string) App::config('admin_url'), '/') . '/index.php?p=request&id=' . (int) $request['id'], (string) App::config('site_url'));
            [$ok, $error] = Mailer::send([(string) $target['email']], $mail, (string) $request['ref']);
            if (!$ok) {
                App::log(null, 'email.errore', (string) $request['ref'], (string) $error);
            }
        }
        return true;
    }

    public static function userName(?int $id): string
    {
        if (!$id) {
            return '';
        }
        $st = App::db()->prepare('SELECT name FROM users WHERE id = ?');
        $st->execute([$id]);
        return (string) ($st->fetchColumn() ?: '');
    }
}
