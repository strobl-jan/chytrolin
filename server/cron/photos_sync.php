<?php
/**
 * Cron: synchronizace rodinných fotek z OneDrivu (rclone). Doporučeno každých 15 minut:
 * 2,17,32,47 * * * * php /cesta/server/cron/photos_sync.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../src/bootstrap.php';

if (photos_remote() === '') {
    exit(0); // OneDrive pro fotky není nastavený (nic nelogovat)
}
$lock = fopen(storage_path('cache/photos_sync.lock'), 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "Synchronizace už běží.\n";
    exit(0);
}
try {
    $s = photos_sync();
    $msg = sprintf('Fotky: nové %d, smazané %d, přeskočené %d, chyby %d', $s['new'], $s['deleted'], $s['skipped'], count($s['errors']))
        . ($s['remaining'] ? sprintf(', zbývá %d (další běh)', $s['remaining']) : '');
    echo $msg . "\n";
    if ($s['new'] || $s['deleted'] || $s['errors']) {
        app_log('info', $msg, $s['errors'] ? ['errors' => array_slice($s['errors'], 0, 5)] : []);
    }
    file_put_contents(storage_path('cache/photos_sync_status.json'), json_encode(['at' => time(), 'ok' => true, 'summary' => $s], JSON_UNESCAPED_UNICODE));
} catch (Throwable $e) {
    app_log('error', 'Sync fotek: ' . $e->getMessage());
    file_put_contents(storage_path('cache/photos_sync_status.json'), json_encode(['at' => time(), 'ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
    fwrite(STDERR, 'Chyba: ' . $e->getMessage() . "\n");
    exit(1);
}
