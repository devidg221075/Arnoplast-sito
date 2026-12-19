<?php
// Prova del controllo dei requisiti (src/preflight.php): versione di PHP, estensioni, librerie, config.php, cartella var/,
// risposte per pagine, API e riga di comando, cache del risultato positivo, e compatibilità con PHP 5.3 dei file «sottili».
// Uso: php backoffice/tests/preflight_test.php
declare(strict_types=1);

$base = dirname(__DIR__);
require $base . '/src/preflight.php';

$fails = 0;
function check(bool $ok, string $what): void
{
    global $fails;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fails += $ok ? 0 : 1;
}

function rrmdir(string $d): void
{
    foreach (glob($d . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (in_array(basename($f), ['.', '..'], true)) {
            continue;
        }
        is_dir($f) ? rrmdir($f) : unlink($f);
    }
    @rmdir($d);
}

/** Costruisce una radice di prova completa (vendor, config con sqlite, var con sottocartelle). */
function fakeRoot(string $config = "<?php\nreturn ['db' => ['dsn' => 'sqlite::memory:']];\n"): string
{
    $r = sys_get_temp_dir() . '/bo-pre-' . bin2hex(random_bytes(4));
    mkdir($r . '/vendor', 0777, true);
    file_put_contents($r . '/vendor/autoload.php', "<?php\n");
    mkdir($r . '/var/quotes', 0777, true);
    file_put_contents($r . '/config.php', $config);
    return $r;
}

$ALL = ['pdo', 'pdo_sqlite', 'pdo_mysql', 'mbstring', 'openssl', 'curl', 'fileinfo', 'gd', 'zip', 'json'];
$env = ['extensions' => $ALL, 'host' => 'gestione.arnoplast.it', 'kind' => 'web'];
$dirs = [];
$new = function (string $config = null) use (&$dirs): string {
    $r = $config === null ? fakeRoot() : fakeRoot($config);
    $dirs[] = $r;
    return $r;
};
putenv('BACKOFFICE_CONFIG'); // la variabile dell'ambiente non deve influire sulle prove

// --- Tutto a posto.
$r = $new();
check(arno_preflight_check($r, $env)['problems'] === [], 'installazione completa: nessun problema');

// --- Versione di PHP troppo vecchia: un solo messaggio, chiaro, con dominio e versione; i controlli successivi non partono.
$old = arno_preflight_check($r, ['version_id' => 50600, 'version' => '5.6.40'] + $env)['problems'];
check(count($old) === 1, 'PHP 5.6: un solo problema (gli altri controlli non servono)');
check(str_contains($old[0], 'Serve PHP 8.3') && str_contains($old[0], 'PHP 5.6.40') && str_contains($old[0], 'MultiPHP Manager') && str_contains($old[0], 'gestione.arnoplast.it'), 'PHP 5.6: dice cosa serve, cosa c\'è e dove cambiarlo');
$old = arno_preflight_check($r, ['version_id' => 80200, 'version' => '8.2.1'] + $env)['problems'];
check(count($old) === 1 && str_contains($old[0], '8.2.1'), 'PHP 8.2: respinto');
$cli = arno_preflight_check($r, ['version_id' => 80100, 'version' => '8.1.0', 'kind' => 'cli'] + $env)['problems'];
check(str_contains($cli[0], 'cron') && !str_contains($cli[0], 'MultiPHP'), 'PHP vecchio da riga di comando: rimanda al comando del cron');
check(arno_preflight_check($r, ['version_id' => 80300, 'version' => '8.3.0'] + $env)['problems'] === [], 'PHP 8.3.0 esatto: accettato');

// --- Estensioni mancanti.
$p = arno_preflight_check($r, ['extensions' => array_values(array_diff($ALL, ['gd', 'zip']))] + $env)['problems'];
check(count($p) === 1 && str_contains($p[0], 'gd, zip') && !str_contains($p[0], 'curl'), 'mancano gd e zip: elencate solo quelle');
$p = arno_preflight_check($r, ['extensions' => array_values(array_diff($ALL, ['pdo_sqlite']))] + $env)['problems'];
check(count($p) === 1 && str_contains($p[0], 'pdo_sqlite'), 'il driver del database si deduce dall\'indirizzo in config.php (sqlite)');
$m = $new("<?php\nreturn ['db' => ['dsn' => 'mysql:host=localhost;dbname=x;charset=utf8mb4', 'user' => 'u', 'password' => 'SEGRETISSIMA']];\n");
$p = arno_preflight_check($m, ['extensions' => array_values(array_diff($ALL, ['pdo_mysql']))] + $env)['problems'];
check(count($p) === 1 && str_contains($p[0], 'pdo_mysql') && !str_contains($p[0], 'SEGRETISSIMA'), 'con MySQL serve pdo_mysql; la password non compare');
check(arno_preflight_check($m, $env)['problems'] === [], 'con MySQL e pdo_mysql presente: a posto');
foreach (['pdo', 'mbstring', 'openssl', 'curl', 'fileinfo'] as $ext) {
    $p = arno_preflight_check($r, ['extensions' => array_values(array_diff($ALL, [$ext]))] + $env)['problems'];
    check(count($p) === 1 && str_contains($p[0], $ext), "manca $ext: segnalata");
}
$p = arno_preflight_check($r, ['extensions' => array_values(array_diff($ALL, ['mbstring', 'curl']))] + $env)['problems'];
check(count($p) === 1 && str_contains($p[0], 'mbstring, curl'), 'più estensioni mancanti: un solo messaggio');

// --- Librerie e configurazione.
$v = $new();
unlink($v . '/vendor/autoload.php');
$p = arno_preflight_check($v, $env)['problems'];
check(count($p) === 1 && str_contains($p[0], 'vendor/'), 'manca vendor/autoload.php: segnalato');
$c = $new();
unlink($c . '/config.php');
$p = arno_preflight_check($c, $env)['problems'];
check(count($p) === 1 && str_contains($p[0], 'config.sample.php'), 'manca config.php: rimanda a config.sample.php');
$c = $new("<?php\nreturn ['db' => ['password' => 'MIA-PASSWORD-SEGRETA' 'dsn' => 'x']];\n");
$p = arno_preflight_check($c, $env)['problems'];
check(count($p) === 1 && str_contains($p[0], 'errore di sintassi') && str_contains($p[0], 'riga 2') && !str_contains($p[0], 'MIA-PASSWORD'), 'config.php con errore di sintassi: segnalato con la riga, senza il contenuto');
$c = $new("\xEF\xBB\xBF<?php\nreturn ['db' => ['dsn' => 'sqlite::memory:']];\n");
$p = arno_preflight_check($c, $env)['problems'];
check(count($p) === 1 && str_contains($p[0], 'BOM'), 'config.php con BOM o caratteri davanti: segnalato');
$c = $new("<?php\n\$x = ['db' => 1];\n");
check(str_contains(arno_preflight_check($c, $env)['problems'][0] ?? '', 'return ['), 'config.php che non restituisce un elenco: segnalato');
$c = $new("<?php\nreturn ['site_name' => 'x'];\n");
check(str_contains(arno_preflight_check($c, $env)['problems'][0] ?? '', 'database'), 'config.php senza database: segnalato');
$many = $new("<?php\nreturn [\n");
unlink($many . '/vendor/autoload.php');
$p = arno_preflight_check($many, ['extensions' => ['pdo']] + $env)['problems'];
check(count($p) === 3, 'più problemi insieme: tutti elencati (estensioni, librerie, config)');
putenv('BACKOFFICE_CONFIG=' . $r . '/altro.php');
check(str_contains(arno_preflight_check($r, $env)['problems'][0] ?? '', 'config.php'), 'BACKOFFICE_CONFIG ha la precedenza, come in bootstrap.php');
putenv('BACKOFFICE_CONFIG');

// --- Cartella var/.
$n = $new();
rrmdir($n . '/var');
check(arno_preflight_check($n, $env)['problems'] === [] && is_dir($n . '/var'), 'var/ mancante: si crea da sola');
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    echo "salta  cartelle non scrivibili (l'utente root scrive ovunque)\n";
} else {
    $w = $new();
    mkdir($w . '/var/content/fiere', 0777, true);
    chmod($w . '/var/content/fiere', 0555);
    $p = arno_preflight_check($w, $env)['problems'];
    chmod($w . '/var/content/fiere', 0777);
    check(count($p) === 1 && str_contains($p[0], 'var/content/fiere') && !str_contains($p[0], $w), 'sottocartella di var/ non scrivibile: segnalata con percorso relativo');
}

