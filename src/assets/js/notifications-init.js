/**
 * Script d'initialisation des notifications WebSocket
 * À inclure dans toutes les pages nécessitant des notifications temps réel
 */

// Instance globale du service de notifications
let notificationService = null;

/**
 * Initialiser le système de notifications
 */
function initializeNotifications() {
    // Récupérer les informations utilisateur depuis les meta tags ou le DOM
    const userId = document.querySelector('meta[name="user-id"]')?.content ||
                   document.querySelector('[data-user-id]')?.dataset.userId;

    const username = document.querySelector('meta[name="user-name"]')?.content ||
                     document.querySelector('[data-user-name]')?.dataset.userName;

    if (!userId) {
        console.warn('Notifications: Utilisateur non connecté');
        return;
    }

    // Créer et initialiser le service
    notificationService = new WebSocketNotificationService();
    notificationService.init(userId, username);

    // Déterminer le module actuel depuis l'URL ou le DOM
    const currentModule = detectCurrentModule();
    if (currentModule) {
        notificationService.setCurrentModule(currentModule);
    }

    // Configurer les listeners globaux
    setupGlobalListeners();

    // Configurer les listeners spécifiques au module
    setupModuleListeners(currentModule);

    // Charger le nombre de notifications non lues
    loadUnreadCount();

    // Exposer le service globalement pour usage dans d'autres scripts
    window.notificationService = notificationService;

    console.log('Système de notifications initialisé');
}

/**
 * Détecter le module actuel
 */
function detectCurrentModule() {
    const path = window.location.pathname;
    const moduleMap = {
        '/dashboard': 'dashboard',
        '/chat': 'chat',
        '/documents': 'documents',
        '/employees': 'employees',
        '/users': 'employees',
        '/projects': 'projects',
        '/leaves': 'leaves',
        '/conges': 'leaves',
        '/clients': 'clients',
        '/cra': 'cra',
        '/formations': 'formations',
        '/invoices': 'invoices'
    };

    for (const [path, module] of Object.entries(moduleMap)) {
        if (window.location.pathname.includes(path)) {
            return module;
        }
    }

    // Fallback: essayer de détecter depuis le data attribute
    return document.querySelector('[data-module]')?.dataset.module;
}

/**
 * Configurer les listeners globaux
 */
function setupGlobalListeners() {
    // Mise à jour du badge de notification
    notificationService.on('notification', (notification) => {
        updateNotificationBadge();
        addNotificationToDropdown(notification);
    });

    // Connexion/Déconnexion
    notificationService.on('connected', () => {
        showConnectionStatus('connected');
    });

    notificationService.on('disconnected', () => {
        showConnectionStatus('disconnected');
    });

    // Présence utilisateurs
    notificationService.on('presence', (data) => {
        updateUserPresence(data.userId, data.status);
    });

    // Notifications broadcast
    notificationService.on('broadcast', (notification) => {
        showBroadcastModal(notification);
    });
}

/**
 * Configurer les listeners spécifiques au module
 */
function setupModuleListeners(module) {
    if (!module) return;

    switch (module) {
        case 'chat':
            setupChatListeners();
            break;
        case 'documents':
            setupDocumentsListeners();
            break;
        case 'dashboard':
            setupDashboardListeners();
            break;
        case 'employees':
            setupEmployeesListeners();
            break;
        case 'projects':
            setupProjectsListeners();
            break;
        case 'leaves':
            setupLeavesListeners();
            break;
        case 'cra':
            setupCRAListeners();
            break;
    }
}

/**
 * Listeners pour le module Chat
 */
function setupChatListeners() {
    // Nouveau message
    notificationService.on('chat_message', (message) => {
        if (message.userId !== notificationService.userId) {
            appendMessageToChat(message);
        }
    });

    // Typing indicator
    notificationService.on('typing', (data) => {
        updateTypingIndicator(data);
    });

    // Appels entrants
    notificationService.on('incoming_call', (data) => {
        showIncomingCallModal(data);
    });
}

