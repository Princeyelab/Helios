<?php
/**
 * EXECUTEUR WEB TEMPORAIRE - À SUPPRIMER APRÈS USAGE
 *
 * Ce fichier permet d'exécuter les scripts de nettoyage via navigateur web
 * URL: https://internal.fly-it.tech/tools/helios/web_executor.php
 *
 * ⚠️ SÉCURITÉ: À supprimer immédiatement après utilisation !
 */

// Sécurité basique par token
$SECURITY_TOKEN = 'cleanup_2025_secure_token_' . md5('HelloSwiss2025');
$providedToken = $_GET['token'] ?? '';

if ($providedToken !== $SECURITY_TOKEN) {
    http_response_code(403);
    die('❌ Accès refusé - Token invalide');
}

$action = $_GET['action'] ?? 'menu';

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Executeur de scripts - Helios</title>
    <style>
        body {
            font-family: 'Courier New', monospace;
            background: #1e1e1e;
            color: #00ff00;
            padding: 20px;
            max-width: 1200px;
            margin: 0 auto;
        }
        .box {
            background: #2d2d2d;
            border: 2px solid #00ff00;
            padding: 20px;
            margin: 20px 0;
            border-radius: 5px;
        }
        h1, h2 { color: #00ffff; }
        .success { color: #00ff00; }
        .error { color: #ff0000; }
        .warning { color: #ffaa00; }
        pre {
            background: #000;
            padding: 10px;
            border-left: 3px solid #00ff00;
            overflow-x: auto;
        }
        a {
            color: #00ffff;
            text-decoration: none;
            border: 1px solid #00ffff;
            padding: 10px 20px;
            display: inline-block;
            margin: 5px;
        }
        a:hover { background: #00ffff; color: #000; }
    </style>
</head>
<body>

<h1>🔧 Executeur de scripts Helios - Production</h1>

<?php

if ($action === 'menu'): ?>
    <div class="box">
        <h2>Menu Principal</h2>
        <p><a href="?token=<?= $SECURITY_TOKEN ?>&action=analyze">📊 Analyser les utilisateurs</a></p>
        <p><a href="?token=<?= $SECURITY_TOKEN ?>&action=cleanup_dry">🧪 Nettoyage (DRY RUN - Simulation)</a></p>
        <p><a href="?token=<?= $SECURITY_TOKEN ?>&action=cleanup_real" onclick="return confirm('⚠️ ATTENTION: Cette action est IRRÉVERSIBLE! Continuer?')">⚠️ Nettoyage (RÉEL - Modifications appliquées)</a></p>
    </div>
    <div class="box warning">
        <h2>⚠️ Important</h2>
        <ul>
            <li>Toujours faire l'analyse ET le DRY RUN AVANT le nettoyage réel</li>
            <li>Ce fichier doit être SUPPRIMÉ après utilisation</li>
            <li>Conservez ce token: <code><?= $SECURITY_TOKEN ?></code></li>
        </ul>
    </div>

<?php elseif ($action === 'analyze'): ?>
    <div class="box">
        <h2>📊 Analyse des utilisateurs</h2>
        <pre><?php

        // Charger le script d'analyse
        $scriptPath = __DIR__ . '/analyze_users_prod.php';
        if (!file_exists($scriptPath)) {
            echo "❌ Erreur: analyze_users_prod.php non trouvé\n";
            echo "Chemin attendu: $scriptPath\n";
        } else {
            // Capturer la sortie
            ob_start();
            try {
                include $scriptPath;
            } catch (Exception $e) {
                echo "❌ Erreur: " . $e->getMessage() . "\n";
            }
            $output = ob_get_clean();
            echo htmlspecialchars($output);
        }

        ?></pre>
        <p><a href="?token=<?= $SECURITY_TOKEN ?>&action=menu">← Retour au menu</a></p>
    </div>

<?php elseif ($action === 'cleanup_dry'): ?>
    <div class="box">
        <h2>🧪 Nettoyage (DRY RUN - Simulation)</h2>
        <pre><?php

        // Modifier cleanup_users_prod.php pour forcer DRY RUN
        $scriptPath = __DIR__ . '/cleanup_users_prod.php';
        if (!file_exists($scriptPath)) {
            echo "❌ Erreur: cleanup_users_prod.php non trouvé\n";
        } else {
            $scriptContent = file_get_contents($scriptPath);

            // Forcer DRY RUN
            $scriptContent = preg_replace('/\$DRY_RUN = false;/', '$DRY_RUN = true;', $scriptContent);

            // Exécuter dans un environnement isolé
            ob_start();
            try {
                eval('?>' . $scriptContent);
            } catch (Exception $e) {
                echo "❌ Erreur: " . $e->getMessage() . "\n";
            }
            $output = ob_get_clean();
            echo htmlspecialchars($output);
        }

        ?></pre>
        <p><a href="?token=<?= $SECURITY_TOKEN ?>&action=menu">← Retour au menu</a></p>
    </div>

<?php elseif ($action === 'cleanup_real'): ?>
    <div class="box error">
        <h2>⚠️ Nettoyage RÉEL - Modifications appliquées</h2>
        <pre><?php

        $scriptPath = __DIR__ . '/cleanup_users_prod.php';
        if (!file_exists($scriptPath)) {
            echo "❌ Erreur: cleanup_users_prod.php non trouvé\n";
        } else {
            $scriptContent = file_get_contents($scriptPath);

            // Forcer mode RÉEL et skip confirmation
            $scriptContent = preg_replace('/\$DRY_RUN = true;/', '$DRY_RUN = false;', $scriptContent);
            $scriptContent = str_replace(
                'if (strtolower($confirmation) !== \'yes\')',
                'if (false) // Auto-confirmé via web'
            , $scriptContent);

            ob_start();
            try {
                eval('?>' . $scriptContent);
            } catch (Exception $e) {
                echo "❌ Erreur: " . $e->getMessage() . "\n";
            }
            $output = ob_get_clean();
            echo htmlspecialchars($output);
        }

        ?></pre>
        <p><a href="?token=<?= $SECURITY_TOKEN ?>&action=menu">← Retour au menu</a></p>
        <p class="warning">⚠️ N'oubliez pas de supprimer ce fichier après utilisation !</p>
    </div>

<?php endif; ?>

<div class="box">
    <p>Token actuel: <code><?= $SECURITY_TOKEN ?></code></p>
    <p><small>Ce fichier doit être supprimé après utilisation pour des raisons de sécurité.</small></p>
</div>

</body>
</html>
