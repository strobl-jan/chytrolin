<?php
/**
 * Ranní pozdrav pro tablet.
 * GET   souhrn (title, speech, sections, done = dnes už byl)
 * POST  pozdrav proběhl (podruhé se dnes neukáže, ani po restartu tabletu)
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
if (request_method() === 'POST') {
    require_app_header();
    morning_mark_done();
    json_out(['ok' => true]);
}
json_out(morning_brief());
