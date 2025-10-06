<?php

namespace Models;

use PDO;

class User
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findAll()
    {
        $stmt = $this->db->prepare("
            SELECT u.*, c.name as client_name
            FROM users u
            LEFT JOIN clients c ON u.assignmentId = c.id
            WHERE u.status != 'deleted' AND u.archived = 0
            ORDER BY u.last_name, u.first_name
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findAllPaginated($offset = 0, $limit = 50, $search = '', $role = '', $client = '', $status = '', $sortBy = '', $sortOrder = '')
    {
        $conditions = ["u.status != 'deleted'", "u.archived = 0"];
        $params = [];

        // Filtrage par recherche
        if ($search) {
            $conditions[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
            $searchTerm = "%$search%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        // Filtrage par rôle
        if ($role) {
            $conditions[] = "u.role = ?";
            $params[] = $role;
        }

        // Filtrage par client
        if ($client) {
            $conditions[] = "u.assignmentId = ?";
            $params[] = $client;
        }

        // Filtrage par statut
        if ($status) {
            $conditions[] = "u.status = ?";
            $params[] = $status;
        }

        $whereClause = implode(' AND ', $conditions);

        // Compter le total
        $countSql = "SELECT COUNT(*) as total FROM users u WHERE $whereClause";
        $stmt = $this->db->prepare($countSql);
        $stmt->execute($params);
        $total = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

        // Déterminer le tri
        $orderBy = "u.last_name, u.first_name"; // Tri par défaut

        if ($sortBy && in_array(strtolower($sortOrder), ['asc', 'desc'])) {
            $sortOrder = strtoupper($sortOrder);

            // Mapper les colonnes du frontend aux colonnes de la DB
            $sortMapping = [
                'name' => "CONCAT(u.last_name, ' ', u.first_name)",
                'email' => 'u.email',
                'role' => 'u.role',
                'client' => 'c.name',
                'salary' => 'u.salary',
                'tjm' => 'u.tjm',
                'margin' => '(u.tjm * 20 - u.salary)', // Calcul approximatif de la marge
                'status' => 'u.status'
            ];

            if (isset($sortMapping[$sortBy])) {
                $orderBy = $sortMapping[$sortBy] . ' ' . $sortOrder;
                // Ajouter un tri secondaire pour la stabilité
                if ($sortBy !== 'name') {
                    $orderBy .= ", u.last_name, u.first_name";
                }
            }
        }

        // Récupérer les utilisateurs paginés
        $sql = "
            SELECT u.*, c.name as client_name
            FROM users u
            LEFT JOIN clients c ON u.assignmentId = c.id
            WHERE $whereClause
            ORDER BY $orderBy
            LIMIT ? OFFSET ?
        ";

        $params[] = $limit;
        $params[] = $offset;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'users' => $users,
            'total' => $total
        ];
    }

    public function findById($id)
    {
        $stmt = $this->db->prepare("
            SELECT u.*, c.name as client_name
            FROM users u
            LEFT JOIN clients c ON u.assignmentId = c.id
            WHERE u.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function findByEmail($email)
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        // Générer le champ 'name' à partir de first_name et last_name
        $name = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));

        $stmt = $this->db->prepare("
            INSERT INTO users (first_name, last_name, name, email, password_hash, role, position, tjm, salary, country, contractType, is_staff, assignmentId, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())
        ");

        $passwordHash = password_hash($data['password'] ?? 'helios123', PASSWORD_DEFAULT);

        $stmt->execute([
            $data['first_name'],
            $data['last_name'],
            $name,
            $data['email'],
            $passwordHash,
            $data['role'] ?? 'consultant',
            $data['position'] ?? '',
            $data['tjm'] ?? 0,
            $data['salary'] ?? 0,
            $data['country'] ?? 'France',
            $data['contractType'] ?? 'CDI',
            $data['is_staff'] ?? 0,
            $data['assignmentId'] ?? null
        ]);

        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $fields = [];
        $values = [];

        $allowedFields = ['first_name', 'last_name', 'email', 'role', 'position', 'tjm', 'salary', 'country', 'contractType', 'is_staff', 'assignmentId', 'status'];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = ?";
                $values[] = $data[$field];
            }
        }

        // Si first_name ou last_name changent, mettre à jour le champ 'name'
        if (isset($data['first_name']) || isset($data['last_name'])) {
            // Récupérer les valeurs actuelles si non fournies
            $currentUser = $this->findById($id);
            $firstName = $data['first_name'] ?? $currentUser['first_name'] ?? '';
            $lastName = $data['last_name'] ?? $currentUser['last_name'] ?? '';
            $name = trim("$firstName $lastName");

            $fields[] = "name = ?";
            $values[] = $name;
        }

        if (!empty($data['password'])) {
            $fields[] = "password_hash = ?";
            $values[] = password_hash($data['password'], PASSWORD_DEFAULT);
        }

        if (empty($fields)) {
            return false;
        }

        $values[] = $id;
        $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($values);
    }

    public function delete($id)
    {
        error_log("========== DEBUT SUPPRESSION USER ID: $id ==========");
        try {
            $this->db->beginTransaction();

            // Désactiver temporairement les vérifications de clés étrangères
            $this->db->exec("SET FOREIGN_KEY_CHECKS=0");
            error_log("Foreign key checks disabled");

            // 1. Supprimer toutes les références dans les tables avec contraintes FK
            // Tables à nettoyer complètement (suppression des enregistrements)
            $tablesToClean = [
                'articles' => 'author_id',
                'chat_deleted' => 'user_id',
                'chat_members' => 'user_id',
                'chat_messages' => 'sender_id',
                'chat_sessions' => 'user_id',
                'chat_typing' => 'user_id',
                'chat_unread' => 'user_id',
                'consultant_references' => 'consultant_id',
                'consultant_retenues' => 'consultant_id',
                'cras' => 'userId',
                'document_alerts' => 'user_id',
                'document_notifications' => 'admin_id',
                'email_logs' => 'user_id',
                'employee_bonuses' => 'user_id',
                'internal_chat_call_participants' => 'user_id',
                'internal_chat_ice_candidates' => 'user_id',
                'internal_chat_private_members' => 'user_id',
                'internal_chat_read' => 'user_id',
                'internal_chat_typing' => 'user_id',
                'interview_request_views' => 'admin_id',
                'invoice_drafts' => 'consultant_id',
                'invoices' => 'userId',
                'messages' => 'sender_id',
                'messages' => 'recipient_id',
                'notifications' => 'user_id',
                'payslip_batch_uploads' => 'user_id',
                'public_documents_downloads' => 'user_id',
                'request_updates' => 'user_id',
                'room_likes' => 'user_id',
                'room_posts' => 'user_id',
                'room_replies' => 'user_id',
                'room_visits' => 'user_id',
                'security_questions' => 'user_id',
                'sick_leaves' => 'user_id',
                'support_requests' => 'user_id',
                'user_bonuses' => 'user_id',
                'user_preferences' => 'user_id'
            ];

            // Tables où on met NULL au lieu de supprimer
            $tablesToNullify = [
                'contract_history' => ['user_id', 'employee_id', 'generated_by'],
                'cv_history' => ['modified_by'],
                'cvs' => ['created_by'],
                'document_history' => ['performed_by'],
                'documents' => ['uploaded_by', 'verified_by'],
                'internal_chat_calls' => ['caller_id', 'callee_id'],
                'internal_chat_channels' => ['created_by', 'deleted_by'],
                'internal_chat_messages' => ['deleted_by'],
                'internal_chat_signals' => ['from_user_id', 'to_user_id'],
                'interview_requests' => ['processed_by'],
                'payslip_batch_uploads' => ['uploaded_by'],
                'payslips' => ['uploaded_by'],
                'public_documents' => ['uploaded_by'],
                'support_requests' => ['processed_by']
            ];

            // Nettoyer les tables qui référencent l'utilisateur
            foreach ($tablesToClean as $table => $column) {
                // Vérifier si la table existe
                $checkTableQuery = "SHOW TABLES LIKE '" . $table . "'";
                $checkStmt = $this->db->query($checkTableQuery);
                if ($checkStmt && $checkStmt->rowCount() > 0) {
                    try {
                        // On doit utiliser le nom de table directement, pas de placeholder
                        $deleteQuery = "DELETE FROM `$table` WHERE `$column` = :id";
                        $stmt = $this->db->prepare($deleteQuery);
                        $stmt->execute(['id' => $id]);
                        $count = $stmt->rowCount();
                        if ($count > 0) {
                            error_log("Deleted $count rows from $table");
                        }
                    } catch (\Exception $e) {
                        error_log("Error deleting from $table: " . $e->getMessage());
                    }
                }
            }

            // Mettre NULL dans les colonnes qui référencent l'utilisateur
            foreach ($tablesToNullify as $table => $columns) {
                $checkTableQuery = "SHOW TABLES LIKE '" . $table . "'";
                $checkStmt = $this->db->query($checkTableQuery);
                if ($checkStmt && $checkStmt->rowCount() > 0) {
                    foreach ($columns as $column) {
                        try {
                            $updateQuery = "UPDATE `$table` SET `$column` = NULL WHERE `$column` = :id";
                            $stmt = $this->db->prepare($updateQuery);
                            $stmt->execute(['id' => $id]);
                            $count = $stmt->rowCount();
                            if ($count > 0) {
                                error_log("Updated $count rows in $table.$column to NULL");
                            }
                        } catch (\Exception $e) {
                            error_log("Error updating $table.$column: " . $e->getMessage());
                        }
                    }
                }
            }


            // 3. Supprimer les documents physiques et en base
            try {
                // D'abord récupérer les chemins des fichiers
                $stmt = $this->db->prepare("SELECT encrypted_path, filename FROM documents WHERE user_id = ?");
                $stmt->execute([$id]);
                $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

                // Supprimer les fichiers physiques
                foreach ($documents as $doc) {
                    if ($doc['encrypted_path'] && file_exists(__DIR__ . '/../../uploads/documents/' . $doc['encrypted_path'])) {
                        @unlink(__DIR__ . '/../../uploads/documents/' . $doc['encrypted_path']);
                        error_log("Deleted document file: " . $doc['encrypted_path']);
                    }
                }

                // Les documents seront supprimés via la boucle tablesToClean
                // car 'documents' est déjà dans la liste
            } catch (\Exception $e) {
                error_log("Error handling documents: " . $e->getMessage());
            }

            // 4. Supprimer les fiches de paie physiques et en base (si table existe)
            try {
                $checkStmt = $this->db->query("SHOW TABLES LIKE 'payslips'");
                if ($checkStmt && $checkStmt->rowCount() > 0) {
                    // Vérifier d'abord les colonnes de la table
                    $colStmt = $this->db->query("SHOW COLUMNS FROM payslips");
                    $columns = $colStmt->fetchAll(PDO::FETCH_COLUMN);

                    $fileColumn = 'file_path'; // Nom par défaut
                    if (in_array('encrypted_path', $columns)) {
                        $fileColumn = 'encrypted_path';
                    } elseif (in_array('filename', $columns)) {
                        $fileColumn = 'filename';
                    }

                    // Récupérer les chemins des fiches de paie
                    $stmt = $this->db->prepare("SELECT $fileColumn FROM payslips WHERE user_id = ?");
                    $stmt->execute([$id]);
                    $payslips = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    // Supprimer les fichiers physiques
                    foreach ($payslips as $payslip) {
                        $filePath = $payslip[$fileColumn];
                        if ($filePath) {
                            $fullPath = __DIR__ . '/../../uploads/payslips/' . $filePath;
                            if (file_exists($fullPath)) {
                                @unlink($fullPath);
                                error_log("Deleted payslip file: " . $filePath);
                            }
                        }
                    }

                    // Les payslips seront supprimées via la boucle tablesToClean
                }
            } catch (\Exception $e) {
                error_log("Error handling payslips: " . $e->getMessage());
            }

            // Finalement, archiver l'utilisateur (soft delete)
            error_log("Archiving user $id");
            $stmt = $this->db->prepare("UPDATE users SET status = 'inactive', archived = 1, archived_at = NOW() WHERE id = ?");
            $stmt->execute([$id]);
            error_log("User archived successfully");

            // Réactiver les vérifications de clés étrangères
            $this->db->exec("SET FOREIGN_KEY_CHECKS=1");
            error_log("Foreign key checks re-enabled");

            $this->db->commit();
            error_log("========== FIN SUPPRESSION USER ID: $id - SUCCESS ==========\n");
            return true;

        } catch (\Exception $e) {
            $this->db->rollBack();
            // Réactiver les vérifications de clés étrangères en cas d'erreur
            try {
                $this->db->exec("SET FOREIGN_KEY_CHECKS=1");
            } catch (\Exception $e2) {
                // Ignorer
            }
            error_log("========== ERREUR SUPPRESSION USER ID: $id ==========\n");
            error_log("Error message: " . $e->getMessage());
            error_log("Error code: " . $e->getCode());
            error_log("Stack trace: " . $e->getTraceAsString());
            error_log("========================================\n");
            return false;
        }
    }

    public function authenticate($email, $password)
    {
        $user = $this->findByEmail($email);
        if (!$user) {
            return false;
        }

        // Vérifier que le user est actif
        if ($user['status'] !== 'active') {
            return false;
        }

        // Vérifier le mot de passe (support both 'password' and 'password_hash' columns)
        $passwordColumn = isset($user['password_hash']) ? $user['password_hash'] : $user['password'];
        if (password_verify($password, $passwordColumn)) {
            // Mettre à jour last_login
            $stmt = $this->db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $stmt->execute([$user['id']]);

            return $user;
        }

        return false;
    }

    public function getStats()
    {
        $stats = [
            'total' => 0,
            'active' => 0,
            'inactive' => 0,
            'by_role' => [],
            'by_country' => []
        ];

        // Total et par status
        $stmt = $this->db->query("
            SELECT status, COUNT(*) as count
            FROM users
            WHERE status != 'deleted'
            GROUP BY status
        ");

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($row['status'] === 'active') {
                $stats['active'] = $row['count'];
            } else {
                $stats['inactive'] += $row['count'];
            }
            $stats['total'] += $row['count'];
        }

        // Par rôle
        $stmt = $this->db->query("
            SELECT role, COUNT(*) as count
            FROM users
            WHERE status != 'deleted'
            GROUP BY role
        ");

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $stats['by_role'][$row['role']] = $row['count'];
        }

        // Par pays
        $stmt = $this->db->query("
            SELECT country, COUNT(*) as count
            FROM users
            WHERE status != 'deleted' AND country IS NOT NULL
            GROUP BY country
        ");

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $stats['by_country'][$row['country']] = $row['count'];
        }

        return $stats;
    }
}