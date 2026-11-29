<?php
/**
 * POST {pin}: ověří PIN pro skrytý odchod z kiosku (5× ťuknout do rohu).
 * Omezení pokusů stejně jako u přihlášení do adminu.
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
require_app_header();

if (($wait = login_locked_seconds()) > 0) {
    json_error('Příliš mnoho pokusů. Zkuste to za ' . ceil($wait / 60) . ' min.', 429);
}
$pin = (string) (json_input()['pin'] ?? '');
$expected = (string) config('KIOSK_EXIT_PIN', '');
if ($expected === '' || $expected === 'ZMENTE-ME' || !hash_equals($expected, $pin)) {
    login_register_failure('kiosk_exit');
    json_error('Špatný PIN.', 403);
}
login_reset_failures();
app_log('info', 'Odchod z kiosku', ['ip' => client_ip()]);
json_out(['ok' => true]);
