<?php
/**
 * Tablet – zprávy od rodiny.
 * GET                          nepřehrané (pending) + posledních 20 (recent)
 * POST {id, what: shown|heard} tablet zprávu ukázal / máma ji přehrála nebo potvrdila
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();

if (request_method() === 'POST') {
    require_app_header();
    $in = json_input();
    message_mark((int) ($in['id'] ?? 0), ($in['what'] ?? '') === 'heard' ? 'heard' : 'shown');
    json_out(['ok' => true]);
}
json_out(['pending' => messages_pending(), 'recent' => isset($_GET['recent']) ? messages_recent() : []]);
