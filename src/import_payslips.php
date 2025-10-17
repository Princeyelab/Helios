<?php
session_start();

// Vérifier l'accès admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    die("Accès refusé. Vous devez être connecté en tant qu'admin.");
}

require_once __DIR__ . '/config/database.php';

// Obtenir la connexion PDO
$pdo = getDB();

if (!$pdo) {
    die("Erreur de connexion à la base de données.");
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import et vérification des fiches de paie - Helios ESN</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <style>
        body {
            background: linear-gradient(135deg, #0a2a5b, #1a1a2e);
            color: white;
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 24px;
            padding: 2rem;
            margin-top: 20px;
        }
        .stat-card {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
        }
        .user-section {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1.5rem;
        }
        .payslip-item {
            background: rgba(255, 255, 255, 0.08);
            border-radius: 8px;
            padding: 0.8rem;
            margin: 0.5rem 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .status-ok {
            color: #6bcf7c;
        }
        .status-missing {
            color: #ff6b6b;
        }
        .btn-import {
            background: linear-gradient(135deg, #667eea, #764ba2);
            border: none;
            color: white;
            padding: 0.5rem 1.5rem;
            border-radius: 8px;
            cursor: pointer;
        }
        .btn-import:hover {
            background: linear-gradient(135deg, #5a6fd8, #6a4190);
        }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="mb-4">
            <i class="bi bi-file-earmark-arrow-down"></i> Import et vérification des fiches de paie
        </h1>

        <?php
        try {
            // 1. Statistiques globales
            $stmt = $pdo->query("
                SELECT
                    COUNT(*) as total,
                    SUM(CASE WHEN is_viewed = 1 THEN 1 ELSE 0 END) as viewed,
                    SUM(CASE WHEN is_viewed = 0 THEN 1 ELSE 0 END) as not_viewed,
                    COUNT(DISTINCT user_id) as total_users,
                    MIN(period) as oldest_period,
                    MAX(period) as newest_period
                FROM payslips
            ");
            $stats = $stmt->fetch(PDO::FETCH_ASSOC);
            ?>

            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="stat-card">
                        <h3><?php echo $stats['total']; ?></h3>
                        <p class="mb-0">Total fiches de paie</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <h3><?php echo $stats['total_users']; ?></h3>
                        <p class="mb-0">Utilisateurs</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <h3 class="status-ok"><?php echo $stats['viewed']; ?></h3>
                        <p class="mb-0">Fiches vues</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <h3 class="status-missing"><?php echo $stats['not_viewed']; ?></h3>
                        <p class="mb-0">Non vues</p>
                    </div>
                </div>
            </div>

            <div class="alert alert-info">
                <i class="bi bi-info-circle"></i> Période couverte :
                <strong><?php echo $stats['oldest_period'] ?? 'N/A'; ?></strong> à
                <strong><?php echo $stats['newest_period'] ?? 'N/A'; ?></strong>
            </div>

            <?php
            // 2. Détails par utilisateur
            $stmt = $pdo->query("
                SELECT
                    p.*,
                    u.first_name,
                    u.last_name,
                    u.email
                FROM payslips p
                LEFT JOIN users u ON p.user_id = u.id
                ORDER BY u.last_name, u.first_name, p.period DESC
            ");
            $payslips = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Grouper par utilisateur
            $userPayslips = [];
            $missingFiles = [];
            $totalMissing = 0;

            foreach ($payslips as $payslip) {
                $userId = $payslip['user_id'];
                if (!isset($userPayslips[$userId])) {
                    $userPayslips[$userId] = [
                        'name' => $payslip['first_name'] . ' ' . $payslip['last_name'],
                        'email' => $payslip['email'],
                        'payslips' => []
                    ];
                }

                // Vérifier si le fichier existe
                $fileExists = false;
                $filePath = '';

                if ($payslip['filename']) {
                    // Essayer plusieurs chemins possibles
                    $paths = [
                        __DIR__ . '/../uploads/payslips/' . $payslip['filename'],
                        __DIR__ . '/../uploads/payslips/' . $userId . '/' . $payslip['filename'],
                        __DIR__ . '/uploads/payslips/' . $payslip['filename'],
                        __DIR__ . '/uploads/payslips/' . $userId . '/' . $payslip['filename'],
                    ];

                    foreach ($paths as $path) {
                        if (file_exists($path)) {
                            $fileExists = true;
                            $filePath = $path;
                            break;
                        }
                    }
                }

                $payslip['file_exists'] = $fileExists;
                $payslip['file_path'] = $filePath;

                if (!$fileExists) {
                    $totalMissing++;
                    $missingFiles[] = [
                        'user' => $userPayslips[$userId]['name'],
                        'period' => $payslip['period'] ?? $payslip['month_year'],
                        'filename' => $payslip['filename']
                    ];
                }

                $userPayslips[$userId]['payslips'][] = $payslip;
            }
            ?>

            <h2 class="mt-4 mb-3">
                <i class="bi bi-people"></i> Détails par utilisateur
            </h2>

            <?php if ($totalMissing > 0): ?>
                <div class="alert alert-warning">
                    <i class="bi bi-exclamation-triangle"></i>
                    <strong><?php echo $totalMissing; ?> fichier(s) manquant(s)</strong> détectés
                </div>
            <?php endif; ?>

            <?php foreach ($userPayslips as $userId => $userData): ?>
                <div class="user-section">
                    <h4>
                        <i class="bi bi-person-circle"></i>
                        <?php echo htmlspecialchars($userData['name']); ?>
                        <small class="text-muted">(<?php echo htmlspecialchars($userData['email']); ?>)</small>
                        <span class="badge bg-primary float-end"><?php echo count($userData['payslips']); ?> fiches</span>
                    </h4>

                    <div class="mt-3">
                        <?php foreach ($userData['payslips'] as $payslip): ?>
                            <div class="payslip-item">
                                <div>
                                    <?php if ($payslip['file_exists']): ?>
                                        <i class="bi bi-check-circle status-ok"></i>
                                    <?php else: ?>
                                        <i class="bi bi-x-circle status-missing"></i>
                                    <?php endif; ?>

                                    <strong>
                                        <?php
                                        echo htmlspecialchars(
                                            $payslip['display_name'] ??
                                            $payslip['original_name'] ??
                                            $payslip['month_year'] ??
                                            'Fiche de paie'
                                        );
                                        ?>
                                    </strong>

                                    <span class="text-muted ms-2">
                                        (<?php echo $payslip['period'] ?? 'N/A'; ?>)
                                    </span>

                                    <?php if (!$payslip['is_viewed']): ?>
                                        <span class="badge bg-danger ms-2">Non vue</span>
                                    <?php endif; ?>
                                </div>

                                <div>
                                    <?php if ($payslip['file_exists']): ?>
                                        <?php
                                        $size = filesize($payslip['file_path']);
                                        echo '<span class="text-muted">' . round($size / 1024) . ' KB</span>';
                                        ?>
                                        <a href="/dispatcher.php/documents/view?id=<?php echo $payslip['id']; ?>&type=payslip"
                                           class="btn btn-sm btn-outline-light ms-2" target="_blank">
                                            <i class="bi bi-eye"></i> Voir
                                        </a>
                                    <?php else: ?>
                                        <span class="text-danger">
                                            <i class="bi bi-exclamation-triangle"></i>
                                            Fichier manquant
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if ($totalMissing > 0): ?>
                <h2 class="mt-4 mb-3">
                    <i class="bi bi-exclamation-triangle"></i> Fichiers manquants
                </h2>

                <div class="table-responsive">
                    <table class="table table-dark">
                        <thead>
                            <tr>
                                <th>Utilisateur</th>
                                <th>Période</th>
                                <th>Nom du fichier</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($missingFiles as $missing): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($missing['user']); ?></td>
                                    <td><?php echo htmlspecialchars($missing['period']); ?></td>
                                    <td><code><?php echo htmlspecialchars($missing['filename']); ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="alert alert-info mt-3">
                    <h5><i class="bi bi-info-circle"></i> Pour résoudre les fichiers manquants :</h5>
                    <ol>
                        <li>Assurez-vous que les fichiers existent dans le dossier <code>uploads/payslips/</code></li>
                        <li>Vérifiez que les noms de fichiers correspondent exactement</li>
                        <li>Vous pouvez aussi ré-uploader les fiches de paie manquantes depuis le module Documents</li>
                    </ol>
                </div>
            <?php endif; ?>

            <div class="mt-4 text-center">
                <a href="/documents" class="btn btn-import">
                    <i class="bi bi-folder-fill"></i> Aller au module Documents
                </a>
                <button onclick="window.location.reload()" class="btn btn-outline-light ms-2">
                    <i class="bi bi-arrow-clockwise"></i> Actualiser
                </button>
            </div>

        <?php } catch (Exception $e) { ?>
            <div class="alert alert-danger">
                <i class="bi bi-x-circle"></i> Erreur : <?php echo htmlspecialchars($e->getMessage()); ?>
            </div>
        <?php } ?>
    </div>
</body>
</html>