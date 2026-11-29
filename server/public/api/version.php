<?php
/**
 * GET: verze nasazení webu + případný příkaz z adminu (např. „reload“).
 * Tablet se ptá každých 5 minut.
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$device = require_device();

$action = $device['pending_action'] ?: null;
db_query('UPDATE devices SET pending_action = NULL, web_version = ? WHERE id = ?',
    [mb_substr((string) ($_GET['v'] ?? ''), 0, 64) ?: null, $device['id']]);

json_out(['version' => app_version(), 'action' => $action]);
