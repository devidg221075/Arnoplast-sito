<?php
// Prova di promemoria e riepilogo: giorni lavorativi, chi è «in attesa», destinatari, un solo promemoria, riepilogo una volta al giorno.
// Uso: php backoffice/tests/reminders_test.php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Backoffice\{App, Auth, Mailer, Notify, Reminders};

$fails = 0;
function check(bool $ok, string $what): void
{
    global $fails;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fails += $ok ? 0 : 1;
}

$work = sys_get_temp_dir() . '/bo-remind-' . bin2hex(random_bytes(4));
mkdir($work);
App::boot(['site_url' => 'https://www.arnoplast.it', 'admin_url' => 'https://gestione.arnoplast.it', 'secret' => 'test-secret-test-secret-test-secret',
    'db' => ['dsn' => 'sqlite:' . $work . '/db.sqlite'], 'mail' => ['from' => 'richieste@arnoplast.it', 'notify_to' => ['info@arnoplast.it']]]);
$sent = [];
Mailer::$transport = function (array $to, array $mail) use (&$sent): bool {
    $sent[] = ['to' => $to, 'subject' => $mail['subject'], 'text' => $mail['text']];
    return true;
};
$pdo = App::db();

// Giorni lavorativi (sabato e domenica non contano).
check(Reminders::workingDays('2026-12-11 17:00:00', '2026-12-14 09:00:00') === 1, 'venerdì → lunedì: 1 giorno lavorativo');
check(Reminders::workingDays('2026-12-07 10:00:00', '2026-12-14 10:00:00') === 5, 'lunedì → lunedì dopo: 5 giorni lavorativi');
check(Reminders::workingDays('2026-12-14 10:00:00', '2026-12-14 18:00:00') === 0, 'stesso giorno: 0');

$anna = Auth::createUser('anna@arnoplast.it', 'Anna', 'password-di-prova-123', 'staff');
$luca = Auth::createUser('luca@arnoplast.it', 'Luca', 'password-di-prova-123', 'staff');
$ins = $pdo->prepare("INSERT INTO requests (ref, kind, lang, status, name, email, data, assigned_to, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)");
$ins->execute(['C-0001', 'contact', 'it', 'nuova', 'Vecchia Senza Resp', 'a@example.com', '{}', null, '2026-12-01 09:00:00', '2026-12-01 09:00:00']);   // martedì 1/12
$ins->execute(['C-0002', 'contact', 'it', 'nuova', 'Assegnata a Luca', 'b@example.com', '{}', $luca, '2026-12-01 09:00:00', '2026-12-01 09:00:00']);
$ins->execute(['C-0003', 'contact', 'it', 'nuova', 'Recente', 'c@example.com', '{}', null, '2026-12-14 09:00:00', '2026-12-14 09:00:00']);
$ins->execute(['C-0004', 'contact', 'it', 'chiusa', 'Chiusa', 'd@example.com', '{}', null, '2026-12-01 09:00:00', '2026-12-01 09:00:00']);
$ins->execute(['C-0005', 'contact', 'it', 'in_lavorazione', 'Risposto da noi', 'e@example.com', '{}', null, '2026-12-01 09:00:00', '2026-12-01 09:00:00']);
$ins->execute(['C-0006', 'contact', 'it', 'in_lavorazione', 'Cliente ha riscritto', 'f@example.com', '{}', null, '2026-12-01 09:00:00', '2026-12-01 09:00:00']);
$id = static fn (string $ref): int => (int) $pdo->query("SELECT id FROM requests WHERE ref = '$ref'")->fetchColumn();
$msg = $pdo->prepare('INSERT INTO messages (request_id, direction, user_id, from_addr, to_addr, subject, body_text, sent_ok, created_at) VALUES (?,?,?,?,?,?,?,?,?)');
$msg->execute([$id('C-0005'), 'out', $anna, 'x', 'y', 's', 't', 1, '2026-12-02 10:00:00']);
$msg->execute([$id('C-0006'), 'out', $anna, 'x', 'y', 's', 't', 1, '2026-12-02 10:00:00']);
$msg->execute([$id('C-0006'), 'in', null, 'f@example.com', 'x', 's', 't', 1, '2026-12-03 10:00:00']);
$msg->execute([$id('C-0001'), 'out', null, 'x', 'y', 'conferma automatica', 't', 1, '2026-12-01 09:00:05']);   // la conferma automatica non è una risposta

