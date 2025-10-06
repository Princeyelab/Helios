/**
 * Helper pour les appels API avec nettoyage automatique des warnings PHP
 */

async function fetchJSON(url, options = {}) {
    try {
        const response = await fetch(url, {
            credentials: 'include',
            ...options
        });

        // Récupérer le texte brut
        const text = await response.text();

        // Nettoyer les warnings PHP
        let cleanText = text;
        const jsonStart = Math.max(
            text.indexOf('{'),
            text.indexOf('[')
        );

        if (jsonStart > 0) {

            cleanText = text.substring(jsonStart);
        }

        // Parser le JSON
        return JSON.parse(cleanText);
    } catch (error) {

        throw error;
    }
}

// Export global
window.fetchJSON = fetchJSON;