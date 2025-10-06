/**
 * Gestionnaire de connexion hybride pour le chat
 * Utilise WebSocket, SSE ou Polling selon disponibilité
 */
class ChatConnection {
    constructor(config) {
        this.config = config;
        this.mode = null;
        this.ws = null;
        this.sse = null;
        this.pollingTimer = null;
        this.lastPollTime = Date.now() / 1000;
        this.reconnectAttempts = 0;
        this.maxReconnectAttempts = config.maxReconnectAttempts || 5;
        this.reconnectDelay = config.reconnectDelay || 3000;
        this.callbacks = {
            onMessage: null,
            onOnlineUsers: null,
            onNotification: null,
            onConnect: null,
            onDisconnect: null
        };

        // Statistiques de connexion
        this.stats = {
            mode: 'none',
            connected: false,
            latency: 0,
            messagesReceived: 0,
            lastActivity: Date.now()
        };

        this.init();
    }

    /**
     * Initialisation - Tente les connexions dans l'ordre de préférence
     */
    async init() {
        console.log('🔌 Initialisation de la connexion chat...');

        // 1. Essayer WebSocket
        if (this.config.WS_ENABLED && this.tryWebSocket()) {
            return;
        }

        // 2. Essayer Server-Sent Events
        if (this.config.SSE_ENABLED && this.trySSE()) {
            return;
        }

        // 3. Fallback sur Long Polling
        console.log('📊 Utilisation du polling comme fallback');
        this.startPolling();
    }

    /**
     * Tenter une connexion WebSocket
     */
    tryWebSocket() {
        try {
            console.log('🚀 Tentative de connexion WebSocket...');

            this.ws = new WebSocket(this.config.WS_URL);

            // Timeout de connexion
            const timeout = setTimeout(() => {
                if (this.ws.readyState !== WebSocket.OPEN) {
                    console.warn('⏱️ WebSocket timeout, passage au fallback');
                    this.ws.close();
                    this.ws = null;
                    this.trySSE() || this.startPolling();
                }
            }, 5000);

            this.ws.onopen = () => {
                clearTimeout(timeout);
                console.log('✅ WebSocket connecté');
                this.mode = 'websocket';
                this.stats.mode = 'websocket';
                this.stats.connected = true;
                this.reconnectAttempts = 0;

                // Authentification
                this.ws.send(JSON.stringify({
                    type: 'auth',
                    userId: this.config.userId,
                    username: this.config.username
                }));

                if (this.callbacks.onConnect) {
                    this.callbacks.onConnect('websocket');
                }
            };

            this.ws.onmessage = (event) => {
                this.handleMessage(JSON.parse(event.data));
                this.stats.messagesReceived++;
                this.stats.lastActivity = Date.now();
            };

            this.ws.onerror = (error) => {
                console.error('❌ Erreur WebSocket:', error);
                clearTimeout(timeout);
            };

            this.ws.onclose = () => {
                console.log('🔌 WebSocket déconnecté');
                this.stats.connected = false;
                clearTimeout(timeout);

                if (this.callbacks.onDisconnect) {
                    this.callbacks.onDisconnect();
                }

                // Tentative de reconnexion
                this.handleReconnect();
            };

            return true;
        } catch (error) {
            console.error('❌ Impossible de créer WebSocket:', error);
            return false;
        }
    }

    /**
     * Tenter une connexion Server-Sent Events
     */
    trySSE() {
        if (!window.EventSource) {
            console.warn('⚠️ SSE non supporté par le navigateur');
            return false;
        }

        try {
            console.log('📡 Tentative de connexion SSE...');

            this.sse = new EventSource('/api/sse/stream');

            this.sse.onopen = () => {
                console.log('✅ SSE connecté');
                this.mode = 'sse';
                this.stats.mode = 'sse';
                this.stats.connected = true;
                this.reconnectAttempts = 0;

                if (this.callbacks.onConnect) {
                    this.callbacks.onConnect('sse');
                }
            };

            this.sse.addEventListener('message', (event) => {
                this.handleMessage({
                    type: 'message',
                    data: JSON.parse(event.data)
                });
                this.stats.messagesReceived++;
                this.stats.lastActivity = Date.now();
            });

            this.sse.addEventListener('online_users', (event) => {
                this.handleMessage({
                    type: 'online_users',
                    ...JSON.parse(event.data)
                });
            });

            this.sse.addEventListener('notification', (event) => {
                this.handleMessage({
                    type: 'notification',
                    ...JSON.parse(event.data)
                });
            });

            this.sse.addEventListener('heartbeat', (event) => {
                this.stats.lastActivity = Date.now();
            });

            this.sse.onerror = (error) => {
                console.error('❌ Erreur SSE:', error);
                this.stats.connected = false;

                if (this.callbacks.onDisconnect) {
                    this.callbacks.onDisconnect();
                }

                // Fallback sur polling
                if (this.sse.readyState === EventSource.CLOSED) {
                    this.sse = null;
                    this.startPolling();
                }
            };

            return true;
        } catch (error) {
            console.error('❌ Impossible de créer SSE:', error);
            return false;
        }
    }

