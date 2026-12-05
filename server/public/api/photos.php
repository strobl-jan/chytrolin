<?php
/**
 * GET: viditelné rodinné fotky pro dlaždici, galerii a spořič (nejnovější první).
 * POST {id, like: bool}: máma dala / vzala srdíčko.
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
if (request_method() === 'POST') {
    require_app_header();
    $in = json_input();
    photo_like((int) ($in['id'] ?? 0), !empty($in['like'])) || json_error('Fotka neexistuje.', 404);
    json_out(['ok' => true]);
}
json_out(['photos' => photos_visible()]);
