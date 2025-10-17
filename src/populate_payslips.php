<?php
session_start();

// Vérifier l'accès admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    die("Accès refusé. Vous devez être connecté en tant qu'admin.");
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/PathHelper.php';

use Helpers\PathHelper;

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
    <title>Générer des fiches de paie de test - Helios ESN</title>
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
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 24px;
            padding: 2rem;
            max-width: 900px;
            margin-top: 20px;
        }
        .btn-generate {
            background: linear-gradient(135deg, #667eea, #764ba2);
            border: none;
            color: white;
            padding: 0.8rem 2rem;
            border-radius: 8px;
            font-size: 1.1rem;
        }
        .btn-generate:hover {
            background: linear-gradient(135deg, #5a6fd8, #6a4190);
        }
        .result-card {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            padding: 1rem;
            margin: 0.5rem 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="mb-4">
            <i class="bi bi-file-earmark-plus"></i> Générer des fiches de paie de test
        </h1>

        <div class="alert alert-info">
            <i class="bi bi-info-circle"></i>
            Ce script va générer des fichiers PDF de test pour les fiches de paie manquantes et ajouter des entrées dans la base de données.
        </div>

        <form method="POST">
            <div class="mb-3">
                <label class="form-label">Nombre de mois à générer (rétroactif depuis aujourd'hui)</label>
                <input type="number" name="months" class="form-control bg-dark text-white" value="6" min="1" max="24">
            </div>

            <button type="submit" name="generate" class="btn btn-generate">
                <i class="bi bi-play-fill"></i> Générer les fiches de paie
            </button>
        </form>

        <?php
        if (isset($_POST['generate'])) {
            $months = intval($_POST['months'] ?? 6);
            echo '<div class="mt-4"><h3>Génération en cours...</h3>';

            try {
                // Créer le dossier payslips s'il n'existe pas
                $payslipsDir = PathHelper::getPayslipsPath();
                PathHelper::ensureDirectoryExists($payslipsDir);

                // Récupérer tous les utilisateurs employés
                $stmt = $pdo->query("
                    SELECT id, first_name, last_name, email
                    FROM users
                    WHERE role = 'user'
                    ORDER BY last_name, first_name
                ");
                $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $totalGenerated = 0;
                $currentDate = new DateTime();

                foreach ($users as $user) {
                    echo '<div class="result-card">';
                    echo '<h5><i class="bi bi-person"></i> ' . htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) . '</h5>';
                    echo '<div class="small">';

                    for ($i = 0; $i < $months; $i++) {
                        // Calculer la période
                        $date = clone $currentDate;
                        $date->modify("-$i months");
                        $period = $date->format('Y-m');
                        $monthYear = $date->format('F Y');
                        $frenchMonth = [
                            'January' => 'Janvier', 'February' => 'Février', 'March' => 'Mars',
                            'April' => 'Avril', 'May' => 'Mai', 'June' => 'Juin',
                            'July' => 'Juillet', 'August' => 'Août', 'September' => 'Septembre',
                            'October' => 'Octobre', 'November' => 'Novembre', 'December' => 'Décembre'
                        ][$date->format('F')] . ' ' . $date->format('Y');

                        // Vérifier si la fiche existe déjà
                        $stmt = $pdo->prepare("
                            SELECT id FROM payslips
                            WHERE user_id = ? AND period = ?
                        ");
                        $stmt->execute([$user['id'], $period]);

                        if (!$stmt->fetch()) {
                            // Générer le nom du fichier
                            $filename = "FDP_{$user['id']}_{$date->format('Y')}_{$date->format('m')}.pdf";
                            $filepath = $payslipsDir . DIRECTORY_SEPARATOR . $filename;

                            // Créer un PDF de test simple
                            $pdfContent = "%PDF-1.4\n";
                            $pdfContent .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
                            $pdfContent .= "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
                            $pdfContent .= "3 0 obj\n<< /Type /Page /Parent 2 0 R /Resources << /Font << /F1 4 0 R >> >> /MediaBox [0 0 612 792] /Contents 5 0 R >>\nendobj\n";
                            $pdfContent .= "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";

                            // Contenu du PDF
                            $content = "BT\n/F1 16 Tf\n50 700 Td\n(FICHE DE PAIE - {$frenchMonth}) Tj\nET\n";
                            $content .= "BT\n/F1 12 Tf\n50 650 Td\n(Employe: {$user['first_name']} {$user['last_name']}) Tj\nET\n";
                            $content .= "BT\n/F1 10 Tf\n50 600 Td\n(Periode: {$frenchMonth}) Tj\nET\n";
                            $content .= "BT\n/F1 10 Tf\n50 550 Td\n(Salaire net: " . rand(2500, 5000) . " EUR) Tj\nET\n";

                            $pdfContent .= "5 0 obj\n<< /Length " . strlen($content) . " >>\nstream\n{$content}\nendstream\nendobj\n";
                            $pdfContent .= "xref\n0 6\n0000000000 65535 f\n0000000009 00000 n\n0000000058 00000 n\n0000000115 00000 n\n0000000257 00000 n\n0000000335 00000 n\n";
                            $pdfContent .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n" . (strlen($pdfContent) - 50) . "\n%%EOF";

                            // Écrire le fichier PDF
                            file_put_contents($filepath, $pdfContent);

                            // Ajouter dans la base de données
                            $stmt = $pdo->prepare("
                                INSERT INTO payslips (
                                    user_id, period, month_year, filename,
                                    original_name, display_name, file_size,
                                    uploaded_by, uploaded_at, is_viewed
                                ) VALUES (
                                    ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 0
                                )
                            ");

                            $originalName = "Fiche de paie {$frenchMonth}";
                            $displayName = "{$user['first_name']} {$user['last_name']} - {$frenchMonth}";

                            $stmt->execute([
                                $user['id'],
                                $period,
                                $frenchMonth,
                                $filename,
                                $originalName,
                                $displayName,
                                strlen($pdfContent),
                                $_SESSION['user_id']
                            ]);

                            echo '<span class="badge bg-success me-1">' . $frenchMonth . '</span>';
                            $totalGenerated++;
                        } else {
                            echo '<span class="badge bg-secondary me-1">' . $frenchMonth . ' (existe)</span>';
                        }
                    }

                    echo '</div></div>';
                }

                echo '<div class="alert alert-success mt-4">';
                echo '<i class="bi bi-check-circle"></i> ';
                echo "Génération terminée ! <strong>{$totalGenerated}</strong> fiche(s) de paie créée(s).";
                echo '</div>';

                // Nettoyer et optimiser
                echo '<div class="mt-3">';
                echo '<a href="/import_payslips.php" class="btn btn-outline-light me-2">';
                echo '<i class="bi bi-list-check"></i> Voir le statut des fiches';
                echo '</a>';
                echo '<a href="/documents" class="btn btn-outline-light">';
                echo '<i class="bi bi-folder"></i> Aller au module Documents';
                echo '</a>';
                echo '</div>';

            } catch (Exception $e) {
                echo '<div class="alert alert-danger">';
                echo '<i class="bi bi-x-circle"></i> Erreur : ' . htmlspecialchars($e->getMessage());
                echo '</div>';
            }

            echo '</div>';
        }
        ?>

        <div class="mt-4">
            <h3>Instructions</h3>
            <ul>
                <li>Ce script génère des fichiers PDF de test pour simuler des fiches de paie</li>
                <li>Les fichiers sont créés dans le dossier <code>uploads/payslips/</code></li>
                <li>Les entrées sont ajoutées dans la base de données</li>
                <li>Les fiches existantes ne sont pas remplacées</li>
                <li>Utilisez ce script uniquement en environnement de test/développement</li>
            </ul>
        </div>
    </div>
</body>
</html>