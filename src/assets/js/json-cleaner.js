/**
 * Nettoie une réponse JSON des warnings PHP
 */
function cleanJsonResponse(text) {
    // Trouver le début du JSON (première accolade ou crochet)
    const jsonStart = Math.max(
        text.indexOf('{'),
        text.indexOf('[')
    );

    if (jsonStart > 0) {

        return text.substring(jsonStart);
    }

    return text;
}

// Exporter pour utilisation globale
window.cleanJsonResponse = cleanJsonResponse;