    /**
     * Démarrer le Long Polling intelligent
     */
    startPolling() {
        console.log('🔄 Démarrage du polling intelligent');

        this.mode = 'polling';
        this.stats.mode = 'polling';
        this.stats.connected = true;

        if (this.callbacks.onConnect) {
            this.callbacks.onConnect('polling');
        }

        this.poll();
    }

    /**
     * Effectuer une requête de polling
     */
    async poll() {
        if (this.mode !== 'polling') return;

        try {
            const response = await fetch('/api/sse/poll', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `last_check=${this.lastPollTime}`
            });

            if (!response.ok) throw new Error('Erreur polling');

            const data = await response.json();

            if (data.success) {
                // Traiter les nouveaux messages
                if (data.data.messages && data.data.messages.length > 0) {
                    data.data.messages.forEach(msg => {
                        this.handleMessage({
                            type: 'message',
                            ...msg
                        });
                    });
                }

                // Mettre à jour les utilisateurs en ligne
                if (data.data.online_users) {
                    this.handleMessage({
                        type: 'online_users',
                        users: data.data.online_users
                    });
                }

                this.lastPollTime = data.data.timestamp;
                this.stats.messagesReceived += data.data.messages ? data.data.messages.length : 0;
                this.stats.lastActivity = Date.now();
            }

            // Délai adaptatif : plus court s'il y a de l'activité
            const delay = data.data.messages && data.data.messages.length > 0 ? 1000 : 3000;

            this.pollingTimer = setTimeout(() => this.poll(), delay);

        } catch (error) {
            console.error('❌ Erreur polling:', error);

            // Réessayer après un délai plus long
            this.pollingTimer = setTimeout(() => this.poll(), 5000);
        }
    }

    /**
     * Gérer les messages entrants
     */
    handleMessage(data) {
        switch (data.type) {
            case 'message':
                if (this.callbacks.onMessage) {
                    this.callbacks.onMessage(data);
                }
                break;

            case 'online_users':
                if (this.callbacks.onOnlineUsers) {
                    this.callbacks.onOnlineUsers(data.users || []);
                }
                break;

            case 'notification':
                if (this.callbacks.onNotification) {
                    this.callbacks.onNotification(data);
                }
                break;

            case 'connected':
                console.log('✅ Connexion confirmée:', data.message);
                break;
        }
    }

    /**
     * Gérer la reconnexion automatique
     */
    handleReconnect() {
        if (this.reconnectAttempts >= this.maxReconnectAttempts) {
            console.warn('⚠️ Max tentatives atteintes, passage au polling');
            this.startPolling();
            return;
        }

        this.reconnectAttempts++;
        const delay = this.reconnectDelay * Math.pow(2, this.reconnectAttempts - 1);

        console.log(`🔄 Reconnexion dans ${delay/1000}s (tentative ${this.reconnectAttempts}/${this.maxReconnectAttempts})`);

        setTimeout(() => {
            this.init();
        }, delay);
    }

    /**
     * Envoyer un message
     */
    send(data) {
        switch (this.mode) {
            case 'websocket':
                if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                    this.ws.send(JSON.stringify(data));
                    return true;
                }
                break;

            case 'sse':
            case 'polling':
                // Pour SSE et polling, utiliser une requête AJAX
                fetch('/api/chat/sendMessage', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: new URLSearchParams(data)
                });
                return true;
        }

        return false;
    }

    /**
     * Définir un callback
     */
    on(event, callback) {
        const eventMap = {
            'message': 'onMessage',
            'online': 'onOnlineUsers',
            'notification': 'onNotification',
            'connect': 'onConnect',
            'disconnect': 'onDisconnect'
        };

        if (eventMap[event]) {
            this.callbacks[eventMap[event]] = callback;
        }
    }

    /**
     * Obtenir les statistiques
     */
    getStats() {
        return {
            ...this.stats,
            latency: this.mode === 'websocket' ? this.calculateLatency() : 0
        };
    }

    /**
     * Calculer la latence (pour WebSocket)
     */
    calculateLatency() {
        if (!this.ws || this.ws.readyState !== WebSocket.OPEN) return 0;

        const start = Date.now();
        this.ws.send(JSON.stringify({type: 'ping'}));

        // Simuler une latence basée sur l'activité
        return Date.now() - this.stats.lastActivity < 1000 ? 50 : 150;
    }

    /**
     * Fermer la connexion
     */
    close() {
        console.log('🔌 Fermeture de la connexion...');

        if (this.ws) {
            this.ws.close();
            this.ws = null;
        }

        if (this.sse) {
            this.sse.close();
            this.sse = null;
        }

        if (this.pollingTimer) {
            clearTimeout(this.pollingTimer);
            this.pollingTimer = null;
        }

        this.mode = null;
        this.stats.connected = false;
    }

    /**
     * Redémarrer la connexion
     */
    restart() {
        this.close();
        this.reconnectAttempts = 0;
        this.init();
    }
}

// Export pour utilisation
if (typeof module !== 'undefined' && module.exports) {
    module.exports = ChatConnection;
}