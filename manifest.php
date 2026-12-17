<?php
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/manifest+json');
echo json_encode([
    'name' => app_name(),
    'short_name' => 'Quotations',
    'start_url' => './index.php',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#f4f6f9',
    'theme_color' => '#0f4c81',
    'icons' => [
        ['src' => 'assets/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => 'assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
    ],
], JSON_UNESCAPED_SLASHES);
