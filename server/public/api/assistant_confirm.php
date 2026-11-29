<?php
/** POST {token, answer: "yes"|"no"}: potvrzení akce navržené asistentem. Odpověď {reply}. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$device = require_device();
require_app_header();
$in = json_input();
$token = (string) ($in['token'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
    json_error('Neplatné potvrzení.');
}
json_out(['reply' => assistant_pending_resolve($device, $token, ($in['answer'] ?? '') === 'yes')]);
