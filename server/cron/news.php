<?php
/** Cron: předem stáhne zprávy (každých 15 min): 5,20,35,50 * * * * php /cesta/server/cron/news.php */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../src/bootstrap.php';
$n = news_get(true);
echo 'Zprávy: ' . count($n['items']) . ($n['stale'] ? ' (část zdrojů nedostupná)' : '') . "\n";
