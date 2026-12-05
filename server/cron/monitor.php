<?php
/** Cron: hlídání tabletu a upozornění do mobilu (každých 5 min): 1-56/5 * * * * php /cesta/server/cron/monitor.php */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../src/bootstrap.php';
echo monitor_run(), "\n";
messages_cleanup();
