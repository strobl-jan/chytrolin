<?php
/** GET ?q=…: vyhledání videí na YouTube (přes SearXNG). Bez q: oblíbená videa z adminu. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
$q = trim((string) ($_GET['q'] ?? ''));
if ($q === '') {
    json_out(['favorites' => video_favorites(), 'search_enabled' => (string) config('SEARXNG_URL', '') !== '']);
}
$res = youtube_search($q);
isset($res['error']) ? json_error($res['error'], 503) : json_out(['query' => $q, 'results' => $res]);
