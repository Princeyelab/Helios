/**
 * Client API global avec gestion automatique des sessions
 * Toutes les requêtes API doivent passer par ce client
 */

window.apiClient = {
    /**
     * Configuration par défaut pour toutes les requêtes
     */
    defaultOptions: {
        credentials: 'same-origin', // Toujours envoyer les cookies
        headers: {
            'Accept': 'application/json'
        }
    },

    /**
     * Effectuer une requête GET
     */
    async get(url, options = {}) {
        return this.request(url, {
            ...options,
            method: 'GET'
        });
    },

    /**
     * Effectuer une requête POST
     */
    async post(url, data = {}, options = {}) {
        return this.request(url, {
            ...options,
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                ...options.headers
            },
            body: JSON.stringify(data)
        });
    },

    /**
     * Effectuer une requête POST avec FormData
     */
    async postForm(url, data = {}, options = {}) {
        const formData = new URLSearchParams();
        for (const [key, value] of Object.entries(data)) {
            formData.append(key, value);
        }

        return this.request(url, {
            ...options,
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                ...options.headers
            },
            body: formData
        });
    },

    /**
     * Effectuer une requête PUT
     */
    async put(url, data = {}, options = {}) {
        return this.request(url, {
            ...options,
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                ...options.headers
            },
            body: JSON.stringify(data)
        });
    },

    /**
     * Effectuer une requête DELETE
     */
    async delete(url, options = {}) {
        return this.request(url, {
            ...options,
            method: 'DELETE'
        });
    },

    /**
     * Méthode de base pour toutes les requêtes
     */
    async request(url, options = {}) {
        // Fusionner avec les options par défaut
        const finalOptions = {
            ...this.defaultOptions,
            ...options,
            headers: {
                ...this.defaultOptions.headers,
                ...options.headers
            }
        };

        try {
            const response = await fetch(url, finalOptions);

            // Vérifier si la réponse est JSON
            const contentType = response.headers.get('content-type');
            if (contentType && contentType.includes('application/json')) {
                const data = await response.json();

                // Gérer la redirection pour authentification
                if (data.redirect === '/login' || data.error === 'Unauthorized') {
                    window.location.href = '/login';
                    return data;
                }

                return data;
            }

            // Si ce n'est pas du JSON, retourner la réponse brute
            return response;
        } catch (error) {
            console.error('API Error:', error);
            throw error;
        }
    }
};

// Créer des alias globaux pour faciliter l'utilisation
window.$api = window.apiClient;
window.$get = (url, options) => window.apiClient.get(url, options);
window.$post = (url, data, options) => window.apiClient.post(url, data, options);
window.$postForm = (url, data, options) => window.apiClient.postForm(url, data, options);
window.$put = (url, data, options) => window.apiClient.put(url, data, options);
window.$delete = (url, options) => window.apiClient.delete(url, options);