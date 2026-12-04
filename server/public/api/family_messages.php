<?php
/**
 * Rodinná appka – zprávy pro mámu.
 * GET                                   moje poslední zprávy a jestli je máma slyšela
 * POST multipart: audio (soubor), duration, text?   hlasová zpráva
 * POST JSON {text}                       textová zpráva
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$user = require_family('can_messages');

if (request_method() === 'POST') {
    try {
        if (isset($_FILES['audio'])) {
            $id = message_add_voice($user, $_FILES['audio'], $_POST['text'] ?? null, isset($_POST['duration']) ? (int) $_POST['duration'] : null);
        } else {
            $id = message_add_text($user, (string) (json_input()['text'] ?? ''));
        }
    } catch (InvalidArgumentException $e) {
        json_error($e->getMessage(), 422);
    }
    json_out(['ok' => true, 'id' => $id], 201);
}

$rows = db_all('SELECT * FROM messages WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 30', [$user['id']]);
json_out(['messages' => array_map(static fn ($m) => message_public($m, true), $rows)]);
