<?php
// Punto d'ingresso sottile: scritto apposta senza sintassi moderna (niente strict_types, tipi, [] o ??), così anche
// PHP 5 riesce a leggerlo e a mostrare il messaggio dei requisiti invece di un errore 500 vuoto.
// Il codice vero è in src/entry/submit.php e parte solo se src/preflight.php non trova problemi.
require dirname(dirname(dirname(__FILE__))) . '/src/preflight.php';
arno_preflight('api');
require dirname(dirname(dirname(__FILE__))) . '/src/entry/submit.php';
