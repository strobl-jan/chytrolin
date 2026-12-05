<?php
/**
 * Tablet – zprávy od rodiny.
 * GET                          nepřehrané (pending) + posledních 20 (recent)
 * POST {id, what: shown|heard} tablet zprávu ukázal / máma ji přehrála nebo potvrdila
 * POST {reply_to, text}        rychlá odpověď mámy (text z nabídky)
 * POST multipart: audio, reply_to, duration   namluvená odpověď mámy
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();

if (request_method() === 'POST') {
    require_app_header();
    if (isset($_FILES['audio'])) {
        try {
            $id = message_add_reply((int) ($_POST['reply_to'] ?? 0), $_FILES['audio'], null, isset($_POST['duration']) ? (int) $_POST['duration'] : null);
        } catch (InvalidArgumentException $e) {
            json_error($e->getMessage(), 422);
        }
        json_out(['ok' => true, 'id' => $id], 201);
    }
    $in = json_input();
    if (isset($in['reply_to'])) {
        try {
            $id = message_add_reply((int) $in['reply_to'], null, (string) ($in['text'] ?? ''), null);
        } catch (InvalidArgumentException $e) {
            json_error($e->getMessage(), 422);
        }
        json_out(['ok' => true, 'id' => $id], 201);
    }
    message_mark((int) ($in['id'] ?? 0), ($in['what'] ?? '') === 'heard' ? 'heard' : 'shown');
    json_out(['ok' => true]);
}
json_out(['pending' => messages_pending(), 'recent' => isset($_GET['recent']) ? messages_recent() : [], 'quick_replies' => MESSAGE_QUICK_REPLIES]);
