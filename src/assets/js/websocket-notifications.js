/**
 * Service centralisé de notifications WebSocket
 * Utilisé par tous les modules de l'application Helios
 */

class WebSocketNotificationService {
    constructor() {
        this.ws = null;
        this.userId = null;
        this.username = null;
        this.reconnectAttempts = 0;
        this.maxReconnectAttempts = 10;
        this.reconnectDelay = 1000;
        this.listeners = new Map();
        this.messageQueue = [];
        this.isConnected = false;
        this.heartbeatInterval = null;
        this.notificationHistory = [];
        this.maxHistorySize = 50;
        this.subscribedModules = new Set();
        this.currentModule = null;
    }

    /**
     * Initialiser la connexion WebSocket
     */
    init(userId, username) {
        this.userId = userId;
        this.username = username;

        if (!this.userId) {
            console.warn('WebSocket: Pas d\'ID utilisateur, connexion impossible');
            return;
        }

        // Demander la permission pour les notifications système
        this.requestNotificationPermission();

        // Initialiser la connexion
        this.connect();

        // Récupérer les notifications non lues du localStorage
        this.loadUnreadNotifications();
    }

    /**
     * Établir la connexion WebSocket
     */
    connect() {
        try {
            // Configuration WebSocket
            const wsUrl = window.HELIOS_CONFIG?.WS_URL || 'ws://localhost:8081';

            this.ws = new WebSocket(wsUrl);

            this.ws.onopen = () => this.handleOpen();
            this.ws.onmessage = (event) => this.handleMessage(event);
            this.ws.onerror = (error) => this.handleError(error);
            this.ws.onclose = () => this.handleClose();

        } catch (error) {
            console.error('WebSocket: Erreur de connexion', error);
            this.scheduleReconnect();
        }
    }

    /**
     * Gérer l'ouverture de la connexion
     */
    handleOpen() {
        console.log('WebSocket: Connexion établie');
        this.isConnected = true;
        this.reconnectAttempts = 0;
        this.reconnectDelay = 1000;

        // S'authentifier
        this.send({
            type: 'auth',
            userId: this.userId,
            username: this.username
        });

        // S'abonner aux modules sauvegardés
        this.subscribedModules.forEach(module => {
            this.subscribeToModule(module);
        });

        // Envoyer les messages en file d'attente
        this.flushMessageQueue();

        // Démarrer le heartbeat
        this.startHeartbeat();

        // Émettre l'événement de connexion
        this.emit('connected', { userId: this.userId });
    }

    /**
     * Gérer les messages reçus
     */
    handleMessage(event) {
        try {
            const data = JSON.parse(event.data);

            // Logger pour debug (désactiver en production)
            if (window.HELIOS_CONFIG?.DEBUG) {
                console.log('WebSocket: Message reçu', data);
            }

            // Traiter selon le type de message
            switch (data.type) {
                case 'notification':
                    this.handleNotification(data);
                    break;

                case 'module_notification':
                    this.handleModuleNotification(data);
                    break;

                case 'broadcast_notification':
                    this.handleBroadcastNotification(data);
                    break;

                case 'presence':
                    this.emit('presence', data);
                    break;

                case 'message':
                    this.emit('chat_message', data);
                    this.handleChatNotification(data);
                    break;

                case 'webrtc_offer':
                case 'webrtc_answer':
                    this.handleCallNotification(data);
                    break;

                case 'typing':
                    this.emit('typing', data);
                    break;

                case 'pong':
                    // Heartbeat response
                    break;

                default:
                    // Émettre pour les listeners personnalisés
                    this.emit(data.type, data);
            }

        } catch (error) {
            console.error('WebSocket: Erreur parsing message', error);
        }
    }

    /**
     * Gérer les notifications
     */
    handleNotification(notification) {
        // Ajouter à l'historique
        this.addToHistory(notification);

        // Sauvegarder les notifications non lues
        this.saveUnreadNotification(notification);

        // Afficher selon le type
        switch (notification.notificationType) {
            case 'document_uploaded':
            case 'payslip_uploaded':
                this.showDocumentNotification(notification);
                break;

            case 'request_status':
                this.showRequestNotification(notification);
                break;

            case 'cra_validation':
                this.showCRANotification(notification);
                break;

            case 'formation_reminder':
                this.showFormationNotification(notification);
                break;

            default:
                this.showGenericNotification(notification);
        }

        // Émettre l'événement pour les modules
        this.emit('notification', notification);
        this.emit(`notification_${notification.notificationType}`, notification);
    }

