/**
 * Système de notifications push pour Helios Chat
 */

class ChatNotifications {
    constructor() {
        this.permission = 'default';
        this.isSupported = 'Notification' in window;
        this.isServiceWorkerSupported = 'serviceWorker' in navigator;
        this.init();
    }

    async init() {
        if (!this.isSupported) {

            return;
        }

        // Demander la permission
        await this.requestPermission();

        // Enregistrer le service worker
        if (this.isServiceWorkerSupported) {
            await this.registerServiceWorker();
        }
    }

    async requestPermission() {
        if (this.permission === 'granted') return true;

        try {
            this.permission = await Notification.requestPermission();
            return this.permission === 'granted';
        } catch (error) {

            return false;
        }
    }

    async registerServiceWorker() {
        try {
            const registration = await navigator.serviceWorker.register('/js/sw-notifications.js');

            // Écouter les messages du service worker
            navigator.serviceWorker.addEventListener('message', (event) => {
                if (event.data.type === 'NOTIFICATION_CLICK') {
                    this.handleNotificationClick(event.data.data);
                }
            });

            return registration;
        } catch (error) {

        }
    }

    async showNotification(title, options = {}) {
        if (this.permission !== 'granted') {
            await this.requestPermission();
        }

        if (this.permission !== 'granted') {
            return;
        }

        const defaultOptions = {
            icon: '/img/new-logo-for-pdf.png',
            badge: '/img/new-logo-for-pdf.png',
            tag: 'helios-chat',
            requireInteraction: true,
            actions: [
                {
                    action: 'reply',
                    title: 'Répondre',
                    icon: '/img/reply-icon.png'
                },
                {
                    action: 'mark-read',
                    title: 'Marquer comme lu',
                    icon: '/img/check-icon.png'
                }
            ]
        };

        const finalOptions = { ...defaultOptions, ...options };

        try {
            if (this.isServiceWorkerSupported) {
                const registration = await navigator.serviceWorker.ready;
                await registration.showNotification(title, finalOptions);
            } else {
                new Notification(title, finalOptions);
            }
        } catch (error) {

        }
    }

    handleNotificationClick(data) {
        // Ouvrir la conversation correspondante
        if (data.conversationId) {
            window.focus();
            // Déclencher un événement pour ouvrir la conversation
            window.dispatchEvent(new CustomEvent('openConversation', {
                detail: { conversationId: data.conversationId }
            }));
        }
    }

    // Notification pour nouveau message
    notifyNewMessage(senderName, message, conversationId) {
        let body = message;

        // Gérer les GIFs
        if (message.startsWith('[GIF:') && message.endsWith(']')) {
            body = '🎬 A envoyé un GIF';
        }

        this.showNotification(`💬 ${senderName}`, {
            body: body,
            data: {
                type: 'new-message',
                conversationId: conversationId
            }
        });
    }

    // Notification pour nouvelle conversation
    notifyNewConversation(userName) {
        this.showNotification('💬 Nouvelle conversation', {
            body: `${userName} a démarré une conversation avec vous`,
            data: {
                type: 'new-conversation'
            }
        });
    }
}

// Export global
window.ChatNotifications = ChatNotifications;