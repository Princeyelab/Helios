<?php

namespace Helpers;

/**
 * Helper pour gérer les chemins de manière portable
 * Compatible avec Docker local et déploiement sur serveur OVH
 */
class PathHelper
{
    /**
     * Obtenir le chemin racine du projet
     */
    public static function getRootPath()
    {
        // En Docker, la racine est /var/www/html
        if (self::isDocker()) {
            return '/var/www/html';
        }
        // Sinon, remonter de src/ vers la racine
        return dirname(dirname(__DIR__));
    }

    /**
     * Obtenir le chemin du dossier src
     */
    public static function getSrcPath()
    {
        return dirname(__DIR__);
    }

    /**
     * Obtenir le chemin du dossier uploads
     */
    public static function getUploadsPath()
    {
        return self::getRootPath() . DIRECTORY_SEPARATOR . 'uploads';
    }

    /**
     * Obtenir le chemin du dossier des factures
     */
    public static function getInvoicesPath()
    {
        return self::getUploadsPath() . DIRECTORY_SEPARATOR . 'invoices';
    }

    /**
     * Obtenir le chemin du dossier company
     */
    public static function getCompanyPath()
    {
        return self::getUploadsPath() . DIRECTORY_SEPARATOR . 'company';
    }

    /**
     * Obtenir le chemin du dossier documents
     */
    public static function getDocumentsPath()
    {
        return self::getUploadsPath() . DIRECTORY_SEPARATOR . 'documents';
    }

    /**
     * Obtenir le chemin du dossier payslips
     */
    public static function getPayslipsPath()
    {
        return self::getUploadsPath() . DIRECTORY_SEPARATOR . 'payslips';
    }

    /**
     * Obtenir le chemin du dossier avatars
     */
    public static function getAvatarsPath()
    {
        return self::getUploadsPath() . DIRECTORY_SEPARATOR . 'avatars';
    }

    /**
     * Obtenir le chemin du dossier chat
     */
    public static function getChatPath()
    {
        return self::getUploadsPath() . DIRECTORY_SEPARATOR . 'chat';
    }

    /**
     * Obtenir le chemin du dossier requests
     */
    public static function getRequestsPath()
    {
        return self::getUploadsPath() . DIRECTORY_SEPARATOR . 'requests';
    }

    /**
     * Obtenir le chemin du dossier assets
     */
    public static function getAssetsPath()
    {
        return self::getSrcPath() . DIRECTORY_SEPARATOR . 'assets';
    }

    /**
     * Obtenir le chemin du dossier images
     */
    public static function getImagesPath()
    {
        return self::getAssetsPath() . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'img';
    }

    /**
     * Créer un dossier s'il n'existe pas
     */
    public static function ensureDirectoryExists($path)
    {
        if (!is_dir($path)) {
            return mkdir($path, 0777, true);
        }
        return true;
    }

    /**
     * Normaliser un chemin (remplacer les séparateurs pour l'OS courant)
     */
    public static function normalizePath($path)
    {
        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
    }

    /**
     * Obtenir l'URL relative d'un fichier dans uploads
     */
    public static function getUploadUrl($relativePath)
    {
        // Retourner une URL relative qui fonctionnera partout
        return '/uploads/' . str_replace('\\', '/', $relativePath);
    }

    /**
     * Vérifier si on est en environnement Docker
     */
    public static function isDocker()
    {
        return file_exists('/.dockerenv') || getenv('DOCKER_CONTAINER') === 'true';
    }

    /**
     * Obtenir le chemin de base selon l'environnement
     */
    public static function getBasePath()
    {
        if (self::isDocker()) {
            return '/var/www/html';
        }
        return self::getRootPath();
    }

    /**
     * Construire un chemin sécurisé (protection contre directory traversal)
     */
    public static function securePath($basePath, $relativePath)
    {
        $fullPath = realpath($basePath . DIRECTORY_SEPARATOR . $relativePath);
        $baseRealPath = realpath($basePath);

        // Vérifier que le chemin résolu est bien dans le dossier de base
        if ($fullPath === false || strpos($fullPath, $baseRealPath) !== 0) {
            return false;
        }

        return $fullPath;
    }

    /**
     * Obtenir le chemin du fichier de configuration de la base de données
     */
    public static function getConfigPath()
    {
        return self::getSrcPath() . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
    }
}