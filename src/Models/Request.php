<?php

namespace Models;

use PDO;

class Request
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Récupérer tous les types de demandes actifs
     */
    public function getRequestTypes()
    {
        $stmt = $this->db->prepare("
            SELECT id, name, description, icon, color, requires_amount, requires_documents
            FROM request_types
            WHERE is_active = 1
            ORDER BY name
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer toutes les demandes d'un utilisateur
     */
    public function getUserRequests($userId, $filters = [])
    {
        $sql = "
            SELECT
                r.*,
                rt.name as type_name,
                rt.icon as type_icon,
                rt.color as type_color,
                CONCAT(u.first_name, ' ', u.last_name) as user_name,
                CONCAT(ru.first_name, ' ', ru.last_name) as reviewed_by_name,
                (SELECT COUNT(*) FROM request_attachments WHERE request_id = r.id) as attachment_count
            FROM requests r
            JOIN request_types rt ON r.type_id = rt.id
            JOIN users u ON r.user_id = u.id
            LEFT JOIN users ru ON r.reviewed_by = ru.id
            WHERE r.user_id = ?
        ";

        $params = [$userId];

        // Filtres
        if (!empty($filters['status'])) {
            $sql .= " AND r.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['type_id'])) {
            $sql .= " AND r.type_id = ?";
            $params[] = $filters['type_id'];
        }

        if (!empty($filters['urgency'])) {
            $sql .= " AND r.urgency = ?";
            $params[] = $filters['urgency'];
        }

        $sql .= " ORDER BY
            CASE r.status
                WHEN 'submitted' THEN 1
                WHEN 'in_review' THEN 2
                WHEN 'draft' THEN 3
                ELSE 4
            END,
            r.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer toutes les demandes (admin)
     */
    public function getAllRequests($filters = [])
    {
        $sql = "
            SELECT
                r.*,
                rt.name as type_name,
                rt.icon as type_icon,
                rt.color as type_color,
                CONCAT(u.first_name, ' ', u.last_name) as user_name,
                u.email as user_email,
                CONCAT(ru.first_name, ' ', ru.last_name) as reviewed_by_name,
                (SELECT COUNT(*) FROM request_attachments WHERE request_id = r.id) as attachment_count,
                (SELECT COUNT(*) FROM request_history WHERE request_id = r.id) as history_count
            FROM requests r
            JOIN request_types rt ON r.type_id = rt.id
            JOIN users u ON r.user_id = u.id
            LEFT JOIN users ru ON r.reviewed_by = ru.id
            WHERE 1=1
        ";

        $params = [];

        // Filtres
        if (!empty($filters['status'])) {
            $sql .= " AND r.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['type_id'])) {
            $sql .= " AND r.type_id = ?";
            $params[] = $filters['type_id'];
        }

        if (!empty($filters['urgency'])) {
            $sql .= " AND r.urgency = ?";
            $params[] = $filters['urgency'];
        }

        if (!empty($filters['user_id'])) {
            $sql .= " AND r.user_id = ?";
            $params[] = $filters['user_id'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (r.title LIKE ? OR r.reference LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $search = '%' . $filters['search'] . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $sql .= " ORDER BY
            CASE r.urgency
                WHEN 'urgent' THEN 1
                WHEN 'high' THEN 2
                WHEN 'normal' THEN 3
                ELSE 4
            END,
            CASE r.status
                WHEN 'submitted' THEN 1
                WHEN 'in_review' THEN 2
                ELSE 3
            END,
            r.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer une demande par ID
     */
    public function getRequestById($id)
    {
        $stmt = $this->db->prepare("
            SELECT
                r.*,
                rt.name as type_name,
                rt.icon as type_icon,
                rt.color as type_color,
                rt.requires_amount,
                rt.requires_documents,
                CONCAT(u.first_name, ' ', u.last_name) as user_name,
                u.email as user_email,
                CONCAT(ru.first_name, ' ', ru.last_name) as reviewed_by_name,
                ru.email as reviewed_by_email
            FROM requests r
            JOIN request_types rt ON r.type_id = rt.id
            JOIN users u ON r.user_id = u.id
            LEFT JOIN users ru ON r.reviewed_by = ru.id
            WHERE r.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Créer une nouvelle demande
     */
    public function createRequest($data)
    {
        $this->db->beginTransaction();
        try {
            // Générer une référence unique
            $reference = 'REQ' . date('Y') . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);

            $stmt = $this->db->prepare("
                INSERT INTO requests (
                    reference, user_id, type_id, title, description,
                    amount, currency, urgency, status, priority,
                    expected_date, justification, created_at
                ) VALUES (
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, 'draft', ?,
                    ?, ?, NOW()
                )
            ");

            $stmt->execute([
                $reference,
                $data['user_id'],
                $data['type_id'],
                $data['title'],
                $data['description'] ?? null,
                $data['amount'] ?? null,
                $data['currency'] ?? 'EUR',
                $data['urgency'] ?? 'normal',
                $data['priority'] ?? 5,
                $data['expected_date'] ?? null,
                $data['justification'] ?? null
            ]);

            $requestId = $this->db->lastInsertId();

            $this->db->commit();
            return $requestId;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Mettre à jour une demande
     */
    public function updateRequest($id, $data)
    {
        $sql = "UPDATE requests SET ";
        $params = [];
        $updates = [];

        $allowedFields = [
            'title', 'description', 'amount', 'currency',
            'urgency', 'priority', 'expected_date', 'justification'
        ];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $updates[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($updates)) {
            return false;
        }

        $sql .= implode(', ', $updates);
        $sql .= ", updated_at = NOW() WHERE id = ?";
        $params[] = $id;

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Soumettre une demande
     */
    public function submitRequest($id)
    {
        $stmt = $this->db->prepare("
            UPDATE requests
            SET status = 'submitted', submitted_at = NOW(), updated_at = NOW()
            WHERE id = ? AND status = 'draft'
        ");
        return $stmt->execute([$id]);
    }

    /**
     * Approuver une demande
     */
    public function approveRequest($id, $reviewerId, $notes = null, $approvedAmount = null)
    {
        $stmt = $this->db->prepare("
            UPDATE requests
            SET
                status = 'approved',
                reviewed_by = ?,
                reviewed_at = NOW(),
                admin_notes = ?,
                approved_amount = ?,
                updated_at = NOW()
            WHERE id = ? AND status IN ('submitted', 'in_review')
        ");
        return $stmt->execute([$reviewerId, $notes, $approvedAmount, $id]);
    }

    /**
     * Rejeter une demande
     */
    public function rejectRequest($id, $reviewerId, $reason)
    {
        $stmt = $this->db->prepare("
            UPDATE requests
            SET
                status = 'rejected',
                reviewed_by = ?,
                reviewed_at = NOW(),
                rejection_reason = ?,
                updated_at = NOW()
            WHERE id = ? AND status IN ('submitted', 'in_review')
        ");
        return $stmt->execute([$reviewerId, $reason, $id]);
    }

    /**
     * Annuler une demande
     */
    public function cancelRequest($id, $userId)
    {
        $stmt = $this->db->prepare("
            UPDATE requests
            SET status = 'cancelled', updated_at = NOW()
            WHERE id = ? AND user_id = ? AND status IN ('draft', 'submitted')
        ");
        return $stmt->execute([$id, $userId]);
    }

    /**
     * Récupérer l'historique d'une demande
     */
    public function getRequestHistory($requestId)
    {
        $stmt = $this->db->prepare("
            SELECT
                rh.*,
                CONCAT(u.first_name, ' ', u.last_name) as user_name
            FROM request_history rh
            JOIN users u ON rh.user_id = u.id
            WHERE rh.request_id = ?
            ORDER BY rh.created_at DESC
        ");
        $stmt->execute([$requestId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ajouter un commentaire à l'historique
     */
    public function addHistoryComment($requestId, $userId, $comment)
    {
        $stmt = $this->db->prepare("
            INSERT INTO request_history (request_id, user_id, action, comment, created_at)
            VALUES (?, ?, 'comment', ?, NOW())
        ");
        return $stmt->execute([$requestId, $userId, $comment]);
    }

    /**
     * Gérer les pièces jointes
     */
    public function addAttachment($requestId, $filename, $originalName, $fileSize, $mimeType, $userId)
    {
        $stmt = $this->db->prepare("
            INSERT INTO request_attachments
            (request_id, filename, original_name, file_size, mime_type, uploaded_by, uploaded_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        return $stmt->execute([$requestId, $filename, $originalName, $fileSize, $mimeType, $userId]);
    }

    public function getAttachments($requestId)
    {
        $stmt = $this->db->prepare("
            SELECT
                ra.*,
                CONCAT(u.first_name, ' ', u.last_name) as uploaded_by_name
            FROM request_attachments ra
            JOIN users u ON ra.uploaded_by = u.id
            WHERE ra.request_id = ?
            ORDER BY ra.uploaded_at DESC
        ");
        $stmt->execute([$requestId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function deleteAttachment($id, $requestId)
    {
        $stmt = $this->db->prepare("
            DELETE FROM request_attachments
            WHERE id = ? AND request_id = ?
        ");
        return $stmt->execute([$id, $requestId]);
    }

    /**
     * Statistiques
     */
    public function getRequestStats($userId = null, $isAdmin = false)
    {
        if ($isAdmin) {
            $stmt = $this->db->prepare("
                SELECT
                    COUNT(*) as total,
                    COUNT(CASE WHEN status = 'submitted' THEN 1 END) as pending,
                    COUNT(CASE WHEN status = 'in_review' THEN 1 END) as in_review,
                    COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved,
                    COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected,
                    COUNT(CASE WHEN urgency = 'urgent' THEN 1 END) as urgent,
                    COUNT(CASE WHEN DATE(created_at) = CURDATE() THEN 1 END) as today
                FROM requests
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            ");
            $stmt->execute();
        } else {
            $stmt = $this->db->prepare("
                SELECT
                    COUNT(*) as total,
                    COUNT(CASE WHEN status = 'submitted' THEN 1 END) as pending,
                    COUNT(CASE WHEN status = 'in_review' THEN 1 END) as in_review,
                    COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved,
                    COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected
                FROM requests
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);
        }
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Vérifier les permissions
     */
    public function canUserEditRequest($requestId, $userId)
    {
        $stmt = $this->db->prepare("
            SELECT 1 FROM requests
            WHERE id = ? AND user_id = ? AND status IN ('draft', 'submitted')
        ");
        $stmt->execute([$requestId, $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public function canUserViewRequest($requestId, $userId, $isAdmin = false)
    {
        if ($isAdmin) {
            return true;
        }

        $stmt = $this->db->prepare("
            SELECT 1 FROM requests WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$requestId, $userId]);
        return $stmt->fetchColumn() !== false;
    }
}