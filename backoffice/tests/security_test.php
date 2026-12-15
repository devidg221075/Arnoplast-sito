<?php
// Prova delle correzioni della revisione di sicurezza: sessioni dopo il cambio password, limiti di accesso,
// immagini enormi, risposte da un mittente estraneo, posta automatica, e-mail di conferma limitate.
// Uso: php backoffice/tests/security_test.php
declare(strict_types=1);
define('BACKOFFICE_TESTING', true);
require __DIR__ . '/../vendor/autoload.php';

use Backoffice\{App, Auth, Conversation, Fairs, Gallery, Mailer, Mime, Submit};

$fails = 0;
function check(bool $ok, string $what): void
{
    global $fails;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fails += $ok ? 0 : 1;
}

$work = sys_get_temp_dir() . '/bo-sec-' . bin2hex(random_bytes(4));
mkdir($work);
App::boot(['site_url' => 'https://www.arnoplast.it', 'admin_url' => 'https://gestione.arnoplast.it', 'secret' => 'test-secret-test-secret-test-secret',
    'db' => ['dsn' => 'sqlite:' . $work . '/db.sqlite'], 'mail' => ['from' => 'richieste@arnoplast.it', 'notify_to' => ['info@arnoplast.it']]]);
$sent = [];
Mailer::$transport = function (array $to, array $mail, string $ref, ?string $replyTo) use (&$sent): bool {
    $sent[] = ['to' => $to, 'subject' => $mail['subject'], 'replyTo' => $replyTo];
    return true;
};
$pdo = App::db();

// --- Sessione: valida con l'impronta della password, non più dopo il cambio.
$id = Auth::createUser('anna@arnoplast.it', 'Anna', 'password-di-prova-123', 'staff');
$_SESSION = [];
check(Auth::user() === null, 'senza sessione nessun utente');
$_SESSION = ['uid' => $id];
check(Auth::user() === null, 'sessione senza impronta della password: non valida');
$hash = (string) $pdo->query("SELECT password_hash FROM users WHERE id = $id")->fetchColumn();
$_SESSION['pwf'] = Auth::fingerprint($hash);
check((Auth::user()['email'] ?? '') === 'anna@arnoplast.it' && !isset(Auth::user()['password_hash']), 'sessione con impronta giusta: valida, senza esporre l\'hash');
$pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash('un-altra-password-456', PASSWORD_DEFAULT), $id]);
check(Auth::user() === null, 'dopo il cambio password le altre sessioni decadono');

// --- Accesso: limite per e-mail anche cambiando indirizzo IP.
for ($i = 0; $i < 31; $i++) {
    $_SERVER['REMOTE_ADDR'] = '10.0.' . intdiv($i, 250) . '.' . ($i % 250 + 1);
    Auth::login('anna@arnoplast.it', 'sbagliata-' . $i);
}
$_SERVER['REMOTE_ADDR'] = '10.9.9.9';
check(Auth::login('anna@arnoplast.it', 'un-altra-password-456') === false, 'troppi tentativi sullo stesso account da IP diversi: bloccato anche con la password giusta');
check(Auth::login('altro@arnoplast.it', 'x') === false && Auth::login('luca@arnoplast.it', 'x') === false, 'gli altri account non sono bloccati dal limite (rispondono solo "no")');

// --- Immagini con troppi pixel (PNG 8000x8000 minuscolo, ma oltre 40 megapixel).
function bigPng(string $path, int $w, int $h): void
{
    $raw = '';
    $row = "\0" . str_repeat("\0", $w);
    $png = "\x89PNG\r\n\x1a\n";
    $chunk = static fn (string $t, string $d): string => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
    $png .= $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 0, 0, 0, 0));
    $z = deflate_init(ZLIB_ENCODING_DEFLATE);
    $data = '';
    for ($y = 0; $y < $h; $y++) {
        $data .= deflate_add($z, $row, ZLIB_NO_FLUSH);
    }
    $data .= deflate_add($z, '', ZLIB_FINISH);
    file_put_contents($path, $png . $chunk('IDAT', $data) . $chunk('IEND', ''));
}
bigPng($work . '/big.png', 8000, 8000);
$f = ['error' => UPLOAD_ERR_OK, 'tmp_name' => $work . '/big.png', 'size' => filesize($work . '/big.png')];
check(Fairs::storeImage($f, 'x')[1] !== null && str_contains((string) Fairs::storeImage($f, 'x')[1], 'pixel'), 'fiere: immagine oltre 40 megapixel rifiutata');
$ref = new ReflectionMethod(Gallery::class, 'check');
check($ref->invoke(null, $f)[1] !== null && str_contains((string) $ref->invoke(null, $f)[1], 'pixel'), 'galleria: immagine oltre 40 megapixel rifiutata');

