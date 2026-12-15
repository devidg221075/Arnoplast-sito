<?php
declare(strict_types=1);

namespace Backoffice;

use function Backoffice\Emails\failedSendsNotice;
use function Backoffice\Emails\quoteAcceptedNotice;

/**
 * Avvisi su fatti da non perdere: e-mail che non sono partite e preventivi accettati.
 * Funzionano solo dopo che l'amministratore ha salvato la pagina «Notifiche».
 */
final class Alerts
{
    private const LOOKBACK_DAYS = 7;

    /**
     * E-mail non partite negli ultimi giorni e non ancora segnalate. Si controlla con il comando orario, non al momento
     * dell'invio: se il problema è il server di posta, l'avviso parte appena torna a funzionare. Restituisce [e-mail non partite, avvisi inviati].
     */
    public static function failedSends(string $now): array
    {
        if (!Notify::config()['configured']) {
            return [0, 0];
        }
        $pdo = App::db();
        $st = $pdo->prepare('SELECT m.id, m.subject, m.to_addr, m.error, m.created_at, r.id AS rid, r.ref, r.name, r.assigned_to
            FROM messages m JOIN requests r ON r.id = m.request_id
            WHERE m.sent_ok = 0 AND m.alerted_at IS NULL AND m.created_at >= ? ORDER BY m.id');
        $st->execute([date('Y-m-d H:i:s', strtotime($now . ' -' . self::LOOKBACK_DAYS . ' days'))]);
        $rows = $st->fetchAll();
        if (!$rows) {
            return [0, 0];
        }
        $admin = rtrim((string) App::config('admin_url'), '/') . '/index.php';
        $perAddress = [];
        foreach ($rows as $m) {
            $item = ['ref' => (string) $m['ref'], 'name' => (string) $m['name'], 'to' => (string) $m['to_addr'], 'subject' => (string) $m['subject'],
                'error' => mb_substr((string) $m['error'], 0, 200), 'when' => date('d/m/Y H:i', strtotime((string) $m['created_at'])), 'url' => $admin . '?p=request&id=' . $m['rid']];
            foreach (Notify::recipients('failed', ['assigned_to' => $m['assigned_to']]) as $to) {
                $perAddress[$to][(int) $m['id']] = $item;
            }
        }
        $sent = 0;
        foreach ($perAddress as $to => $items) {
            $mail = failedSendsNotice(array_values($items), $admin . '?p=requests', (string) App::config('site_url'));
            [$ok, $error] = Mailer::send([$to], $mail, 'avviso');
            if ($ok) {
                $sent++;
            } else {
                App::log(null, 'email.errore', 'avviso', (string) $error);
            }
        }
        if ($perAddress === [] || $sent > 0) {   // senza nessun destinatario o con almeno un avviso partito non si ripete; se la posta è ancora ferma si riprova
            $mark = $pdo->prepare('UPDATE messages SET alerted_at = ? WHERE id = ?');
            foreach ($rows as $m) {
                $mark->execute([$now, $m['id']]);
            }
        }
        return [count($rows), $sent];
    }

    /** Un preventivo è stato segnato come accettato: avvisa chi ha scelto «Preventivi accettati» (non chi l'ha segnato). Restituisce il numero di e-mail. */
    public static function accepted(array $request, array $quote, int $orderId, ?array $by): int
    {
        $to = Notify::recipients('accepted', $request);
        $byEmail = mb_strtolower((string) ($by['email'] ?? ''));
        $to = array_values(array_filter($to, static fn (string $a): bool => $a !== $byEmail));
        $sent = 0;
        $staff = [];
        foreach (Notify::staff() as $u) {
            $staff[mb_strtolower((string) $u['email'])] = (string) $u['name'];
        }
        foreach ($to as $addr) {
            $mail = quoteAcceptedNotice($staff[$addr] ?? 'a tutti', (string) ($by['name'] ?? ''), (string) $request['name'], Orders::number($request),
                Quote::money((int) $quote['total'], 'it'), rtrim((string) App::config('admin_url'), '/') . '/index.php?p=order&id=' . $orderId, (string) App::config('site_url'));
            [$ok, $error] = Mailer::send([$addr], $mail, Orders::number($request));
            if ($ok) {
                $sent++;
            } else {
                App::log(null, 'email.errore', Orders::number($request), (string) $error);
            }
        }
        return $sent;
    }
}
