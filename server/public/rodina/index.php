<?php
/**
 * Rodinná appka do mobilu (PWA): zprávy pro mámu, kalendář, fotky do galerie.
 * Na iPhonu: Safari → Sdílet → Přidat na plochu. Přihlášení: účet z adminu → Rodina.
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
// Fotky z OneDrivu (img-src https:), nahrávky z vlastního serveru a z mikrofonu (blob:)
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; media-src 'self' blob:; style-src 'self'; script-src 'self'; connect-src 'self'; worker-src 'self'; manifest-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$v = rawurlencode(app_version());
?><!doctype html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#e6f4ea">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= e(setting('ASSISTANT_NAME')) ?>">
<title><?= e(setting('ASSISTANT_NAME')) ?> – rodina</title>
<link rel="manifest" href="/rodina/manifest.php">
<link rel="apple-touch-icon" href="/rodina/apple-touch-icon.png">
<link rel="icon" href="/rodina/icon-192.png">
<link rel="stylesheet" href="/rodina/app.css?v=<?= $v ?>">
</head>
<body>
<div id="app"><p class="boot">Načítám…</p></div>
<script type="module" src="/rodina/app.js?v=<?= $v ?>"></script>
</body>
</html>