    /**
     * Gérer les notifications de module
     */
    handleModuleNotification(data) {
        const { module, notification } = data;

        // Ajouter à l'historique
        this.addToHistory(notification);
        this.saveUnreadNotification(notification);

        // Afficher la notification avec style spécifique au module
        const moduleConfig = this.getModuleConfig(module);
        this.showModuleNotification(notification, moduleConfig);

        // Émettre pour le module concerné
        this.emit(`module_${module}_notification`, notification);
        this.emit('notification', notification);

        // Mettre à jour le badge
        this.updateNotificationBadge();
    }

    /**
     * Gérer les notifications broadcast
     */
    handleBroadcastNotification(data) {
        const { notification } = data;

        // Priorité haute pour les broadcasts
        notification.priority = 'high';

        this.addToHistory(notification);
        this.saveUnreadNotification(notification);

        // Affichage spécial pour broadcast
        this.showBroadcastNotification(notification);

        // Émettre l'événement
        this.emit('broadcast', notification);
        this.emit('notification', notification);

        // Son et notification système
        this.playNotificationSound('urgent');
        this.showSystemNotification(notification.title, notification.content, notification.icon);
        this.updateNotificationBadge();
    }

    /**
     * Gérer les notifications de chat
     */
    handleChatNotification(data) {
        // Ne pas notifier si c'est notre propre message
        if (data.userId === this.userId) return;

        // Ne pas notifier si on est sur le module chat et dans la bonne room
        if (this.currentModule === 'chat' && this.isInRoom(data.roomId)) return;

        const notification = {
            type: 'chat_message',
            title: 'Nouveau message',
            content: `${data.username}: ${data.message}`,
            icon: '💬',
            link: `/chat?room=${data.roomId}`,
            timestamp: data.timestamp
        };

        this.showModuleNotification(notification, {
            color: 'cyan',
            sound: 'message'
        });
    }

    /**
     * Gérer les notifications d'appel
     */
    handleCallNotification(data) {
        const isVideoCall = data.type === 'webrtc_offer' && data.video;

        const notification = {
            type: 'call',
            title: isVideoCall ? 'Appel vidéo entrant' : 'Appel audio entrant',
            content: `${data.fromUsername || 'Un utilisateur'} vous appelle`,
            icon: isVideoCall ? '📹' : '📞',
            priority: 'urgent',
            actions: [
                { label: 'Répondre', action: 'answer_call', data: data },
                { label: 'Rejeter', action: 'reject_call', data: data }
            ]
        };

        // Notification urgente avec son spécifique
        this.showUrgentNotification(notification);
        this.playNotificationSound('ringtone');

        // Émettre l'événement
        this.emit('incoming_call', data);
    }

    /**
     * Afficher une notification de document
     */
    showDocumentNotification(notification) {
        const icon = notification.documentType === 'payslip' ? '📄' : '📎';

        // Toast notification
        this.showToast(notification.message, 'success', icon);

        // Son de notification
        if (notification.sound !== false) {
            this.playNotificationSound();
        }

        // Notification système
        this.showSystemNotification(notification.title, notification.message);

        // Mettre à jour le badge
        this.updateNotificationBadge();
    }

    /**
     * Afficher une notification de demande
     */
    showRequestNotification(notification) {
        this.showToast(notification.message, 'info', '📋');
        this.showSystemNotification(notification.title, notification.message);
        this.updateNotificationBadge();
    }

    /**
     * S'abonner à un module pour les notifications
     */
    subscribeToModule(module) {
        if (!this.isConnected) {
            this.subscribedModules.add(module);
            return;
        }

        this.send({
            type: 'subscribe_module',
            module: module
        });

        this.subscribedModules.add(module);
        console.log(`Abonné au module: ${module}`);
    }