/**
 * Listeners pour le module Documents
 */
function setupDocumentsListeners() {
    notificationService.on('notification_document_uploaded', (notification) => {
        refreshDocumentsList();
        showDocumentUploadToast(notification);
    });

    notificationService.on('notification_payslip_uploaded', (notification) => {
        refreshPayslipsList();
        highlightNewPayslip(notification.documentName);
    });
}

/**
 * Listeners pour le module Dashboard
 */
function setupDashboardListeners() {
    notificationService.on('module_dashboard_notification', (notification) => {
        refreshDashboardMetrics();
    });
}

/**
 * Listeners pour le module Employees
 */
function setupEmployeesListeners() {
    notificationService.on('module_employees_notification', (notification) => {
        if (notification.type === 'employees_new_hire') {
            refreshEmployeesList();
        }
    });
}

/**
 * Listeners pour le module Projects
 */
function setupProjectsListeners() {
    notificationService.on('module_projects_notification', (notification) => {
        if (notification.type === 'projects_assigned') {
            refreshMyProjects();
        } else if (notification.type === 'projects_deadline') {
            highlightProject(notification.projectId);
        }
    });
}

/**
 * Listeners pour le module Leaves
 */
function setupLeavesListeners() {
    notificationService.on('module_leaves_notification', (notification) => {
        refreshLeaveRequests();
        if (notification.type === 'leaves_approved' || notification.type === 'leaves_rejected') {
            updateMyLeaveStatus(notification);
        }
    });
}

/**
 * Listeners pour le module CRA
 */
function setupCRAListeners() {
    notificationService.on('module_cra_notification', (notification) => {
        if (notification.type === 'cra_reminder') {
            showCRAReminderBanner();
        } else if (notification.type === 'cra_validated') {
            refreshCRAStatus();
        }
    });
}

/**
 * Charger le nombre de notifications non lues
 */
async function loadUnreadCount() {
    try {
        const response = await fetch('/api/notifications/unreadCount');
        const data = await response.json();

        if (data.success) {
            updateNotificationBadge(data.count);
        }
    } catch (error) {
        console.error('Erreur chargement notifications:', error);
    }
}

/**
 * Mettre à jour le badge de notifications
 */
function updateNotificationBadge(count = null) {
    const badge = document.querySelector('.notification-badge');
    if (!badge) return;

    if (count === null) {
        // Incrémenter le compteur actuel
        const current = parseInt(badge.textContent) || 0;
        count = current + 1;
    }

    badge.textContent = count;
    badge.style.display = count > 0 ? 'flex' : 'none';

    // Animer le badge
    badge.classList.add('animate-pulse');
    setTimeout(() => {
        badge.classList.remove('animate-pulse');
    }, 2000);
}

/**
 * Ajouter une notification au dropdown
 */
function addNotificationToDropdown(notification) {
    const dropdown = document.querySelector('.notifications-dropdown');
    if (!dropdown) return;

    const item = createNotificationItem(notification);
    const list = dropdown.querySelector('.notifications-list');

    if (list) {
        list.insertBefore(item, list.firstChild);

        // Limiter à 10 notifications dans le dropdown
        while (list.children.length > 10) {
            list.removeChild(list.lastChild);
        }
    }
}

/**
 * Créer un élément de notification
 */
function createNotificationItem(notification) {
    const item = document.createElement('div');
    item.className = 'notification-item p-3 hover:bg-gray-50 cursor-pointer border-b transition-colors';
    item.dataset.notificationId = notification.id;

    item.innerHTML = `
        <div class="flex items-start space-x-3">
            <span class="text-2xl">${notification.icon || '🔔'}</span>
            <div class="flex-1">
                <p class="font-medium text-gray-900">${notification.title}</p>
                <p class="text-sm text-gray-600 mt-1">${notification.content || notification.message}</p>
                <p class="text-xs text-gray-400 mt-2">${formatTime(notification.timestamp)}</p>
            </div>
            ${notification.is_read ? '' : '<span class="w-2 h-2 bg-blue-500 rounded-full"></span>'}
        </div>
    `;

    // Click handler
    item.addEventListener('click', () => {
        markAsRead(notification.id);
        if (notification.link) {
            window.location.href = notification.link;
        }
    });

    return item;
}

