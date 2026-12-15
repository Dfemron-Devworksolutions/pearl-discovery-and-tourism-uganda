<?php
header('Content-Type: application/manifest+json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

echo json_encode([
    'id' => '/index.php',
    'name' => 'Pearl Discovery and Tourism Uganda',
    'short_name' => 'Pearl Discovery',
    'description' => 'Uganda Safari Booking, Live GIS Route Mapping, Meteorological Intelligence & E-Ticket App',
    'start_url' => '/index.php?source=pwa',
    'scope' => '/',
    'display' => 'standalone',
    'orientation' => 'any',
    'background_color' => '#0b1310',
    'theme_color' => '#00f59b',
    'icons' => [
        [
            'src' => '/icon-192.png',
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'any'
        ],
        [
            'src' => '/icon-512.png',
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'any maskable'
        ]
    ]
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
