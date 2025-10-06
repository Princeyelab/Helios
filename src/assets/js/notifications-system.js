/**
 * Système unifié de notifications pour Helios ESN
 * Gère les notifications WebSocket temps réel et les notifications persistantes
 */

class NotificationSystem {
    constructor() {
        this.ws = null;
        this.userId = null;
        this.unreadCount = 0;
        this.notifications = [];
        this.isConnected = false;
        this.reconnectAttempts = 0;
        this.maxReconnectAttempts = 5;
        this.reconnectDelay = 3000;

        this.init();
    }

    async init() {
        // Récupérer l'ID utilisateur depuis la session
        this.userId = window.currentUserId || localStorage.getItem('userId');

        if (!this.userId) {
            console.warn('NotificationSystem: Pas d\'utilisateur connecté');
            return;
        }

        // Charger les notifications existantes
        await this.loadNotifications();

        // Se connecter au WebSocket
        this.connectWebSocket();

        // Initialiser les écouteurs d'événements
        this.setupEventListeners();

        // Vérifier les nouvelles notifications toutes les 30 secondes
        setInterval(() => this.checkNewNotifications(), 30000);
    }

    async loadNotifications() {
        try {
            const response = await fetch('/api/notifications/user', {
                method: 'GET',
                credentials: 'include'
            });

            if (!response.ok) throw new Error('Erreur lors du chargement des notifications');

            const data = await response.json();

            if (data.success && data.data) {
                this.notifications = data.data.notifications || [];
                this.unreadCount = data.data.unread_count || 0;
                this.updateUI();
            }
        } catch (error) {
            console.error('Erreur chargement notifications:', error);
        }
    }

    connectWebSocket() {
        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
            return;
        }

        const protocol = window.location.protocol === 'https:' ? 'wss' : 'ws';
        const wsUrl = `${protocol}://${window.location.hostname}:8080`;

