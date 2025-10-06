<?php
/**
 * Configuration centralisée des sessions - VERSION CORRIGÉE
 * Assure une gestion cohérente des sessions dans toute l'application
 */

// Fonction pour générer un ID de session propre
function generateCleanSessionId() {
    return bin2hex(random_bytes(24)); // 48 caractères hexadécimaux, sans caractères spéciaux
}

// Démarrer la session uniquement si elle n'est pas déjà active
if (session_status() === PHP_SESSION_NONE) {
    // Configuration des cookies de session
    ini_set('session.use_cookies', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_lifetime', 0);
    ini_set('session.cookie_path', '/');
    ini_set('session.cookie_domain', '');
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.use_trans_sid', 0);
    ini_set('session.use_strict_mode', 0); // Important: désactiver le mode strict

    // Si on a un cookie de session, l'utiliser
    if (!empty($_COOKIE['PHPSESSID'])) {
        $sessionId = $_COOKIE['PHPSESSID'];

        // Nettoyer l'ID si nécessaire (enlever virgules, etc.)
        $sessionId = preg_replace('/[^a-zA-Z0-9\-]/', '', $sessionId);

        if (!empty($sessionId)) {
            session_id($sessionId);
        }
    }

    // Démarrer la session
    @session_start();

    // Si l'ID de session contient des caractères problématiques, le régénérer
    $currentId = session_id();
    if (preg_match('/[^a-zA-Z0-9\-]/', $currentId)) {
        // Sauvegarder les données de session
        $sessionData = $_SESSION;

        // Détruire la session actuelle
        session_destroy();

        // Créer un nouvel ID propre
        $newId = generateCleanSessionId();
        session_id($newId);
        session_start();

        // Restaurer les données
        $_SESSION = $sessionData;

        // Forcer le nouveau cookie
        setcookie('PHPSESSID', $newId, 0, '/', '', false, true);
    }
}

// Fonction pour vérifier l'authentification
function isAuthenticated() {
    return isset($_SESSION['user_id']) &&
           isset($_SESSION['authenticated']) &&
           $_SESSION['authenticated'] === true;
}

// Fonction pour obtenir l'ID de l'utilisateur connecté
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

// Fonction pour obtenir le rôle de l'utilisateur
function getCurrentUserRole() {
    return $_SESSION['role'] ?? $_SESSION['user_role'] ?? null;
}

// Fonction pour obtenir le nom de l'utilisateur
function getCurrentUserName() {
    return $_SESSION['user_name'] ?? ($_SESSION['first_name'] . ' ' . $_SESSION['last_name']) ?? 'Utilisateur';
}
?>