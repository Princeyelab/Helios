/**
 * Helios ERP/CRM - JavaScript Principal
 * Version: 1.0.0
 */

'use strict';

/**
 * Glassmorphism Notification System
 */
class GlassNotification {
    static showAlert(message, type = 'info') {
        return new Promise((resolve) => {
            const overlay = document.createElement('div');
            overlay.className = 'glass-notification-overlay';
            overlay.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: rgba(0, 0, 0, 0.7);
                backdrop-filter: blur(5px);
                display: flex;
                align-items: center;
                justify-content: center;
                z-index: 9999;
                animation: fadeIn 0.3s ease;
            `;

            const iconMap = {
                'success': 'bi-check-circle-fill',
                'error': 'bi-x-circle-fill',
                'warning': 'bi-exclamation-triangle-fill',
                'info': 'bi-info-circle-fill'
            };

            const colorMap = {
                'success': '#10b981',
                'error': '#ef4444',
                'warning': '#f59e0b',
                'info': '#00bfff'
            };

            const dialog = document.createElement('div');
            dialog.className = 'glass-notification-dialog';
            dialog.style.cssText = `
                background: rgba(255, 255, 255, 0.08);
                backdrop-filter: blur(20px);
                border: 1px solid rgba(255, 255, 255, 0.1);
                border-radius: 24px;
                padding: 2rem;
                min-width: 400px;
                max-width: 500px;
                box-shadow: 0 20px 50px rgba(0, 0, 0, 0.4);
                animation: slideUp 0.3s ease;
            `;

            dialog.innerHTML = `
                <div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 1.5rem;">
                    <i class="bi ${iconMap[type]}" style="font-size: 2rem; color: ${colorMap[type]};"></i>
                    <div style="color: rgba(255, 255, 255, 0.95); font-size: 1.1rem; line-height: 1.5;">${message}</div>
                </div>
                <div style="display: flex; justify-content: flex-end;">
                    <button class="glass-btn-ok" style="
                        background: linear-gradient(90deg, #00bfff, #0080ff);
                        border: none;
                        color: white;
                        padding: 0.75rem 2rem;
                        border-radius: 12px;
                        font-weight: 500;
                        cursor: pointer;
                        transition: all 0.3s;
                    ">OK</button>
                </div>
            `;

            overlay.appendChild(dialog);
            document.body.appendChild(overlay);

            const okBtn = dialog.querySelector('.glass-btn-ok');
            okBtn.onclick = () => {
                overlay.style.animation = 'fadeOut 0.3s ease';
                dialog.style.animation = 'slideDown 0.3s ease';
                setTimeout(() => {
                    document.body.removeChild(overlay);
                    resolve();
                }, 300);
            };
        });
    }

    static showConfirm(message, confirmText = 'Confirmer', cancelText = 'Annuler') {
        return new Promise((resolve) => {
            const overlay = document.createElement('div');
            overlay.className = 'glass-confirm-overlay';
            overlay.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: rgba(0, 0, 0, 0.7);
                backdrop-filter: blur(5px);
                display: flex;
                align-items: center;
                justify-content: center;
                z-index: 9999;
                animation: fadeIn 0.3s ease;
            `;

            const dialog = document.createElement('div');
            dialog.className = 'glass-confirm-dialog';
            dialog.style.cssText = `
                background: rgba(255, 255, 255, 0.08);
                backdrop-filter: blur(20px);
                border: 1px solid rgba(255, 255, 255, 0.1);
                border-radius: 24px;
                padding: 2rem;
                min-width: 400px;
                max-width: 500px;
                box-shadow: 0 20px 50px rgba(0, 0, 0, 0.4);
                animation: slideUp 0.3s ease;
            `;

            dialog.innerHTML = `
                <div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 1.5rem;">
                    <i class="bi bi-question-circle-fill" style="font-size: 2rem; color: #f59e0b;"></i>
                    <div style="color: rgba(255, 255, 255, 0.95); font-size: 1.1rem; line-height: 1.5;">${message}</div>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 0.75rem;">
                    <button class="glass-btn-cancel" style="
                        background: rgba(255, 255, 255, 0.1);
                        border: 1px solid rgba(255, 255, 255, 0.2);
                        color: rgba(255, 255, 255, 0.9);
                        padding: 0.75rem 1.5rem;
                        border-radius: 12px;
                        font-weight: 500;
                        cursor: pointer;
                        transition: all 0.3s;
                    ">${cancelText}</button>
                    <button class="glass-btn-confirm" style="
                        background: linear-gradient(90deg, #00bfff, #0080ff);
                        border: none;
                        color: white;
                        padding: 0.75rem 1.5rem;
                        border-radius: 12px;
                        font-weight: 500;
                        cursor: pointer;
                        transition: all 0.3s;
                    ">${confirmText}</button>
                </div>
            `;

            overlay.appendChild(dialog);
            document.body.appendChild(overlay);

            const closeDialog = (result) => {
                overlay.style.animation = 'fadeOut 0.3s ease';
                dialog.style.animation = 'slideDown 0.3s ease';
                setTimeout(() => {
                    document.body.removeChild(overlay);
                    resolve(result);
                }, 300);
            };

            dialog.querySelector('.glass-btn-cancel').onclick = () => closeDialog(false);
            dialog.querySelector('.glass-btn-confirm').onclick = () => closeDialog(true);
        });
    }

    static showPrompt(message, defaultValue = '') {
        return new Promise((resolve) => {
            const overlay = document.createElement('div');
            overlay.className = 'glass-prompt-overlay';
            overlay.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: rgba(0, 0, 0, 0.7);
                backdrop-filter: blur(5px);
                display: flex;
                align-items: center;
                justify-content: center;
                z-index: 9999;
                animation: fadeIn 0.3s ease;
            `;

            const dialog = document.createElement('div');
            dialog.className = 'glass-prompt-dialog';
            dialog.style.cssText = `
                background: rgba(255, 255, 255, 0.08);
                backdrop-filter: blur(20px);
                border: 1px solid rgba(255, 255, 255, 0.1);
                border-radius: 24px;
                padding: 2rem;
                min-width: 400px;
                max-width: 500px;
                box-shadow: 0 20px 50px rgba(0, 0, 0, 0.4);
                animation: slideUp 0.3s ease;
            `;

            dialog.innerHTML = `
                <div style="margin-bottom: 1.5rem;">
                    <div style="color: rgba(255, 255, 255, 0.95); font-size: 1.1rem; margin-bottom: 1rem;">${message}</div>
                    <input type="text" class="glass-prompt-input" value="${defaultValue}" style="
                        width: 100%;
                        background: rgba(255, 255, 255, 0.05);
                        border: 1px solid rgba(255, 255, 255, 0.2);
                        border-radius: 12px;
                        padding: 0.75rem;
                        color: white;
                        font-size: 1rem;
                        outline: none;
                        transition: all 0.3s;
                    ">
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 1rem;">
                    <button class="glass-btn-cancel" style="
                        background: rgba(255, 255, 255, 0.1);
                        border: 1px solid rgba(255, 255, 255, 0.2);
                        color: rgba(255, 255, 255, 0.9);
                        padding: 0.75rem 1.5rem;
                        border-radius: 12px;
                        font-weight: 500;
                        cursor: pointer;
                        transition: all 0.3s;
                    ">Annuler</button>
                    <button class="glass-btn-ok" style="
                        background: linear-gradient(90deg, #00bfff, #0080ff);
                        border: none;
                        color: white;
                        padding: 0.75rem 2rem;
                        border-radius: 12px;
                        font-weight: 500;
                        cursor: pointer;
                        transition: all 0.3s;
                    ">OK</button>
                </div>
            `;

            overlay.appendChild(dialog);
            document.body.appendChild(overlay);

            const input = dialog.querySelector('.glass-prompt-input');
            const closeDialog = (value) => {
                overlay.style.animation = 'fadeOut 0.3s ease';
                dialog.style.animation = 'slideDown 0.3s ease';
                setTimeout(() => {
                    document.body.removeChild(overlay);
                    resolve(value);
                }, 300);
            };

            input.focus();
            input.select();

            dialog.querySelector('.glass-btn-cancel').onclick = () => closeDialog(null);
            dialog.querySelector('.glass-btn-ok').onclick = () => closeDialog(input.value);

            input.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    closeDialog(input.value);
                }
            });
        });
    }

    static showTooltip(element, message, position = 'top') {
        const tooltip = document.createElement('div');
        tooltip.className = 'glass-tooltip';
        tooltip.style.cssText = `
            position: absolute;
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            padding: 0.75rem 1rem;
            color: rgba(255, 255, 255, 0.95);
            font-size: 0.875rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            z-index: 9999;
            pointer-events: none;
            opacity: 0;
            transition: opacity 0.3s ease;
        `;
        tooltip.textContent = message;

        document.body.appendChild(tooltip);

        const rect = element.getBoundingClientRect();
        const tooltipRect = tooltip.getBoundingClientRect();

        switch(position) {
            case 'top':
                tooltip.style.left = `${rect.left + rect.width/2 - tooltipRect.width/2}px`;
                tooltip.style.top = `${rect.top - tooltipRect.height - 10}px`;
                break;
            case 'bottom':
                tooltip.style.left = `${rect.left + rect.width/2 - tooltipRect.width/2}px`;
                tooltip.style.top = `${rect.bottom + 10}px`;
                break;
            case 'left':
                tooltip.style.left = `${rect.left - tooltipRect.width - 10}px`;
                tooltip.style.top = `${rect.top + rect.height/2 - tooltipRect.height/2}px`;
                break;
            case 'right':
                tooltip.style.left = `${rect.right + 10}px`;
                tooltip.style.top = `${rect.top + rect.height/2 - tooltipRect.height/2}px`;
                break;
        }

        setTimeout(() => tooltip.style.opacity = '1', 10);

        element.addEventListener('mouseleave', () => {
            tooltip.style.opacity = '0';
            setTimeout(() => document.body.removeChild(tooltip), 300);
        }, { once: true });
    }
}

// Override native alert and confirm
window.alert = (message) => GlassNotification.showAlert(message, 'info');
window.confirm = (message) => GlassNotification.showConfirm(message);

// Add CSS animations
if (!document.querySelector('#glass-notification-styles')) {
    const style = document.createElement('style');
    style.id = 'glass-notification-styles';
    style.textContent = `
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        @keyframes slideDown {
            from {
                opacity: 1;
                transform: translateY(0);
            }
            to {
                opacity: 0;
                transform: translateY(20px);
            }
        }
    `;
    document.head.appendChild(style);
}

/**
 * Classe principale de l'application Helios
 */
class HeliosApp {
    constructor() {
        this.config = {
            baseUrl: window.location.origin,
            apiUrl: window.location.origin + '/api',
            csrf_token: this.getCsrfToken(),
            debug: true
        };

        this.init();
    }

    /**
     * Initialise l'application
     */
    init() {
        this.bindEvents();
        this.initComponents();
        this.handleAjaxSetup();

        if (this.config.debug) {

        }
    }

    /**
     * Récupère le token CSRF depuis le meta tag
     */
    getCsrfToken() {
        const token = document.querySelector('meta[name="csrf-token"]');
        if (!token) {

            return '';
        }
        return token.getAttribute('content') || '';
    }

    /**
     * Lie les événements globaux
     */
    bindEvents() {
        // Gestion des formulaires AJAX
        document.addEventListener('submit', (e) => {
            if (e.target.classList.contains('ajax-form')) {
                e.preventDefault();
                this.handleAjaxForm(e.target);
            }
        });

        // Gestion des liens AJAX
        document.addEventListener('click', (e) => {
            if (e.target.classList.contains('ajax-link')) {
                e.preventDefault();
                this.handleAjaxLink(e.target);
            }
        });

        // Gestion des boutons de confirmation
        document.addEventListener('click', (e) => {
            if (e.target.classList.contains('confirm-action')) {
                e.preventDefault();
                this.handleConfirmAction(e.target);
            }
        });

        // Gestion du responsive menu
        const menuToggle = document.querySelector('.menu-toggle');
        if (menuToggle) {
            menuToggle.addEventListener('click', this.toggleMobileMenu.bind(this));
        }
    }

    /**
     * Initialise les composants
     */
    initComponents() {
        this.initModals();
        this.initTooltips();
        this.initDatePickers();
        this.initDataTables();
    }

    /**
     * Configuration AJAX globale
     */
    handleAjaxSetup() {
        // Intercepter toutes les requêtes fetch pour ajouter le token CSRF
        const originalFetch = window.fetch;
        window.fetch = (url, options = {}) => {
            if (!options.headers) {
                options.headers = {};
            }

            // Ajouter le token CSRF
            if (this.config.csrf_token) {
                options.headers['X-CSRF-TOKEN'] = this.config.csrf_token;
            }

            // Ajouter les headers par défaut
            options.headers['X-Requested-With'] = 'XMLHttpRequest';

            return originalFetch(url, options);
        };
    }

    /**
     * Gère les formulaires AJAX
     */
    async handleAjaxForm(form) {
        const formData = new FormData(form);
        const method = form.method || 'POST';
        const url = form.action || window.location.href;

        try {
            this.showLoading(form);

            const response = await fetch(url, {
                method: method.toUpperCase(),
                body: formData,
                signal: AbortSignal.timeout(30000) // Timeout de 30s
            });

            let data;
            try {
                data = await response.json();
            } catch (jsonError) {
                throw new Error('Réponse JSON invalide du serveur');
            }

            if (data.success) {
                this.showSuccess(data.message || 'Opération réussie');

                // Redirection si spécifiée
                if (data.redirect) {
                    setTimeout(() => {
                        window.location.href = data.redirect;
                    }, 1000);
                }

                // Actualiser la page si demandé
                if (data.reload) {
                    setTimeout(() => {
                        window.location.reload();
                    }, 1000);
                }
            } else {
                this.showError(data.message || 'Une erreur est survenue');

                // Afficher les erreurs de validation
                if (data.errors) {
                    this.displayValidationErrors(form, data.errors);
                }
            }
        } catch (error) {
            this.showError('Erreur de connexion');

        } finally {
            this.hideLoading(form);
        }
    }

    /**
     * Gère les liens AJAX
     */
    async handleAjaxLink(link) {
        const url = link.href;
        const method = link.dataset.method || 'GET';

        try {
            const response = await fetch(url, {
                method: method.toUpperCase(),
                signal: AbortSignal.timeout(30000) // Timeout de 30s
            });

            let data;
            try {
                data = await response.json();
            } catch (jsonError) {
                throw new Error('Réponse JSON invalide du serveur');
            }

            if (data.success) {
                this.showSuccess(data.message || 'Opération réussie');

                if (data.redirect) {
                    setTimeout(() => {
                        window.location.href = data.redirect;
                    }, 1000);
                }

                if (data.reload) {
                    setTimeout(() => {
                        window.location.reload();
                    }, 1000);
                }
            } else {
                this.showError(data.message || 'Une erreur est survenue');
            }
        } catch (error) {
            this.showError('Erreur de connexion');

        }
    }

    /**
     * Gère les actions avec confirmation
     */
    handleConfirmAction(element) {
        const message = element.dataset.confirm || 'Êtes-vous sûr ?';

        if (confirm(message)) {
            if (element.tagName === 'A') {
                window.location.href = element.href;
            } else if (element.tagName === 'BUTTON' && element.form) {
                element.form.submit();
            }
        }
    }

    /**
     * Affiche/masque le menu mobile
     */
    toggleMobileMenu() {
        const menu = document.querySelector('.nav-menu');
        if (menu) {
            menu.classList.toggle('mobile-active');
        }
    }

    /**
     * Initialise les modales
     */
    initModals() {
        document.addEventListener('click', (e) => {
            if (e.target.classList.contains('modal-trigger')) {
                const modalId = e.target.dataset.modal;
                this.openModal(modalId);
            }

            if (e.target.classList.contains('modal-close') ||
                e.target.classList.contains('modal-backdrop')) {
                this.closeModal();
            }
        });

        // Fermer la modale avec Escape
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                this.closeModal();
            }
        });
    }

    /**
     * Ouvre une modale
     */
    openModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('active');
            document.body.classList.add('modal-open');
        }
    }

    /**
     * Ferme toutes les modales
     */
    closeModal() {
        const modals = document.querySelectorAll('.modal.active');
        modals.forEach(modal => {
            modal.classList.remove('active');
        });
        document.body.classList.remove('modal-open');
    }

    /**
     * Initialise les tooltips
     */
    initTooltips() {
        const tooltips = document.querySelectorAll('[data-tooltip]');
        tooltips.forEach(element => {
            element.addEventListener('mouseenter', this.showTooltip.bind(this));
            element.addEventListener('mouseleave', this.hideTooltip.bind(this));
        });
    }

    /**
     * Affiche un tooltip
     */
    showTooltip(e) {
        const element = e.target;
        const text = element.dataset.tooltip;

        if (!text) return;

        // Supprimer les tooltips existants pour éviter les doublons
        this.hideTooltip();

        const tooltip = document.createElement('div');
        tooltip.className = 'tooltip';
        tooltip.textContent = text;
        tooltip.id = 'helios-tooltip';

        document.body.appendChild(tooltip);

        const rect = element.getBoundingClientRect();
        tooltip.style.left = rect.left + (rect.width / 2) - (tooltip.offsetWidth / 2) + 'px';
        tooltip.style.top = rect.top - tooltip.offsetHeight - 5 + 'px';
    }

    /**
     * Masque le tooltip
     */
    hideTooltip() {
        const tooltip = document.getElementById('helios-tooltip');
        if (tooltip) {
            tooltip.remove();
        }
    }

    /**
     * Initialise les sélecteurs de date
     */
    initDatePickers() {
        const datePickers = document.querySelectorAll('input[type="date"]');
        datePickers.forEach(input => {
            // Configuration basique pour les navigateurs modernes
            input.addEventListener('change', (e) => {
                if (this.config.debug) {

                }
            });
        });
    }

    /**
     * Initialise les tables de données
     */
    initDataTables() {
        const tables = document.querySelectorAll('.data-table');
        tables.forEach(table => {
            this.enhanceTable(table);
        });
    }

    /**
     * Améliore une table avec fonctionnalités de tri
     */
    enhanceTable(table) {
        const headers = table.querySelectorAll('th[data-sortable]');
        headers.forEach(header => {
            header.style.cursor = 'pointer';
            header.addEventListener('click', () => {
                this.sortTable(table, header);
            });
        });
    }

    /**
     * Trie une table
     */
    sortTable(table, header) {
        const column = Array.from(header.parentNode.children).indexOf(header);
        const rows = Array.from(table.querySelectorAll('tbody tr'));
        const isAscending = !header.classList.contains('sorted-asc');

        rows.sort((a, b) => {
            const aText = a.children[column].textContent.trim();
            const bText = b.children[column].textContent.trim();

            if (isAscending) {
                return aText.localeCompare(bText, undefined, { numeric: true });
            } else {
                return bText.localeCompare(aText, undefined, { numeric: true });
            }
        });

        // Nettoyer les classes de tri précédentes
        table.querySelectorAll('th').forEach(th => {
            th.classList.remove('sorted-asc', 'sorted-desc');
        });

        // Ajouter la nouvelle classe de tri
        header.classList.add(isAscending ? 'sorted-asc' : 'sorted-desc');

        // Réorganiser les lignes
        const tbody = table.querySelector('tbody');
        rows.forEach(row => tbody.appendChild(row));
    }

    /**
     * Affiche un indicateur de chargement
     */
    showLoading(element) {
        const button = element.querySelector('button[type="submit"]');
        if (button) {
            button.disabled = true;
            button.classList.add('loading');
            button.setAttribute('data-original-text', button.textContent);
            button.textContent = 'Chargement...';
        }
    }

    /**
     * Masque l'indicateur de chargement
     */
    hideLoading(element) {
        const button = element.querySelector('button[type="submit"]');
        if (button) {
            button.disabled = false;
            button.classList.remove('loading');
            const originalText = button.getAttribute('data-original-text');
            if (originalText) {
                button.textContent = originalText;
                button.removeAttribute('data-original-text');
            }
        }
    }

    /**
     * Affiche un message de succès
     */
    showSuccess(message) {
        this.showNotification(message, 'success');
    }

    /**
     * Affiche un message d'erreur
     */
    showError(message) {
        this.showNotification(message, 'error');
    }

    /**
     * Affiche une notification
     */
    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification notification-${type}`;
        notification.textContent = message;

        // Ajouter un bouton de fermeture
        const closeBtn = document.createElement('button');
        closeBtn.className = 'notification-close';
        closeBtn.innerHTML = '×';
        closeBtn.onclick = () => notification.remove();
        notification.appendChild(closeBtn);

        // Ajouter au DOM
        let container = document.getElementById('notifications');
        if (!container) {
            container = document.createElement('div');
            container.id = 'notifications';
            container.className = 'notifications-container';
            document.body.appendChild(container);
        }

        container.appendChild(notification);

        // Supprimer automatiquement après 5 secondes
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 5000);
    }

    /**
     * Affiche les erreurs de validation sur un formulaire
     */
    displayValidationErrors(form, errors) {
        // Nettoyer les erreurs précédentes
        form.querySelectorAll('.form-error').forEach(error => error.remove());
        form.querySelectorAll('.error').forEach(input => input.classList.remove('error'));

        // Afficher les nouvelles erreurs
        Object.keys(errors).forEach(field => {
            const input = form.querySelector(`[name="${field}"]`);
            if (input) {
                input.classList.add('error');

                const errorDiv = document.createElement('div');
                errorDiv.className = 'form-error';
                errorDiv.textContent = errors[field][0]; // Premier message d'erreur

                input.parentNode.appendChild(errorDiv);
            }
        });
    }

    /**
     * Utilitaire pour déboguer
     */
    log(...args) {
        if (this.config.debug) {

        }
    }
}

/**
 * Utilitaires globaux
 */
window.Helios = {
    // Fonction pour effectuer des requêtes API
    api: async function(endpoint, options = {}) {
        const url = `${window.location.origin}/api${endpoint}`;
        const defaultOptions = {
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        };

        const response = await fetch(url, { ...defaultOptions, ...options });
        return response.json();
    },

    // Fonction pour formater les dates
    formatDate: function(date, format = 'fr-FR') {
        if (typeof date === 'string') {
            date = new Date(date);
        }
        return date.toLocaleDateString(format);
    },

    // Fonction pour formater les nombres
    formatNumber: function(number, decimals = 2, locale = 'fr-FR') {
        return number.toLocaleString(locale, {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        });
    },

    // Fonction pour formater la monnaie
    formatCurrency: function(amount, currency = 'EUR', locale = 'fr-FR') {
        return amount.toLocaleString(locale, {
            style: 'currency',
            currency: currency
        });
    }
};

/**
 * Initialisation de l'application au chargement du DOM
 */
document.addEventListener('DOMContentLoaded', function() {
    window.HeliosApp = new HeliosApp();
});

/**
 * Gestion des erreurs JavaScript globales
 */
window.addEventListener('error', function(e) {
    const errorInfo = e.error || e.message || `${e.filename}:${e.lineno}:${e.colno}` || 'Erreur inconnue';

    // En mode debug, afficher l'erreur à l'utilisateur
    if (window.HeliosApp && window.HeliosApp.config.debug) {
        window.HeliosApp.showError('Une erreur JavaScript est survenue. Consultez la console pour plus de détails.');
    }
});

/**
 * Gestion des promesses rejetées
 */
window.addEventListener('unhandledrejection', function(e) {

    if (window.HeliosApp && window.HeliosApp.config.debug) {
        window.HeliosApp.showError('Une erreur asynchrone est survenue.');
    }
});

/**
 * Composants Alpine.js globaux
 */

// Système de notifications
function notificationSystem() {
    return {
        notifications: [],

        showNotification(type, message, duration = 5000) {
            const id = Date.now();
            const notification = {
                id: id,
                type: type, // 'success', 'error', 'warning', 'info'
                message: message,
                duration: duration
            };

            this.notifications.push(notification);

            // Auto-remove after duration
            setTimeout(() => {
                this.removeNotification(id);
            }, duration);
        },

        removeNotification(id) {
            this.notifications = this.notifications.filter(n => n.id !== id);
        },

        getIconForType(type) {
            const icons = {
                success: '✅',
                error: '❌',
                warning: '⚠️',
                info: 'ℹ️'
            };
            return icons[type] || 'ℹ️';
        },

        getColorForType(type) {
            const colors = {
                success: 'bg-green-500',
                error: 'bg-red-500',
                warning: 'bg-yellow-500',
                info: 'bg-blue-500'
            };
            return colors[type] || 'bg-blue-500';
        }
    }
}

// Système de notifications
function notificationSystem() {
    return {
        notifications: [],

        addNotification(title, message, type = 'info') {
            const notification = {
                id: Date.now(),
                title: title,
                message: message,
                type: type,
                visible: true
            };

            this.notifications.push(notification);

            // Auto-suppression après 5 secondes
            setTimeout(() => {
                this.removeNotification(notification.id);
            }, 5000);
        },

        removeNotification(id) {
            const index = this.notifications.findIndex(n => n.id === id);
            if (index !== -1) {
                this.notifications[index].visible = false;
                setTimeout(() => {
                    this.notifications.splice(index, 1);
                }, 300); // Délai pour la transition
            }
        }
    }
}

// Système de sidebar
function sidebar() {
    return {
        open: false,

        toggle() {
            this.open = !this.open;
        },

        close() {
            this.open = false;
        }
    }
}

// Menu items pour la navigation
const menuItems = [
    {
        id: 'dashboard',
        label: 'Tableau de bord',
        icon: '🏠',
        href: '/',
        active: true
    },
    {
        id: 'users',
        label: 'Utilisateurs',
        icon: '👥',
        href: '/users',
        active: false
    },
    {
        id: 'crm',
        label: 'CRM',
        icon: '💼',
        href: '/crm',
        active: false
    },
    {
        id: 'timesheets',
        label: 'Feuilles de temps',
        icon: '⏰',
        href: '/timesheets',
        active: false
    },
    {
        id: 'reports',
        label: 'Rapports',
        icon: '📊',
        href: '/reports',
        active: false
    }
];

// Exposer les fonctions globalement pour Alpine.js
window.notificationSystem = notificationSystem;
window.sidebar = sidebar;
window.menuItems = menuItems;