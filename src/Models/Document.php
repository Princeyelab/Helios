<?php

namespace Models;

use PDO;

class Document
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function getUserDocuments($userId, $type = null)
    {
        $sql = "SELECT d.*, dc.name as category_name, dc.icon, dc.color
                FROM documents d
                LEFT JOIN document_categories dc ON d.type = dc.name
                WHERE d.user_id = ?";

        $params = [$userId];

        if ($type) {
            $sql .= " AND d.type = ?";
            $params[] = $type;
        }

        $sql .= " ORDER BY d.upload_date DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM documents WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO documents (user_id, type, title, file_path, file_size, period)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['user_id'],
            $data['type'],
            $data['title'],
            $data['file_path'],
            $data['file_size'] ?? 0,
            $data['period'] ?? null
        ]);

        $docId = $this->db->lastInsertId();

        // Créer une notification
        $this->createNotification($data['user_id'], $docId, $data['type']);

        return $docId;
    }

    public function markAsRead($id)
    {
        $stmt = $this->db->prepare("UPDATE documents SET is_read = 1 WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function incrementDownloadCount($id)
    {
        $stmt = $this->db->prepare("UPDATE documents SET download_count = download_count + 1 WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function delete($id)
    {
        // Récupérer le chemin du fichier avant suppression
        $doc = $this->findById($id);
        if (!$doc) return false;

        // Supprimer l'enregistrement
        $stmt = $this->db->prepare("DELETE FROM documents WHERE id = ?");
        $result = $stmt->execute([$id]);

        // Supprimer le fichier physique
        if ($result && file_exists($doc['file_path'])) {
            unlink($doc['file_path']);
        }

        return $result;
    }

    // Catégories de documents
    public function getCategories()
    {
        $stmt = $this->db->prepare("SELECT * FROM document_categories ORDER BY sort_order, name");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createCategory($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO document_categories (name, description, icon, color, sort_order)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['name'],
            $data['description'] ?? null,
            $data['icon'] ?? 'fa-folder',
            $data['color'] ?? '#000000',
            $data['sort_order'] ?? 0
        ]);
        return $this->db->lastInsertId();
    }

    // Historique des documents
    public function addHistory($docId, $userId, $action, $details = null)
    {
        $stmt = $this->db->prepare("
            INSERT INTO document_history (document_id, user_id, action, details)
            VALUES (?, ?, ?, ?)
        ");
        return $stmt->execute([$docId, $userId, $action, $details]);
    }

    public function getDocumentHistory($docId)
    {
        $stmt = $this->db->prepare("
            SELECT dh.*, CONCAT(u.first_name, ' ', u.last_name) as user_name
            FROM document_history dh
            JOIN users u ON dh.user_id = u.id
            WHERE dh.document_id = ?
            ORDER BY dh.created_at DESC
        ");
        $stmt->execute([$docId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Notifications de documents
    private function createNotification($userId, $docId, $type)
    {
        $stmt = $this->db->prepare("
            INSERT INTO document_notifications (user_id, document_id, type)
            VALUES (?, ?, ?)
        ");
        return $stmt->execute([$userId, $docId, $type]);
    }

    public function getUserNotifications($userId, $unreadOnly = false)
    {
        $sql = "SELECT dn.*, d.title, d.type as doc_type
                FROM document_notifications dn
                JOIN documents d ON dn.document_id = d.id
                WHERE dn.user_id = ?";

        if ($unreadOnly) {
            $sql .= " AND dn.is_read = 0";
        }

        $sql .= " ORDER BY dn.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function markNotificationAsRead($notificationId)
    {
        $stmt = $this->db->prepare("UPDATE document_notifications SET is_read = 1 WHERE id = ?");
        return $stmt->execute([$notificationId]);
    }

    // Documents publics
    public function getPublicDocuments($category = null)
    {
        $sql = "SELECT pd.*, CONCAT(u.first_name, ' ', u.last_name) as uploaded_by_name
                FROM public_documents pd
                LEFT JOIN users u ON pd.uploaded_by = u.id
                WHERE pd.is_active = 1";

        $params = [];

        if ($category) {
            $sql .= " AND pd.category = ?";
            $params[] = $category;
        }

        $sql .= " ORDER BY pd.sort_order, pd.title";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createPublicDocument($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO public_documents (title, description, category, file_path, file_size, uploaded_by, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['title'],
            $data['description'] ?? null,
            $data['category'] ?? 'general',
            $data['file_path'],
            $data['file_size'] ?? 0,
            $data['uploaded_by'],
            $data['is_active'] ?? 1
        ]);
        return $this->db->lastInsertId();
    }

    public function trackPublicDownload($docId, $userId = null, $ipAddress = null)
    {
        $stmt = $this->db->prepare("
            INSERT INTO public_documents_downloads (document_id, user_id, ip_address)
            VALUES (?, ?, ?)
        ");
        return $stmt->execute([$docId, $userId, $ipAddress]);
    }

    // Statistiques
    public function getDocumentStats($userId = null)
    {
        $sql = "SELECT
                    COUNT(*) as total_documents,
                    COUNT(CASE WHEN is_read = 1 THEN 1 END) as read_documents,
                    COUNT(CASE WHEN is_read = 0 THEN 1 END) as unread_documents,
                    SUM(download_count) as total_downloads,
                    AVG(file_size) as avg_file_size
                FROM documents";

        if ($userId) {
            $sql .= " WHERE user_id = ?";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([$userId]);
        } else {
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
        }

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}