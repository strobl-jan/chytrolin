<?php
/**
 * GET ?q=…: vyhledání videí na YouTube (přes SearXNG). Bez q: oblíbená videa z adminu a rozkoukaná videa.
 * POST {youtube, title, position, duration, ended}: kde máma skončila (příště pokračuje odtud).
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
if (request_method() === 'POST') {
    require_app_header();
    $in = json_input();
    youtube_save_position((string) ($in['youtube'] ?? ''), (string) ($in['title'] ?? ''), (int) ($in['position'] ?? 0),
        isset($in['duration']) ? (int) $in['duration'] : null, !empty($in['ended']));
    json_out(['ok' => true]);
}
$q = trim((string) ($_GET['q'] ?? ''));
if ($q === '') {
    $positions = [];
    foreach (db_all('SELECT youtube_id, position_s FROM youtube_positions WHERE position_s > 10') as $r) {
        $positions[$r['youtube_id']] = (int) $r['position_s'];
    }
    json_out(['favorites' => video_favorites(), 'positions' => (object) $positions, 'continue' => youtube_in_progress(), 'search_enabled' => (string) config('SEARXNG_URL', '') !== '']);
}
$res = youtube_search($q);
isset($res['error']) ? json_error($res['error'], 503) : json_out(['query' => $q, 'results' => $res]);
