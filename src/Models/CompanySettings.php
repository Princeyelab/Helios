<?php

namespace Models;

use PDO;

class CompanySettings
{
    private $db;

    public function __construct($db = null)
    {
        if ($db) {
            $this->db = $db;
        } else {
            require_once __DIR__ . '/../config/database.php';
            $this->db = getDB();
        }
    }

    /**
     * Récupérer tous les paramètres
     */
    public function getAllSettings()
    {
        try {
            $stmt = $this->db->prepare("
                SELECT setting_key, setting_value
                FROM company_settings
                ORDER BY setting_key
            ");
            $stmt->execute();

            $settings = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }

            return [
                'success' => true,
                'data' => $settings
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer un paramètre spécifique
     */
    public function getSetting($key)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT setting_value
                FROM company_settings
                WHERE setting_key = ?
            ");
            $stmt->execute([$key]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            return $result ? $result['setting_value'] : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Mettre à jour un paramètre
     */
    public function updateSetting($key, $value, $userId = null)
    {
        try {
            // Vérifier si le paramètre existe
            $stmt = $this->db->prepare("
                SELECT id FROM company_settings WHERE setting_key = ?
            ");
            $stmt->execute([$key]);

            if ($stmt->rowCount() > 0) {
                // Mise à jour
                $stmt = $this->db->prepare("
                    UPDATE company_settings
                    SET setting_value = ?, updated_by = ?, updated_at = NOW()
                    WHERE setting_key = ?
                ");
                $stmt->execute([$value, $userId, $key]);
            } else {
                // Insertion
                $stmt = $this->db->prepare("
                    INSERT INTO company_settings (setting_key, setting_value, updated_by)
                    VALUES (?, ?, ?)
                ");
                $stmt->execute([$key, $value, $userId]);
            }

            return [
                'success' => true,
                'message' => 'Paramètre mis à jour'
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Mettre à jour plusieurs paramètres
     */
    public function updateMultipleSettings($settings, $userId = null)
    {
        try {
            $this->db->beginTransaction();

            foreach ($settings as $key => $value) {
                $this->updateSetting($key, $value, $userId);
            }

            $this->db->commit();

            return [
                'success' => true,
                'message' => 'Paramètres mis à jour'
            ];
        } catch (\Exception $e) {
            $this->db->rollBack();
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Upload du logo de l'entreprise
     */
    public function uploadLogo($file, $userId = null)
    {
        try {
            $uploadDir = dirname(dirname(__DIR__)) . '/uploads/company/';

            // Créer le dossier si nécessaire
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            // Valider le fichier
            $allowedTypes = ['image/png', 'image/jpeg', 'image/jpg'];
            if (!in_array($file['type'], $allowedTypes)) {
                throw new \Exception('Type de fichier non autorisé. Utilisez PNG ou JPG.');
            }

            // Limiter la taille à 5MB
            if ($file['size'] > 5 * 1024 * 1024) {
                throw new \Exception('Le fichier est trop volumineux (max 5MB).');
            }

            // Générer un nom unique
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'logo_' . time() . '.' . $extension;
            $filepath = $uploadDir . $filename;

            // Déplacer le fichier
            if (!move_uploaded_file($file['tmp_name'], $filepath)) {
                throw new \Exception('Erreur lors de l\'upload du fichier.');
            }

            // Mettre à jour en base de données
            $this->updateSetting('company_logo', $filename, $userId);

            return [
                'success' => true,
                'filename' => $filename,
                'message' => 'Logo uploadé avec succès'
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
}