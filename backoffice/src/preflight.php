<?php
// Controllo dei requisiti, eseguito PRIMA di qualsiasi altro codice del backoffice.
//
// ATTENZIONE: questo file deve restare leggibile da PHP 5.3. Niente declare(strict_types), tipi di parametri
// o di ritorno, array corti [], ??, funzioni freccia, classi, namespace, "use". Altrimenti, su un hosting con una
// versione di PHP troppo vecchia, si torna al vecchio errore 500 con pagina bianca invece del messaggio chiaro.
// (tests/preflight_test.php controlla anche questo.)

if (!function_exists('arno_preflight')) {

    /** Estensioni sempre necessarie. Il driver del database (pdo_mysql, pdo_sqlite) si deduce da config.php. */
    function arno_preflight_extensions()
    {
        return array('pdo', 'mbstring', 'openssl', 'curl', 'fileinfo', 'gd', 'zip');
    }

    /** Percorso di config.php (come in src/bootstrap.php: BACKOFFICE_CONFIG ha la precedenza). */
    function arno_preflight_config_file($root)
    {
        $f = getenv('BACKOFFICE_CONFIG');
        return $f ? $f : $root . '/config.php';
    }

    /** Cartelle di var/ (sottocartelle comprese, fino a 3 livelli) che non sono scrivibili, come «var/quotes». */
    function arno_preflight_unwritable($dir, $label, $depth)
    {
        $bad = array();
        if (!is_writable($dir)) {
            $bad[] = $label;
        }
        if ($depth > 0 && ($h = @opendir($dir))) {
            while (($n = readdir($h)) !== false) {
                if ($n === '.' || $n === '..' || !is_dir($dir . '/' . $n)) {
                    continue;
                }
                $bad = array_merge($bad, arno_preflight_unwritable($dir . '/' . $n, $label . '/' . $n, $depth - 1));
            }
            closedir($h);
        }
        return $bad;
    }

    /**
     * Esegue i controlli e restituisce array('problems' => array(testi)); vuoto se va tutto bene.
     * $env serve alle prove: 'version_id', 'version', 'extensions' (elenco di quelle «caricate»), 'host', 'kind'.
     */
    function arno_preflight_check($root, $env = array())
    {
        $problems = array();
        $vid = isset($env['version_id']) ? $env['version_id'] : PHP_VERSION_ID;
        $ver = isset($env['version']) ? $env['version'] : PHP_VERSION;
        $host = isset($env['host']) ? $env['host'] : '';
        $kind = isset($env['kind']) ? $env['kind'] : 'web';

        // 1. Versione di PHP. Se è troppo vecchia, il resto non ha senso: si ferma qui.
        if ($vid < 80300) {
            if ($kind === 'cli') {
                $where = 'questo comando usa PHP ' . $ver . ': nella pianificazione (cron) scrivi il comando di PHP 8.3, per esempio ea-php83';
            } elseif ($host !== '') {
                $where = 'questo dominio usa PHP ' . $ver . ': cambialo in cPanel > MultiPHP Manager per ' . $host;
            } else {
                $where = 'questo dominio usa PHP ' . $ver . ': cambialo in cPanel > MultiPHP Manager';
            }
            $problems[] = 'Serve PHP 8.3 o superiore, ma ' . $where . '.';
            return array('problems' => $problems);
        }

        // 2. Estensioni obbligatorie (il driver del database si aggiunge dopo aver letto config.php).
        $missing = array();
        $loaded = isset($env['extensions']) ? $env['extensions'] : null;
        $exts = arno_preflight_extensions();
        foreach ($exts as $e) {
            if ($loaded !== null ? !in_array($e, $loaded) : !extension_loaded($e)) {
                $missing[] = $e;
            }
        }

        // 3. Librerie.
        $vendorMissing = !is_file($root . '/vendor/autoload.php');

        // 4. Configurazione: presente, leggibile da PHP, restituisce un elenco, non scrive nulla.
        $configProblem = '';
        $cfgFile = isset($env['config_file']) ? $env['config_file'] : arno_preflight_config_file($root);
        if (!is_file($cfgFile)) {
            $configProblem = 'Manca il file config.php: copia config.sample.php in config.php e compila i valori (database, posta, indirizzi).';
        } else {
            $cfg = null;
            ob_start();
            try {
                $cfg = require $cfgFile;
            } catch (Throwable $t) {
                // Niente testo dell'errore: potrebbe contenere pezzi di password. Solo il tipo e la riga.
                $configProblem = 'Il file config.php contiene un errore' . ($t instanceof ParseError ? ' di sintassi' : '') . ' (riga ' . (int) $t->getLine() . '): controllalo, per esempio apici o virgole mancanti.';
            }
            $stray = ob_get_clean();
            if ($configProblem === '' && $stray !== '' && $stray !== false) {
                $configProblem = 'Il file config.php scrive del testo (spazi o caratteri prima di «<?php» o dopo la fine): toglili e salva il file in UTF-8 senza BOM.';
            } elseif ($configProblem === '' && !is_array($cfg)) {
                $configProblem = 'Il file config.php non restituisce l\'elenco dei valori: deve iniziare con «return [» e finire con «];» come in config.sample.php.';
            } elseif ($configProblem === '') {
                $dsn = isset($cfg['db']['dsn']) ? (string) $cfg['db']['dsn'] : '';
                $drv = strpos($dsn, ':') !== false ? substr($dsn, 0, strpos($dsn, ':')) : '';
                if ($drv !== '' && preg_match('/^[a-z]+$/', $drv)) {
                    $e = 'pdo_' . $drv;
                    if (!in_array($e, $missing) && ($loaded !== null ? !in_array($e, $loaded) : !extension_loaded($e))) {
                        $missing[] = $e;
                    }
                } elseif ($dsn === '') {
                    $configProblem = 'In config.php manca l\'indirizzo del database (chiave «db» con «dsn»): confrontalo con config.sample.php.';
                }
            }
        }

        if ($missing) {
            $problems[] = 'Mancano estensioni di PHP: ' . implode(', ', $missing) . '. Attivale in cPanel > Seleziona versione PHP > Estensioni (per la versione 8.3 di questo dominio).';
        }
        if ($vendorMissing) {
            $problems[] = 'Mancano le librerie (cartella vendor/): carica di nuovo lo zip completo del backoffice.';
        }
        if ($configProblem !== '') {
            $problems[] = $configProblem;
        }

        // 5. Cartella var/ e sottocartelle scrivibili (si crea se manca: lo zip di rilascio non la contiene).
        $var = $root . '/var';
        if (!is_dir($var) && !@mkdir($var, 0775, true)) {
            $problems[] = 'Manca la cartella var/ e non si riesce a crearla: creala a mano nella cartella del backoffice (cPanel > Gestione file) con permessi 755.';
        } else {
            $bad = arno_preflight_unwritable($var, 'var', 3);
            if ($bad) {
                $problems[] = 'Queste cartelle non sono scrivibili: ' . implode(', ', $bad) . '. In cPanel > Gestione file imposta i permessi a 755 (o 775) e verifica che appartengano all\'utente del sito.';
            }
        }
        return array('problems' => $problems);
    }

    /** File della cache: uno per le pagine web e uno per la riga di comando (usano php.ini diversi). */
    function arno_preflight_cache_file($root)
    {
        return $root . '/var/.preflight-' . (php_sapi_name() === 'cli' ? 'cli' : 'web');
    }

    /** Chiave della cache del risultato positivo: cambia se cambia PHP, config.php o le estensioni caricate. */
    function arno_preflight_cache_key($root)
    {
        $cfg = arno_preflight_config_file($root);
        return PHP_VERSION . '|' . php_sapi_name() . '|' . (is_file($cfg) ? filemtime($cfg) : 0) . '|' . count(get_loaded_extensions());
    }

    /** Vero se un controllo precedente era andato bene con la stessa chiave (costo: tre accessi al disco). */
    function arno_preflight_cache_ok($root)
    {
        $f = arno_preflight_cache_file($root);
        return is_file($f) && is_file($root . '/vendor/autoload.php') && @file_get_contents($f) === arno_preflight_cache_key($root);
    }

    function arno_preflight_cache_store($root)
    {
        @file_put_contents(arno_preflight_cache_file($root), arno_preflight_cache_key($root), LOCK_EX);
    }

    /** Prepara la risposta: array('status' => 503, 'headers' => array, 'body' => testo). Nessun percorso del server. */
    function arno_preflight_response($problems, $kind)
    {
        if ($kind === 'cli') {
            return array('status' => 1, 'headers' => array(), 'body' => "Backoffice: requisiti non soddisfatti.\n - " . implode("\n - ", $problems) . "\n");
        }
        if ($kind === 'api') {
            $body = function_exists('json_encode')
                ? json_encode(array('error' => 'requirements', 'details' => array_values($problems)))
                : '{"error":"requirements"}';
            return array('status' => 503, 'headers' => array('Content-Type: application/json; charset=utf-8', 'Retry-After: 300', 'Cache-Control: no-store', 'X-Content-Type-Options: nosniff'), 'body' => $body);
        }
        $li = '';
        foreach ($problems as $p) {
            $li .= '<li>' . htmlspecialchars($p, ENT_QUOTES, 'UTF-8') . '</li>';
        }
        $body = '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow"><title>Backoffice non disponibile</title>'
            . '<style>body{font:16px/1.5 system-ui,sans-serif;max-width:40rem;margin:12vh auto;padding:0 1.25rem;color:#222}h1{font-size:1.4rem}li{margin:.6rem 0}small{color:#666}</style></head><body>'
            . '<h1>Il backoffice non pu&ograve; partire</h1><p>Manca qualcosa sul server. Questo controllo non ha toccato i dati.</p><ul>' . $li . '</ul>'
            . '<p><small>Dopo la correzione ricarica la pagina. Se il problema resta, comunica queste righe a chi gestisce il sito.</small></p></body></html>';
        return array('status' => 503, 'headers' => array('Content-Type: text/html; charset=utf-8', 'Retry-After: 300', 'Cache-Control: no-store', 'X-Robots-Tag: noindex, nofollow', 'X-Content-Type-Options: nosniff'), 'body' => $body);
    }

    /** Nome del sito richiesto, ripulito (solo lettere, cifre, punto e trattino). */
    function arno_preflight_host()
    {
        $h = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
        $h = preg_replace('/:\d+$/', '', $h);
        return substr(preg_replace('/[^A-Za-z0-9.\-]/', '', $h), 0, 100);
    }

    /** Punto d'ingresso: $kind è «web» (pagine), «api» (JSON) oppure «cli» (riga di comando). Se va tutto bene torna senza fare rumore. */
    function arno_preflight($kind, $root = null)
    {
        if ($root === null) {
            $root = dirname(dirname(__FILE__));
        }
        if (arno_preflight_cache_ok($root)) {
            return;
        }
        $r = arno_preflight_check($root, array('host' => $kind === 'cli' ? '' : arno_preflight_host(), 'kind' => $kind));
        if (!$r['problems']) {
            arno_preflight_cache_store($root);
            return;
        }
        $resp = arno_preflight_response($r['problems'], $kind);
        if ($kind === 'cli') {
            fwrite(STDERR, $resp['body']);
            exit(1);
        }
        if (!headers_sent()) {
            header('HTTP/1.1 503 Service Unavailable', true, 503);
            foreach ($resp['headers'] as $h) {
                header($h);
            }
        }
        echo $resp['body'];
        exit;
    }
}
