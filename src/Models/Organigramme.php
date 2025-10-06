<?php

namespace Models;

use PDO;
use Exception;

class Organigramme {
    private $db;

    public function __construct($db = null) {
        if ($db) {
            $this->db = $db;
        } else {
            // Utiliser la fonction getDB() du fichier config/database.php
            require_once __DIR__ . '/../config/database.php';
            $this->db = getDB();
        }
    }

    /**
     * Sauvegarder la structure complète de l'organigramme
     * @param array $structure Structure hiérarchique avec CEO, directeurs, managers, employés
     * @param int $userId ID de l'utilisateur qui sauvegarde
     * @return array Résultat de l'opération
     */
    public function saveStructure($structure, $userId) {
        $transactionStarted = false;

        try {
            // Démarrer la transaction seulement si pas déjà dans une
            if (!$this->db->inTransaction()) {
                $this->db->beginTransaction();
                $transactionStarted = true;
            }

            // Créer les tables si elles n'existent pas (ne lance pas d'exception)
            $this->createTables();

            // Réinitialiser tous les manager_id dans la table users
            try {
                $stmt = $this->db->prepare("UPDATE users SET manager_id = NULL");
                $stmt->execute();
            } catch (Exception $e) {
                error_log('Note: Reset manager_id: ' . $e->getMessage());
            }

            // Sauvegarder la structure hiérarchique
            $this->updateHierarchyRelations($structure);

            // Sauvegarder dans la table org_hierarchy pour l'historique (optionnel)
            $this->saveHierarchyHistory($structure, $userId);

            // Valider la transaction seulement si on l'a démarrée
            if ($transactionStarted && $this->db->inTransaction()) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'message' => 'Structure de l\'organigramme sauvegardée avec succès'
            ];

        } catch (Exception $e) {
            // Rollback seulement si on a démarré la transaction et qu'elle est active
            if ($transactionStarted && $this->db->inTransaction()) {
                try {
                    $this->db->rollBack();
                } catch (Exception $rollbackException) {
                    error_log('Erreur lors du rollback: ' . $rollbackException->getMessage());
                }
            }

            error_log('Erreur sauvegarde organigramme: ' . $e->getMessage());

            return [
                'success' => false,
                'error' => 'Erreur lors de la sauvegarde: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Charger la structure de l'organigramme
     * @return array Structure hiérarchique
     */
    public function loadStructure() {
        try {
            // D'abord essayer de récupérer depuis org_hierarchy
            $savedStructure = $this->getLatestHierarchy();

            if ($savedStructure) {
                // Si la structure a le nouveau format avec levels et assignments
                if (isset($savedStructure['levels']) && isset($savedStructure['assignments'])) {
                    return [
                        'success' => true,
                        'data' => $savedStructure // Retourner directement avec 'data'
                    ];
                }

                // Si c'est l'ancien format, le retourner tel quel
                return [
                    'success' => true,
                    'hierarchy' => $savedStructure
                ];
            }

            // Sinon construire depuis les relations users
            $hierarchy = $this->buildHierarchyFromUsers();

            return [
                'success' => true,
                'hierarchy' => $hierarchy
            ];

        } catch (Exception $e) {
            error_log('Erreur chargement organigramme: ' . $e->getMessage());
            return [
                'success' => true,
                'data' => [
                    'levels' => [],
                    'assignments' => []
                ]
            ];
        }
    }

    /**
     * Mettre à jour les relations manager_id dans la table users
     * @param array $structure Structure hiérarchique
     */
    private function updateHierarchyRelations($structure) {
        // Gérer le nouveau format avec levels et assignments
        if (isset($structure['levels']) && isset($structure['assignments'])) {
            $this->updateLevelsAndAssignments($structure);
            return;
        }

        // Ancien format avec CEO (compatibilité)
        $ceoId = $structure['ceo'] ?? null;
        $directors = $structure['directors'] ?? [];
        $managers = $structure['managers'] ?? [];
        $employees = $structure['employees'] ?? [];

        if (!$ceoId) {
            // Si pas de CEO et pas de levels non plus, on ne fait rien
            return;
        }

        // Vérifier que le CEO existe
        $stmt = $this->db->prepare("SELECT id FROM users WHERE id = ? AND status = 'active'");
        $stmt->execute([$ceoId]);
        if (!$stmt->fetch()) {
            throw new Exception('CEO introuvable ou inactif');
        }

        // Le CEO n'a pas de manager
        $stmt = $this->db->prepare("UPDATE users SET manager_id = NULL WHERE id = ?");
        $stmt->execute([$ceoId]);

        // Définir les directeurs (leur manager est le CEO)
        if (!empty($directors)) {
            $stmt = $this->db->prepare("UPDATE users SET manager_id = ? WHERE id = ? AND status = 'active'");
            foreach ($directors as $directorId) {
                $stmt->execute([$ceoId, $directorId]);
            }
        }

        // Définir les managers (leur manager est un directeur ou le CEO si pas de directeurs)
        if (!empty($managers)) {
            $defaultManagerId = !empty($directors) ? $directors[0] : $ceoId;
            $stmt = $this->db->prepare("UPDATE users SET manager_id = ? WHERE id = ? AND status = 'active'");
            foreach ($managers as $managerId) {
                $stmt->execute([$defaultManagerId, $managerId]);
            }
        }

        // Définir les employés (leur manager est un manager ou un directeur ou le CEO)
        if (!empty($employees)) {
            $defaultManagerId = !empty($managers) ? $managers[0] :
                               (!empty($directors) ? $directors[0] : $ceoId);

            $stmt = $this->db->prepare("UPDATE users SET manager_id = ? WHERE id = ? AND status = 'active'");
            foreach ($employees as $employeeId) {
                $stmt->execute([$defaultManagerId, $employeeId]);
            }
        }
    }

    /**
     * Mettre à jour les levels et assignments dans org_hierarchy
     * @param array $structure Structure avec levels et assignments
     */
    private function updateLevelsAndAssignments($structure) {
        $levels = $structure['levels'] ?? [];
        $assignments = $structure['assignments'] ?? [];

        // Sauvegarder les levels dans org_levels si la table existe
        $this->saveLevels($levels);

        // Pour chaque niveau, établir les relations manager_id
        $previousLevelUsers = [];

        foreach ($levels as $index => $level) {
            $levelId = $level['id'];
            $userIds = $assignments[$levelId] ?? [];

            if (!empty($userIds)) {
                // Si c'est le premier niveau (top), pas de manager
                if ($index === 0) {
                    $stmt = $this->db->prepare("UPDATE users SET manager_id = NULL WHERE id = ? AND status = 'active'");
                    foreach ($userIds as $userId) {
                        $stmt->execute([$userId]);
                    }
                } else {
                    // Sinon, le manager est quelqu'un du niveau précédent
                    if (!empty($previousLevelUsers)) {
                        $managerId = $previousLevelUsers[0]; // Prendre le premier du niveau précédent
                        $stmt = $this->db->prepare("UPDATE users SET manager_id = ? WHERE id = ? AND status = 'active'");
                        foreach ($userIds as $userId) {
                            $stmt->execute([$managerId, $userId]);
                        }
                    }
                }

                $previousLevelUsers = $userIds;
            }
        }
    }

    /**
     * Sauvegarder les levels dans org_levels
     * @param array $levels Tableau des niveaux
     */
    private function saveLevels($levels) {
        try {
            // Vérifier si la table org_levels existe
            $stmt = $this->db->query("SHOW TABLES LIKE 'org_levels'");
            if ($stmt->rowCount() === 0) {
                // La table n'existe pas, on ne sauvegarde pas les levels
                return;
            }

            // Effacer les levels existants
            $this->db->exec("DELETE FROM org_levels");

            // Insérer les nouveaux levels
            $stmt = $this->db->prepare("
                INSERT INTO org_levels (id, name, description, icon, color, level_order, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");

            foreach ($levels as $index => $level) {
                $stmt->execute([
                    $level['id'] ?? 'level_' . ($index + 1),
                    $level['name'] ?? 'Niveau ' . ($index + 1),
                    $level['description'] ?? '',
                    $level['icon'] ?? 'bi-person-fill',
                    $level['color'] ?? 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
                    $index + 1
                ]);
            }
        } catch (Exception $e) {
            // Si erreur, on continue sans sauvegarder les levels
            error_log('Erreur sauvegarde levels: ' . $e->getMessage());
        }
    }

    /**
     * Obtenir les statistiques de l'organigramme
     * @return array Statistiques
     */
    public function getStatistics() {
        try {
            $stats = [];

            // Nombre total d'employés actifs
            $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM users WHERE status = 'active'");
            $stmt->execute();
            $stats['total_employees'] = $stmt->fetch()['total'];

            // Répartition par niveaux hiérarchiques
            $stmt = $this->db->prepare("
                SELECT
                    CASE
                        WHEN manager_id IS NULL THEN 'CEO'
                        WHEN id IN (SELECT DISTINCT manager_id FROM users WHERE manager_id IS NOT NULL) THEN 'Manager'
                        ELSE 'Employee'
                    END as level,
                    COUNT(*) as count
                FROM users
                WHERE status = 'active'
                GROUP BY
                    CASE
                        WHEN manager_id IS NULL THEN 'CEO'
                        WHEN id IN (SELECT DISTINCT manager_id FROM users WHERE manager_id IS NOT NULL) THEN 'Manager'
                        ELSE 'Employee'
                    END
            ");
            $stmt->execute();
            $levels = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $stats['levels'] = [];
            foreach ($levels as $level) {
                $stats['levels'][$level['level']] = $level['count'];
            }

            // Répartition par département
            $stmt = $this->db->prepare("
                SELECT department, COUNT(*) as count
                FROM users
                WHERE status = 'active' AND department IS NOT NULL
                GROUP BY department
                ORDER BY count DESC
            ");
            $stmt->execute();
            $stats['departments'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Employés sans manager (orphelins)
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count
                FROM users
                WHERE status = 'active' AND manager_id IS NULL AND role != 'admin'
            ");
            $stmt->execute();
            $stats['orphan_employees'] = $stmt->fetch()['count'];

            return [
                'success' => true,
                'stats' => $stats
            ];

        } catch (Exception $e) {
            error_log('Erreur statistiques organigramme: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération des statistiques'
            ];
        }
    }

    /**
     * Gérer les niveaux hiérarchiques (CRUD)
     */
    public function getLevels() {
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM org_levels
                ORDER BY level_order ASC
            ");
            $stmt->execute();
            $levels = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'success' => true,
                'levels' => $levels
            ];

        } catch (Exception $e) {
            error_log('Erreur récupération niveaux: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération des niveaux'
            ];
        }
    }

    public function createLevel($name, $description, $order) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO org_levels (name, description, level_order, created_at)
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([$name, $description, $order]);

            return [
                'success' => true,
                'message' => 'Niveau créé avec succès',
                'id' => $this->db->lastInsertId()
            ];

        } catch (Exception $e) {
            error_log('Erreur création niveau: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Erreur lors de la création du niveau'
            ];
        }
    }

    public function updateLevel($id, $name, $description, $order) {
        try {
            $stmt = $this->db->prepare("
                UPDATE org_levels
                SET name = ?, description = ?, level_order = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$name, $description, $order, $id]);

            return [
                'success' => true,
                'message' => 'Niveau mis à jour avec succès'
            ];

        } catch (Exception $e) {
            error_log('Erreur mise à jour niveau: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Erreur lors de la mise à jour du niveau'
            ];
        }
    }

    public function deleteLevel($id) {
        try {
            $stmt = $this->db->prepare("DELETE FROM org_levels WHERE id = ?");
            $stmt->execute([$id]);

            return [
                'success' => true,
                'message' => 'Niveau supprimé avec succès'
            ];

        } catch (Exception $e) {
            error_log('Erreur suppression niveau: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Erreur lors de la suppression du niveau'
            ];
        }
    }

    /**
     * Obtenir l'historique des changements
     */
    public function getHistory($limit = 10) {
        try {
            $stmt = $this->db->prepare("
                SELECT
                    h.*,
                    u.first_name,
                    u.last_name
                FROM org_hierarchy h
                LEFT JOIN users u ON h.created_by = u.id
                ORDER BY h.created_at DESC
                LIMIT ?
            ");
            $stmt->execute([$limit]);
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Décoder le JSON pour chaque entrée
            foreach ($history as &$entry) {
                if ($entry['structure_json']) {
                    $entry['structure'] = json_decode($entry['structure_json'], true);
                }
            }

            return [
                'success' => true,
                'history' => $history
            ];

        } catch (Exception $e) {
            error_log('Erreur historique organigramme: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération de l\'historique'
            ];
        }
    }

    /**
     * Méthodes privées
     */
    private function createTables() {
        try {
            // Table pour stocker l'historique des structures
            $sql1 = "
                CREATE TABLE IF NOT EXISTS org_hierarchy (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    structure_json LONGTEXT,
                    created_at DATETIME,
                    created_by INT,
                    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
                )
            ";

            // Table pour les niveaux hiérarchiques personnalisés
            $sql2 = "
                CREATE TABLE IF NOT EXISTS org_levels (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(100) NOT NULL,
                    description TEXT,
                    level_order INT DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                )
            ";

            try {
                $this->db->exec($sql1);
            } catch (Exception $e) {
                error_log('Note: Table org_hierarchy: ' . $e->getMessage());
            }

            try {
                $this->db->exec($sql2);
            } catch (Exception $e) {
                error_log('Note: Table org_levels: ' . $e->getMessage());
            }

            // Vérifier si la table org_levels existe et insérer les niveaux par défaut si nécessaire
            try {
                $stmt = $this->db->query("SHOW TABLES LIKE 'org_levels'");
                if ($stmt->rowCount() > 0) {
                    $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM org_levels");
                    $stmt->execute();
                    if ($stmt->fetch()['count'] == 0) {
                        $defaultLevels = [
                            ['CEO', 'Directeur Général', 1],
                            ['Directeur', 'Directeur de département', 2],
                            ['Manager', 'Manager d\'équipe', 3],
                            ['Employé', 'Employé standard', 4]
                        ];

                        $stmt = $this->db->prepare("
                            INSERT INTO org_levels (name, description, level_order, created_at)
                            VALUES (?, ?, ?, NOW())
                        ");

                        foreach ($defaultLevels as $level) {
                            $stmt->execute($level);
                        }
                    }
                }
            } catch (Exception $e) {
                error_log('Note: Initialisation org_levels: ' . $e->getMessage());
            }
        } catch (Exception $e) {
            error_log('Erreur création tables organigramme: ' . $e->getMessage());
        }
    }

    private function saveHierarchyHistory($structure, $userId) {
        try {
            // Vérifier si la table org_hierarchy existe
            $stmt = $this->db->query("SHOW TABLES LIKE 'org_hierarchy'");
            if ($stmt->rowCount() === 0) {
                // La table n'existe pas, on ne sauvegarde pas l'historique
                return;
            }

            // Supprimer les anciennes entrées pour ne garder que les 50 dernières
            // Note: Cette requête peut échouer si la table est vide
            try {
                $stmt = $this->db->prepare("
                    DELETE FROM org_hierarchy
                    WHERE id NOT IN (
                        SELECT id FROM (
                            SELECT id FROM org_hierarchy
                            ORDER BY created_at DESC
                            LIMIT 50
                        ) as keep_records
                    )
                ");
                $stmt->execute();
            } catch (Exception $e) {
                // Si erreur (ex: table vide), on continue
                error_log('Note: Cleanup historique: ' . $e->getMessage());
            }

            // Insérer la nouvelle structure
            $stmt = $this->db->prepare("
                INSERT INTO org_hierarchy (structure_json, created_at, created_by)
                VALUES (?, NOW(), ?)
            ");
            $stmt->execute([json_encode($structure), $userId]);
        } catch (Exception $e) {
            // Si erreur, on log mais on ne bloque pas la sauvegarde
            error_log('Erreur sauvegarde historique organigramme: ' . $e->getMessage());
            // On ne relance pas l'exception pour ne pas faire échouer toute la transaction
        }
    }

    private function getLatestHierarchy() {
        $stmt = $this->db->prepare("
            SELECT structure_json
            FROM org_hierarchy
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $stmt->execute();
        $result = $stmt->fetch();

        if ($result && $result['structure_json']) {
            return json_decode($result['structure_json'], true);
        }

        return null;
    }

    private function buildHierarchyFromUsers() {
        $hierarchy = [
            'ceo' => null,
            'directors' => [],
            'managers' => [],
            'employees' => []
        ];

        // Trouver le CEO (user sans manager_id et avec role admin)
        $stmt = $this->db->prepare("
            SELECT id, role
            FROM users
            WHERE manager_id IS NULL
            AND status = 'active'
            ORDER BY
                CASE role
                    WHEN 'admin' THEN 1
                    WHEN 'accountant' THEN 2
                    ELSE 3
                END
            LIMIT 1
        ");
        $stmt->execute();
        $ceo = $stmt->fetch();

        if (!$ceo) {
            return $hierarchy;
        }

        $hierarchy['ceo'] = $ceo['id'];

        // Récupérer tous les utilisateurs et leurs relations
        $stmt = $this->db->prepare("
            SELECT id, manager_id
            FROM users
            WHERE status = 'active' AND id != ?
        ");
        $stmt->execute([$ceo['id']]);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Construire la hiérarchie par niveaux
        $this->categorizeUsersByLevel($users, $hierarchy, $ceo['id']);

        return $hierarchy;
    }

    private function categorizeUsersByLevel($users, &$hierarchy, $ceoId) {
        $usersByManager = [];

        // Grouper les utilisateurs par manager
        foreach ($users as $user) {
            $managerId = $user['manager_id'] ?? 'none';
            if (!isset($usersByManager[$managerId])) {
                $usersByManager[$managerId] = [];
            }
            $usersByManager[$managerId][] = $user['id'];
        }

        // Les directeurs sont ceux qui ont le CEO comme manager
        if (isset($usersByManager[$ceoId])) {
            $hierarchy['directors'] = $usersByManager[$ceoId];
        }

        // Les managers sont ceux qui ont un directeur comme manager
        foreach ($hierarchy['directors'] as $directorId) {
            if (isset($usersByManager[$directorId])) {
                $hierarchy['managers'] = array_merge(
                    $hierarchy['managers'],
                    $usersByManager[$directorId]
                );
            }
        }

        // Les employés sont ceux qui ont un manager comme manager
        foreach ($hierarchy['managers'] as $managerId) {
            if (isset($usersByManager[$managerId])) {
                $hierarchy['employees'] = array_merge(
                    $hierarchy['employees'],
                    $usersByManager[$managerId]
                );
            }
        }

        // S'assurer qu'il n'y a pas de doublons
        $hierarchy['directors'] = array_unique($hierarchy['directors']);
        $hierarchy['managers'] = array_unique($hierarchy['managers']);
        $hierarchy['employees'] = array_unique($hierarchy['employees']);
    }
}