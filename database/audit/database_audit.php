<?php
/**
 * Audit complet de la base de données Helios
 * Analyse de performance, intégrité et optimisation
 */

require_once dirname(__DIR__, 2) . '/src/app/Core/Database.php';
use App\Core\Database;

class DatabaseAudit {
    private $db;
    private $report = [];

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    public function runFullAudit() {
        echo "🔍 AUDIT COMPLET DE LA BASE DE DONNÉES HELIOS\n";
        echo "=" . str_repeat("=", 60) . "\n\n";

        $this->auditTables();
        $this->auditIndexes();
        $this->auditForeignKeys();
        $this->auditDataIntegrity();
        $this->auditPerformance();
        $this->auditNormalization();
        $this->auditSecurity();

        $this->generateReport();
    }

    private function auditTables() {
        echo "📋 Audit des tables...\n";
        $stmt = $this->db->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tables as $table) {
            // Structure de la table
            $stmt = $this->db->query("SHOW CREATE TABLE $table");
            $createTable = $stmt->fetch(PDO::FETCH_ASSOC);

            // Taille de la table
            $stmt = $this->db->query("
                SELECT
                    table_rows as rows,
                    data_length as data_size,
                    index_length as index_size,
                    (data_length + index_length) as total_size
                FROM information_schema.tables
                WHERE table_schema = DATABASE()
                AND table_name = '$table'
            ");
            $tableInfo = $stmt->fetch(PDO::FETCH_ASSOC);

            // Colonnes
            $stmt = $this->db->query("DESCRIBE $table");
            $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $this->report['tables'][$table] = [
                'columns' => $columns,
                'rows' => $tableInfo['rows'],
                'size' => $tableInfo['total_size'],
                'create_statement' => $createTable['Create Table']
            ];

            echo "  ✓ Table $table: {$tableInfo['rows']} lignes, " .
                 $this->formatBytes($tableInfo['total_size']) . "\n";
        }
    }