        try {
            this.ws = new WebSocket(wsUrl);

            this.ws.onopen = () => {
                console.log('WebSocket connecté pour les notifications');
                this.isConnected = true;
                this.reconnectAttempts = 0;

                // S'authentifier
                this.ws.send(JSON.stringify({
                    type: 'auth',
                    userId: this.userId
                }));

                // Mettre à jour l'indicateur de connexion
                this.updateConnectionStatus(true);
            };

            this.ws.onmessage = (event) => {
                try {
                    const data = JSON.parse(event.data);
                    this.handleWebSocketMessage(data);
                } catch (error) {
                    console.error('Erreur parsing message WebSocket:', error);
                }
            };

            this.ws.onclose = () => {
                console.log('WebSocket déconnecté');
                this.isConnected = false;
                this.updateConnectionStatus(false);
                this.attemptReconnect();
            };

            this.ws.onerror = (error) => {
                console.error('Erreur WebSocket:', error);
                this.isConnected = false;
                this.updateConnectionStatus(false);
            };
        } catch (error) {
            console.error('Erreur connexion WebSocket:', error);
            this.attemptReconnect();
        }
    }

    attemptReconnect() {
        if (this.reconnectAttempts >= this.maxReconnectAttempts) {
            console.warn('Max tentatives de reconnexion atteintes');
            return;
        }

        this.reconnectAttempts++;
        setTimeout(() => {
            console.log(`Tentative de reconnexion ${this.reconnectAttempts}/${this.maxReconnectAttempts}`);
            this.connectWebSocket();
        }, this.reconnectDelay * this.reconnectAttempts);
    }

    handleWebSocketMessage(data) {
        switch (data.type) {
            case 'notification':
                this.handleNewNotification(data.notification);
                break;

            case 'chat_message':
                this.handleChatNotification(data);
                break;

            case 'call_incoming':
                this.handleCallNotification(data);
                break;

            case 'request_update':
                this.handleRequestNotification(data);
                break;

            case 'payslip_uploaded':
                this.handlePayslipNotification(data);
                break;

            case 'broadcast':
                this.handleBroadcastNotification(data);
                break;

            default:
                console.log('Message WebSocket non géré:', data);
        }
    }

    handleNewNotification(notification) {
        // Ajouter à la liste
        this.notifications.unshift(notification);
        this.unreadCount++;

        // Mettre à jour l'interface
        this.updateUI();

        // Afficher une notification toast
        this.showToast(notification.title, notification.content, notification.icon || '🔔');

        // Jouer un son
        this.playNotificationSound();

        // Afficher une notification navigateur si autorisé
        if (Notification.permission === 'granted') {
            this.showBrowserNotification(notification);
        }
    }

    handleChatNotification(data) {
        const notification = {
            id: Date.now(),
            type: 'chat',
            title: 'Nouveau message',
            content: `${data.fromUsername}: ${data.message}`,
            icon: '💬',
            link: `/chat?user=${data.fromUserId}`,
            timestamp: new Date().toISOString(),
            is_read: false
        };

        this.handleNewNotification(notification);
    }

    handleCallNotification(data) {
        // Afficher le modal d'appel
        if (window.showCallModal) {
            window.showCallModal(data);
        }

        const notification = {
            id: Date.now(),
            type: 'call',
            title: data.video ? 'Appel vidéo entrant' : 'Appel audio entrant',
            content: `${data.fromUsername} vous appelle`,
            icon: data.video ? '📹' : '📞',
            link: `/chat?call=${data.fromUserId}&type=${data.video ? 'video' : 'audio'}`,
            timestamp: new Date().toISOString(),
            is_read: false
        };

        this.notifications.unshift(notification);
        this.unreadCount++;
        this.updateUI();
    }

    handleRequestNotification(data) {
        const notification = {
            id: Date.now(),
            type: 'request',
            title: data.title || 'Mise à jour de demande',
            content: data.content,
            icon: data.icon || '📋',
            link: '/requests',
            timestamp: new Date().toISOString(),
            is_read: false
        };

        this.handleNewNotification(notification);
    }

    handlePayslipNotification(data) {
        const notification = {
            id: Date.now(),
            type: 'payslip',
            title: 'Nouvelle fiche de paie',
            content: `Votre fiche de paie de ${data.period} est disponible`,
            icon: '💰',
            link: '/documents#payslips',
            timestamp: new Date().toISOString(),
            is_read: false
        };

        this.handleNewNotification(notification);
    }

    handleBroadcastNotification(data) {
        // Afficher une bannière pour les annonces importantes
        if (window.showBanner) {
            window.showBanner(data.title, data.content, data.priority || 'info', data.icon || '📢');
        }

        const notification = {
            id: Date.now(),
            type: 'broadcast',
            title: data.title,
            content: data.content,
            icon: data.icon || '📢',
            priority: data.priority || 'high',
            timestamp: new Date().toISOString(),
            is_read: false
        };

        this.notifications.unshift(notification);
        this.unreadCount++;
        this.updateUI();
    }

    async checkNewNotifications() {
        if (!this.isConnected) {
            await this.loadNotifications();
        }
    }

    updateUI() {
        // Mettre à jour le badge
        this.updateBadge();

        // Mettre à jour la liste des notifications
        this.updateNotificationList();
    }

    updateBadge() {
        const badges = document.querySelectorAll('.notification-badge, #notificationCount');
        badges.forEach(badge => {
            if (this.unreadCount > 0) {
                badge.textContent = this.unreadCount > 99 ? '99+' : this.unreadCount;
                badge.style.display = 'flex';
            } else {
                badge.style.display = 'none';
            }
        });
    }

    updateNotificationList() {
        const list = document.querySelector('.notifications-list');
        if (!list) return;

        if (this.notifications.length === 0) {
            list.innerHTML = `
                <div class="p-8 text-center text-gray-500">
                    <svg class="w-12 h-12 mx-auto mb-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4">
                        </path>
                    </svg>
                    <p style="color: rgba(255, 255, 255, 0.5);">Aucune nouvelle notification</p>
                </div>
            `;
            return;
        }

        let html = '';
        this.notifications.slice(0, 10).forEach(notif => {
            const timeAgo = this.getTimeAgo(notif.timestamp);
            const unreadDot = !notif.is_read ? '<span class="notification-unread w-2 h-2 bg-blue-500 rounded-full"></span>' : '';

            html += `
                <div class="notification-item p-3 hover:bg-gray-50 cursor-pointer border-b transition-colors glassmorphism-hover"
                     onclick="notificationSystem.handleNotificationClick(${notif.id})"
                     style="background: rgba(255, 255, 255, 0.05); border-bottom: 1px solid rgba(255, 255, 255, 0.1);">
                    <div class="flex items-start space-x-3">
                        <span class="notification-icon text-2xl">${notif.icon || '🔔'}</span>
                        <div class="flex-1">
                            <p class="notification-title font-medium" style="color: rgba(255, 255, 255, 0.95);">${notif.title}</p>
                            <p class="notification-content text-sm mt-1" style="color: rgba(255, 255, 255, 0.7);">${notif.content}</p>
                            <p class="notification-time text-xs mt-2" style="color: rgba(255, 255, 255, 0.5);">${timeAgo}</p>
                        </div>
                        ${unreadDot}
                    </div>
                </div>
            `;
        });

        list.innerHTML = html;
    }

    async handleNotificationClick(notificationId) {
        const notification = this.notifications.find(n => n.id === notificationId);
        if (!notification) return;

        // Marquer comme lu
        if (!notification.is_read) {
            await this.markAsRead(notificationId);
        }

        // Rediriger vers le lien si disponible
        if (notification.link) {
            window.location.href = notification.link;
        }
    }

    async markAsRead(notificationId) {
        try {
            const response = await fetch(`/api/notifications/mark-read/${notificationId}`, {
                method: 'POST',
                credentials: 'include'
            });

            if (response.ok) {
                const notification = this.notifications.find(n => n.id === notificationId);
                if (notification) {
                    notification.is_read = true;
                    this.unreadCount = Math.max(0, this.unreadCount - 1);
                    this.updateUI();
                }
            }
        } catch (error) {
            console.error('Erreur marquage notification:', error);
        }
    }

    async markAllAsRead() {
        try {
            const response = await fetch('/api/notifications/markAllAsRead', {
                method: 'POST',
                credentials: 'include'
            });

            if (response.ok) {
                this.notifications.forEach(n => n.is_read = true);
                this.unreadCount = 0;
                this.updateUI();
            }
        } catch (error) {
            console.error('Erreur marquage toutes notifications:', error);
        }
    }

    showToast(title, message, icon = '🔔') {
        if (window.showToast) {
            window.showToast(message, 'info', icon);
        } else {
            // Fallback glassmorphism toast
            const toast = document.createElement('div');
            toast.className = 'glassmorphism-toast';
            toast.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: rgba(255, 255, 255, 0.08);
                backdrop-filter: blur(20px);
                border: 1px solid rgba(255, 255, 255, 0.1);
                border-radius: 16px;
                padding: 1rem 1.5rem;
                display: flex;
                align-items: center;
                gap: 1rem;
                z-index: 9999;
                animation: slideInRight 0.3s ease-out;
                min-width: 300px;
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            `;

            toast.innerHTML = `
                <span style="font-size: 1.5rem;">${icon}</span>
                <div>
                    <div style="color: rgba(255, 255, 255, 0.95); font-weight: 500;">${title}</div>
                    <div style="color: rgba(255, 255, 255, 0.7); font-size: 0.875rem; margin-top: 0.25rem;">${message}</div>
                </div>
            `;

            document.body.appendChild(toast);

            setTimeout(() => {
                toast.style.animation = 'slideOutRight 0.3s ease-out';
                setTimeout(() => toast.remove(), 300);
            }, 5000);
        }
    }

    showBrowserNotification(notification) {
        if (!('Notification' in window)) return;

        new Notification(notification.title, {
            body: notification.content,
            icon: '/img/new-logo-for-pdf.png',
            badge: '/img/new-logo-for-pdf.png',
            tag: `helios-notif-${notification.id}`,
            requireInteraction: false
        });
    }

    playNotificationSound() {
        try {
            const audio = new Audio('/assets/sounds/notification.mp3');
            audio.volume = 0.3;
            audio.play().catch(() => {});
        } catch (error) {
            console.error('Erreur lecture son:', error);
        }
    }

    updateConnectionStatus(connected) {
        const statusIndicators = document.querySelectorAll('.connection-status');
        statusIndicators.forEach(indicator => {
            if (connected) {
                indicator.style.background = '#10b981';
            } else {
                indicator.style.background = '#ef4444';
            }
        });
    }

    getTimeAgo(timestamp) {
        const date = new Date(timestamp);
        const now = new Date();
        const diff = Math.floor((now - date) / 1000);

        if (diff < 60) return 'À l\'instant';
        if (diff < 3600) return `Il y a ${Math.floor(diff / 60)} min`;
        if (diff < 86400) return `Il y a ${Math.floor(diff / 3600)}h`;
        if (diff < 604800) return `Il y a ${Math.floor(diff / 86400)}j`;

        return date.toLocaleDateString('fr-FR');
    }

    setupEventListeners() {
        // Bouton de notification
        const notifButton = document.getElementById('notificationButton');
        if (notifButton) {
            notifButton.addEventListener('click', () => {
                const dropdown = document.getElementById('notificationDropdown');
                if (dropdown) {
                    dropdown.classList.toggle('hidden');
                }
            });
        }

        // Marquer tout comme lu
        const markAllBtn = document.getElementById('markAllRead');
        if (markAllBtn) {
            markAllBtn.addEventListener('click', () => this.markAllAsRead());
        }

        // Fermer le dropdown en cliquant ailleurs
        document.addEventListener('click', (event) => {
            const button = document.getElementById('notificationButton');
            const dropdown = document.getElementById('notificationDropdown');

            if (button && dropdown && !button.contains(event.target) && !dropdown.contains(event.target)) {
                dropdown.classList.add('hidden');
            }
        });
    }

    // Méthode pour envoyer une notification (utile pour les autres modules)
    async sendNotification(type, data) {
        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
            this.ws.send(JSON.stringify({
                type: 'send_notification',
                notificationType: type,
                data: data
            }));
        } else {
            // Fallback API REST
            try {
                await fetch('/api/notifications/send', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({type, data}),
                    credentials: 'include'
                });
            } catch (error) {
                console.error('Erreur envoi notification:', error);
            }
        }
    }
}

// Initialiser le système de notifications
let notificationSystem = null;

document.addEventListener('DOMContentLoaded', () => {
    // Demander la permission pour les notifications navigateur
    if ('Notification' in window && Notification.permission === 'default') {
        Notification.requestPermission();
    }

    // Créer l'instance du système
    notificationSystem = new NotificationSystem();

    // Exposer globalement pour les autres modules
    window.notificationSystem = notificationSystem;
});

// Styles CSS pour les animations
const styles = `
@keyframes slideInRight {
    from { transform: translateX(100%); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
}

@keyframes slideOutRight {
    from { transform: translateX(0); opacity: 1; }
    to { transform: translateX(100%); opacity: 0; }
}

.glassmorphism-hover:hover {
    background: rgba(255, 255, 255, 0.1) !important;
}

.connection-status {
    transition: background 0.3s ease;
}
`;

const styleSheet = document.createElement('style');
styleSheet.textContent = styles;
document.head.appendChild(styleSheet);