// --- Risposte.
$problems = ['Serve PHP 8.3 o superiore, ma questo dominio usa PHP 5.6: cambialo in cPanel > MultiPHP Manager per gestione.arnoplast.it.'];
$web = arno_preflight_response($problems, 'web');
check($web['status'] === 503 && in_array('Retry-After: 300', $web['headers'], true) && str_contains($web['body'], 'MultiPHP Manager') && str_contains($web['body'], 'lang="it"'), 'pagina web: 503, Retry-After, testo in italiano');
check(str_contains($web['body'], 'noindex') && in_array('Cache-Control: no-store', $web['headers'], true), 'pagina web: non si indicizza né si conserva');
$esc = arno_preflight_response(['<script>x</script>'], 'web');
check(!str_contains($esc['body'], '<script>x'), 'pagina web: il testo viene protetto (nessun codice dai messaggi)');
$api = arno_preflight_response($problems, 'api');
$j = json_decode($api['body'], true);
check($api['status'] === 503 && ($j['error'] ?? '') === 'requirements' && ($j['details'][0] ?? '') === $problems[0], 'API: 503 con {"error":"requirements","details":[…]}');
check(in_array('Content-Type: application/json; charset=utf-8', $api['headers'], true), 'API: contenuto JSON');
$cl = arno_preflight_response($problems, 'cli');
check($cl['status'] === 1 && str_contains($cl['body'], 'MultiPHP Manager') && $cl['headers'] === [], 'riga di comando: codice di uscita 1 e testo');
$bad = arno_preflight_check($many, ['extensions' => ['pdo']] + $env)['problems'];
$all = implode("\n", array_merge(array_map(fn($k) => arno_preflight_response($bad, $k)['body'], ['web', 'api', 'cli'])));
check(!str_contains($all, $many) && !str_contains($all, sys_get_temp_dir()) && !preg_match('~/(home|var/www|usr)/~', $all), 'nessun percorso assoluto del server nei messaggi');

