/**
 * Configuration globale de l'application
 * Gestion automatique des chemins en local et production
 */

(function() {
    // Détection automatique de l'environnement
    const isLocal = window.location.hostname === 'localhost' ||
                    window.location.hostname === '127.0.0.1';

    // Configuration selon l'environnement
    const config = {
        isLocal: isLocal,
        basePath: isLocal ? '' : '/internal/tools/helios',
        apiPath: isLocal ? '/api' : '/internal/tools/helios/api',
        assetsPath: isLocal ? '/assets' : '/internal/tools/helios/src/assets',
        uploadsPath: isLocal ? '/uploads' : '/internal/tools/helios/uploads'
    };

    // Helpers pour construire les URLs
    window.AppConfig = {
        ...config,

        // Helper pour construire une URL d'API
        apiUrl: function(path) {
            return config.apiPath + '/' + path.replace(/^\//, '');
        },

        // Helper pour construire une URL de page
        pageUrl: function(path) {
            return config.basePath + '/' + path.replace(/^\//, '');
        },

        // Helper pour construire une URL d'asset
        assetUrl: function(path) {
            return config.assetsPath + '/' + path.replace(/^\//, '');
        },

        // Helper pour construire une URL d'upload
        uploadUrl: function(path) {
            return config.uploadsPath + '/' + path.replace(/^\//, '');
        },

        // Helper pour la redirection
        redirect: function(path) {
            window.location.href = this.pageUrl(path);
        }
    };

    // Patcher automatiquement fetch pour gérer les chemins API
    const originalFetch = window.fetch;
    window.fetch = function(url, options) {
        // Si l'URL commence par /api, adapter selon l'environnement
        if (typeof url === 'string' && url.startsWith('/api/')) {
            // Format unifié : /api/module/action
            url = config.apiPath + url.substring(4); // Enlever /api et ajouter le bon préfixe
        }
        return originalFetch(url, options);
    };
})();