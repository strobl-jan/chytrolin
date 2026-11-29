<?php
/**
 * POST {battery, charging, apk_version_code, apk_version_name, web_version}
 * Tablet hlásí stav každých 5 minut. Odpověď: aktuální verze webu a příkaz z adminu
 * (reload = obnovit stránku, update_apk = zkontrolovat aktualizaci APK).
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$device = require_device();
if (request_method() !== 'POST') {
    json_error('Použijte POST.', 405);
}
require_app_header();
$in = json_input();

$battery = isset($in['battery']) && is_numeric($in['battery']) ? max(0, min(100, (int) $in['battery'])) : null;
$charging = isset($in['charging']) ? (int) (bool) $in['charging'] : null;
$code = isset($in['apk_version_code']) && is_numeric($in['apk_version_code']) ? (int) $in['apk_version_code'] : null;
$name = isset($in['apk_version_name']) ? mb_substr((string) $in['apk_version_name'], 0, 32) : null;
$web = isset($in['web_version']) ? mb_substr((string) $in['web_version'], 0, 64) : null;

$action = $device['pending_action'] ?: null;
db_query(
    'UPDATE devices SET last_heartbeat_at = ?, last_seen_at = ?, last_ip = ?, battery_pct = ?, is_charging = ?,
            apk_version_code = COALESCE(?, apk_version_code), apk_version = COALESCE(?, apk_version),
            web_version = ?, pending_action = NULL WHERE id = ?',
    [db_datetime(now()), db_datetime(now()), client_ip(), $battery, $charging, $code, $name, $web, $device['id']]
);

json_out(['version' => app_version(), 'action' => $action]);