// --- Cache del risultato positivo.
$k = $new();
check(!arno_preflight_cache_ok($k), 'cache: all\'inizio vuota');
arno_preflight_cache_store($k);
check(arno_preflight_cache_ok($k), 'cache: dopo un controllo riuscito vale');
touch($k . '/config.php', time() + 120);
clearstatcache();
check(!arno_preflight_cache_ok($k), 'cache: decade se cambia config.php');
arno_preflight_cache_store($k);
unlink($k . '/vendor/autoload.php');
check(!arno_preflight_cache_ok($k), 'cache: decade se spariscono le librerie');

// --- Prove vere: i file di ingresso, lanciati come farebbe il server, senza config.php.
$php = escapeshellarg(PHP_BINARY);
$errFile = sys_get_temp_dir() . '/bo-pre-err-' . bin2hex(random_bytes(4));
$run = function (string $file, string $cfg) use ($php, $base, $errFile): array {
    $o = [];
    $cmd = 'BACKOFFICE_CONFIG=' . escapeshellarg($cfg) . ' ' . $php . ' -d display_errors=0 ' . escapeshellarg($base . '/' . $file) . ' 2>' . escapeshellarg($errFile);
    exec($cmd, $o, $code);
    return [implode("\n", $o), $code, (string) @file_get_contents($errFile)];
};
[$out, $code] = $run('public/index.php', '/nonexistent/config.php');
check(str_contains($out, 'config.sample.php') && str_contains($out, 'non pu&ograve; partire'), 'public/index.php senza config.php: pagina dei requisiti (non un errore vuoto)');
[$out] = $run('public/api/submit.php', '/nonexistent/config.php');
check(($j = json_decode($out, true)) !== null && ($j['error'] ?? '') === 'requirements', 'public/api/submit.php senza config.php: JSON dei requisiti');
[$out] = $run('public/api/hit.php', '/nonexistent/config.php');
check(($j = json_decode($out, true)) !== null && ($j['error'] ?? '') === 'requirements', 'public/api/hit.php senza config.php: JSON dei requisiti');
foreach (['bin/notify.php', 'bin/fetch-mail.php'] as $f) {
    [$out, $code, $err] = $run($f, '/nonexistent/config.php');
    check($code === 1 && $out === '' && str_contains($err, 'config.sample.php'), "$f senza config.php: messaggio su STDERR e codice 1");
}
@unlink($errFile);

