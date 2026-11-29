<?php
/** GET: titulky zpráv (ČT24, iROZHLAS), cache 15 min. Bez odkazů – tablet nikam nenaviguje. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
$n = news_get();
json_out([
    'items' => array_map(static fn ($i) => array_diff_key($i, ['ts' => 1]), $n['items']),
    'fetched_at' => date('c', (int) $n['fetched_at']),
    'stale' => (bool) ($n['stale'] ?? false),
]);
