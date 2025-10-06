/**
 * Service Worker pour les notifications push Helios Chat
 */

const CACHE_NAME = 'helios-notifications-v1';

// Installation du service worker
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            // Tentative de cache des ressources, ignore les erreurs
            const resources = [
                '/img/new-logo-for-pdf.png',
                '/img/reply-icon.png',
                '/img/check-icon.png'
            ];

            return Promise.allSettled(
                resources.map(url =>
                    cache.add(url).catch(err => {

                        return null;
                    })
                )
            );
        })
    );
    self.skipWaiting();
});

// Activation du service worker
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames.map((cacheName) => {
                    if (cacheName !== CACHE_NAME) {
                        return caches.delete(cacheName);
                    }
                })
            );
        })
    );
    self.clients.claim();
});

// Gestion des clics sur les notifications
self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const data = event.notification.data || {};
    const action = event.action;

    // Gestion des actions
    if (action === 'mark-read') {
        // Marquer comme lu via API
        if (data.conversationId) {
            fetch(`/api/chat?action=mark_as_read&conversation_id=${data.conversationId}`, {
                method: 'POST'
            });
        }
        return;
    }

    // Ouvrir la fenêtre pour répondre ou voir le message
    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            // Chercher une fenêtre existante
            for (let client of clientList) {
                if (client.url.includes('/chat') && 'focus' in client) {
                    client.focus();
                    // Envoyer un message pour ouvrir la conversation
                    client.postMessage({
                        type: 'NOTIFICATION_CLICK',
                        data: data
                    });
                    return;
                }
            }

            // Ouvrir une nouvelle fenêtre si aucune trouvée
            if (clients.openWindow) {
                const url = data.conversationId ?
                    `/chat?conversation=${data.conversationId}` :
                    '/chat';
                return clients.openWindow(url);
            }
        })
    );
});

// Gestion des messages push (pour les futures notifications serveur)
self.addEventListener('push', (event) => {
    if (!event.data) return;

    try {
        const data = event.data.json();

        const options = {
            body: data.body || 'Nouveau message',
            icon: '/img/new-logo-for-pdf.png',
            badge: '/img/new-logo-for-pdf.png',
            tag: 'helios-chat',
            data: data.data || {},
            actions: [
                {
                    action: 'reply',
                    title: 'Répondre'
                },
                {
                    action: 'mark-read',
                    title: 'Marquer comme lu'
                }
            ]
        };

        event.waitUntil(
            self.registration.showNotification(data.title || 'Helios Chat', options)
        );
    } catch (error) {
        // Fallback pour données non-JSON
        event.waitUntil(
            self.registration.showNotification('Helios Chat', {
                body: 'Nouveau message reçu',
                icon: '/img/new-logo-for-pdf.png'
            })
        );
    }
});