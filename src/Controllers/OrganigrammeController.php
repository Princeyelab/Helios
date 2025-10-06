<?php

namespace Controllers;

use PDO;
use Exception;
use Models\Organigramme;

class OrganigrammeController {
    private $db;
    private $orgModel;

    public function __construct($db = null) {
        if ($db) {
            $this->db = $db;
        } else {
            // Obtenir la connexion à la base de données
            require_once __DIR__ . '/../config/database.php';
            $this->db = getDB();
        }

        $this->orgModel = new Organigramme($this->db);
    }

    /**
     * Sauvegarder la structure de l'organigramme
     */
    public function saveStructure() {
        // Vérifier que l'utilisateur est admin
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès non autorisé'];
        }

        // Récupérer les données JSON
        $input = json_decode(file_get_contents('php://input'), true);

        // Validation basique - accepter soit l'ancien format (CEO) soit le nouveau (levels)
        if (!$input) {
            return ['success' => false, 'error' => 'Données invalides'];
        }

        // Si c'est le nouveau format avec levels et assignments
        if (isset($input['levels']) && isset($input['assignments'])) {
            return $this->orgModel->saveStructure($input, $_SESSION['user_id']);
        }

        // Si c'est l'ancien format avec CEO (compatibilité)
        if (isset($input['ceo'])) {
            return $this->orgModel->saveStructure($input, $_SESSION['user_id']);
        }

        return ['success' => false, 'error' => 'Format de données non reconnu'];
    }

    /**
     * Sauvegarder la hiérarchie de l'organigramme (legacy)
     */
    public function save() {
        return $this->saveStructure();
    }

    /**
     * Charger la structure de l'organigramme
     */
    public function getStructure() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        return $this->orgModel->loadStructure();
    }

    /**
     * Charger la hiérarchie existante (legacy)
     */
    public function load() {
        return $this->getStructure();
    }

    /**
     * Obtenir les statistiques de l'organigramme
     */
    public function getStats() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        return $this->orgModel->getStatistics();
    }

    /**
     * Gestion des niveaux hiérarchiques
     */
    public function getLevels() {
        return $this->orgModel->getLevels();
    }

    public function createLevel() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès non autorisé'];
        }

        $input = json_decode(file_get_contents('php://input'), true);

        if (!$input || !isset($input['name'])) {
            return ['success' => false, 'error' => 'Nom du niveau requis'];
        }

        return $this->orgModel->createLevel(
            $input['name'],
            $input['description'] ?? '',
            $input['order'] ?? 0
        );
    }

    public function updateLevel($id) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès non autorisé'];
        }

        $input = json_decode(file_get_contents('php://input'), true);

        if (!$input || !isset($input['name'])) {
            return ['success' => false, 'error' => 'Nom du niveau requis'];
        }

        return $this->orgModel->updateLevel(
            $id,
            $input['name'],
            $input['description'] ?? '',
            $input['order'] ?? 0
        );
    }

    public function deleteLevel($id) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès non autorisé'];
        }

        return $this->orgModel->deleteLevel($id);
    }

    /**
     * Obtenir l'historique des changements
     */
    public function getHistory() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès non autorisé'];
        }

        $limit = $_GET['limit'] ?? 10;
        return $this->orgModel->getHistory($limit);
    }

    /**
     * Obtenir la liste des employés pour l'organigramme
     */
    public function getEmployees() {
        try {
            $stmt = $this->db->prepare("
                SELECT
                    u.id,
                    u.first_name,
                    u.last_name,
                    u.email,
                    u.phone,
                    u.position,
                    u.department,
                    u.city,
                    u.manager_id,
                    u.role,
                    u.created_at,
                    CONCAT(m.first_name, ' ', m.last_name) as manager_name
                FROM users u
                LEFT JOIN users m ON u.manager_id = m.id
                WHERE u.status = 'active'
                ORDER BY u.position DESC, u.first_name ASC
            ");
            $stmt->execute();
            $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'success' => true,
                'employees' => $employees
            ];
        } catch (Exception $e) {
            error_log('Erreur récupération employés: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération des employés'
            ];
        }
    }

    /**
     * Afficher la page de l'organigramme
     */
    public function index() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        include __DIR__ . '/../Views/organigramme.phtml';
    }
}