/**
 * Marquer une notification comme lue
 */
async function markAsRead(notificationId) {
    try {
        await fetch(`/api/notifications/markAsRead/${notificationId}`, {
            method: 'POST'
        });

        // Mettre à jour l'UI
        const item = document.querySelector(`[data-notification-id="${notificationId}"]`);
        if (item) {
            const dot = item.querySelector('.bg-blue-500');
            if (dot) dot.remove();
        }

        // Décrémenter le badge
        const badge = document.querySelector('.notification-badge');
        if (badge) {
            const count = Math.max(0, parseInt(badge.textContent) - 1);
            updateNotificationBadge(count);
        }
    } catch (error) {
        console.error('Erreur markAsRead:', error);
    }
}

/**
 * Afficher le statut de connexion
 */
function showConnectionStatus(status) {
    const indicator = document.querySelector('.connection-status');
    if (!indicator) return;

    if (status === 'connected') {
        indicator.className = 'connection-status w-2 h-2 bg-green-500 rounded-full';
        indicator.title = 'Connecté';
    } else {
        indicator.className = 'connection-status w-2 h-2 bg-red-500 rounded-full';
        indicator.title = 'Déconnecté';
    }
}

/**
 * Mettre à jour la présence d'un utilisateur
 */
function updateUserPresence(userId, status) {
    const userElement = document.querySelector(`[data-user-id="${userId}"]`);
    if (!userElement) return;

    const indicator = userElement.querySelector('.presence-indicator');
    if (indicator) {
        indicator.className = `presence-indicator w-2 h-2 rounded-full ${
            status === 'online' ? 'bg-green-500' : 'bg-gray-400'
        }`;
    }
}

/**
 * Afficher un modal pour les notifications broadcast
 */
function showBroadcastModal(notification) {
    const modal = document.createElement('div');
    modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 animate-fade-in';

    modal.innerHTML = `
        <div class="bg-white rounded-lg shadow-2xl max-w-md w-full mx-4 transform scale-100 animate-scale-in">
            <div class="bg-red-500 text-white p-4 rounded-t-lg">
                <div class="flex items-center space-x-2">
                    <span class="text-2xl">${notification.icon || '📢'}</span>
                    <h3 class="text-xl font-bold">${notification.title}</h3>
                </div>
            </div>
            <div class="p-6">
                <p class="text-gray-700">${notification.content}</p>
            </div>
            <div class="px-6 pb-4">
                <button onclick="this.closest('.fixed').remove()"
                        class="w-full bg-gray-200 hover:bg-gray-300 text-gray-800 font-medium py-2 px-4 rounded transition-colors">
                    Fermer
                </button>
            </div>
        </div>
    `;

    document.body.appendChild(modal);

    // Auto-fermer après 10 secondes
    setTimeout(() => {
        modal.remove();
    }, 10000);
}

/**
 * Formater le temps
 */
function formatTime(timestamp) {
    const date = new Date(timestamp * 1000);
    const now = new Date();
    const diff = now - date;

    if (diff < 60000) return 'À l\'instant';
    if (diff < 3600000) return `Il y a ${Math.floor(diff / 60000)} min`;
    if (diff < 86400000) return `Il y a ${Math.floor(diff / 3600000)}h`;
    return date.toLocaleDateString('fr-FR');
}

// Initialiser au chargement de la page
document.addEventListener('DOMContentLoaded', initializeNotifications);

// Nettoyer à la fermeture
window.addEventListener('beforeunload', () => {
    if (notificationService) {
        notificationService.disconnect();
    }
});