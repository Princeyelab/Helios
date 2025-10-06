<?php
/**
 * Helpers globaux pour l'application
 * Gestion des chemins en local et production
 */

// Charger la configuration d'environnement si pas déjà fait
if (!defined('APP_ENV')) {
    require_once __DIR__ . '/config/environment.php';
}

/**
 * Générer une URL de page
 */
function page_url($path = '') {
    $path = ltrim($path, '/');
    return APP_ENV === 'local' ? '/' . $path : BASE_PATH . '/' . $path;
}

/**
 * Générer une URL d'API
 */
function api_url($path = '') {
    $path = ltrim($path, '/');
    return APP_ENV === 'local' ? '/api/' . $path : BASE_PATH . '/api/' . $path;
}

/**
 * Générer une URL d'asset
 */
function asset_url($path = '') {
    $path = ltrim($path, '/');
    return APP_ENV === 'local' ? '/assets/' . $path : BASE_PATH . '/assets/' . $path;
}

/**
 * Générer une URL d'upload
 */
function upload_url($path = '') {
    $path = ltrim($path, '/');
    return APP_ENV === 'local' ? '/uploads/' . $path : '/helios/uploads/' . $path;
}

/**
 * Rediriger vers une page
 */
function redirect($path) {
    header('Location: ' . page_url($path));
    exit;
}

/**
 * Vérifier si on est en production
 */
function is_production() {
    return APP_ENV === 'production';
}

/**
 * Vérifier si on est en local
 */
function is_local() {
    return APP_ENV === 'local';
}

/**
 * Générer le script de configuration JS
 */
function app_config_script() {
    return '<script src="' . asset_url('js/app-config.js') . '"></script>';
}
?>