    /**
     * Se désabonner d'un module
     */
    unsubscribeFromModule(module) {
        this.send({
            type: 'unsubscribe_module',
            module: module
        });

        this.subscribedModules.delete(module);
        console.log(`Désabonné du module: ${module}`);
    }

    /**
     * Définir le module actuel (pour éviter les notifications redondantes)
     */
    setCurrentModule(module) {
        this.currentModule = module;

        // S'abonner automatiquement au module actuel
        if (module && !this.subscribedModules.has(module)) {
            this.subscribeToModule(module);
        }
    }

    /**
     * Obtenir la configuration d'un module
     */
    getModuleConfig(module) {
        const configs = {
            chat: { color: 'cyan', icon: '💬', sound: 'message' },
            documents: { color: 'green', icon: '📄', sound: 'success' },
            employees: { color: 'purple', icon: '👥', sound: 'info' },
            projects: { color: 'orange', icon: '📋', sound: 'info' },
            leaves: { color: 'teal', icon: '🏖️', sound: 'info' },
            clients: { color: 'indigo', icon: '🏢', sound: 'info' },
            cra: { color: 'yellow', icon: '📝', sound: 'reminder' },
            formations: { color: 'pink', icon: '🎓', sound: 'reminder' },
            invoices: { color: 'emerald', icon: '💰', sound: 'success' },
            dashboard: { color: 'blue', icon: '📊', sound: 'info' }
        };

        return configs[module] || { color: 'gray', icon: '🔔', sound: 'default' };
    }

    /**
     * Afficher une notification de module
     */
    showModuleNotification(notification, config) {
        // Toast avec style du module
        this.showToast(
            notification.content || notification.message,
            config.color || 'info',
            notification.icon || config.icon
        );

        // Son spécifique au module
        if (notification.sound !== false) {
            this.playNotificationSound(config.sound || 'default');
        }

        // Notification système
        if (this.shouldShowSystemNotification(notification)) {
            this.showSystemNotification(
                notification.title,
                notification.content || notification.message,
                notification.icon || config.icon
            );
        }
    }

    /**
     * Afficher une notification broadcast
     */
    showBroadcastNotification(notification) {
        // Modal ou bannière pour broadcast
        this.showBanner(
            notification.title,
            notification.content,
            'error', // Rouge pour attirer l'attention
            notification.icon || '📢',
            10000 // 10 secondes
        );
    }

    /**
     * Afficher une notification urgente (appels)
     */
    showUrgentNotification(notification) {
        // Créer un modal pour les appels
        this.showCallModal(notification);
    }

    /**
     * Vérifier si on est dans une room de chat
     */
    isInRoom(roomId) {
        // Vérifier si l'utilisateur est actuellement dans cette room
        const currentRoom = document.querySelector('[data-current-room]')?.dataset.currentRoom;
        return currentRoom === roomId;
    }

    /**
     * Afficher une notification CRA
     */
    showCRANotification(notification) {
        const type = notification.status === 'approved' ? 'success' : 'warning';
        const icon = notification.status === 'approved' ? '✅' : '⚠️';

        this.showToast(notification.message, type, icon);
        this.showSystemNotification(notification.title, notification.message);
        this.updateNotificationBadge();
    }

    /**
     * Afficher une notification de formation
     */
    showFormationNotification(notification) {
        this.showToast(notification.message, 'info', '🎓');
        this.showSystemNotification(notification.title, notification.message);
        this.updateNotificationBadge();
    }

    /**
     * Afficher une notification générique
     */
    showGenericNotification(notification) {
        const type = notification.level || 'info';
        const icon = notification.icon || '🔔';

        this.showToast(notification.message, type, icon);

        if (notification.showSystem !== false) {
            this.showSystemNotification(notification.title, notification.message);
        }

        this.updateNotificationBadge();
    }

