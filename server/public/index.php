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
// Rádio: media-src https: (streamy českých rádií). Videa: přehrávač youtube-nocookie.com v iframe; náhledy (i.ytimg.com) a fotky/videa z OneDrivu přímo od Microsoftu (img-src/media-src https:).
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; media-src 'self' blob: https:; style-src 'self'; script-src 'self' 'wasm-unsafe-eval' 'unsafe-eval'; worker-src 'self' blob:; connect-src 'self'; frame-src https://www.youtube-nocookie.com; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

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
// Párování 6místným kódem z administrace
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['pair_code'])) {
    $pairError = device_pair_with_code((string) $_POST['pair_code']);
    if ($pairError === null) {
        header('Location: /');
        exit;
    }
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
<meta name="theme-color" content="#cfe6d7">
<title><?= e(setting('ASSISTANT_NAME')) ?></title>
<link rel="preload" href="/assets/fonts/inter-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/css/app.css?v=<?= $v ?>">
</head>
<body>
<div class="bg" id="bg" aria-hidden="true"></div>
<?php if (!$device): ?>
  <main class="pair-screen glass">
    <h1>Spárování tabletu</h1>
    <p>V administraci otevřete <strong>Zařízení</strong>, vytvořte párovací kód a zadejte ho sem.</p>
    <form method="post" action="/" class="pair-form">
      <input class="text-input pair-input" id="pair_code" name="pair_code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" placeholder="000 000" required autofocus>
      <button class="btn primary" type="submit">Spárovat</button>
    </form>
    <?php if (!empty($pairError)): ?><p class="pair-error"><?= e($pairError) ?></p><?php endif; ?>
  </main>
<?php else: ?>
  <div id="offline-banner" class="offline-banner" hidden><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 3l18 18M8.5 16a5 5 0 0 1 7 0M5 12.5a10 10 0 0 1 5-2.6M14.5 10a10 10 0 0 1 4.5 2.5"/></svg>Bez internetu – ukazuji uložené údaje</div>
  <div class="app">
    <aside id="sidebar" class="sidebar glass" aria-label="Hlavní nabídka"></aside>
    <main id="screen" class="screen" aria-live="polite"></main>
  </div>
  <div id="screensaver" class="screensaver" hidden></div>
  <div id="overlay-root"></div>
  <div id="toast" class="toast" hidden></div>
  <script type="application/json" id="app-config"><?= json_encode(client_config(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <script type="module" src="/assets/js/app.js?v=<?= $v ?>"></script>
<?php endif; ?>
</body>
</html>
