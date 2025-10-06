<?php
/**
 * Initialisation du système de notifications WebSocket
 * À inclure dans toutes les vues qui nécessitent les notifications
 */

// Vérifier si l'utilisateur est connecté
if (isset($_SESSION['user_id'])) {
    $notif_user_id = $_SESSION['user_id'];
    $notif_username = $_SESSION['username'] ?? 'User';
?>

<!-- Meta tags pour les notifications -->
<meta name="user-id" content="<?php echo htmlspecialchars($notif_user_id); ?>">
<meta name="username" content="<?php echo htmlspecialchars($notif_username); ?>">

<!-- Script de notifications centralisé -->
<script src="/assets/js/websocket-notifications.js"></script>

<script>
// Configuration spécifique
window.HELIOS_CONFIG = {
    WS_URL: 'ws://localhost:8080',
    DEBUG: false
};

// Variables utilisateur globales
window.HELIOS_USER_ID = '<?php echo $notif_user_id; ?>';
window.HELIOS_USERNAME = '<?php echo htmlspecialchars($notif_username); ?>';

// Initialisation après chargement du DOM
document.addEventListener('DOMContentLoaded', function() {
    // Le service s'initialise automatiquement

    // Ajouter des listeners pour les modules spécifiques si nécessaire
    if (typeof window.HeliosNotifications !== 'undefined') {

        // Listener pour les documents
        window.HeliosNotifications.on('notification_document_uploaded', function(data) {
            // Rafraîchir la liste des documents si on est sur la page documents
            if (typeof loadDocuments === 'function') {
                loadDocuments();
            }
        });

        // Listener pour les CRA
        window.HeliosNotifications.on('notification_cra_validation', function(data) {
            // Rafraîchir les CRA si on est sur la page CRA
            if (typeof refreshCRAList === 'function') {
                refreshCRAList();
            }
        });

        // Listener pour les demandes
        window.HeliosNotifications.on('notification_request_status', function(data) {
            // Rafraîchir les demandes si on est sur la page demandes
            if (typeof loadRequests === 'function') {
                loadRequests();
            }
        });

        // Listener pour les formations
        window.HeliosNotifications.on('notification_formation_reminder', function(data) {
            // Rafraîchir les formations si on est sur la page formations
            if (typeof loadFormations === 'function') {
                loadFormations();
            }
        });

        // Logger les connexions/déconnexions en debug
        if (window.HELIOS_CONFIG.DEBUG) {
            window.HeliosNotifications.on('connected', function(data) {
                console.log('Notifications WebSocket connecté:', data);
            });

            window.HeliosNotifications.on('disconnected', function() {
                console.log('Notifications WebSocket déconnecté');
            });

            window.HeliosNotifications.on('error', function(error) {
                console.error('Erreur WebSocket:', error);
            });
        }
    }
});
</script>

<?php
} // Fin du if isset($_SESSION['user_id'])
?>