    /**
     * Afficher un toast
     */
    showToast(message, type = 'info', icon = '') {
        const container = this.getOrCreateToastContainer();

        const toast = document.createElement('div');
        toast.className = `helios-notification-toast helios-notification-${type}`;
        toast.innerHTML = `
            <div class="helios-notification-content">
                ${icon ? `<span class="helios-notification-icon">${icon}</span>` : ''}
                <span class="helios-notification-message">${this.escapeHtml(message)}</span>
            </div>
            <button class="helios-notification-close" onclick="this.parentElement.remove()">×</button>
        `;

        container.appendChild(toast);

        // Animation d'entrée
        requestAnimationFrame(() => {
            toast.classList.add('helios-notification-show');
        });

        // Auto-remove après 5 secondes
        setTimeout(() => {
            toast.classList.add('helios-notification-hide');
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }

    /**
     * Afficher une notification système
     */
    showSystemNotification(title, body) {
        if ('Notification' in window && Notification.permission === 'granted') {
            try {
                const notification = new Notification(title, {
                    body: body,
                    icon: '/assets/icons/helios-icon.svg',
                    badge: '/assets/icons/helios-badge.svg',
                    tag: 'helios-notification',
                    requireInteraction: false,
                    silent: false
                });

                notification.onclick = () => {
                    window.focus();
                    notification.close();
                };

                setTimeout(() => notification.close(), 10000);
            } catch (error) {
                console.error('Erreur notification système:', error);
            }
        }
    }

    /**
     * Jouer un son de notification
     */
    playNotificationSound() {
        try {
            const audioContext = new (window.AudioContext || window.webkitAudioContext)();
            const oscillator = audioContext.createOscillator();
            const gainNode = audioContext.createGain();

            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);

            oscillator.type = 'sine';
            oscillator.frequency.value = 800;
            gainNode.gain.setValueAtTime(0.3, audioContext.currentTime);
            gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + 0.3);

            oscillator.start(audioContext.currentTime);
            oscillator.stop(audioContext.currentTime + 0.3);
        } catch (error) {
            console.error('Erreur son notification:', error);
        }
    }

    /**
     * Mettre à jour le badge de notifications
     */
    updateNotificationBadge() {
        // Chercher tous les éléments avec la classe notification-badge
        const badges = document.querySelectorAll('.notification-badge, .notif-badge');

        badges.forEach(badge => {
            const count = parseInt(badge.textContent || '0') + 1;
            badge.textContent = count;
            badge.style.display = 'flex';

            // Animation pulse
            badge.classList.add('pulse');
            setTimeout(() => badge.classList.remove('pulse'), 1000);
        });

        // Mettre à jour le titre de la page
        const unreadCount = this.getUnreadCount();
        if (unreadCount > 0) {
            document.title = `(${unreadCount}) ${this.originalTitle || document.title}`;
        }
    }

    /**
     * Gérer les erreurs
     */
    handleError(error) {
        console.error('WebSocket: Erreur', error);
        this.emit('error', error);
    }

    /**
     * Gérer la fermeture de connexion
     */
    handleClose() {
        console.log('WebSocket: Connexion fermée');
        this.isConnected = false;
        this.stopHeartbeat();
        this.emit('disconnected');
        this.scheduleReconnect();
    }

    /**
     * Planifier la reconnexion
     */
    scheduleReconnect() {
        if (this.reconnectAttempts >= this.maxReconnectAttempts) {
            console.error('WebSocket: Nombre max de tentatives de reconnexion atteint');
            this.emit('reconnect_failed');
            return;
        }

        this.reconnectAttempts++;
        const delay = Math.min(this.reconnectDelay * Math.pow(2, this.reconnectAttempts - 1), 30000);

        console.log(`WebSocket: Reconnexion dans ${delay}ms (tentative ${this.reconnectAttempts}/${this.maxReconnectAttempts})`);

        setTimeout(() => {
            if (!this.isConnected) {
                this.connect();
            }
        }, delay);
    }

    /**
     * Envoyer un message
     */
    send(data) {
        if (this.isConnected && this.ws.readyState === WebSocket.OPEN) {
            this.ws.send(JSON.stringify(data));
        } else {
            // Ajouter à la file d'attente
            this.messageQueue.push(data);
        }
    }

