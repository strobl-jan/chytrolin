<?php
/**
 * Naše videa.
 * GET: seznam hotových videí.  POST {id, position, ended}: kde máma skončila (pokračování příště).
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
if (request_method() === 'POST') {
    require_app_header();
    $in = json_input();
    $id = (int) ($in['id'] ?? 0);
    $pos = max(0, (int) ($in['position'] ?? 0));
    $row = db_one('SELECT duration_s FROM library_videos WHERE id = ?', [$id]);
    if (!$row) {
        json_error('Video neexistuje.', 404);
    }
    // Dokoukané (nebo skoro) → příště od začátku
    $ended = !empty($in['ended']) || ($row['duration_s'] && $pos > (int) $row['duration_s'] - 30);
    db_query('UPDATE library_videos SET position_s = ?, watched_at = ? WHERE id = ?',
        [$ended ? 0 : $pos, db_datetime(now()), $id]);
    json_out(['ok' => true]);
}
json_out(['items' => library_list()]);
