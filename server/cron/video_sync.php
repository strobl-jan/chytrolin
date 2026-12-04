<?php
/**
 * Cron: Naše videa – načte seznam z OneDrivu, zjistí formát a co tablet neumí, převede a nahraje zpět na OneDrive.
 * Převod jednoho dílu může trvat desítky minut (běží s nízkou prioritou), proto zámek proti souběhu.
 * Doporučeno každých 15 minut:  8,23,38,53 * * * * php /cesta/server/cron/video_sync.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../src/bootstrap.php';
set_time_limit(0);

$lock = fopen(storage_path('cache/video_sync.lock'), 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "Převod videí už běží.\n";
    exit(0);
}
$statusFile = storage_path('cache/video_sync_status.json');
$verbose = in_array('-v', $argv, true);
try {
    file_put_contents($statusFile, json_encode(['at' => time(), 'running' => true, 'ok' => true], JSON_UNESCAPED_UNICODE));
    $s = library_sync(true, static function (string $m) use ($verbose) { if ($verbose) { echo $m . "\n"; } });
    $msg = sprintf('Videa: na zdroji %d, převedeno %d, odebráno %d, chyby %d', $s['found'], $s['converted'], $s['removed'], count($s['errors']));
    echo $msg . "\n";
    if ($s['converted'] || $s['removed'] || $s['errors']) {
        app_log('info', $msg, $s['errors'] ? ['errors' => array_slice($s['errors'], 0, 5)] : []);
    }
    file_put_contents($statusFile, json_encode(['at' => time(), 'ok' => !$s['errors'], 'error' => implode(' · ', array_slice($s['errors'], 0, 3)),
        'summary' => $s], JSON_UNESCAPED_UNICODE));
} catch (Throwable $e) {
    app_log('error', 'Video sync: ' . $e->getMessage());
    file_put_contents($statusFile, json_encode(['at' => time(), 'ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
    fwrite(STDERR, 'Chyba: ' . $e->getMessage() . "\n");
    exit(1);
}
