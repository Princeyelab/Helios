/**
 * Intercepteur d'authentification pour toutes les requêtes AJAX
 * Corrige le problème des credentials manquants
 */

(function() {
    'use strict';

    // Sauvegarder la fonction fetch originale
    const originalFetch = window.fetch;

    // Remplacer fetch avec notre version sécurisée
    window.fetch = function(url, options = {}) {
        // Initialiser les headers si nécessaire
        if (!options.headers) {
            options.headers = {};
        }

        // Récupérer le token CSRF depuis la meta tag
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrfToken) {
            options.headers['X-CSRF-TOKEN'] = csrfToken;
        }

        // Ajouter les headers par défaut
        options.headers['X-Requested-With'] = 'XMLHttpRequest';

        // 🔥 CORRECTION CRITIQUE: Toujours inclure les credentials pour les requêtes same-origin
        // Ceci assure que les cookies de session PHP sont envoyés
        const isLocalRequest = !url.includes('://') ||
                              url.startsWith(window.location.origin) ||
                              url.startsWith('/');

        if (isLocalRequest) {
            options.credentials = 'include';
        }

        // Log en debug
        if (window.HELIOS_DEBUG) {

        }

        // Appeler le fetch original avec gestion d'erreur
        return originalFetch.call(this, url, options)
            .then(response => {
                // Gérer les erreurs d'authentification
                if (response.status === 401) {
                    response.json().then(data => {

                        // Afficher le message d'erreur
                        if (window.showNotification) {
                            window.showNotification(
                                data.message || 'Session expirée. Veuillez vous reconnecter.',
                                'error'
                            );
                        }

                        // Rediriger vers login si nécessaire
                        if (data.redirect) {
                            setTimeout(() => {
                                window.location.href = data.redirect;
                            }, 2000);
                        }
                    });
                }

                // Gérer les erreurs d'autorisation
                if (response.status === 403) {
                    response.json().then(data => {

                        if (window.showNotification) {
                            window.showNotification(
                                data.message || 'Accès non autorisé.',
                                'error'
                            );
                        }
                    });
                }

                return response;
            })
            .catch(error => {

                if (window.showNotification) {
                    window.showNotification(
                        'Erreur de connexion au serveur. Veuillez réessayer.',
                        'error'
                    );
                }

                throw error;
            });
    };

    // Intercepteur pour XMLHttpRequest (pour compatibilité)
    const originalXHROpen = XMLHttpRequest.prototype.open;
    const originalXHRSend = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function(method, url, async, user, password) {
        this._url = url;
        this._method = method;
        return originalXHROpen.apply(this, arguments);
    };

    XMLHttpRequest.prototype.send = function(data) {
        // Ajouter le token CSRF
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrfToken) {
            this.setRequestHeader('X-CSRF-TOKEN', csrfToken);
        }

        // Ajouter les headers par défaut
        this.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        // S'assurer que les cookies sont envoyés
        this.withCredentials = true;

        // Gérer les réponses
        this.addEventListener('load', function() {
            if (this.status === 401) {
                try {
                    const data = JSON.parse(this.responseText);
                    if (data.redirect) {
                        window.location.href = data.redirect;
                    }
                } catch (e) {

                }
            }
        });

        return originalXHRSend.apply(this, arguments);
    };

    // Fonction helper pour afficher les notifications
    window.showNotification = window.showNotification || function(message, type = 'info') {
        // Créer une notification simple si pas de système existant
        const notification = document.createElement('div');
        notification.className = `alert alert-${type} notification-toast`;
        notification.innerHTML = `
            <i class="bi bi-${type === 'error' ? 'exclamation-triangle' : 'info-circle'}"></i>
            ${message}
        `;
        notification.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            padding: 15px;
            border-radius: 5px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            animation: slideIn 0.3s ease;
        `;

        document.body.appendChild(notification);

        // Auto-remove après 5 secondes
        setTimeout(() => {
            notification.style.animation = 'slideOut 0.3s ease';
            setTimeout(() => {
                document.body.removeChild(notification);
            }, 300);
        }, 5000);
    };

    // Ajouter les styles pour les animations
    if (!document.querySelector('#auth-interceptor-styles')) {
        const style = document.createElement('style');
        style.id = 'auth-interceptor-styles';
        style.textContent = `
            @keyframes slideIn {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            @keyframes slideOut {
                from { transform: translateX(0); opacity: 1; }
                to { transform: translateX(100%); opacity: 0; }
            }
            .alert-error {
                background-color: #f8d7da;
                color: #721c24;
                border: 1px solid #f5c6cb;
            }
            .alert-info {
                background-color: #d1ecf1;
                color: #0c5460;
                border: 1px solid #bee5eb;
            }
            .alert-success {
                background-color: #d4edda;
                color: #155724;
                border: 1px solid #c3e6cb;
            }
        `;
        document.head.appendChild(style);
    }

})();