<?php
/**
 * Aplikace pro tablet. Párování: /?pair=<token> (odkaz z adminu → Zařízení).
 */
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
// CSP: jen vlastní skripty. Výjimky kvůli rozpoznávání řeči Vosk (WASM + Emscripten ve Web Workeru z blobu):
// 'wasm-unsafe-eval', 'unsafe-eval' a worker-src blob:. Riziko je nízké – žádný cizí skript se nenačítá
// a data se do stránky nikdy nevkládají jako HTML (jen textContent).
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self'; script-src 'self' 'wasm-unsafe-eval' 'unsafe-eval'; worker-src 'self' blob:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

// Párování zařízení
if (isset($_GET['pair'])) {
    $token = strtolower((string) $_GET['pair']);
    if (preg_match('/^[a-f0-9]{48}$/', $token) && device_by_token($token)) {
        device_set_cookie($token);
        header('Location: /');
        exit;
    }
    $pairError = 'Párovací odkaz je neplatný nebo zařízení bylo smazáno.';
}

$device = current_device();
if ($device) {
    device_set_cookie(device_token_from_request()); // prodloužit platnost cookie
}
$version = app_version();
$v = rawurlencode($version);
?>
<!doctype html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<meta name="theme-color" content="#e4e8eb">
<title><?= e(setting('ASSISTANT_NAME')) ?></title>
<link rel="preload" href="/assets/fonts/space-grotesk-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/atkinson-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/css/app.css?v=<?= $v ?>">
</head>
<body>
<?php if (!$device): ?>
  <main class="pair-screen">
    <h1>Tablet není spárovaný</h1>
    <p><?= e($pairError ?? 'Otevřete na tomto zařízení párovací odkaz z administrace (Zařízení → Přidat).') ?></p>
  </main>
<?php else: ?>
  <div id="offline-banner" class="offline-banner" hidden><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 3l18 18M8.5 16a5 5 0 0 1 7 0M5 12.5a10 10 0 0 1 5-2.6M14.5 10a10 10 0 0 1 4.5 2.5"/></svg>Bez internetu – ukazuji uložené údaje</div>
  <main id="screen" class="screen" aria-live="polite"></main>
  <div id="screensaver" class="screensaver" hidden></div>
  <div id="overlay-root"></div>
  <div id="toast" class="toast" hidden></div>
  <script type="application/json" id="app-config"><?= json_encode(client_config(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <script type="module" src="/assets/js/app.js?v=<?= $v ?>"></script>
<?php endif; ?>
</body>
</html>
