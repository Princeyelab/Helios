<?php
/**
 * Configuration d'environnement automatique
 * Détecte si nous sommes en local ou en production
 */

// Détection automatique de l'environnement
$isLocal = (
    strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost') !== false ||
    strpos($_SERVER['HTTP_HOST'] ?? '', '127.0.0.1') !== false ||
    strpos($_SERVER['SERVER_NAME'] ?? '', 'localhost') !== false
);

if ($isLocal) {
    // Configuration LOCAL
    define('APP_ENV', 'local');
    define('APP_URL', 'http://localhost');
    define('BASE_PATH', '');
    define('APP_PATH', '/');

    // Base de données locale (Docker)
    define('DB_HOST', 'mysql');
    define('DB_NAME', 'helios_esn');
    define('DB_USER', 'root');
    define('DB_PASS', 'rootpassword');

    // WebSocket local
    define('WEBSOCKET_ENABLED', true);
    define('WEBSOCKET_URL', 'ws://localhost:8081');

} else {
    // Configuration PRODUCTION
    define('APP_ENV', 'production');

    // Déterminer le chemin de base selon l'URL
    $requestUri = $_SERVER['REQUEST_URI'] ?? '';

    if (strpos($requestUri, '/internal/tools/helios') === 0) {
        // URL longue actuelle
        define('BASE_PATH', '/internal/tools/helios');
        define('APP_URL', 'https://fly-it.tech/internal/tools/helios');
    } elseif (strpos($requestUri, '/helios') === 0) {
        // URL courte souhaitée
        define('BASE_PATH', '/helios');
        define('APP_URL', 'https://fly-it.tech/helios');
    } else {
        // Par défaut
        define('BASE_PATH', '/helios');
        define('APP_URL', 'https://fly-it.tech/helios');
    }

    define('APP_PATH', BASE_PATH . '/');

    // Base de données production OVH
    define('DB_HOST', 'flyittaflyuser.mysql.db');
    define('DB_NAME', 'flyittaflyuser');
    define('DB_USER', 'flyittaflyuser');
    define('DB_PASS', 'HelloLyon2024');

    // WebSocket désactivé en mutualisé
    define('WEBSOCKET_ENABLED', false);
    define('WEBSOCKET_URL', '');
}

// Constantes communes
define('APP_DEBUG', APP_ENV === 'local');
define('UPLOAD_PATH', dirname(dirname(__DIR__)) . '/uploads');
define('FPDF_FONTPATH', dirname(__DIR__) . '/lib/font/');

// Configuration des sessions
ini_set('session.cookie_path', APP_ENV === 'local' ? '/' : BASE_PATH);
ini_set('session.cookie_domain', APP_ENV === 'local' ? '' : '.fly-it.tech');
ini_set('session.cookie_secure', APP_ENV !== 'local');
ini_set('session.cookie_httponly', true);
ini_set('session.cookie_samesite', 'Lax');

// Fonction helper pour les URLs
function url($path = '') {
    $path = ltrim($path, '/');
    return rtrim(APP_URL, '/') . '/' . $path;
}

// Fonction helper pour les chemins
function base_path($path = '') {
    $path = ltrim($path, '/');
    return rtrim(BASE_PATH, '/') . '/' . $path;
}

// Fonction helper pour les assets
function asset($path) {
    $path = ltrim($path, '/');
    return rtrim(BASE_PATH, '/') . '/assets/' . $path;
}
?>