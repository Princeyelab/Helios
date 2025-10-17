<?php
/**
 * Module Profile - Point d'entrée principal
 * Gère l'affichage de la page et les requêtes AJAX
 */

// Démarrer la session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Vérifier l'authentification
if (!isset($_SESSION['authenticated']) || !$_SESSION['authenticated']) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Not authenticated']);
        exit;
    }
    header('Location: /login.php');
    exit;
}

// Configuration
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/Models/Profile.php';
require_once __DIR__ . '/Controllers/ProfileController.php';

// Détecter si c'est une requête AJAX
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// Si c'est une requête AJAX, traiter via le contrôleur
if ($isAjax && isset($_POST['action'])) {
    $controller = new Controllers\ProfileController();
    $action = $_POST['action'];

    try {
        switch ($action) {
            case 'updateField':
                $controller->updateField();
                break;

            case 'uploadPhoto':
                $controller->uploadPhoto();
                break;

            case 'addSkill':
                $controller->addSkill();
                break;

            case 'removeSkill':
                $controller->removeSkill();
                break;

            case 'addLanguage':
                $controller->addLanguage();
                break;

            case 'addCertification':
                $controller->addCertification();
                break;

            case 'uploadDocument':
                $controller->uploadDocument();
                break;

            case 'changePassword':
                $controller->changePassword();
                break;

            case 'updateNotifications':
                $controller->updateNotifications();
                break;

            case 'exportData':
                $controller->exportData();
                break;

            default:
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Unknown action']);
                exit;
        }
    } catch (Exception $e) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

// Si requête GET pour télécharger un document
if (isset($_GET['action']) && $_GET['action'] === 'viewDocument' && isset($_GET['id'])) {
    $controller = new Controllers\ProfileController();
    $controller->viewDocument();
    exit;
}

// Récupérer les données du profil
$profileModel = new Models\Profile();
// Si pas d'user_id en session, utiliser l'ID 1 ou chercher par email
$userId = $_SESSION['user_id'] ?? null;
if (!$userId && isset($_SESSION['email'])) {
    // Chercher l'utilisateur par email
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$_SESSION['email']]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) {
        $userId = $result['id'];
        $_SESSION['user_id'] = $userId; // Sauvegarder en session
    }
}
// Si toujours pas d'ID, utiliser 1 par défaut
if (!$userId) {
    $userId = 1;
}
$profileData = $profileModel->getProfile($userId);

// Si pas de données, initialiser avec les valeurs de session
if (!$profileData) {
    $profileData = [
        'id' => $userId,
        'first_name' => $_SESSION['first_name'] ?? '',
        'last_name' => $_SESSION['last_name'] ?? '',
        'email' => $_SESSION['email'] ?? '',
        'position' => $_SESSION['position'] ?? '',
        'department' => $_SESSION['department'] ?? '',
        'phone' => '',
        'city' => '',
        'country' => 'France',
        'bio' => '',
        'linkedin' => '',
        'github' => '',
        'avatar' => '/assets/img/avatar-placeholder.png',
        'tjm' => 0,
        'hire_date' => date('Y-m-d'),
        'contract_type' => 'CDI',
        'skills' => [],
        'languages' => [],
        'certifications' => [],
        'documents' => [],
        'activities' => []
    ];
}

// Récupérer les paramètres de notification
$notificationSettings = $profileModel->getNotificationSettings($userId);