    private function auditIndexes() {
        echo "\n🔑 Audit des index...\n";
        $stmt = $this->db->query("
            SELECT
                table_name,
                index_name,
                non_unique,
                GROUP_CONCAT(column_name ORDER BY seq_in_index) as columns
            FROM information_schema.statistics
            WHERE table_schema = DATABASE()
            GROUP BY table_name, index_name
        ");
        $indexes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $missingIndexes = [];

        // Analyser les requêtes lentes potentielles
        foreach ($this->report['tables'] as $table => $info) {
            // Vérifier les colonnes foreign key sans index
            $stmt = $this->db->query("
                SELECT COLUMN_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = '$table'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            $fkColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);

            foreach ($fkColumns as $col) {
                $hasIndex = false;
                foreach ($indexes as $idx) {
                    if ($idx['table_name'] == $table && strpos($idx['columns'], $col) === 0) {
                        $hasIndex = true;
                        break;
                    }
                }
                if (!$hasIndex) {
                    $missingIndexes[] = "$table.$col (Foreign Key sans index)";
                }
            }
        }

        $this->report['indexes'] = [
            'total' => count($indexes),
            'missing' => $missingIndexes,
            'list' => $indexes
        ];

        echo "  ✓ " . count($indexes) . " index trouvés\n";
        if (count($missingIndexes) > 0) {
            echo "  ⚠️ " . count($missingIndexes) . " index manquants détectés\n";
        }
    }

    private function auditForeignKeys() {
        echo "\n🔗 Audit des clés étrangères...\n";
        $stmt = $this->db->query("
            SELECT
                CONSTRAINT_NAME,
                TABLE_NAME,
                COLUMN_NAME,
                REFERENCED_TABLE_NAME,
                REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
            AND REFERENCED_TABLE_NAME IS NOT NULL
        ");
        $foreignKeys = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->report['foreign_keys'] = [
            'total' => count($foreignKeys),
            'list' => $foreignKeys
        ];

        echo "  ✓ " . count($foreignKeys) . " clés étrangères\n";

        // Vérifier l'intégrité référentielle
        $orphans = [];
        foreach ($foreignKeys as $fk) {
            $stmt = $this->db->query("
                SELECT COUNT(*) as orphan_count
                FROM {$fk['TABLE_NAME']} t1
                LEFT JOIN {$fk['REFERENCED_TABLE_NAME']} t2
                ON t1.{$fk['COLUMN_NAME']} = t2.{$fk['REFERENCED_COLUMN_NAME']}
                WHERE t1.{$fk['COLUMN_NAME']} IS NOT NULL
                AND t2.{$fk['REFERENCED_COLUMN_NAME']} IS NULL
            ");
            $orphanCount = $stmt->fetch(PDO::FETCH_COLUMN);
            if ($orphanCount > 0) {
                $orphans[] = "{$fk['TABLE_NAME']}.{$fk['COLUMN_NAME']} : $orphanCount orphelins";
            }
        }

        if (count($orphans) > 0) {
            echo "  ⚠️ Enregistrements orphelins trouvés:\n";
            foreach ($orphans as $orphan) {
                echo "    - $orphan\n";
            }
        }
    }

    private function auditDataIntegrity() {
        echo "\n✅ Audit d'intégrité des données...\n";

        $issues = [];

        // Vérifier les doublons potentiels
        $duplicateChecks = [
            'users' => ['email'],
            'consultants' => ['email'],
            'clients' => ['name']
        ];

        foreach ($duplicateChecks as $table => $columns) {
            if (!isset($this->report['tables'][$table])) continue;

            foreach ($columns as $column) {
                $stmt = $this->db->query("
                    SELECT $column, COUNT(*) as count
                    FROM $table
                    GROUP BY $column
                    HAVING count > 1
                ");
                $duplicates = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (count($duplicates) > 0) {
                    $issues[] = "Doublons dans $table.$column : " . count($duplicates);
                }
            }
        }

        // Vérifier les valeurs NULL inappropriées
        foreach ($this->report['tables'] as $table => $info) {
            foreach ($info['columns'] as $col) {
                if ($col['Null'] == 'NO' && $col['Default'] === null && $col['Extra'] != 'auto_increment') {
                    $stmt = $this->db->query("
                        SELECT COUNT(*) FROM $table WHERE {$col['Field']} IS NULL
                    ");
                    $nullCount = $stmt->fetch(PDO::FETCH_COLUMN);
                    if ($nullCount > 0) {
                        $issues[] = "NULL dans $table.{$col['Field']} (NOT NULL) : $nullCount";
                    }
                }
            }
        }

        $this->report['integrity'] = [
            'issues' => $issues
        ];

        if (count($issues) > 0) {
            echo "  ⚠️ " . count($issues) . " problèmes d'intégrité trouvés\n";
        } else {
            echo "  ✓ Aucun problème d'intégrité détecté\n";
        }
    }

    private function auditPerformance() {
        echo "\n⚡ Audit de performance...\n";

        $suggestions = [];

        // Tables sans clé primaire
        foreach ($this->report['tables'] as $table => $info) {
            $hasPK = false;
            foreach ($info['columns'] as $col) {
                if ($col['Key'] == 'PRI') {
                    $hasPK = true;
                    break;
                }
            }
            if (!$hasPK) {
                $suggestions[] = "Table $table sans clé primaire";
            }
        }

        // Colonnes VARCHAR trop larges
        foreach ($this->report['tables'] as $table => $info) {
            foreach ($info['columns'] as $col) {
                if (strpos($col['Type'], 'varchar') !== false) {
                    preg_match('/varchar\((\d+)\)/', $col['Type'], $matches);
                    if (isset($matches[1]) && $matches[1] > 255) {
                        $suggestions[] = "$table.{$col['Field']} : VARCHAR({$matches[1]}) - considérer TEXT";
                    }
                }
            }
        }

        $this->report['performance'] = [
            'suggestions' => $suggestions
        ];

        echo "  ✓ " . count($suggestions) . " suggestions d'optimisation\n";
    }

    private function auditNormalization() {
        echo "\n📐 Audit de normalisation...\n";

        $denormalized = [];

        // Détecter les colonnes calculables
        $calculablePatterns = [
            'total', 'sum', 'count', 'average', 'avg'
        ];

        foreach ($this->report['tables'] as $table => $info) {
            foreach ($info['columns'] as $col) {
                foreach ($calculablePatterns as $pattern) {
                    if (stripos($col['Field'], $pattern) !== false) {
                        $denormalized[] = "$table.{$col['Field']} - potentiellement calculable";
                    }
                }
            }
        }

        $this->report['normalization'] = [
            'issues' => $denormalized
        ];

        echo "  ✓ " . count($denormalized) . " colonnes potentiellement dénormalisées\n";
    }

    private function auditSecurity() {
        echo "\n🔒 Audit de sécurité...\n";

        $security = [];

        // Vérifier les colonnes sensibles sans chiffrement
        $sensitivePatterns = ['password', 'token', 'secret', 'api_key'];

        foreach ($this->report['tables'] as $table => $info) {
            foreach ($info['columns'] as $col) {
                foreach ($sensitivePatterns as $pattern) {
                    if (stripos($col['Field'], $pattern) !== false) {
                        if ($col['Field'] != 'password') { // password est hashé
                            $security[] = "$table.{$col['Field']} - données sensibles potentielles";
                        }
                    }
                }
            }
        }

        $this->report['security'] = [
            'concerns' => $security
        ];

        echo "  ✓ " . count($security) . " points de sécurité à vérifier\n";
    }

    private function generateReport() {
        echo "\n📊 RAPPORT D'AUDIT\n";
        echo "=" . str_repeat("=", 60) . "\n\n";

        // Sauvegarder le rapport
        file_put_contents(
            __DIR__ . '/audit_report_' . date('Y-m-d_H-i-s') . '.json',
            json_encode($this->report, JSON_PRETTY_PRINT)
        );

        echo "✅ Rapport d'audit généré avec succès\n";

        // Résumé
        echo "\n📈 RÉSUMÉ:\n";
        echo "  • Tables: " . count($this->report['tables']) . "\n";
        echo "  • Index: " . $this->report['indexes']['total'] . "\n";
        echo "  • Clés étrangères: " . $this->report['foreign_keys']['total'] . "\n";
        echo "  • Problèmes d'intégrité: " . count($this->report['integrity']['issues']) . "\n";
        echo "  • Suggestions performance: " . count($this->report['performance']['suggestions']) . "\n";
        echo "  • Problèmes normalisation: " . count($this->report['normalization']['issues']) . "\n";
        echo "  • Points sécurité: " . count($this->report['security']['concerns']) . "\n";
    }

    private function formatBytes($bytes) {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return round($bytes, 2) . ' ' . $units[$i];
    }
}

// Exécuter l'audit
$audit = new DatabaseAudit();
$audit->runFullAudit();
?>