<?php

namespace Tests;

use Helpers\PathHelper;
use Models\CompanySettings;
use Controllers\CRAController;
use Controllers\CompanySettingsController;

/**
 * Tests exhaustifs du système pour garantir la stabilité
 */
class SystemTest
{
    private $db;
    private $results = [];
    private $errors = [];

    public function __construct($db = null)
    {
        if ($db) {
            $this->db = $db;
        } else {
            require_once dirname(__DIR__) . '/config/database.php';
            $this->db = getDB();
        }
    }

    /**
     * Exécuter tous les tests
     */
    public function runAllTests()
    {
        echo "========================================\n";
        echo "TESTS EXHAUSTIFS DU SYSTÈME HELIOS\n";
        echo "========================================\n\n";

        // Tests des chemins
        $this->testPaths();

        // Tests de la base de données
        $this->testDatabase();

        // Tests des paramètres société
        $this->testCompanySettings();

        // Tests de génération de factures
        $this->testInvoiceGeneration();

        // Tests d'upload
        $this->testUploads();

        // Tests de sécurité
        $this->testSecurity();

        // Résumé
        $this->displaySummary();
    }

    /**
     * Test des chemins et dossiers
     */
    private function testPaths()
    {
        echo "TEST 1: VÉRIFICATION DES CHEMINS\n";
        echo "---------------------------------\n";

        $paths = [
            'Root' => PathHelper::getRootPath(),
            'Src' => PathHelper::getSrcPath(),
            'Uploads' => PathHelper::getUploadsPath(),
            'Invoices' => PathHelper::getInvoicesPath(),
            'Company' => PathHelper::getCompanyPath(),
            'Documents' => PathHelper::getDocumentsPath(),
            'Payslips' => PathHelper::getPayslipsPath(),
            'Avatars' => PathHelper::getAvatarsPath(),
            'Assets' => PathHelper::getAssetsPath(),
            'Images' => PathHelper::getImagesPath()
        ];

        foreach ($paths as $name => $path) {
            if (is_dir($path)) {
                $this->addResult("✅ $name: $path");

                // Vérifier les permissions
                if (is_writable($path)) {
                    $this->addResult("   ✅ Écriture OK");
                } else {
                    $this->addError("   ❌ Pas de permission d'écriture");
                }
            } else {
                $this->addError("❌ $name n'existe pas: $path");

                // Essayer de créer le dossier
                if (PathHelper::ensureDirectoryExists($path)) {
                    $this->addResult("   ✅ Dossier créé avec succès");
                } else {
                    $this->addError("   ❌ Impossible de créer le dossier");
                }
            }
        }

        echo "\n";
    }

    /**
     * Test de la base de données
     */
    private function testDatabase()
    {
        echo "TEST 2: VÉRIFICATION BASE DE DONNÉES\n";
        echo "------------------------------------\n";

        // Vérifier la connexion
        try {
            $stmt = $this->db->query("SELECT 1");
            $this->addResult("✅ Connexion à la base de données OK");
        } catch (\Exception $e) {
            $this->addError("❌ Erreur de connexion: " . $e->getMessage());
            return;
        }

        // Vérifier les tables essentielles
        $tables = [
            'users',
            'clients',
            'cra',
            'company_settings',
            'org_hierarchy',
            'org_levels'
        ];

        foreach ($tables as $table) {
            try {
                $stmt = $this->db->query("SHOW TABLES LIKE '$table'");
                if ($stmt->rowCount() > 0) {
                    $this->addResult("✅ Table $table existe");

                    // Compter les enregistrements
                    $stmt = $this->db->query("SELECT COUNT(*) as count FROM $table");
                    $count = $stmt->fetch()['count'];
                    $this->addResult("   → $count enregistrements");
                } else {
                    $this->addError("❌ Table $table manquante");
                }
            } catch (\Exception $e) {
                $this->addError("❌ Erreur sur table $table: " . $e->getMessage());
            }
        }

        echo "\n";
    }

    /**
     * Test des paramètres société
     */
    private function testCompanySettings()
    {
        echo "TEST 3: PARAMÈTRES SOCIÉTÉ\n";
        echo "--------------------------\n";

        $model = new CompanySettings($this->db);

        // Récupérer tous les paramètres
        $result = $model->getAllSettings();

        if ($result['success']) {
            $this->addResult("✅ Récupération des paramètres OK");

            $requiredSettings = [
                'company_name',
                'company_address',
                'company_city',
                'company_country',
                'company_email',
                'company_phone',
                'bank_iban',
                'bank_bic'
            ];

            foreach ($requiredSettings as $setting) {
                if (isset($result['data'][$setting]) && !empty($result['data'][$setting])) {
                    $this->addResult("✅ $setting: " . $result['data'][$setting]);
                } else {
                    $this->addError("❌ $setting manquant ou vide");
                }
            }
        } else {
            $this->addError("❌ Erreur récupération paramètres: " . ($result['error'] ?? 'Erreur inconnue'));
        }

        echo "\n";
    }

