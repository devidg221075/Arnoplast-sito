<?php
// Promemoria per le richieste senza risposta e riepilogo del mattino.
// Da eseguire con una pianificazione (cron) una volta all'ora: vedi README.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../src/bootstrap.php';

$now = \Backoffice\App::now();
[$requests, $reminders] = \Backoffice\Reminders::remind($now);
$digests = \Backoffice\Reminders::digest($now);
[$failed, $alerts] = \Backoffice\Alerts::failedSends($now);
echo $now, sprintf(' promemoria: %d richieste, %d e-mail; riepilogo: %d e-mail; invii falliti: %d, avvisi: %d', $requests, $reminders, $digests, $failed, $alerts), "\n";
