<?php
/** GET ?tag=kuřecí&limit=6: náhodné nápady na jídlo (bez receptů) + seznam rychlých filtrů. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
$tag = mb_substr(trim((string) ($_GET['tag'] ?? '')), 0, 40);
json_out([
    'filters' => array_map(static fn ($k, $v) => ['tag' => $k, 'label' => $v], array_keys(IDEA_FILTERS), IDEA_FILTERS),
    'ideas' => ideas_pick($tag, (int) ($_GET['limit'] ?? 6)),
]);
