<?php
/**
 * Společný start pro všechny vstupní body (web, API, admin, CLI).
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__)); // složka server/

$configFile = APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit("Chybí soubor server/config.php – zkopírujte config.example.php a vyplňte ho.\n");
}
$GLOBALS['CHYTROLIN_CONFIG'] = require $configFile;

/** Hodnota z config.php (bez přepisu z databáze). */
function config(string $key, mixed $default = null): mixed
{
    return $GLOBALS['CHYTROLIN_CONFIG'][$key] ?? $default;
}

date_default_timezone_set((string) config('TIMEZONE', 'Europe/Prague'));
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/util.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/text.php';
require_once __DIR__ . '/holidays.php';
require_once __DIR__ . '/namedays.php';
require_once __DIR__ . '/weather.php';
require_once __DIR__ . '/events.php';
require_once __DIR__ . '/recipes.php';
require_once __DIR__ . '/images.php';
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/apk.php';
require_once __DIR__ . '/gemini.php';
require_once __DIR__ . '/assistant.php';
require_once __DIR__ . '/news.php';
require_once __DIR__ . '/search.php';
require_once __DIR__ . '/rclone.php';
require_once __DIR__ . '/onedrive.php';
require_once __DIR__ . '/photos.php';
require_once __DIR__ . '/family.php';
require_once __DIR__ . '/messages.php';
require_once __DIR__ . '/shopping.php';
require_once __DIR__ . '/facts.php';
require_once __DIR__ . '/morning.php';
require_once __DIR__ . '/webpush.php';
require_once __DIR__ . '/fcm.php';
require_once __DIR__ . '/monitor.php';
require_once __DIR__ . '/radar.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/tts.php';
require_once __DIR__ . '/library.php';
require_once __DIR__ . '/alerts.php';
require_once __DIR__ . '/admin_ui.php';
