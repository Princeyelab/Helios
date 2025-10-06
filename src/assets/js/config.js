/**
 * Configuration JavaScript centralisée
 * Générée dynamiquement par PHP
 */

// Configuration globale de l'application
window.APP_CONFIG = {
    // URLs de base
    BASE_URL: window.location.protocol + '//' + window.location.host,
    API_URL: window.location.protocol + '//' + window.location.host + '/api',
    ASSETS_URL: window.location.protocol + '//' + window.location.host + '/assets',
    UPLOAD_URL: window.location.protocol + '//' + window.location.host + '/serve-upload.php?path=',

    // WebSocket
    WEBSOCKET: {
        ENABLED: true,
        URL: 'ws://localhost:8081',
        NOTIFICATION_URL: 'ws://localhost:8082',
        RECONNECT_DELAY: 5000,
        MAX_RECONNECT_ATTEMPTS: 5
    },

    // Modules URLs
    MODULES: {
        DASHBOARD: '/dashboard',
        USERS: '/users',
        DOCUMENTS: '/documents',
        CHAT: '/chat-enhanced',
        LEAVES: '/leaves',
        INVOICES: '/invoices',
        NOTIFICATIONS: '/notifications',
        PROFILE: '/profile'
    },

    // Upload
    UPLOAD: {
        MAX_SIZE: 26214400, // 25MB
        ALLOWED_IMAGES: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'],
        ALLOWED_DOCUMENTS: ['pdf', 'doc', 'docx']
    },

    // API externes
    EXTERNAL_APIS: {
        GIPHY: {
            ENABLED: true,
            API_KEY: 'YOUR_GIPHY_API_KEY'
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
    return APP_CONFIG.MODULES[module.toUpperCase()] || '/' + module;
}