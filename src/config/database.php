<?php
/**
 * Configuration de la base de données
 * Charger automatiquement depuis .env
 */

// Charger les variables d'environnement
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '=') !== false && strpos($line, '#') !== 0) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, '"\'');
            if (!empty($key)) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
            }
        }
    }
}

// Configuration de la base de données
// Détecter l'environnement
$isDocker = file_exists('/.dockerenv');
$isProduction = strpos($_SERVER['HTTP_HOST'] ?? '', 'fly-it.tech') !== false;

// Configuration selon l'environnement
if ($isProduction) {
    // Production - utiliser les vraies informations de la BDD OVH
    $dbHost = 'flyittaflyuser.mysql.db';  // Serveur MySQL OVH
    $dbPort = 3306;
    $dbName = 'flyittaflyuser';  // Nom de la BDD OVH
    $dbUser = 'flyittaflyuser';  // User MySQL OVH
    $dbPass = 'HelloLyon2024';  // Mot de passe de la DB en production
} else {
    // Local/Docker
    $dbHost = getenv('DB_HOST') ?: 'helios-mysql';
    $dbPort = getenv('DB_PORT') ?: 3306;
    $dbName = getenv('DB_NAME') ?: 'helios_db';
    $dbUser = getenv('DB_USER') ?: 'helios_user';
    $dbPass = getenv('DB_PASS') ?: 'helios_password';

    // Si dans Docker et DB_HOST contient un port, le séparer
    if ($dbHost && strpos($dbHost, ':') !== false) {
        list($dbHost, $dbPort) = explode(':', $dbHost);
    }

    // Si pas de host configuré, utiliser les défauts selon l'environnement
    if (!$dbHost) {
        $dbHost = $isDocker ? 'helios-mysql' : 'localhost';
    }
}

define('DB_CONFIG', [
    'host' => $dbHost,
    'port' => $dbPort,
    'name' => $dbName ?? (getenv('DB_NAME') ?: 'helios_db'),
    'user' => $dbUser ?? (getenv('DB_USER') ?: 'helios_user'),
    'pass' => $dbPass ?? (getenv('DB_PASS') ?: 'helios_password'),
    'charset' => 'utf8mb4'
]);

/**
 * Fonction helper pour obtenir une connexion PDO
 */
function getDB() {
    static $pdo = null;

    if ($pdo === null) {
        try {
            // Gérer le socket Unix pour la production
            if (strpos(DB_CONFIG['host'], '/') !== false) {
                // Socket Unix détecté
                $dsn = sprintf(
                    "mysql:unix_socket=%s;dbname=%s;charset=%s",
                    DB_CONFIG['host'],
                    DB_CONFIG['name'],
                    DB_CONFIG['charset']
                );
            } else {
                // Host standard avec port
                $dsn = sprintf(
                    "mysql:host=%s;port=%s;dbname=%s;charset=%s",
                    DB_CONFIG['host'],
                    DB_CONFIG['port'],
                    DB_CONFIG['name'],
                    DB_CONFIG['charset']
                );
            }

            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ];

            // Forcer UTF-8mb4 pour MySQL (si disponible)
            if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
                $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci";
            }

            $pdo = new PDO($dsn, DB_CONFIG['user'], DB_CONFIG['pass'], $options);

            // Double vérification de l'encodage
            $pdo->exec("SET NAMES utf8mb4");
            $pdo->exec("SET CHARACTER SET utf8mb4");
            $pdo->exec("SET character_set_connection=utf8mb4");
            $pdo->exec("SET character_set_results=utf8mb4");
            $pdo->exec("SET character_set_client=utf8mb4");
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());

            // En développement, afficher l'erreur
            if (getenv('APP_ENV') === 'development' || !getenv('APP_ENV')) {
                throw new Exception('Database connection failed: ' . $e->getMessage());
            }

            return null;
        }
    }

    return $pdo;
}

// Retourner la configuration pour compatibilité avec require
return [
    'host' => DB_CONFIG['host'],
    'port' => DB_CONFIG['port'],
    'dbname' => DB_CONFIG['name'],
    'username' => DB_CONFIG['user'],
    'password' => DB_CONFIG['pass'],
    'charset' => DB_CONFIG['charset']
];