// --- Risposte: mittente diverso dal cliente.
$pdo->exec("INSERT INTO requests (ref, kind, lang, status, name, email, data, created_at, updated_at) VALUES
    ('P-2026-0001','quote','it','chiusa','Mario Rossi','mario@example.com','{}','2026-12-10 09:00:00','2026-12-10 09:00:00')");
$mail = static fn (string $from, string $mid): array => ['subject' => 'Re: [P-2026-0001] preventivo', 'from' => $from, 'to' => 'richieste@arnoplast.it', 'message_id' => $mid,
    'in_reply_to' => '', 'references' => [], 'auto' => false, 'text' => 'Ciao a tutti', 'attachments' => 0];
$sent = [];
check(Conversation::receive($mail('estraneo@evil.example', '<a1@x>')), 'messaggio da estraneo: conservato');
$body = (string) $pdo->query("SELECT body_text FROM messages WHERE message_id = '<a1@x>'")->fetchColumn();
check(str_contains($body, 'ATTENZIONE') && str_contains($body, 'mario@example.com'), 'avviso sul mittente diverso dal cliente');
check($pdo->query('SELECT status FROM requests WHERE id = 1')->fetchColumn() === 'chiusa', 'estraneo: la richiesta non si riapre');
check($sent !== [] && $sent[0]['replyTo'] === null, 'estraneo: l\'avviso interno non risponde all\'estraneo');
$sent = [];
Conversation::receive($mail('MARIO@example.com', '<a2@x>'));
check($pdo->query('SELECT status FROM requests WHERE id = 1')->fetchColumn() === 'in_lavorazione', 'il cliente vero (anche con maiuscole): richiesta riaperta');
check(!str_contains((string) $pdo->query("SELECT body_text FROM messages WHERE message_id = '<a2@x>'")->fetchColumn(), 'ATTENZIONE'), 'cliente vero: nessun avviso');
check(($sent[0]['replyTo'] ?? '') === 'MARIO@example.com', 'cliente vero: Reply-To al cliente');

// --- Posta automatica e HTML enorme.
$bounce = "From: Mail Delivery <noreply@x.example>\r\nReturn-Path: <>\r\nSubject: Undelivered\r\nContent-Type: text/plain\r\n\r\nfallito";
check(Mime::parse($bounce)['auto'] === true, 'Return-Path vuoto: posta automatica');
check(Mime::parse("From: a@b.it\r\nContent-Type: multipart/report; boundary=zz\r\n\r\n--zz\r\nContent-Type: text/plain\r\n\r\nx\r\n--zz--")['auto'] === true, 'multipart/report: posta automatica');
check(Mime::parse("From: a@b.it\r\nX-Auto-Response-Suppress: All\r\n\r\nciao")['auto'] === true, 'X-Auto-Response-Suppress: posta automatica');
check(Mime::parse("From: a@b.it\r\nSubject: x\r\n\r\nciao")['auto'] === false, 'messaggio normale: non automatico');
$t0 = microtime(true);
$huge = "From: a@b.it\r\nContent-Type: text/html\r\n\r\n<head>" . str_repeat('<script x', 200000);
$r = Mime::parse($huge);
check(microtime(true) - $t0 < 5, 'HTML enorme e storto: elaborato in fretta (' . round(microtime(true) - $t0, 2) . ' s)');

// --- Il modulo non bombarda un indirizzo altrui: conferme al cliente al massimo 3 al giorno.
$sent = [];
for ($i = 0; $i < 5; $i++) {
    $_SERVER['REMOTE_ADDR'] = '172.16.0.' . ($i + 1);
    Submit::handle(['kind' => 'quote', 'lang' => 'it', 'name' => 'Vittima', 'email' => 'vittima@example.com', 'phone' => '333 1234567', 'privacy' => true, 'items' => [['code' => '1807-1351', 'description' => 'Coprip Prisma 7x7', 'qty' => $i + 1]]]);
}
$toVictim = count(array_filter($sent, static fn (array $m): bool => $m['to'] === ['vittima@example.com']));
check($toVictim === 3, 'cinque invii verso lo stesso indirizzo: solo 3 conferme partono (' . $toVictim . ')');
check((int) $pdo->query("SELECT COUNT(*) FROM requests WHERE email = 'vittima@example.com'")->fetchColumn() === 5, 'le richieste si salvano comunque tutte');

echo $fails === 0 ? "Tutti i controlli superati\n" : "$fails controlli falliti\n";
exit($fails === 0 ? 0 : 1);
