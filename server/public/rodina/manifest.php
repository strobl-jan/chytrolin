<?php
/** Web App Manifest rodinné appky (jméno asistenta z nastavení). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo json_encode([
    'name' => setting('ASSISTANT_NAME') . ' – rodina',
    'short_name' => setting('ASSISTANT_NAME'),
    'description' => 'Zprávy, kalendář a fotky pro mámin tablet',
    'lang' => 'cs',
    'start_url' => '/rodina/',
    'scope' => '/rodina/',
    'display' => 'standalone',
    'background_color' => '#e6f4ea',
    'theme_color' => '#e6f4ea',
    'icons' => [
        ['src' => '/rodina/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/rodina/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
