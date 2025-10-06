<?php
/**
 * POINT D'ENTRÉE PRINCIPAL SIMPLIFIÉ
 * Tout passe par le dispatcher
 */

// Charger la configuration d'environnement
require_once __DIR__ . '/config/environment.php';
// Charger les helpers
require_once __DIR__ . '/helpers.php';

// Configuration de base
session_start();
error_reporting(APP_DEBUG ? E_ALL : 0);
ini_set('display_errors', APP_DEBUG ? 1 : 0);

// Headers de sécurité
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');

// Obtenir la route demandée
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
// Enlever le préfixe du chemin si nécessaire
if (defined('BASE_PATH') && strpos($requestUri, BASE_PATH) === 0) {
    $requestUri = substr($requestUri, strlen(BASE_PATH));
}
$route = strtok($requestUri, '?');
$method = $_SERVER['REQUEST_METHOD'];

// Servir les fichiers statiques des assets
if (preg_match('/\.(js|css|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot)$/', $route)) {
    // Chercher dans assets d'abord, puis public
    $paths = [
        __DIR__ . '/assets' . $route,
        __DIR__ . '/public' . $route,
        __DIR__ . $route
    ];

    foreach ($paths as $filePath) {
        if (file_exists($filePath) && is_file($filePath)) {
            $mimeTypes = [
                'js' => 'application/javascript',
                'css' => 'text/css',
                'png' => 'image/png',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
                'ico' => 'image/x-icon',
                'svg' => 'image/svg+xml',
                'woff' => 'font/woff',
                'woff2' => 'font/woff2',
                'ttf' => 'font/ttf',
                'eot' => 'application/vnd.ms-fontobject'
            ];

            $ext = pathinfo($filePath, PATHINFO_EXTENSION);
            $mimeType = $mimeTypes[$ext] ?? 'application/octet-stream';

            header("Content-Type: $mimeType");
            header('Cache-Control: public, max-age=3600');
            readfile($filePath);
            exit;
        }
    }
}

// ===== TOUTES LES REQUÊTES API PASSENT PAR LE DISPATCHER =====
if (strpos($route, '/api/') === 0) {
    require_once __DIR__ . '/dispatcher.php';
    exit;
}

// Vérifier l'authentification (sauf pour login)
if (!isset($_SESSION['authenticated']) && $route !== '/login') {
    // Rediriger vers la page de login
    header('Location: ' . BASE_PATH . '/login');
    exit;
}

// Router simple vers les vues
switch ($route) {
    case '/':
        // Page d'accueil principale - Dashboard
        showView('dashboard');
        break;

    case '/dashboard':
        showView('dashboard');
        break;

    case '/users':
        showView('users');
        break;

    case '/clients':
        showView('clients');
        break;

    case '/cra':
    case '/timesheets':
        showView('cra');
        break;

    case '/documents':
        // Charger la vue appropriée selon le rôle
        if ($_SESSION['user_role'] === 'admin') {
            showView('documents');
        } else {
            showView('documents-employee');
        }
        break;

    case '/chat':
        showView('chat');
        break;

    case '/chat-enhanced':
        showView('chat-enhanced');
        break;

    case '/requests':
        showView('requests');
        break;

    case '/profile':
        showView('profile');
        break;

    case '/formations':
        showView('formations');
        break;

    case '/organigramme':
        showView('organigramme');
        break;

    case '/primes':
        showView('primes');
        break;

    case '/presence':
        showView('presence');
        break;

    case '/company-settings':
        // Vérifier que l'utilisateur est admin
        if ($_SESSION['user_role'] !== 'admin') {
            redirect('dashboard');
            exit;
        }
        showView('company-settings');
        break;

    case '/cra-viewer':
        // Vérifier que l'utilisateur est admin
        if ($_SESSION['user_role'] !== 'admin') {
            redirect('dashboard');
            exit;
        }
        showView('cra-viewer');
        break;

    case '/login':
        showLogin();
        break;

    case '/logout':
        session_destroy();
        redirect('login');
        exit;

    default:
        show404();
        break;
}

/**
 * Afficher une vue avec le layout
 */
function showView($viewName) {
    $viewFile = __DIR__ . '/Views/' . $viewName . '.phtml';
    if (!file_exists($viewFile)) {
        show404();
        return;
    }

    // Inclure directement la vue sans layout complexe
    include $viewFile;
}

/**
 * Afficher la page de login
 */
function showLogin() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Charger la BDD et le controller
        require_once __DIR__ . '/config/database.php';
        $db = getDB();

        if (!$db) {
            header('Location: /login?error=db');
            exit;
        }

        require_once __DIR__ . '/Models/User.php';
        require_once __DIR__ . '/Controllers/UserController.php';
        $controller = new Controllers\UserController($db);

        // Authentifier
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            header('Location: /login?error=empty');
            exit;
        }

        $result = $controller->login($email, $password);

        if ($result['success']) {
            redirect('dashboard');
            exit;
        } else {
            header('Location: /login?error=invalid');
            exit;
        }
    }

    // Afficher le formulaire
    include __DIR__ . '/Views/login.phtml';
}

/**
 * Page 404
 */
function show404() {
    http_response_code(404);
    echo '<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - Page non trouvée</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container-fluid vh-100 d-flex align-items-center justify-content-center">
        <div class="text-center">
            <h1 class="display-1">404</h1>
            <p class="fs-3">Page non trouvée</p>
            <a href="/dashboard" class="btn btn-primary">Retour au tableau de bord</a>
        </div>
    </div>
</body>
</html>';
    exit;
}