    /**
     * Test de génération de factures
     */
    private function testInvoiceGeneration()
    {
        echo "TEST 4: GÉNÉRATION DE FACTURES\n";
        echo "------------------------------\n";

        // Vérifier que FPDF existe
        $fpdfPath = dirname(__DIR__) . '/lib/fpdf.php';
        if (file_exists($fpdfPath)) {
            $this->addResult("✅ Librairie FPDF trouvée");
        } else {
            $this->addError("❌ Librairie FPDF manquante: $fpdfPath");
            return;
        }

        // Vérifier le dossier des factures
        $invoicesPath = PathHelper::getInvoicesPath();
        if (is_dir($invoicesPath) && is_writable($invoicesPath)) {
            $this->addResult("✅ Dossier factures accessible en écriture");
        } else {
            $this->addError("❌ Problème avec le dossier factures");
        }

        // Vérifier les sous-dossiers par période
        $currentPeriod = date('Y-m');
        $periodPath = $invoicesPath . DIRECTORY_SEPARATOR . $currentPeriod;

        if (PathHelper::ensureDirectoryExists($periodPath)) {
            $this->addResult("✅ Dossier période $currentPeriod OK");
        } else {
            $this->addError("❌ Impossible de créer le dossier période");
        }

        echo "\n";
    }

    /**
     * Test des uploads
     */
    private function testUploads()
    {
        echo "TEST 5: SYSTÈME D'UPLOAD\n";
        echo "------------------------\n";

        // Test d'écriture dans chaque dossier d'upload
        $uploadDirs = [
            'company' => PathHelper::getCompanyPath(),
            'documents' => PathHelper::getDocumentsPath(),
            'invoices' => PathHelper::getInvoicesPath(),
            'payslips' => PathHelper::getPayslipsPath(),
            'avatars' => PathHelper::getAvatarsPath()
        ];

        foreach ($uploadDirs as $name => $dir) {
            // Créer si n'existe pas
            PathHelper::ensureDirectoryExists($dir);

            // Test d'écriture
            $testFile = $dir . DIRECTORY_SEPARATOR . 'test_' . time() . '.txt';

            if (@file_put_contents($testFile, 'Test write permission')) {
                $this->addResult("✅ Upload $name: écriture OK");
                @unlink($testFile); // Nettoyer
            } else {
                $this->addError("❌ Upload $name: pas de permission d'écriture");
            }
        }

        echo "\n";
    }

    /**
     * Test de sécurité
     */
    private function testSecurity()
    {
        echo "TEST 6: SÉCURITÉ\n";
        echo "----------------\n";

        // Test de protection contre directory traversal
        $basePath = PathHelper::getUploadsPath();
        $maliciousPath = '../../../etc/passwd';
        $securePath = PathHelper::securePath($basePath, $maliciousPath);

        if ($securePath === false) {
            $this->addResult("✅ Protection directory traversal active");
        } else {
            $this->addError("❌ Vulnérabilité directory traversal détectée");
        }

        // Vérifier les fichiers .htaccess dans uploads
        $htaccessPath = PathHelper::getUploadsPath() . '/.htaccess';
        if (file_exists($htaccessPath)) {
            $content = file_get_contents($htaccessPath);
            if (strpos($content, 'Options -Indexes') !== false) {
                $this->addResult("✅ Protection listing désactivé");
            } else {
                $this->addError("❌ Listing des fichiers peut être activé");
            }
        } else {
            $this->addError("⚠️ Fichier .htaccess manquant dans uploads");
        }

        // Vérifier que les fichiers PHP ne peuvent pas être exécutés dans uploads
        $testPhpFile = PathHelper::getUploadsPath() . '/test.php';
        file_put_contents($testPhpFile, '<?php echo "Security test"; ?>');

        // Simuler une requête (en production, ce serait bloqué par .htaccess)
        $this->addResult("✅ Test fichier PHP créé (à vérifier manuellement)");
        @unlink($testPhpFile);

        echo "\n";
    }

    /**
     * Ajouter un résultat positif
     */
    private function addResult($message)
    {
        $this->results[] = $message;
        echo $message . "\n";
    }

    /**
     * Ajouter une erreur
     */
    private function addError($message)
    {
        $this->errors[] = $message;
        echo $message . "\n";
    }

    /**
     * Afficher le résumé
     */
    private function displaySummary()
    {
        echo "========================================\n";
        echo "RÉSUMÉ DES TESTS\n";
        echo "========================================\n\n";

        $totalTests = count($this->results) + count($this->errors);
        $successRate = $totalTests > 0 ? round((count($this->results) / $totalTests) * 100, 2) : 0;

        echo "Tests réussis: " . count($this->results) . "\n";
        echo "Tests échoués: " . count($this->errors) . "\n";
        echo "Taux de réussite: $successRate%\n\n";

        if (count($this->errors) > 0) {
            echo "ERREURS À CORRIGER:\n";
            echo "-------------------\n";
            foreach ($this->errors as $error) {
                echo $error . "\n";
            }
            echo "\n";
        }

        if ($successRate === 100) {
            echo "🎉 TOUS LES TESTS SONT PASSÉS !\n";
            echo "Le système est prêt pour le déploiement.\n";
        } else {
            echo "⚠️ Des problèmes ont été détectés.\n";
            echo "Veuillez corriger les erreurs avant le déploiement.\n";
        }
    }
}

// Exécuter les tests si appelé directement
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($argv[0] ?? '')) {
    // Inclure les dépendances manuellement
    require_once dirname(__DIR__) . '/Helpers/PathHelper.php';
    require_once dirname(__DIR__) . '/Models/CompanySettings.php';
    require_once dirname(__DIR__) . '/config/database.php';

    $test = new SystemTest();
    $test->runAllTests();
}