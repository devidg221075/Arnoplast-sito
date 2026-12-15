<?php
// Prova delle notifiche e-mail: destinatari per persona, responsabile della richiesta, indirizzi di copertura, compatibilità con il file di configurazione.
// Uso: php backoffice/tests/notify_test.php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Backoffice\{App, Auth, Mailer, Notify, Submit};

$fails = 0;
function check(bool $ok, string $what): void
{
    global $fails;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fails += $ok ? 0 : 1;
}

$work = sys_get_temp_dir() . '/bo-notify-' . bin2hex(random_bytes(4));
mkdir($work);
App::boot(['site_url' => 'https://www.arnoplast.it', 'admin_url' => 'https://gestione.arnoplast.it', 'secret' => 'test-secret-test-secret-test-secret',
    'db' => ['dsn' => 'sqlite:' . $work . '/db.sqlite'], 'mail' => ['from' => 'richieste@arnoplast.it', 'notify_to' => ['info@arnoplast.it']]]);
$sent = [];
Mailer::$transport = function (array $to, array $mail) use (&$sent): bool {
    $sent[] = ['to' => $to, 'subject' => $mail['subject']];
    return true;
};
$pdo = App::db();
$anna = Auth::createUser('anna@arnoplast.it', 'Anna', 'password-di-prova-123', 'staff');
$luca = Auth::createUser('luca@arnoplast.it', 'Luca', 'password-di-prova-123', 'staff');
$ed = Auth::createUser('redattore@arnoplast.it', 'Rita', 'password-di-prova-123', 'redattore');
$pdo->exec("INSERT INTO requests (ref, kind, lang, status, name, email, data, created_at, updated_at) VALUES ('C-2026-0001','contact','it','nuova','Mario Rossi','mario@example.com','{}','2026-11-01 10:00:00','2026-11-01 10:00:00')");
$req = $pdo->query('SELECT * FROM requests')->fetch();

// Senza scelte salvate: come prima, indirizzi del file di configurazione.
check(!Notify::config()['configured'] && Notify::recipients('new', null) === ['info@arnoplast.it'] && Notify::recipients('reply', $req) === ['info@arnoplast.it'], 'senza scelte salvate: vale il file di configurazione');
check(array_column(Notify::staff(), 'email') === ['anna@arnoplast.it', 'luca@arnoplast.it'], 'solo chi lavora sulle richieste può essere scelto (non il redattore)');

// Salvataggio delle scelte.
check(Notify::save(['cover' => 'non-una-email'], 1) !== [] && !Notify::config()['configured'], 'indirizzo di copertura non valido: rifiutato, nulla salvato');
check(Notify::save(['u' => [$anna => ['new' => '1', 'reply' => '1', 'assign' => '1'], $luca => ['reply' => '1'], $ed => ['new' => '1'], 9999 => ['new' => '1']], 'cover' => "Copertura@Arnoplast.it\ninfo@arnoplast.it, copertura@arnoplast.it"], 1) === [], 'scelte salvate');
$cfg = Notify::config();
check($cfg['configured'] && $cfg['cover'] === ['copertura@arnoplast.it', 'info@arnoplast.it'] && array_keys($cfg['users']) === [$anna, $luca], 'copertura senza doppioni e in minuscolo; persone non valide ignorate');

// Destinatari.
$r = Notify::recipients('new', null);
sort($r);
check($r === ['anna@arnoplast.it', 'copertura@arnoplast.it', 'info@arnoplast.it'], 'nuova richiesta: chi l\'ha scelta + copertura (' . implode(', ', $r) . ')');
$r = Notify::recipients('reply', $req);
sort($r);
check($r === ['anna@arnoplast.it', 'copertura@arnoplast.it', 'info@arnoplast.it', 'luca@arnoplast.it'], 'risposta senza responsabile: tutti quelli che l\'hanno scelta');

// Assegnazione.
$sent = [];
check(Notify::assign($req, $luca, ['id' => $anna, 'name' => 'Anna']) === true, 'assegnazione a Luca');
check(count($sent) === 0, 'Luca non ha scelto «assegnate a me»: nessuna e-mail');
$req = $pdo->query('SELECT * FROM requests')->fetch();
check((int) $req['assigned_to'] === $luca && Notify::assign($req, $luca, ['id' => $anna, 'name' => 'Anna']) === false, 'riassegnare alla stessa persona non cambia nulla');
$r = Notify::recipients('reply', $req);
sort($r);
check($r === ['copertura@arnoplast.it', 'info@arnoplast.it', 'luca@arnoplast.it'], 'risposta con responsabile: solo lui + copertura (' . implode(', ', $r) . ')');
$sent = [];
Notify::assign($req, $anna, ['id' => $luca, 'name' => 'Luca']);
check(count($sent) === 1 && $sent[0]['to'] === ['anna@arnoplast.it'] && str_contains($sent[0]['subject'], 'C-2026-0001'), 'assegnata ad Anna (che l\'ha scelto): riceve l\'avviso');
$sent = [];
$req = $pdo->query('SELECT * FROM requests')->fetch();
Notify::assign($req, $anna, ['id' => $anna, 'name' => 'Anna']);
$req = $pdo->query('SELECT * FROM requests')->fetch();
check(count($sent) === 0 && Notify::assign($req, $ed, null) === false && (int) $req['assigned_to'] === $anna, 'nessuna e-mail se ci si assegna da soli; il redattore non può essere responsabile');
$pdo->prepare('UPDATE users SET active = 0 WHERE id = ?')->execute([$anna]);
$r = Notify::recipients('reply', $req);
sort($r);
check(!in_array('anna@arnoplast.it', $r, true), 'responsabile disattivato: non riceve più avvisi');
$pdo->prepare('UPDATE users SET active = 1 WHERE id = ?')->execute([$anna]);
check(Notify::assign($req, null, ['id' => $anna, 'name' => 'Anna']) === true && Notify::userName(null) === '' && Notify::userName($anna) === 'Anna', 'responsabile tolto');

// Una richiesta nuova che arriva dal sito: l'avviso va a chi l'ha scelto.
$sent = [];
$res = Submit::handle(['kind' => 'quote', 'lang' => 'it', 'name' => 'Paola Bianchi', 'email' => 'paola@example.com', 'phone' => '333 1234567', 'privacy' => true, 'items' => [['code' => '1807-1351', 'description' => 'Coprip Prisma 7x7', 'qty' => 2]]]);
$staffMail = array_values(array_filter($sent, static fn (array $m): bool => $m['to'] !== ['paola@example.com']));
$to = $staffMail ? $staffMail[0]['to'] : [];
sort($to);
check(($res['status'] ?? 0) === 200 && $to === ['anna@arnoplast.it', 'copertura@arnoplast.it', 'info@arnoplast.it'], 'richiesta dal sito: avviso a chi l\'ha scelto + copertura (' . json_encode($res['body'] ?? null) . ' ' . implode(', ', $to) . ')');

echo $fails ? "\n$fails controlli falliti\n" : "\nTutti i controlli superati\n";
exit($fails ? 1 : 0);