    /**
     * Envoyer les messages en attente
     */
    flushMessageQueue() {
        while (this.messageQueue.length > 0 && this.isConnected) {
            const message = this.messageQueue.shift();
            this.send(message);
        }
    }

    /**
     * Heartbeat pour maintenir la connexion
     */
    startHeartbeat() {
        this.stopHeartbeat();

        this.heartbeatInterval = setInterval(() => {
            if (this.isConnected) {
                this.send({ type: 'ping' });
            }
        }, 30000); // Toutes les 30 secondes
    }

    /**
     * Arrêter le heartbeat
     */
    stopHeartbeat() {
        if (this.heartbeatInterval) {
            clearInterval(this.heartbeatInterval);
            this.heartbeatInterval = null;
        }
    }

    /**
     * Ajouter un listener d'événements
     */
    on(event, callback) {
        if (!this.listeners.has(event)) {
            this.listeners.set(event, []);
        }
        this.listeners.get(event).push(callback);
    }

    /**
     * Retirer un listener
     */
    off(event, callback) {
        if (this.listeners.has(event)) {
            const callbacks = this.listeners.get(event);
            const index = callbacks.indexOf(callback);
            if (index > -1) {
                callbacks.splice(index, 1);
            }
        }
    }

    /**
     * Émettre un événement
     */
    emit(event, data) {
        if (this.listeners.has(event)) {
            this.listeners.get(event).forEach(callback => {
                try {
                    callback(data);
                } catch (error) {
                    console.error(`Erreur dans le listener ${event}:`, error);
                }
            });
        }
    }

    /**
     * Obtenir ou créer le conteneur de toasts
     */
    getOrCreateToastContainer() {
        let container = document.getElementById('helios-notification-container');

        if (!container) {
            container = document.createElement('div');
            container.id = 'helios-notification-container';
            container.className = 'helios-notification-container';
            document.body.appendChild(container);

            // Ajouter les styles si nécessaire
            if (!document.getElementById('helios-notification-styles')) {
                this.injectStyles();
            }
        }

        return container;
    }

    /**
     * Injecter les styles CSS
     */
    injectStyles() {
        const style = document.createElement('style');
        style.id = 'helios-notification-styles';
        style.textContent = `
            .helios-notification-container {
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 99999;
                display: flex;
                flex-direction: column;
                gap: 10px;
                pointer-events: none;
            }

            .helios-notification-toast {
                background: white;
                border-radius: 8px;
                padding: 12px 16px;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                min-width: 300px;
                max-width: 450px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                transform: translateX(400px);
                transition: transform 0.3s ease-in-out, opacity 0.3s ease;
                pointer-events: all;
                border-left: 4px solid;
            }

            .helios-notification-show {
                transform: translateX(0);
            }

            .helios-notification-hide {
                opacity: 0;
                transform: translateX(400px);
            }

            .helios-notification-success {
                border-left-color: #10b981;
            }

            .helios-notification-error {
                border-left-color: #ef4444;
            }

            .helios-notification-warning {
                border-left-color: #f59e0b;
            }

            .helios-notification-info {
                border-left-color: #3b82f6;
            }

            .helios-notification-content {
                display: flex;
                align-items: center;
                gap: 10px;
                flex: 1;
            }

            .helios-notification-icon {
                font-size: 1.5em;
                line-height: 1;
            }

            .helios-notification-message {
                color: #374151;
                font-size: 14px;
                line-height: 1.5;
            }

            .helios-notification-close {
                background: none;
                border: none;
                color: #9ca3af;
                font-size: 20px;
                cursor: pointer;
                padding: 0;
                width: 24px;
                height: 24px;
                display: flex;
                align-items: center;
                justify-content: center;
                transition: color 0.2s;
            }

            .helios-notification-close:hover {
                color: #374151;
            }

            .pulse {
                animation: pulse-animation 1s ease-out;
            }

            @keyframes pulse-animation {
                0% { transform: scale(1); }
                50% { transform: scale(1.2); }
                100% { transform: scale(1); }
            }

            @media (max-width: 640px) {
                .helios-notification-container {
                    left: 10px;
                    right: 10px;
                    top: 10px;
                }

                .helios-notification-toast {
                    min-width: auto;
                    max-width: none;
                }
            }
        `;
        document.head.appendChild(style);
    }