// Statistiques des compétences
$skillStats = $profileModel->getSkillStats($userId);

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Profil - Helios ESN</title>

    <!-- CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --primary-color: #667eea;
            --secondary-color: #764ba2;
            --bg-dark: #0a0e27;
            --text-light: #a0aec0;
            --glass-bg: rgba(255, 255, 255, 0.05);
            --glass-border: rgba(255, 255, 255, 0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #fff;
            position: relative;
            overflow-x: hidden;
        }

        /* Animated background */
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: radial-gradient(circle at 20% 50%, rgba(102, 126, 234, 0.3) 0%, transparent 50%),
                        radial-gradient(circle at 80% 80%, rgba(118, 75, 162, 0.3) 0%, transparent 50%),
                        radial-gradient(circle at 40% 20%, rgba(102, 126, 234, 0.2) 0%, transparent 50%);
            animation: backgroundFloat 20s ease-in-out infinite;
            pointer-events: none;
            z-index: 0;
        }

        @keyframes backgroundFloat {
            0%, 100% { transform: translateY(0) rotate(0deg); }
            33% { transform: translateY(-20px) rotate(1deg); }
            66% { transform: translateY(20px) rotate(-1deg); }
        }

        /* Glass morphism containers */
        .glass-container {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            position: relative;
            z-index: 1;
        }

        /* Navigation */
        .profile-nav {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }

        .nav-btn {
            padding: 10px 20px;
            background: var(--glass-bg);
            backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            color: #fff;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 14px;
        }

        .nav-btn:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
        }

        .nav-btn.active {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            border-color: transparent;
        }

        /* Profile header */
        .profile-header {
            display: flex;
            align-items: center;
            gap: 30px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }

        .avatar-container {
            position: relative;
            width: 120px;
            height: 120px;
        }

        .avatar {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--glass-border);
        }

        .avatar-upload {
            position: absolute;
            bottom: 0;
            right: 0;
            background: var(--primary-color);
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
        }

        .avatar-upload:hover {
            transform: scale(1.1);
        }

        /* Content sections */
        .content-section {
            display: none;
            animation: fadeIn 0.5s;
        }

        .content-section.active {
            display: block;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Form elements */
        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            color: var(--text-light);
            font-size: 14px;
        }

        .form-control {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            padding: 10px 15px;
            color: #fff;
            width: 100%;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-color);
            background: rgba(255, 255, 255, 0.08);
        }

        /* Skills */
        .skill-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px;
            background: var(--glass-bg);
            border-radius: 10px;
            margin-bottom: 10px;
        }

        .skill-bar {
            flex: 1;
            height: 8px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 4px;
            margin: 0 15px;
            position: relative;
            overflow: hidden;
        }

        .skill-progress {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
            border-radius: 4px;
            transition: width 0.5s;
        }

        /* Buttons */
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            border: none;
            padding: 10px 25px;
            border-radius: 10px;
            color: #fff;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        /* Notifications */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            display: none;
            z-index: 1000;
            animation: slideIn 0.3s;
        }

        @keyframes slideIn {
            from { transform: translateX(100%); }
            to { transform: translateX(0); }
        }

        .notification.success {
            border-color: #10b981;
            background: rgba(16, 185, 129, 0.1);
        }

        .notification.error {
            border-color: #ef4444;
            background: rgba(239, 68, 68, 0.1);
        }

        /* Documents */
        .document-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px;
            background: var(--glass-bg);
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.3s;
        }

        .document-item:hover {
            background: rgba(255, 255, 255, 0.08);
        }

        /* Loading spinner */
        .spinner {
            border: 3px solid var(--glass-border);
            border-top: 3px solid var(--primary-color);
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 20px auto;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="container py-5">
        <div class="row">
            <div class="col-lg-10 mx-auto">
                <div class="glass-container">
                    <!-- Profile Header -->
                    <div class="profile-header">
                        <div class="avatar-container">
                            <img src="<?= htmlspecialchars($profileData['avatar'] ?? '/assets/img/avatar-placeholder.png') ?>"
                                 alt="Avatar" class="avatar" id="avatarImg">
                            <div class="avatar-upload" onclick="document.getElementById('avatarInput').click()">
                                <i class="bi bi-camera"></i>
                            </div>
                            <input type="file" id="avatarInput" accept="image/*" style="display: none;">
                        </div>

                        <div class="flex-grow-1">
                            <h1 class="h2 mb-1">
                                <?= htmlspecialchars($profileData['first_name'] . ' ' . $profileData['last_name']) ?>
                            </h1>
                            <p class="text-light mb-2">
                                <?= htmlspecialchars($profileData['position'] ?? 'Consultant') ?>
                                <?= $profileData['department'] ? ' - ' . htmlspecialchars($profileData['department']) : '' ?>
                            </p>
                            <p class="text-light mb-0">
                                <i class="bi bi-envelope me-2"></i><?= htmlspecialchars($profileData['email']) ?>
                                <?php if ($profileData['phone']): ?>
                                    <i class="bi bi-phone ms-3 me-2"></i><?= htmlspecialchars($profileData['phone']) ?>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>

                    <!-- Navigation -->
                    <div class="profile-nav">
                        <button class="nav-btn active" data-section="overview">
                            <i class="bi bi-person me-2"></i>Vue d'ensemble
                        </button>
                        <button class="nav-btn" data-section="skills">
                            <i class="bi bi-star me-2"></i>Compétences
                        </button>
                        <button class="nav-btn" data-section="documents">
                            <i class="bi bi-file-text me-2"></i>Documents
                        </button>
                        <button class="nav-btn" data-section="settings">
                            <i class="bi bi-gear me-2"></i>Paramètres
                        </button>
                        <button class="nav-btn" data-section="about">
                            <i class="bi bi-info-circle me-2"></i>À propos
                        </button>
                    </div>

                    <!-- Content Sections -->

                    <!-- Overview Section -->
                    <div class="content-section active" id="overview">
                        <h3 class="mb-4">Informations personnelles</h3>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Prénom</label>
                                    <input type="text" class="form-control editable"
                                           data-field="first_name"
                                           value="<?= htmlspecialchars($profileData['first_name']) ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Nom</label>
                                    <input type="text" class="form-control editable"
                                           data-field="last_name"
                                           value="<?= htmlspecialchars($profileData['last_name']) ?>">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Email</label>
                                    <input type="email" class="form-control editable"
                                           data-field="email"
                                           value="<?= htmlspecialchars($profileData['email']) ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Téléphone</label>
                                    <input type="tel" class="form-control editable"
                                           data-field="phone"
                                           value="<?= htmlspecialchars($profileData['phone'] ?? '') ?>">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Ville</label>
                                    <input type="text" class="form-control editable"
                                           data-field="city"
                                           value="<?= htmlspecialchars($profileData['city'] ?? '') ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Pays</label>
                                    <input type="text" class="form-control editable"
                                           data-field="country"
                                           value="<?= htmlspecialchars($profileData['country'] ?? 'France') ?>">
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Bio</label>
                            <textarea class="form-control editable"
                                      data-field="bio"
                                      rows="4"><?= htmlspecialchars($profileData['bio'] ?? '') ?></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">LinkedIn</label>
                                    <input type="url" class="form-control editable"
                                           data-field="linkedin"
                                           value="<?= htmlspecialchars($profileData['linkedin'] ?? '') ?>"
                                           placeholder="https://linkedin.com/in/...">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">GitHub</label>
                                    <input type="url" class="form-control editable"
                                           data-field="github"
                                           value="<?= htmlspecialchars($profileData['github'] ?? '') ?>"
                                           placeholder="https://github.com/...">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Skills Section -->
                    <div class="content-section" id="skills">
                        <h3 class="mb-4">Compétences & Langues</h3>

                        <div class="mb-4">
                            <h4 class="h5 mb-3">Compétences techniques</h4>
                            <div id="skillsList">
                                <?php foreach ($profileData['skills'] as $skill): ?>
                                <div class="skill-item">
                                    <span><?= htmlspecialchars($skill['skill_name']) ?></span>
                                    <div class="skill-bar">
                                        <div class="skill-progress" style="width: <?= $skill['level'] ?>%"></div>
                                    </div>
                                    <span><?= $skill['level'] ?>%</span>
                                    <button class="btn btn-sm btn-danger ms-2"
                                            onclick="removeSkill('<?= htmlspecialchars($skill['skill_name']) ?>')">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="mt-3">
                                <div class="input-group">
                                    <input type="text" class="form-control" id="newSkill" placeholder="Nouvelle compétence">
                                    <input type="number" class="form-control" id="skillLevel" placeholder="Niveau (%)" min="0" max="100" value="50" style="max-width: 120px;">
                                    <button class="btn btn-primary" onclick="addSkill()">
                                        <i class="bi bi-plus"></i> Ajouter
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div>
                            <h4 class="h5 mb-3">Langues</h4>
                            <div id="languagesList">
                                <?php foreach ($profileData['languages'] as $language): ?>
                                <div class="skill-item">
                                    <span><?= htmlspecialchars($language['language']) ?></span>
                                    <span class="badge bg-primary"><?= htmlspecialchars($language['level']) ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="mt-3">
                                <div class="input-group">
                                    <input type="text" class="form-control" id="newLanguage" placeholder="Nouvelle langue">
                                    <select class="form-control" id="languageLevel" style="max-width: 120px;">
                                        <option value="A1">A1</option>
                                        <option value="A2">A2</option>
                                        <option value="B1" selected>B1</option>
                                        <option value="B2">B2</option>
                                        <option value="C1">C1</option>
                                        <option value="C2">C2</option>
                                    </select>
                                    <button class="btn btn-primary" onclick="addLanguage()">
                                        <i class="bi bi-plus"></i> Ajouter
                                    </button>
                                </div>
                            </div>
                        </div>

                        <?php if ($skillStats && $skillStats['total_skills'] > 0): ?>
                        <div class="mt-4 p-3 glass-container">
                            <h5>Statistiques</h5>
                            <p class="mb-1">Nombre de compétences : <?= $skillStats['total_skills'] ?></p>
                            <p class="mb-1">Niveau moyen : <?= round($skillStats['avg_level']) ?>%</p>
                            <p class="mb-0">Niveau max : <?= $skillStats['max_level'] ?>%</p>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Documents Section -->
                    <div class="content-section" id="documents">
                        <h3 class="mb-4">Documents</h3>

                        <div class="mb-4">
                            <input type="file" id="documentInput" style="display: none;">
                            <select id="documentType" class="form-control mb-3" style="max-width: 300px;">
                                <option value="cv">CV</option>
                                <option value="payslip">Fiche de paie</option>
                                <option value="contract">Contrat</option>
                                <option value="certificate">Certificat</option>
                                <option value="other">Autre</option>
                            </select>
                            <button class="btn btn-primary" onclick="document.getElementById('documentInput').click()">
                                <i class="bi bi-upload"></i> Télécharger un document
                            </button>
                        </div>

                        <div id="documentsList">
                            <?php foreach ($profileData['documents'] as $document): ?>
                            <div class="document-item">
                                <div>
                                    <i class="bi bi-file-earmark-pdf me-2"></i>
                                    <span><?= htmlspecialchars($document['document_name']) ?></span>
                                    <span class="badge bg-secondary ms-2"><?= htmlspecialchars($document['document_type']) ?></span>
                                </div>
                                <div>
                                    <a href="/profile.php?action=viewDocument&id=<?= $document['id'] ?>"
                                       target="_blank" class="btn btn-sm btn-primary">
                                        <i class="bi bi-eye"></i> Voir
                                    </a>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <?php if (empty($profileData['documents'])): ?>
                        <p class="text-center text-light mt-4">Aucun document téléchargé</p>
                        <?php endif; ?>
                    </div>

                    <!-- Settings Section -->
                    <div class="content-section" id="settings">
                        <h3 class="mb-4">Paramètres</h3>

                        <div class="mb-4">
                            <h4 class="h5 mb-3">Notifications</h4>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="emailNotif"
                                       <?= ($notificationSettings['email_notifications'] ?? '1') == '1' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="emailNotif">
                                    Recevoir des notifications par email
                                </label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="craReminders"
                                       <?= ($notificationSettings['cra_reminders'] ?? '1') == '1' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="craReminders">
                                    Rappels de CRA
                                </label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="trainingAlerts"
                                       <?= ($notificationSettings['training_alerts'] ?? '0') == '1' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="trainingAlerts">
                                    Alertes de formation
                                </label>
                            </div>
                            <button class="btn btn-primary mt-3" onclick="updateNotifications()">
                                <i class="bi bi-save"></i> Sauvegarder les préférences
                            </button>
                        </div>

                        <div class="mb-4">
                            <h4 class="h5 mb-3">Changer le mot de passe</h4>
                            <div class="form-group">
                                <input type="password" class="form-control mb-2" id="currentPassword"
                                       placeholder="Mot de passe actuel">
                            </div>
                            <div class="form-group">
                                <input type="password" class="form-control mb-2" id="newPassword"
                                       placeholder="Nouveau mot de passe">
                            </div>
                            <div class="form-group">
                                <input type="password" class="form-control mb-3" id="confirmPassword"
                                       placeholder="Confirmer le nouveau mot de passe">
                            </div>
                            <button class="btn btn-primary" onclick="changePassword()">
                                <i class="bi bi-key"></i> Changer le mot de passe
                            </button>
                        </div>

                        <div>
                            <h4 class="h5 mb-3">Export des données</h4>
                            <p class="text-light">Téléchargez une copie de toutes vos données personnelles.</p>
                            <button class="btn btn-primary" onclick="exportData()">
                                <i class="bi bi-download"></i> Exporter mes données
                            </button>
                        </div>
                    </div>

                    <!-- About Section -->
                    <div class="content-section" id="about">
                        <h3 class="mb-4">À propos</h3>

                        <div class="glass-container mb-4">
                            <h4 class="h5 mb-3">Informations professionnelles</h4>
                            <p class="mb-2"><strong>Date d'embauche:</strong> <?= htmlspecialchars($profileData['hire_date'] ?? 'N/A') ?></p>
                            <p class="mb-2"><strong>Type de contrat:</strong> <?= htmlspecialchars($profileData['contract_type'] ?? 'CDI') ?></p>
                            <p class="mb-2"><strong>TJM:</strong> <?= $profileData['tjm'] ? number_format($profileData['tjm'], 2) . ' €' : 'N/A' ?></p>
                            <?php if (isset($profileData['manager_first_name'])): ?>
                            <p class="mb-0"><strong>Manager:</strong> <?= htmlspecialchars($profileData['manager_first_name'] . ' ' . $profileData['manager_last_name']) ?></p>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($profileData['certifications'])): ?>
                        <div class="glass-container mb-4">
                            <h4 class="h5 mb-3">Certifications</h4>
                            <?php foreach ($profileData['certifications'] as $cert): ?>
                            <div class="mb-3">
                                <h6><?= htmlspecialchars($cert['name']) ?></h6>
                                <p class="text-light mb-1">
                                    <?= htmlspecialchars($cert['issuer'] ?? 'N/A') ?> -
                                    <?= date('M Y', strtotime($cert['obtained_date'])) ?>
                                </p>
                                <?php if ($cert['credential_url']): ?>
                                <a href="<?= htmlspecialchars($cert['credential_url']) ?>" target="_blank" class="text-primary">
                                    <i class="bi bi-link-45deg"></i> Voir le certificat
                                </a>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($profileData['activities'])): ?>
                        <div class="glass-container">
                            <h4 class="h5 mb-3">Activité récente</h4>
                            <?php foreach ($profileData['activities'] as $activity): ?>
                            <div class="mb-2">
                                <small class="text-light">
                                    <?= date('d/m/Y H:i', strtotime($activity['activity_date'])) ?> -
                                    <?= htmlspecialchars($activity['description'] ?? $activity['activity_type']) ?>
                                </small>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Notification container -->
    <div id="notification" class="notification"></div>

    <!-- JavaScript -->
    <script>
        // Navigation
        document.querySelectorAll('.nav-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                // Remove active class from all buttons
                document.querySelectorAll('.nav-btn').forEach(b => b.classList.remove('active'));
                // Add active class to clicked button
                this.classList.add('active');

                // Hide all sections
                document.querySelectorAll('.content-section').forEach(s => s.classList.remove('active'));
                // Show target section
                const targetSection = document.getElementById(this.dataset.section);
                if (targetSection) {
                    targetSection.classList.add('active');
                }
            });
        });

        // Show notification
        function showNotification(message, type = 'success') {
            const notification = document.getElementById('notification');
            notification.className = `notification ${type}`;
            notification.textContent = message;
            notification.style.display = 'block';

            setTimeout(() => {
                notification.style.display = 'none';
            }, 3000);
        }

        // Auto-save editable fields
        document.querySelectorAll('.editable').forEach(field => {
            field.addEventListener('change', function() {
                updateField(this.dataset.field, this.value);
            });
        });

        // Update field
        function updateField(field, value) {
            const formData = new FormData();
            formData.append('action', 'updateField');
            formData.append('field', field);
            formData.append('value', value);

            fetch('/profile.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('Champ mis à jour avec succès');
                } else {
                    showNotification(data.error || 'Erreur lors de la mise à jour', 'error');
                }
            })
            .catch(error => {
                showNotification('Erreur de connexion', 'error');
            });
        }

        // Avatar upload
        document.getElementById('avatarInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const formData = new FormData();
                formData.append('action', 'uploadPhoto');
                formData.append('photo', file);

                fetch('/profile.php', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('avatarImg').src = data.path;
                        showNotification('Photo mise à jour avec succès');
                    } else {
                        showNotification(data.error || 'Erreur lors du téléchargement', 'error');
                    }
                })
                .catch(error => {
                    showNotification('Erreur de connexion', 'error');
                });
            }
        });

        // Add skill
        function addSkill() {
            const skill = document.getElementById('newSkill').value;
            const level = document.getElementById('skillLevel').value;

            if (!skill) {
                showNotification('Veuillez entrer une compétence', 'error');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'addSkill');
            formData.append('skill', skill);
            formData.append('level', level);

            fetch('/profile.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('Compétence ajoutée avec succès');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showNotification(data.error || 'Erreur lors de l\'ajout', 'error');
                }
            })
            .catch(error => {
                showNotification('Erreur de connexion', 'error');
            });
        }

        // Remove skill
        function removeSkill(skill) {
            if (!confirm('Supprimer cette compétence ?')) return;

            const formData = new FormData();
            formData.append('action', 'removeSkill');
            formData.append('skill', skill);

            fetch('/profile.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('Compétence supprimée');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showNotification(data.error || 'Erreur lors de la suppression', 'error');
                }
            })
            .catch(error => {
                showNotification('Erreur de connexion', 'error');
            });
        }

        // Add language
        function addLanguage() {
            const language = document.getElementById('newLanguage').value;
            const level = document.getElementById('languageLevel').value;

            if (!language) {
                showNotification('Veuillez entrer une langue', 'error');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'addLanguage');
            formData.append('language', language);
            formData.append('level', level);

            fetch('/profile.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('Langue ajoutée avec succès');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showNotification(data.error || 'Erreur lors de l\'ajout', 'error');
                }
            })
            .catch(error => {
                showNotification('Erreur de connexion', 'error');
            });
        }

        // Document upload
        document.getElementById('documentInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const type = document.getElementById('documentType').value;
                const formData = new FormData();
                formData.append('action', 'uploadDocument');
                formData.append('document', file);
                formData.append('type', type);

                fetch('/profile.php', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showNotification('Document téléchargé avec succès');
                        setTimeout(() => location.reload(), 1000);
                    } else {
                        showNotification(data.error || 'Erreur lors du téléchargement', 'error');
                    }
                })
                .catch(error => {
                    showNotification('Erreur de connexion', 'error');
                });
            }
        });

        // Update notifications
        function updateNotifications() {
            const formData = new FormData();
            formData.append('action', 'updateNotifications');
            formData.append('email_notifications', document.getElementById('emailNotif').checked ? '1' : '0');
            formData.append('cra_reminders', document.getElementById('craReminders').checked ? '1' : '0');
            formData.append('training_alerts', document.getElementById('trainingAlerts').checked ? '1' : '0');
            formData.append('request_updates', '1');

            fetch('/profile.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('Préférences sauvegardées');
                } else {
                    showNotification(data.error || 'Erreur lors de la sauvegarde', 'error');
                }
            })
            .catch(error => {
                showNotification('Erreur de connexion', 'error');
            });
        }

        // Change password
        function changePassword() {
            const currentPassword = document.getElementById('currentPassword').value;
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;

            if (!currentPassword || !newPassword || !confirmPassword) {
                showNotification('Veuillez remplir tous les champs', 'error');
                return;
            }

            if (newPassword !== confirmPassword) {
                showNotification('Les mots de passe ne correspondent pas', 'error');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'changePassword');
            formData.append('current_password', currentPassword);
            formData.append('new_password', newPassword);
            formData.append('confirm_password', confirmPassword);

            fetch('/profile.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('Mot de passe changé avec succès');
                    document.getElementById('currentPassword').value = '';
                    document.getElementById('newPassword').value = '';
                    document.getElementById('confirmPassword').value = '';
                } else {
                    showNotification(data.error || 'Erreur lors du changement', 'error');
                }
            })
            .catch(error => {
                showNotification('Erreur de connexion', 'error');
            });
        }

        // Export data
        function exportData() {
            window.location.href = '/api/profile/exportData';
        }
    </script>
</body>
</html>