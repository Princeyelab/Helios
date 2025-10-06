<?php

namespace Controllers;

use Models\CompanySettings;

class CompanySettingsController
{
    private $model;

    public function __construct($db = null)
    {
        $this->model = new CompanySettings($db);
    }

    /**
     * Récupérer tous les paramètres
     */
    public function getSettings()
    {
        // Vérifier les droits admin
        if (!$this->isAdmin()) {
            return [
                'success' => false,
                'error' => 'Accès non autorisé'
            ];
        }

        return $this->model->getAllSettings();
    }

    /**
     * Mettre à jour les paramètres
     */
    public function updateSettings()
    {
        // Vérifier les droits admin
        if (!$this->isAdmin()) {
            return [
                'success' => false,
                'error' => 'Accès non autorisé'
            ];
        }

        $input = json_decode(file_get_contents('php://input'), true);

        if (!$input || !is_array($input)) {
            return [
                'success' => false,
                'error' => 'Données invalides'
            ];
        }

        $userId = $_SESSION['user_id'] ?? null;
        return $this->model->updateMultipleSettings($input, $userId);
    }

    /**
     * Upload du logo
     */
    public function uploadLogo()
    {
        // Vérifier les droits admin
        if (!$this->isAdmin()) {
            return [
                'success' => false,
                'error' => 'Accès non autorisé'
            ];
        }

        if (!isset($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
            return [
                'success' => false,
                'error' => 'Aucun fichier uploadé ou erreur d\'upload'
            ];
        }

        $userId = $_SESSION['user_id'] ?? null;
        return $this->model->uploadLogo($_FILES['logo'], $userId);
    }

    /**
     * Vérifier si l'utilisateur est admin
     */
    private function isAdmin()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        return (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') ||
               (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');
    }
}