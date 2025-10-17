<?php
/**
 * DISPATCHER COMPLET AVEC TOUS LES MODULES CONNECT
 * Point d'entrée unique pour toutes les API
 */

// Charger la configuration d'environnement en premier
require_once __DIR__ . '/config/environment.php';

// Configuration de base
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Connexion DB
require_once __DIR__ . '/config/database.php';
$db = null;
try {
    $db = getDB();
} catch (Exception $e) {
    // Si la DB n'est pas disponible, on continue avec $db = null
    error_log("Database not available: " . $e->getMessage());
}

// Autoloader
spl_autoload_register(function ($class) {
    $file = __DIR__ . '/' . str_replace('\\', '/', $class) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Headers pour les API avec encodage UTF-8
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');

// Forcer l'encodage UTF-8 pour PHP (si mbstring est disponible)
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
    mb_http_output('UTF-8');
}

// Parser la requête
$uri = $_SERVER['REQUEST_URI'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($uri, PHP_URL_PATH);

// Enlever le préfixe du chemin si nécessaire (BASE_PATH)
if (defined('BASE_PATH') && strpos($path, BASE_PATH) === 0) {
    $path = substr($path, strlen(BASE_PATH));
}

$path = str_replace(['/api/', '/dispatcher.php'], '', $path);
$path = trim($path, '/');

// Extraire module et action
$parts = explode('/', $path);
$module = $parts[0] ?? '';
$action = $parts[1] ?? $_POST['action'] ?? $_GET['action'] ?? 'list';
$id = $parts[2] ?? $_POST['id'] ?? $_GET['id'] ?? null;

// Log pour debug
error_log("DISPATCHER: $method $module/$action ($id)");

// Vérifier l'authentification (sauf pour auth)
if ($module !== 'auth' && $module !== 'login') {
    if (!isset($_SESSION['authenticated']) || !$_SESSION['authenticated']) {
        http_response_code(401);
        die(json_encode(['success' => false, 'error' => 'Non authentifié'], JSON_UNESCAPED_UNICODE));
    }
}

// Router vers le bon controller
try {
    $response = [];

    switch ($module) {
        // ========== AUTH ==========
        case 'auth':
        case 'login':
            $controller = new Controllers\UserController($db);
            if ($action === 'login') {
                $response = $controller->login($_POST['email'] ?? '', $_POST['password'] ?? '');
            } else if ($action === 'logout') {
                $response = $controller->logout();
            } else if ($action === 'register') {
                $response = $controller->register($_POST);
            } else if ($action === 'forgotPassword') {
                $response = $controller->forgotPassword($_POST['email'] ?? '');
            }
            break;

        // ========== USERS ==========
        case 'users':
            $controller = new Controllers\UserController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list($_GET);
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    // Support pour user_id en POST (utilisé par le module users)
                    $userId = $_POST['user_id'] ?? $id;
                    $response = $controller->delete($userId);
                    break;
                case 'stats':
                    $response = $controller->stats();
                    break;
                case 'profile':
                    $response = $controller->getProfile($_SESSION['user_id']);
                    break;
                case 'updateProfile':
                    $response = $controller->updateProfile($_SESSION['user_id'], $_POST);
                    break;
                case 'impersonate':
                    $response = $controller->impersonate($_POST['user_id'] ?? 0);
                    break;
                case 'stopImpersonate':
                    $response = $controller->stopImpersonation();
                    break;
                case 'myInfo':
                    // Récupérer les infos de l'utilisateur actuel
                    $response = $controller->get($_SESSION['user_id']);
                    break;
                case 'update-field':
                    // Mise à jour d'un champ spécifique (inline editing)
                    $userId = $_POST['user_id'] ?? 0;
                    $field = array_keys($_POST)[1] ?? ''; // Le deuxième élément après user_id
                    $value = $_POST[$field] ?? '';
                    $response = $controller->updateField($userId, $field, $value);
                    break;
                case 'export':
                    // Export CSV - pas de JSON response, téléchargement direct
                    $controller->export();
                    exit; // Important pour ne pas ajouter de JSON après le CSV
            }
            break;

        // ========== PROFILE ==========
        case 'profile':
            require_once __DIR__ . '/Controllers/ProfileController.php';
            $controller = new Controllers\ProfileController();
            switch ($action) {
                case 'get':
                    $response = $controller->getProfile();
                    break;
                case 'update':
                    $response = $controller->updateField();
                    break;
                case 'uploadPhoto':
                    $response = $controller->uploadPhoto();
                    break;
                case 'addSkill':
                    $response = $controller->addSkill();
                    break;
                case 'removeSkill':
                    $response = $controller->removeSkill();
                    break;
                case 'addLanguage':
                    $response = $controller->addLanguage();
                    break;
                case 'addCertification':
                    $response = $controller->addCertification();
                    break;
                case 'removeCertification':
                    $response = $controller->removeCertification();
                    break;
                case 'uploadDocument':
                    $response = $controller->uploadDocument();
                    break;
                case 'viewDocument':
                    $response = $controller->viewDocument();
                    break;
                case 'changePassword':
                    $response = $controller->changePassword();
                    break;
                case 'updateNotifications':
                    $response = $controller->updateNotifications();
                    break;
                case 'getNotifications':
                    $response = $controller->getNotifications();
                    break;
                case 'exportData':
                    $response = $controller->exportData();
                    break;
                case 'downloadData':
                    $response = $controller->exportData();
                    break;
                case 'getSkillStats':
                    $response = $controller->getSkillStats();
                    break;
                case 'searchProfiles':
                    $response = $controller->searchProfiles();
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action non reconnue'];
            }
            break;

        // ========== CLIENTS ==========
        case 'clients':
            $controller = new Controllers\ClientController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'consultants':
                    $response = $controller->consultants($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
            }
            break;

        // ========== CRA / TIMESHEETS ==========
        case 'cra':
        case 'timesheets':
            $controller = new Controllers\CRAController($db);
            switch ($action) {
                case 'getConsultants':
                    $period = $_POST['period'] ?? $_GET['period'] ?? null;
                    $response = $controller->getConsultants($period);
                    break;
                case 'getMyCRAs':
                    $response = $controller->getMyCRAs($_POST['period'] ?? null);
                    break;
                case 'saveCRA':
                    $response = $controller->saveCRA(
                        $_POST['date'] ?? '',
                        $_POST['type'] ?? 0,
                        $_POST['period'] ?? null
                    );
                    break;
                case 'updateConsultant':
                    $response = $controller->updateConsultantField(
                        $_POST['consultantId'] ?? 0,
                        $_POST['field'] ?? '',
                        $_POST['value'] ?? '',
                        $_POST['period'] ?? null
                    );
                    break;
                case 'getCraData':
                    $response = $controller->getCraData($_POST['period'] ?? null);
                    break;
                case 'updateWorkingDays':
                    $response = $controller->updateWorkingDays(
                        $_POST['consultantId'] ?? 0,
                        $_POST['days'] ?? 0,
                        $_POST['period'] ?? null
                    );
                    break;
                case 'fillWorkingDays':
                    $response = $controller->fillWorkingDays(
                        $_POST['period'] ?? null,
                        $_POST['days'] ?? 18
                    );
                    break;
                case 'updateTJM':
                    $response = $controller->updateTJM(
                        $_POST['consultantId'] ?? 0,
                        $_POST['tjm'] ?? 0
                    );
                    break;
                case 'saveCra':
                    $response = $controller->saveCRA(
                        $_POST['date'] ?? '',
                        $_POST['type'] ?? 0,
                        $_POST['period'] ?? null
                    );
                    break;
                case 'updateConsultantField':
                    $consultantId = $_POST['consultantId'] ?? 0;
                    $field = $_POST['field'] ?? '';
                    $value = $_POST['value'] ?? '';
                    $period = $_POST['period'] ?? null;

                    switch($field) {
                        case 'days':
                            $response = $controller->updateWorkingDays($consultantId, $value, $period);
                            break;
                        case 'tjm':
                            $response = $controller->updateTJM($consultantId, $value);
                            break;
                        case 'retenue':
                            $response = $controller->updateRetenue($consultantId, $value, $period);
                            break;
                        case 'reference':
                            $response = $controller->updateReference($consultantId, $value);
                            break;
                        case 'projet':
                            $response = $controller->updateProject($consultantId, $value);
                            break;
                        case 'salary':
                            $response = $controller->updateSalary($consultantId, $value);
                            break;
                        default:
                            $response = ['success' => false, 'error' => 'Field not recognized'];
                    }
                    break;
                case 'assignDefaultDays':
                    $response = $controller->fillWorkingDays(
                        $_POST['period'] ?? null,
                        $_POST['days'] ?? 18
                    );
                    break;
                case 'getInvoiceData':
                    // Récupérer les données pour la modal de facture
                    $response = $controller->getInvoiceData();
                    break;
                case 'generateInvoice':
                    // Génération de facture individuelle (GET request, ouverture directe)
                    $controller->generateInvoice();
                    exit; // Pas de JSON response, PDF direct
                case 'generateTestInvoice':
                    // Génération d'une facture de test avec les paramètres société
                    $controller->generateTestInvoice();
                    exit; // Pas de JSON response, PDF direct
                case 'generateAllInvoices':
                    // Génération de toutes les factures (GET request)
                    $controller->generateAllInvoices();
                    exit; // Pas de JSON response, PDF direct
                case 'generateBulkInvoicesZip':
                    // Générer un ZIP avec les factures sélectionnées
                    $controller->generateBulkInvoicesZip();
                    exit; // Pas de JSON response, ZIP direct
                case 'listInvoices':
                    // Liste les factures sauvegardées
                    $response = $controller->listInvoices();
                    break;
                case 'deleteInvoice':
                    // Supprimer une facture
                    $response = $controller->deleteInvoice();
                    break;
                case 'getMassesSalariales':
                    $response = $controller->getMassesSalariales();
                    break;
                default:
                    $response = $controller->getCraData($_POST['period'] ?? null);
            }
            break;

        // ========== DASHBOARD ==========
        case 'dashboard':
            $controller = new Controllers\DashboardController($db);
            switch ($action) {
                case 'sync-intercontrats':
                    try {
                        // Vérifier si contractType existe
                        $stmt = $db->prepare("SHOW COLUMNS FROM users LIKE 'contractType'");
                        $stmt->execute();
                        if (!$stmt->fetch()) {
                            $db->exec("ALTER TABLE users ADD COLUMN contractType VARCHAR(50) DEFAULT 'CDI'");
                        }

                        // Mettre à jour les alternants
                        $db->exec("UPDATE users SET contractType = 'Alternance', position = 'Alternant', assignmentId = 1 WHERE (first_name = 'Rayan' AND last_name = 'BAKHOUCHE') OR (first_name = 'Anis' AND last_name = 'BELKASSEM')");

                        // Mettre à jour les intercontrats
                        $db->exec("UPDATE users SET assignmentId = NULL, contractType = 'CDI' WHERE (first_name = 'Rémi' AND last_name = 'MARTINEZ') OR (first_name = 'Kantharuban' AND last_name = 'NESARATNAM') OR (first_name = 'Billel' AND last_name = 'SAHOULI')");

                        $response = ['success' => true, 'message' => 'Synchronisation effectuée'];
                    } catch (Exception $e) {
                        $response = ['success' => false, 'error' => $e->getMessage()];
                    }
                    break;
                case 'kpis':
                    $kpisData = $controller->getKPIs($_POST['period'] ?? null);
                    // Adapter le format pour l'API frontend
                    if ($kpisData['success']) {
                        $response = [
                            'success' => true,
                            'data' => $kpisData['kpis']
                        ];
                    } else {
                        $response = $kpisData;
                    }
                    break;

                case 'top-rentables':
                    $response = $controller->getTopRentables($_POST['period'] ?? null);
                    break;

                case 'intercontrats':
                    $response = $controller->getInterContrats();
                    break;

                case 'evolution-ca':
                    // Utiliser les données du modèle Dashboard
                    $model = new Models\Dashboard($db);
                    $evolutionData = $model->getEvolutionCA(6);
                    $response = [
                        'success' => true,
                        'data' => $evolutionData
                    ];
                    break;

                case 'repartition-clients':
                    // Récupérer la répartition des consultants par client depuis la vraie table clients
                    try {
                        $stmt = $db->prepare("
                            SELECT
                                COALESCE(c.name, 'Non assigné') as client_name,
                                COUNT(u.id) as consultant_count
                            FROM users u
                            LEFT JOIN clients c ON u.assignmentId = c.id
                            WHERE u.status = 'active'
                                AND u.role IN ('consultant', 'employee', 'user')
                                AND (u.position IS NULL OR u.position NOT LIKE '%alternant%')
                            GROUP BY u.assignmentId, c.name
                            HAVING consultant_count > 0
                            ORDER BY consultant_count DESC
                        ");
                        $stmt->execute();
                        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

                        $response = ['success' => true, 'data' => $data];
                    } catch (Exception $e) {
                        $response = ['success' => false, 'error' => 'Erreur lors de la récupération des données: ' . $e->getMessage()];
                    }
                    break;

                default:
                    $response = ['success' => false, 'error' => 'Action non reconnue'];
            }
            break;

        // ========== ARTICLES / BLOG ==========
        case 'articles':
        case 'blog':
            $controller = new Controllers\ArticleController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
                case 'categories':
                    $response = $controller->getCategories();
                    break;
            }
            break;


        // ========== FORMATIONS ==========
        case 'formations':
            $controller = new Controllers\FormationController($db);
            switch ($action) {
                case 'types':
                case 'categories':
                    $response = $controller->getCategories();
                    break;
                case 'list':
                    $response = $controller->getFormations();
                    break;
                case 'get':
                    $response = $controller->getFormation($id);
                    break;
                case 'create':
                    $response = $controller->createFormation();
                    break;
                case 'update':
                    $response = $controller->updateFormation($id);
                    break;
                case 'enroll':
                    $response = $controller->enrollFormation($id);
                    break;
                case 'cancel-enrollment':
                    $response = $controller->cancelEnrollment($id);
                    break;
                case 'review-enrollment':
                    $response = $controller->reviewEnrollment($id);
                    break;
                case 'user-enrollments':
                    $response = $controller->getUserEnrollments();
                    break;
                case 'pending-approvals':
                    $response = $controller->getPendingApprovals();
                    break;
                case 'complete':
                    $response = $controller->completeFormation();
                    break;
                case 'add-feedback':
                    $response = $controller->addFeedback();
                    break;
                case 'stats':
                    $response = $controller->getStats();
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action non reconnue'];
            }
            break;

        // ========== COMPANY SETTINGS ==========
        case 'company-settings':
            $controller = new Controllers\CompanySettingsController($db);
            switch ($action) {
                case 'get':
                case 'list':
                    $response = $controller->getSettings();
                    break;
                case 'update':
                case 'save':
                    $response = $controller->updateSettings();
                    break;
                case 'upload-logo':
                case 'uploadLogo':
                    $response = $controller->uploadLogo();
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action non reconnue'];
            }
            break;

        // ========== ORGANIGRAMME ==========
        case 'organigramme':
            $controller = new Controllers\OrganigrammeController($db);
            switch ($action) {
                case 'save':
                case 'saveStructure':
                    $response = $controller->saveStructure();
                    break;
                case 'load':
                case 'structure':
                case 'getStructure':
                    $response = $controller->getStructure();
                    break;
                case 'stats':
                case 'statistics':
                    $response = $controller->getStats();
                    break;
                case 'employees':
                    $response = $controller->getEmployees();
                    break;
                case 'levels':
                    if ($method === 'GET') {
                        $response = $controller->getLevels();
                    } elseif ($method === 'POST') {
                        $response = $controller->createLevel();
                    } elseif ($method === 'PUT' && $id) {
                        $response = $controller->updateLevel($id);
                    } elseif ($method === 'DELETE' && $id) {
                        $response = $controller->deleteLevel($id);
                    } else {
                        $response = ['success' => false, 'error' => 'Méthode non supportée pour levels'];
                    }
                    break;
                case 'history':
                    $response = $controller->getHistory();
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action non reconnue'];
            }
            break;

        // ========== BONUS / PRIMES ==========
        case 'bonus':
        case 'primes':
            $controller = new Controllers\PrimeController($db);
            switch ($action) {
                case 'types':
                    $response = $controller->getPrimeTypes();
                    break;
                case 'list':
                    $response = $controller->getPrimes();
                    break;
                case 'get':
                    $response = $controller->getPrime($id);
                    break;
                case 'create':
                    $response = $controller->createPrime();
                    break;
                case 'update':
                    $response = $controller->updatePrime($id);
                    break;
                case 'submit':
                    $response = $controller->submitPrime($id);
                    break;
                case 'approve':
                    $response = $controller->approvePrime($id);
                    break;
                case 'reject':
                    $response = $controller->rejectPrime($id);
                    break;
                case 'pay':
                    $response = $controller->payPrime($id);
                    break;
                case 'cancel':
                    $response = $controller->cancelPrime($id);
                    break;
                case 'calculate':
                    $response = $controller->calculateAmount();
                    break;
                case 'objectives':
                    $response = $controller->getObjectives();
                    break;
                case 'update-objective':
                    $response = $controller->updateObjective($id);
                    break;
                case 'stats':
                    $response = $controller->getStats();
                    break;
                case 'user-primes':
                    $response = $controller->getUserPrimes();
                    break;
                case 'budget':
                    $response = $controller->getBudget();
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action non reconnue'];
            }
            break;

        // ========== CHAT / MESSAGERIE ==========
        // Server-Sent Events pour chat temps réel
        case 'sse':
            require_once __DIR__ . '/Controllers/SseController.php';
            $controller = new Controllers\SseController($db);

            switch ($action) {
                case 'stream':
                    // Pour SSE, pas de JSON response
                    $controller->stream();
                    exit;

                case 'poll':
                    $response = $controller->poll();
                    break;

                default:
                    $response = ['success' => false, 'error' => 'Action SSE inconnue'];
            }
            break;

        case 'chat':
        case 'messages':
            $controller = new Controllers\ChatController($db);
            switch ($action) {
                case 'conversations':
                case 'list':
                    $response = $controller->getConversations();
                    break;
                case 'messages':
                case 'getMessages':
                    $chatId = $_POST['chatId'] ?? $_GET['chatId'] ?? null;
                    $response = $controller->getMessages($chatId);
                    break;
                case 'send':
                case 'sendMessage':
                    $response = $controller->sendMessage();
                    break;
                case 'create':
                case 'createConversation':
                    $userId = $_POST['userId'] ?? $_POST['targetUserId'] ?? 0;
                    $participantIds = $_POST['participantIds'] ?? [];
                    $name = $_POST['name'] ?? null;
                    $response = $controller->createConversation($_SESSION['user_id'], $userId, $participantIds, $name);
                    break;
                case 'users':
                case 'getUsers':
                    $response = $controller->getUsers();
                    break;
                case 'markAsRead':
                    $conversationId = $_POST['conversationId'] ?? null;
                    $response = $controller->markAsRead($conversationId);
                    break;
                case 'search':
                case 'searchUsers':
                    $query = $_POST['query'] ?? $_GET['query'] ?? '';
                    $response = $controller->searchUsers($query);
                    break;
                case 'delete':
                case 'deleteMessage':
                    // Passer le messageId comme paramètre POST pour le contrôleur
                    $_POST['message_id'] = $_POST['messageId'] ?? $_POST['message_id'] ?? $id;
                    $response = $controller->deleteMessage();
                    break;
                case 'sendTypingNotification':
                    $response = $controller->sendTypingNotification();
                    break;
                case 'sendPresenceNotification':
                    $status = $_POST['status'] ?? 'online';
                    $response = $controller->sendPresenceNotification($status);
                    break;
                case 'getConversations':
                    $response = $controller->getConversations();
                    break;
                case 'getChatMessages':
                    $response = $controller->getChatMessages();
                    break;
                case 'editMessage':
                    $response = $controller->editMessage();
                    break;
                case 'deleteChat':
                    $response = $controller->deleteChat();
                    break;
                case 'uploadFile':
                    $response = $controller->uploadFile();
                    break;
                case 'getOrCreatePrivateChat':
                    $response = $controller->getOrCreatePrivateChat();
                    break;
                case 'createChat':
                    $response = $controller->createChat();
                    break;
                case 'setTypingStatus':
                    $response = $controller->setTypingStatus();
                    break;
                case 'getTypingUsers':
                    $response = $controller->getTypingUsers();
                    break;
                case 'getChatMembers':
                    $response = $controller->getChatMembers();
                    break;
                case 'leaveChat':
                    $response = $controller->leaveChat();
                    break;
                case 'getUnreadCount':
                    $response = $controller->getUnreadCount();
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action inconnue'];
                    break;
            }
            break;

        // ========== NOTIFICATIONS ==========
        case 'notifications':
            $controller = new Controllers\NotificationController($db);
            switch ($action) {
                case 'list':
                case 'user':
                    $response = $controller->getUserNotifications();
                    break;
                case 'module':
                    $module = $_POST['module'] ?? $_GET['module'] ?? null;
                    $data = $_POST['data'] ?? [];
                    $response = $controller->createModuleNotification($module, $data);
                    break;
                case 'broadcast':
                    $data = $_POST['data'] ?? [];
                    $response = $controller->createBroadcastNotification($data);
                    break;
                case 'markAsRead':
                    $notificationId = $_POST['notificationId'] ?? $id;
                    $response = $controller->markAsRead($notificationId);
                    break;
                case 'markAllAsRead':
                    $response = $controller->markAllAsRead();
                    break;
                case 'delete':
                    $notificationId = $_POST['notificationId'] ?? $id;
                    $response = $controller->deleteNotification($notificationId);
                    break;
                case 'stats':
                    $response = $controller->getNotificationStats();
                    break;
                case 'unreadCount':
                    $response = $controller->getUnreadCount();
                    break;
                case 'automatic':
                    $module = $_POST['module'] ?? '';
                    $event = $_POST['event'] ?? '';
                    $data = $_POST['data'] ?? [];
                    $response = $controller->sendAutomaticNotification($module, $event, $data);
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action inconnue pour notifications'];
            }
            break;

        // ========== DOCUMENTS ==========
        case 'documents':
            $controller = new Controllers\DocumentsController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->getDocuments();
                    break;
                case 'my-documents':
                    $response = $controller->getMyDocuments();
                    break;
                case 'upload':
                    $response = $controller->uploadDocument();
                    break;
                case 'view':
                    // viewDocument affiche directement le fichier, pas de JSON
                    $controller->viewDocument();
                    exit;
                case 'delete':
                    $response = $controller->deleteDocument();
                    break;
                case 'rename':
                    $response = $controller->renameDocument();
                    break;
                case 'mark-viewed':
                    $response = $controller->markAsViewed();
                    break;
                case 'employees':
                    $response = $controller->getEmployees();
                    break;
                case 'categories':
                    $response = $controller->getCategories();
                    break;
                case 'notifications':
                    $response = $controller->getNotificationCount();
                    break;
                case 'payslip':
                    // Sous-actions pour les fiches de paie
                    $subAction = $id ?? '';
                    if ($subAction === 'upload') {
                        $response = $controller->uploadPayslip();
                    } elseif ($subAction === 'delete') {
                        $response = $controller->deletePayslip();
                    } elseif ($subAction === 'rename') {
                        $response = $controller->renameDocument();
                    } else {
                        $response = ['success' => false, 'error' => 'Action payslip non reconnue'];
                    }
                    break;
                case 'byType':
                    // Route pour récupérer les documents par type (ex: /api/documents/byType/cv)
                    $_GET['type'] = $id ?? 'all';
                    $response = $controller->getDocumentsByType();
                    break;
                case 'download':
                    // Route pour télécharger un document (ex: /api/documents/download/123)
                    $_GET['id'] = $id;
                    $controller->downloadDocument();
                    exit;
                case 'uploadProfile':
                    // Route pour uploader depuis le profil
                    $response = $controller->uploadProfileDocument();
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action non reconnue'];
                    break;
            }
            break;

        // ========== CVs / CANDIDATURES ==========
        case 'cv':
        case 'cvs':
        case 'candidatures':
            $controller = new Controllers\CVController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
            }
            break;

        // ========== INTERVIEWS ==========
        case 'interviews':
            $controller = new Controllers\InterviewRequestController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
            }
            break;

        // ========== INVOICES / FACTURES ==========
        case 'invoices':
        case 'factures':
            $controller = new Controllers\InvoiceController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
            }
            break;

        // ========== LEAVE REQUESTS / CONGÉS ==========
        case 'leaves':
        case 'conges':
            $controller = new Controllers\LeaveRequestController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
                case 'approve':
                    $response = $controller->approve($id);
                    break;
                case 'reject':
                    $response = $controller->reject($id, $_POST['reason'] ?? '');
                    break;
            }
            break;

        // ========== NOTIFICATIONS ==========
        case 'notifications':
            $controller = new Controllers\NotificationController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'markRead':
                    $response = $controller->markAsRead($id);
                    break;
                case 'markAllRead':
                    $response = $controller->markAllAsRead();
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
                case 'count':
                    $response = $controller->getUnreadCount();
                    break;
            }
            break;

        // ========== PAYSLIPS / FICHES DE PAIE ==========
        case 'payslips':
        case 'fiches':
            $controller = new Controllers\PayslipController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
                case 'download':
                    $response = $controller->download($id);
                    break;
            }
            break;

        // ========== ROOMS / FORUMS ==========
        case 'rooms':
        case 'forums':
            $controller = new Controllers\RoomController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
            }
            break;

        // ========== ROOM POSTS ==========
        case 'posts':
            $controller = new Controllers\RoomPostController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
            }
            break;

        // ========== REQUESTS / DEMANDES ==========
        case 'requests':
        case 'demandes':
            $controller = new Controllers\RequestController($db);
            switch ($action) {
                case 'types':
                    $response = $controller->getRequestTypes();
                    break;
                case 'list':
                    $response = $controller->getRequests();
                    break;
                case 'get':
                    $response = $controller->getRequest($id);
                    break;
                case 'create':
                    $response = $controller->createRequest();
                    break;
                case 'update':
                    $response = $controller->updateRequest($id);
                    break;
                case 'submit':
                    $response = $controller->submitRequest($id);
                    break;
                case 'cancel':
                    $response = $controller->cancelRequest($id);
                    break;
                case 'approve':
                    $response = $controller->approveRequest($id);
                    break;
                case 'reject':
                    $response = $controller->rejectRequest($id);
                    break;
                case 'review':
                    $response = $controller->reviewRequest($id);
                    break;
                case 'addComment':
                    $response = $controller->addComment($id);
                    break;
                case 'addAttachment':
                    $response = $controller->addAttachment($id);
                    break;
                case 'deleteAttachment':
                    $attachmentId = $_POST['attachmentId'] ?? $_GET['attachmentId'] ?? null;
                    $response = $controller->deleteAttachment($id, $attachmentId);
                    break;
                case 'history':
                    $response = $controller->getHistory($id);
                    break;
                case 'stats':
                    $response = $controller->getStats();
                    break;
                case 'export':
                    $response = $controller->exportRequests();
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action non reconnue pour requests'];
            }
            break;

        // ========== SUPPORT ==========
        case 'support':
            $controller = new Controllers\SupportRequestController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'create':
                    $response = $controller->create($_POST);
                    break;
                case 'update':
                    $response = $controller->update($id, $_POST);
                    break;
                case 'delete':
                    $response = $controller->delete($id);
                    break;
                case 'assign':
                    $response = $controller->assign($id, $_POST['assigned_to']);
                    break;
                case 'resolve':
                    $response = $controller->resolve($id, $_POST['resolution'] ?? '');
                    break;
            }
            break;

        // ========== INTERNAL CHAT (WebRTC) ==========
        case 'internal-chat':
        case 'webrtc':
            $controller = new Controllers\InternalChatController($db);
            switch ($action) {
                case 'list':
                    $response = $controller->list();
                    break;
                case 'get':
                    $response = $controller->get($id);
                    break;
                case 'send':
                    $response = $controller->create($_POST);
                    break;
                case 'channels':
                    $response = $controller->getChannels();
                    break;
                case 'createChannel':
                    $response = $controller->createChannel($_POST);
                    break;
            }
            break;

        // ========== INTERNAL CHAT CALLS (WebRTC) ==========
        case 'calls':
            $controller = new Controllers\InternalChatCallController($db);
            switch ($action) {
                case 'initiate':
                    $response = $controller->create($_POST);
                    break;
                case 'accept':
                    $response = $controller->accept($id);
                    break;
                case 'decline':
                    $response = $controller->decline($id);
                    break;
                case 'end':
                    $response = $controller->end($id);
                    break;
                case 'status':
                    if ($id) {
                        $response = $controller->get($id);
                    } else {
                        // Retourner le statut général des appels
                        $response = ['success' => true, 'status' => 'ready', 'message' => 'Service d\'appels disponible'];
                    }
                    break;
            }
            break;

        // ========== PING / HEALTHCHECK ==========
        case 'ping':
        case 'health':
            $response = [
                'success' => true,
                'message' => 'API Helios opérationnelle',
                'version' => '2.0',
                'modules' => [
                    'users', 'clients', 'cra', 'dashboard', 'articles',
                    'bonus', 'chat', 'documents', 'cv', 'interviews',
                    'invoices', 'leaves', 'notifications', 'payslips',
                    'rooms', 'support', 'internal-chat', 'calls'
                ]
            ];
            break;

        // ========== FORMATIONS ==========
        case 'formation':
        case 'formations':
            $controller = new Controllers\FormationController($db);
            switch ($action) {
                case 'list':
                case 'getFormations':
                    $response = $controller->getFormations();
                    break;
                case 'get':
                case 'getFormation':
                    $response = $controller->getFormation($id);
                    break;
                case 'create':
                case 'createFormation':
                    $response = $controller->createFormation();
                    break;
                case 'update':
                case 'updateFormation':
                    $response = $controller->updateFormation($id);
                    break;
                case 'enroll':
                case 'enrollFormation':
                    $response = $controller->enrollFormation($id);
                    break;
                case 'cancel':
                case 'cancelEnrollment':
                    $response = $controller->cancelEnrollment($id);
                    break;
                case 'review':
                case 'reviewEnrollment':
                    $response = $controller->reviewEnrollment($id);
                    break;
                case 'complete':
                case 'completeFormation':
                    $response = $controller->completeFormation();
                    break;
                case 'feedback':
                case 'addFeedback':
                    $response = $controller->addFeedback();
                    break;
                case 'enrollments':
                case 'getUserEnrollments':
                    $response = $controller->getUserEnrollments();
                    break;
                case 'approvals':
                case 'getPendingApprovals':
                    $response = $controller->getPendingApprovals();
                    break;
                case 'stats':
                case 'getStats':
                    $response = $controller->getStats();
                    break;
                case 'categories':
                case 'getCategories':
                    $response = $controller->getCategories();
                    break;
                case 'search-external':
                case 'searchExternal':
                case 'searchExternalFormations':
                    $response = $controller->searchExternalFormations();
                    break;
                case 'autocomplete':
                    $response = $controller->autocomplete();
                    break;
                default:
                    $response = ['success' => false, 'error' => 'Action non reconnue'];
            }
            break;

        default:
            http_response_code(404);
            $response = ['success' => false, 'error' => "Module inconnu: $module"];
    }

    // Retourner la réponse avec encodage UTF-8 correct
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}