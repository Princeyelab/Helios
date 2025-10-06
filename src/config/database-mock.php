<?php
/**
 * Mock Database pour développement sans MySQL
 * Retourne des données de démonstration
 */

class MockPDO {
    public function query($sql) {
        return new MockStatement();
    }

    public function prepare($sql) {
        return new MockStatement();
    }

    public function lastInsertId() {
        return rand(1, 1000);
    }
}

class MockStatement {
    public function execute($params = []) {
        return true;
    }

    public function fetch() {
        return [
            'id' => 1,
            'count' => 42,
            'ca' => 125000,
            'tjm_moyen' => 650,
            'taux' => 85.5
        ];
    }

    public function fetchAll() {
        return [
            ['id' => 1, 'name' => 'User 1'],
            ['id' => 2, 'name' => 'User 2']
        ];
    }
}

/**
 * Fonction helper pour obtenir une connexion PDO ou Mock
 */
function getDB() {
    static $pdo = null;

    if ($pdo === null) {
        try {
            // Essayer une vraie connexion si PDO MySQL est disponible
            if (extension_loaded('pdo_mysql')) {
                $dsn = sprintf(
                    "mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4",
                    getenv('DB_HOST') ?: 'localhost',
                    getenv('DB_PORT') ?: 3306,
                    getenv('DB_NAME') ?: 'helios_esn',
                    'utf8mb4'
                );

                $pdo = new PDO(
                    $dsn,
                    getenv('DB_USER') ?: 'root',
                    getenv('DB_PASS') ?: 'root',
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false
                    ]
                );
            } else {
                // Sinon utiliser le Mock
                $pdo = new MockPDO();
            }
        } catch (Exception $e) {
            // En cas d'erreur, utiliser le Mock
            error_log('Using Mock database: ' . $e->getMessage());
            $pdo = new MockPDO();
        }
    }

    return $pdo;
}