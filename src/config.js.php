<?php
/**
 * Génère la configuration JavaScript depuis la config PHP
 */

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

require_once __DIR__ . '/helpers/config.php';

// Récupérer la config PHP
$config = config();

// Générer le JavaScript
?>
// Configuration générée dynamiquement - NE PAS MODIFIER
// Généré le <?= date('Y-m-d H:i:s') ?>

window.APP_CONFIG = {
    BASE_URL: '<?= $config['base_url'] ?>',
    API_URL: '<?= $config['api_url'] ?>',
    ASSETS_URL: '<?= $config['assets_url'] ?>',
    UPLOAD_URL: '<?= $config['uploads_url'] ?>',

    WEBSOCKET: {
        ENABLED: <?= $config['websocket']['enabled'] ? 'true' : 'false' ?>,
        URL: '<?= $config['websocket']['url'] ?>',
        NOTIFICATION_URL: '<?= $config['websocket']['notification_url'] ?>',
        RECONNECT_DELAY: <?= $config['websocket']['reconnect_delay'] ?>,
        MAX_RECONNECT_ATTEMPTS: <?= $config['websocket']['max_reconnect_attempts'] ?>
    },

    MODULES: <?= json_encode($config['modules']) ?>,

    UPLOAD: {
        MAX_SIZE: <?= $config['upload']['max_size'] ?>,
        ALLOWED_IMAGES: <?= json_encode($config['upload']['allowed_types']['images']) ?>,
        ALLOWED_DOCUMENTS: <?= json_encode($config['upload']['allowed_types']['documents']) ?>
    },

    EXTERNAL_APIS: {
        GIPHY: {
            ENABLED: <?= $config['external_apis']['giphy']['enabled'] ? 'true' : 'false' ?>,
            API_KEY: '<?= $config['external_apis']['giphy']['api_key'] ?>'
        }
    }
};

// Helper functions
function getApiUrl(endpoint) {
    return APP_CONFIG.API_URL + '/' + endpoint.replace(/^\//, '');
}

function getUploadUrl(path) {
    return APP_CONFIG.UPLOAD_URL + path;
}

function getAssetUrl(path) {
    return APP_CONFIG.ASSETS_URL + '/' + path.replace(/^\//, '');
}

function getModuleUrl(module) {
    return APP_CONFIG.MODULES[module.toLowerCase()] || '/' + module;
}