// --- I file «sottili» devono essere leggibili da PHP 5.3: controllo sui token (non c'è PHP 5 a portata di mano).
function oldSyntaxProblems(string $file): array
{
    $banned = [T_DECLARE, T_CLASS, T_INTERFACE, T_TRAIT, T_NAMESPACE, T_USE, T_COALESCE, T_FN, T_SPACESHIP, T_POW, T_ELLIPSIS, T_FINALLY, T_YIELD, T_MATCH, T_ENUM, T_ATTRIBUTE, T_NULLSAFE_OBJECT_OPERATOR, T_COALESCE_EQUAL, T_ENUM, T_READONLY];
    $tokens = array_values(array_filter(token_get_all(file_get_contents($file)), fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $found = [];
    foreach ($tokens as $i => $t) {
        $id = is_array($t) ? $t[0] : $t;
        if (is_int($id) && in_array($id, $banned, true)) {
            $found[] = token_name($id);
        }
        if ($id === '[') { // [ dopo ) o dopo una parola = indice su risultato di funzione o costante (PHP 5.4+); dopo = ( , => return … = elenco corto (5.4+)
            $prev = $tokens[$i - 1] ?? null;
            $pid = is_array($prev) ? $prev[0] : $prev;
            if (!in_array($pid, [T_VARIABLE, ']'], true)) {
                $found[] = '[ non consentito (riga ' . (is_array($t) ? $t[2] : '?') . ')';
            }
        }
        if (in_array($id, [T_STRING], true) && in_array(strtolower($t[1]), ['int', 'float', 'bool', 'string', 'void', 'mixed', 'iterable', 'object', 'never', 'null'], true)) {
            $next = $tokens[$i + 1] ?? null;
            if (is_array($next) && $next[0] === T_VARIABLE) {
                $found[] = 'tipo scalare davanti a una variabile (riga ' . $t[2] . ')';
            }
        }
        if ($id === ':' && (($tokens[$i - 1] ?? null) === ')') && is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][0] === T_STRING) {
            $found[] = 'tipo di ritorno? (riga ' . ($tokens[$i + 1][2]) . ')';
        }
    }
    return array_values(array_unique($found));
}
$thin = array_merge(['src/preflight.php', 'public/index.php'], array_map(fn($f) => 'public/api/' . $f, ['hit.php', 'submit.php']), ['bin/notify.php', 'bin/fetch-mail.php']);
foreach ($thin as $f) {
    $pr = oldSyntaxProblems($base . '/' . $f);
    check($pr === [], "$f: solo sintassi di PHP 5.3" . ($pr ? ' — ' . implode('; ', $pr) : ''));
}
// Il controllo deve accorgersi davvero di una sintassi moderna.
$tmp = sys_get_temp_dir() . '/bo-pre-syn-' . bin2hex(random_bytes(3)) . '.php';
file_put_contents($tmp, "<?php\ndeclare(strict_types=1);\n\$a = [1, 2];\n\$b = \$x ?? 3;\nfunction f(int \$n): string { return 'a'; }\n");
check(count(oldSyntaxProblems($tmp)) >= 4, 'il controllo di sintassi vecchia riconosce strict_types, [], ?? e tipi');
unlink($tmp);

// --- Nessun file del backoffice deve avere errori di sintassi (php -l con questo PHP).
$bad = [];
$count = 0;
$files = [];
foreach (['src', 'public', 'bin', 'emails', 'tests'] as $d) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base . '/' . $d, FilesystemIterator::SKIP_DOTS)) as $f) {
        $files[] = $f;
    }
}
foreach ($files as $f) {
    $p = $f->getPathname();
    if ($f->getExtension() !== 'php') {
        continue;
    }
    $count++;
    exec($php . ' -l ' . escapeshellarg($p) . ' 2>&1', $o2, $c2);
    if ($c2 !== 0) {
        $bad[] = substr($p, strlen($base) + 1);
    }
    $o2 = [];
}
check($bad === [] && $count > 40, "php -l su $count file del backoffice: nessun errore" . ($bad ? ' — ' . implode(', ', $bad) : ''));

foreach ($dirs as $d) {
    rrmdir($d);
}
echo $fails === 0 ? "\nTutto ok.\n" : "\n$fails prove fallite.\n";
exit($fails === 0 ? 0 : 1);
