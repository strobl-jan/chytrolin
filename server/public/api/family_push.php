<?php
/**
 * Rodinná appka – upozornění do mobilu (Web Push) a stav tabletu.
 * GET                         {public_key, fcm: údaje Firebase pro Android appku (nebo null), tablet: stav tabletu (jen s „Hlídáním tabletu“)}
 * POST {subscribe: odběr}     zapnout upozornění na tomto zařízení (Web Push)
 * POST {subscribe_fcm: token}  zapnout upozornění v Android appce Rodina
 * POST {unsubscribe: endpoint} vypnout
 * POST {test: true}           zkušební upozornění
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$user = require_family();

if (request_method() === 'POST') {
    $in = json_input();
    try {
        if (isset($in['subscribe']) && is_array($in['subscribe'])) {
            push_subscribe((int) $user['id'], $in['subscribe'], $_SERVER['HTTP_USER_AGENT'] ?? null);
        } elseif (isset($in['subscribe_fcm'])) {
            fcm_subscribe((int) $user['id'], (string) $in['subscribe_fcm'], $_SERVER['HTTP_USER_AGENT'] ?? null);
        } elseif (isset($in['unsubscribe'])) {
            push_unsubscribe((int) $user['id'], (string) $in['unsubscribe']);
        } elseif (!empty($in['test'])) {
            $n = push_to_user((int) $user['id'], ['title' => 'Funguje to!', 'body' => 'Upozornění z tabletu pro mámu budou chodit sem.', 'url' => '/rodina/', 'tag' => 'test']);
            $n ? json_out(['ok' => true, 'sent' => $n]) : json_error('Upozornění se nepodařilo doručit. Zkus je vypnout a zapnout.', 502);
        }
    } catch (InvalidArgumentException $e) {
        json_error($e->getMessage(), 422);
    }
    json_out(['ok' => true]);
}
json_out(['public_key' => vapid_public_key(), 'fcm' => fcm_client_config(), 'tablet' => $user['notify_tablet'] ? tablet_status() : null]);
