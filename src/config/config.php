<?php
// Configuration de l'environnement pour Helios
// Charger les variables depuis .env
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '#') === 0) continue; // Skip comments
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $_ENV[trim($parts[0])] = trim($parts[1]);
        }
    }
}

// Mapper les variables pour la classe Database
$_ENV['DB_HOST'] = $_ENV['DB_HOST'] ?? 'db';
$_ENV['DB_NAME'] = $_ENV['DB_DATABASE'] ?? 'helios_db';
$_ENV['DB_USER'] = $_ENV['DB_USERNAME'] ?? 'helios_user';
$_ENV['DB_PASS'] = $_ENV['DB_PASSWORD'] ?? 'helios_password';

// Configuration WebSocket
$_ENV['WS_HOST'] = $_ENV['WS_HOST'] ?? 'localhost';
$_ENV['WS_PORT'] = $_ENV['WS_PORT'] ?? '8081';
$_ENV['WS_PROTOCOL'] = $_ENV['WS_PROTOCOL'] ?? 'ws';

// URL complète WebSocket (pour production, changer en wss:// et l'hôte approprié)
$_ENV['WS_URL'] = $_ENV['WS_URL'] ?? 'ws://localhost:8081';

// Définir des constantes pour un accès facile
define('WS_URL', $_ENV['WS_URL']);
define('WS_HOST', $_ENV['WS_HOST']);
define('WS_PORT', $_ENV['WS_PORT']);
?>