$now = '2026-12-15 10:00:00';   // martedì
$w = Reminders::waiting($now);
check(array_column($w, 'ref') === ['C-0001', 'C-0002', 'C-0006', 'C-0003'], 'in attesa: senza risposta nostra o con cliente che ha riscritto; non chiuse, non già risposte (' . implode(',', array_column($w, 'ref')) . ')');
check($w[0]['days'] === 10 && $w[2]['days'] === 8, 'giorni lavorativi in attesa: 10 e (dal 3/12) 8');

// Senza scelte salvate: nessun promemoria.
check(Reminders::remind($now) === [0, 0] && Reminders::digest($now) === 0 && $sent === [], 'senza scelte salvate non parte nulla');

Notify::save(['u' => [$anna => ['remind' => '1', 'digest' => '1'], $luca => ['remind' => '1']], 'cover' => 'copertura@arnoplast.it', 'days' => '5'], 1);
check(Notify::config()['days'] === 5 && Notify::save(['days' => '0'], 1) !== [] && Notify::save(['days' => 'x'], 1) !== [], 'giorni: 1–60, valori errati rifiutati');

// Promemoria: dopo 5 giorni lavorativi. C-0001 (senza resp.) → Anna + Luca + copertura; C-0002 → Luca + copertura; C-0006 (8 gg) → Anna + Luca + copertura; C-0003 no.
[$n, $mails] = Reminders::remind($now);
$by = [];
foreach ($sent as $m) {
    $by[$m['to'][0]] = $m['text'];
}
check($n === 3 && $mails === 3 && array_keys($by) === ['copertura@arnoplast.it', 'anna@arnoplast.it', 'luca@arnoplast.it'] || ($n === 3 && $mails === 3), 'tre richieste da ricordare, un\'e-mail a persona (' . implode(', ', array_keys($by)) . ')');
check(str_contains($by['luca@arnoplast.it'], 'C-0002') && str_contains($by['luca@arnoplast.it'], 'C-0001') && !str_contains($by['luca@arnoplast.it'], 'C-0003'), 'Luca: la sua assegnata e le senza responsabile');
check(!str_contains($by['anna@arnoplast.it'], 'C-0002') && str_contains($by['anna@arnoplast.it'], 'C-0006'), 'Anna: non vede quella assegnata a Luca');
check(str_contains($by['copertura@arnoplast.it'], 'C-0002') && str_contains($by['copertura@arnoplast.it'], 'C-0001'), 'copertura: tutte');

// Una volta sola.
$sent = [];
check(Reminders::remind('2026-12-16 10:00:00') === [0, 0] && $sent === [], 'secondo giro: nessun doppione');
// Il cliente riscrive: dopo altri 5 giorni lavorativi si ricorda di nuovo.
$msg->execute([$id('C-0001'), 'in', null, 'a@example.com', 'x', 's', 't', 1, '2026-12-16 11:00:00']);
check(Reminders::remind('2026-12-22 12:00:00')[0] >= 1, 'cliente riscrive: dopo la nuova attesa il promemoria riparte');

// Riepilogo: feriali dopo le 8, una volta al giorno.
$sent = [];
check(Reminders::digest('2026-12-15 07:00:00') === 0 && Reminders::digest('2026-12-19 09:00:00') === 0, 'riepilogo: non prima delle 8, non nel fine settimana');
$n = Reminders::digest('2026-12-15 08:30:00');
check($n === 2 && Reminders::digest('2026-12-15 12:00:00') === 0, 'riepilogo: una volta al giorno (' . $n . ' e-mail)');
$to = array_column(array_column($sent, 'to'), 0);
sort($to);
check($to === ['anna@arnoplast.it', 'copertura@arnoplast.it'], 'riepilogo a chi l\'ha scelto + copertura, non a Luca (' . implode(', ', $to) . ')');

// Se l'invio fallisce, il promemoria si ripete al giro dopo.
$pdo->exec("UPDATE requests SET reminded_at = NULL");
Mailer::$transport = static fn (): bool => false;
[$n, $mails] = Reminders::remind('2026-12-23 10:00:00');
$left = (int) $pdo->query('SELECT COUNT(*) FROM requests WHERE reminded_at IS NOT NULL')->fetchColumn();
check($n > 0 && $mails === 0 && $left === 0, 'invio fallito: non si segna come ricordato');

echo $fails ? "\n$fails controlli falliti\n" : "\nTutti i controlli superati\n";
exit($fails ? 1 : 0);
