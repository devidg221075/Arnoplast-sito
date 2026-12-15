<?php
// Prova degli avvisi: e-mail non partite (una sola segnalazione, ripresa se la posta è ferma) e preventivi accettati.
// Uso: php backoffice/tests/alerts_test.php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Backoffice\{Alerts, App, Auth, Mailer, Notify, Orders};

$fails = 0;
function check(bool $ok, string $what): void
{
    global $fails;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fails += $ok ? 0 : 1;
}

$work = sys_get_temp_dir() . '/bo-alerts-' . bin2hex(random_bytes(4));
mkdir($work);
App::boot(['site_url' => 'https://www.arnoplast.it', 'admin_url' => 'https://gestione.arnoplast.it', 'secret' => 'test-secret-test-secret-test-secret',
    'db' => ['dsn' => 'sqlite:' . $work . '/db.sqlite'], 'mail' => ['from' => 'richieste@arnoplast.it', 'notify_to' => ['info@arnoplast.it']]]);
$sent = [];
$up = true;
Mailer::$transport = function (array $to, array $mail) use (&$sent, &$up): bool {
    if (!$up) {
        return false;
    }
    $sent[] = ['to' => $to, 'subject' => $mail['subject'], 'text' => $mail['text']];
    return true;
};
$pdo = App::db();
$anna = Auth::createUser('anna@arnoplast.it', 'Anna', 'password-di-prova-123', 'staff');
$luca = Auth::createUser('luca@arnoplast.it', 'Luca', 'password-di-prova-123', 'staff');
$pdo->exec("INSERT INTO requests (ref, kind, lang, status, name, email, data, assigned_to, created_at, updated_at) VALUES
    ('P-2026-0001','quote','it','nuova','Mario Rossi','mario@example.com','{}',NULL,'2026-12-10 09:00:00','2026-12-10 09:00:00'),
    ('P-2026-0002','quote','it','nuova','Paola Bianchi','paola@example.com','{}',$luca,'2026-12-10 09:00:00','2026-12-10 09:00:00')");
$msg = $pdo->prepare('INSERT INTO messages (request_id, direction, from_addr, to_addr, subject, body_text, sent_ok, error, created_at) VALUES (?,?,?,?,?,?,?,?,?)');
$msg->execute([1, 'auto', 'x', 'mario@example.com', 'Abbiamo ricevuto la tua richiesta', 't', 0, 'SMTP: connessione rifiutata', '2026-12-14 10:00:00']);
$msg->execute([2, 'out', 'x', 'paola@example.com', 'Risposta', 't', 0, 'casella piena', '2026-12-14 11:00:00']);
$msg->execute([1, 'auto', 'x', 'mario@example.com', 'Partita bene', 't', 1, '', '2026-12-14 12:00:00']);
$msg->execute([1, 'auto', 'x', 'vecchia@example.com', 'Troppo vecchia', 't', 0, 'x', '2026-11-01 12:00:00']);
$now = '2026-12-15 10:00:00';

// Senza scelte salvate: nessun avviso nuovo.
check(Alerts::failedSends($now) === [0, 0] && $sent === [], 'senza scelte salvate non parte nulla');

Notify::save(['u' => [$anna => ['failed' => '1', 'accepted' => '1'], $luca => ['failed' => '1']], 'cover' => 'copertura@arnoplast.it', 'days' => '5'], 1);

// Posta ferma: nessun avviso, e non si segna come segnalato.
$up = false;
check(Alerts::failedSends($now) === [2, 0] && (int) $pdo->query('SELECT COUNT(*) FROM messages WHERE alerted_at IS NOT NULL')->fetchColumn() === 0, 'posta ferma: nessun avviso, si riprova dopo');
$up = true;
[$n, $mails] = Alerts::failedSends($now);
$by = [];
foreach ($sent as $m) {
    $by[$m['to'][0]] = $m['text'];
}
check($n === 2 && $mails === 3, 'due invii falliti (la vecchia e quella riuscita no), tre destinatari (' . $mails . ')');
check(str_contains($by['anna@arnoplast.it'], 'P-2026-0001') && !str_contains($by['anna@arnoplast.it'], 'P-2026-0002'), 'senza responsabile: chi ha scelto l\'avviso (Anna) vede solo la richiesta senza responsabile');
check(str_contains($by['luca@arnoplast.it'], 'P-2026-0002') && str_contains($by['luca@arnoplast.it'], 'casella piena'), 'con responsabile: Luca vede la sua, con il motivo');
check(str_contains($by['copertura@arnoplast.it'], 'P-2026-0001') && str_contains($by['copertura@arnoplast.it'], 'P-2026-0002'), 'copertura: entrambe');
$sent = [];
check(Alerts::failedSends($now) === [0, 0] && $sent === [], 'una sola segnalazione per invio fallito');

// Preventivo accettato.
$pdo->exec("INSERT INTO quotes (request_id, rev, status, data, net, vat, total, created_by, created_at, updated_at) VALUES (1, 1, 'inviato', '{}', 10000, 2200, 12200, $anna, '2026-12-11 10:00:00', '2026-12-11 10:00:00')");
$req = $pdo->query('SELECT * FROM requests WHERE id = 1')->fetch();
$quote = $pdo->query('SELECT * FROM quotes')->fetch();
[$oid, $err] = Orders::accept($req, $quote, $luca, '');
$sent = [];
$n = Alerts::accepted($req, $quote, (int) $oid, ['id' => $luca, 'name' => 'Luca', 'email' => 'luca@arnoplast.it']);
$to = array_column(array_column($sent, 'to'), 0);
sort($to);
check($err === null && $n === 2 && $to === ['anna@arnoplast.it', 'copertura@arnoplast.it'], 'accettato: avvisa chi l\'ha scelto + copertura, non chi l\'ha segnato (' . implode(', ', $to) . ')');
check(str_contains($sent[0]['subject'], 'O-2026-0001') && str_contains($sent[0]['text'], '122,00') && str_contains($sent[0]['text'], 'p=order&id=' . $oid), 'e-mail: numero ordine, totale e link');

// Responsabile: l'avviso va a lui se l'ha scelto, altrimenti solo copertura.
$pdo->exec("UPDATE requests SET assigned_to = $anna WHERE id = 1");
$req = $pdo->query('SELECT * FROM requests WHERE id = 1')->fetch();
$sent = [];
Alerts::accepted($req, $quote, (int) $oid, ['id' => $luca, 'name' => 'Luca', 'email' => 'luca@arnoplast.it']);
$to = array_column(array_column($sent, 'to'), 0);
sort($to);
check($to === ['anna@arnoplast.it', 'copertura@arnoplast.it'], 'con responsabile che ha scelto l\'avviso: lui + copertura');
$pdo->exec("DELETE FROM settings WHERE k = 'notify'");
check(Notify::recipients('accepted', null) === [] && Notify::recipients('failed', null) === [] && Notify::recipients('new', null) === ['info@arnoplast.it'], 'senza scelte salvate: i nuovi avvisi non partono, quelli di prima restano');

echo $fails ? "\n$fails controlli falliti\n" : "\nTutti i controlli superati\n";
exit($fails ? 1 : 0);