    /**
     * Sauvegarder une notification non lue
     */
    saveUnreadNotification(notification) {
        try {
            const unread = this.getUnreadNotifications();
            unread.unshift({
                ...notification,
                timestamp: Date.now(),
                read: false
            });

            // Limiter le nombre de notifications sauvegardées
            if (unread.length > this.maxHistorySize) {
                unread.length = this.maxHistorySize;
            }

            localStorage.setItem('helios_unread_notifications', JSON.stringify(unread));
        } catch (error) {
            console.error('Erreur sauvegarde notification:', error);
        }
    }

    /**
     * Charger les notifications non lues
     */
    loadUnreadNotifications() {
        try {
            const unread = this.getUnreadNotifications();

            if (unread.length > 0) {
                console.log(`${unread.length} notifications non lues trouvées`);

                // Mettre à jour le badge
                const badges = document.querySelectorAll('.notification-badge, .notif-badge');
                badges.forEach(badge => {
                    badge.textContent = unread.length;
                    badge.style.display = 'flex';
                });
            }
        } catch (error) {
            console.error('Erreur chargement notifications:', error);
        }
    }

    /**
     * Obtenir les notifications non lues
     */
    getUnreadNotifications() {
        try {
            const stored = localStorage.getItem('helios_unread_notifications');
            return stored ? JSON.parse(stored) : [];
        } catch (error) {
            return [];
        }
    }

    /**
     * Obtenir le nombre de notifications non lues
     */
    getUnreadCount() {
        return this.getUnreadNotifications().filter(n => !n.read).length;
    }

    /**
     * Marquer toutes les notifications comme lues
     */
    markAllAsRead() {
        try {
            const unread = this.getUnreadNotifications();
            unread.forEach(n => n.read = true);
            localStorage.setItem('helios_unread_notifications', JSON.stringify(unread));

            // Réinitialiser les badges
            const badges = document.querySelectorAll('.notification-badge, .notif-badge');
            badges.forEach(badge => {
                badge.textContent = '0';
                badge.style.display = 'none';
            });

            // Réinitialiser le titre
            if (this.originalTitle) {
                document.title = this.originalTitle;
            }
        } catch (error) {
            console.error('Erreur marquage notifications:', error);
        }
    }

    /**
     * Ajouter à l'historique
     */
    addToHistory(notification) {
        this.notificationHistory.unshift({
            ...notification,
            timestamp: Date.now()
        });

        if (this.notificationHistory.length > this.maxHistorySize) {
            this.notificationHistory.length = this.maxHistorySize;
        }
    }

    /**
     * Obtenir l'historique
     */
    getHistory() {
        return [...this.notificationHistory];
    }

    /**
     * Demander la permission pour les notifications
     */
    requestNotificationPermission() {
        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission().then(permission => {
                if (permission === 'granted') {
                    console.log('Permission notifications accordée');
                }
            });
        }
    }

    /**
     * Échapper le HTML
     */
    escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, m => map[m]);
    }

    /**
     * Déconnecter proprement
     */
    disconnect() {
        this.stopHeartbeat();

        if (this.ws) {
            this.ws.close();
            this.ws = null;
        }

        this.isConnected = false;
        this.reconnectAttempts = this.maxReconnectAttempts; // Empêcher la reconnexion
    }
}

// Instance globale
window.HeliosNotifications = new WebSocketNotificationService();

// Configuration globale
window.HELIOS_CONFIG = window.HELIOS_CONFIG || {
    WS_URL: 'ws://localhost:8080',
    DEBUG: false
};

// Auto-initialisation si l'utilisateur est connecté
document.addEventListener('DOMContentLoaded', () => {
    // Récupérer les infos utilisateur depuis le DOM ou les variables globales
    const userId = window.HELIOS_USER_ID || document.querySelector('meta[name="user-id"]')?.content;
    const username = window.HELIOS_USERNAME || document.querySelector('meta[name="username"]')?.content;

    if (userId) {
        window.HeliosNotifications.init(userId, username);
    }
});