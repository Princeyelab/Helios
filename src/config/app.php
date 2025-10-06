<?php
/**
 * Configuration centralisée de l'application
 * Toutes les URLs et paramètres sont définis ici
 */

// Détection de l'environnement
$isProduction = getenv('APP_ENV') === 'production';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

return [
    // Environnement
    'env' => getenv('APP_ENV') ?: 'development',
    'debug' => !$isProduction,

    // URLs de base
    'base_url' => $protocol . '://' . $host,
    'api_url' => $protocol . '://' . $host . '/api',
    'assets_url' => $protocol . '://' . $host . '/assets',
    'uploads_url' => $protocol . '://' . $host . '/serve-upload.php?path=',

    // WebSocket
    'websocket' => [
        'enabled' => getenv('WS_ENABLED') !== 'false',
        'url' => getenv('WS_URL') ?: 'ws://localhost:8081',
        'notification_url' => getenv('WS_NOTIFICATION_URL') ?: 'ws://localhost:8082',
        'reconnect_delay' => 5000,
        'max_reconnect_attempts' => 5
    ],

    // Upload
    'upload' => [
        'max_size' => 26214400, // 25MB
        'allowed_types' => [
            'documents' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'],
            'images' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'],
            'payslips' => ['pdf']
        ],
        'paths' => [
            'documents' => dirname(__DIR__, 2) . '/uploads/documents/',
            'payslips' => dirname(__DIR__, 2) . '/uploads/payslips/',
            'avatars' => dirname(__DIR__, 2) . '/uploads/avatars/',
            'chat' => dirname(__DIR__, 2) . '/uploads/chat/',
            'bills' => dirname(__DIR__, 2) . '/uploads/bills/',
            'invoices' => dirname(__DIR__, 2) . '/uploads/invoices/'
        ]
    ],

    // API externes
    'external_apis' => [
        'giphy' => [
            'enabled' => true,
            'api_key' => getenv('GIPHY_API_KEY') ?: 'YOUR_GIPHY_API_KEY',
            'base_url' => 'https://api.giphy.com/v1/'
        ],
        'anthropic' => [
            'enabled' => file_exists(dirname(__DIR__, 2) . '/config/anthropic.php'),
            'config_file' => dirname(__DIR__, 2) . '/config/anthropic.php'
        ]
    ],

    // Session
    'session' => [
        'name' => 'HELIOS_SESSION',
        'lifetime' => 7200, // 2 heures
        'path' => '/',
        'secure' => $isProduction,
        'httponly' => true
    ],

    // Chemins des modules
    'modules' => [
        'dashboard' => '/dashboard',
        'users' => '/users',
        'documents' => '/documents',
        'chat' => '/chat-enhanced',
        'leaves' => '/leaves',
        'invoices' => '/invoices',
        'notifications' => '/notifications',
        'profile' => '/profile'
    ]
];