<?php
/**
 * Cron: synchronizace rodinných fotek z Google Disku. Doporučeno každých 15 minut:
 * 2,17,32,47 * * * * php /cesta/server/cron/drive_sync.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../src/bootstrap.php';

if (trim((string) config('DRIVE_FOLDER_ID', '')) === '') {
    exit(0); // Google Disk není nastavený – fotky jsou zatím jinak (nic nelogovat)
}
$lock = fopen(storage_path('cache/drive_sync.lock'), 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "Synchronizace už běží.\n";
    exit(0);
}
try {
    $s = photos_sync();
    $msg = sprintf('Fotky: nové %d, smazané %d, přeskočené %d, chyby %d', $s['new'], $s['deleted'], $s['skipped'], count($s['errors']));
    echo $msg . "\n";
    if ($s['new'] || $s['deleted'] || $s['errors']) {
        app_log('info', $msg, $s['errors'] ? ['errors' => array_slice($s['errors'], 0, 5)] : []);
    }
    file_put_contents(storage_path('cache/drive_sync_status.json'), json_encode(['at' => time(), 'ok' => true, 'summary' => $s], JSON_UNESCAPED_UNICODE));
} catch (Throwable $e) {
    app_log('error', 'Drive sync: ' . $e->getMessage());
    file_put_contents(storage_path('cache/drive_sync_status.json'), json_encode(['at' => time(), 'ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
    fwrite(STDERR, 'Chyba: ' . $e->getMessage() . "\n");
    exit(1);
}
