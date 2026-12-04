<?php
/**
 * Rodinná appka – přihlášení.
 * GET                          kdo je přihlášený (401, když nikdo)
 * POST {action: login, username, password} | {action: logout}
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();

if (request_method() === 'POST') {
    require_app_header();
    $in = json_input();
    if (($in['action'] ?? '') === 'logout') {
        family_logout();
        json_out(['ok' => true]);
    }
    $err = family_login((string) ($in['username'] ?? ''), (string) ($in['password'] ?? ''));
    if ($err) {
        json_error($err, 401);
    }
    $user = db_one('SELECT * FROM family_users WHERE username = ?', [mb_strtolower(trim((string) $in['username']))]);
    json_out(['user' => family_public($user)]);
}

$user = current_family();
$user ? json_out(['user' => family_public($user)]) : json_out(['user' => null], 401);
