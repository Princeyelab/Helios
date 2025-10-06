<?php

namespace Models;

use PDO;

class Documents
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    // ========== DOCUMENTS ==========

    public function getAllDocuments()
    {
        $stmt = $this->db->prepare("
            SELECT d.*, u.first_name, u.last_name, u.email
            FROM documents d
            JOIN users u ON d.user_id = u.id
            ORDER BY d.created_at DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserDocuments($userId)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM documents
            WHERE user_id = ?
            ORDER BY created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDocumentById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM documents WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function addDocument($data)
    {
        // Préparer les colonnes et valeurs en fonction de ce qui est fourni
        $columns = ['user_id', 'uploaded_by', 'upload_type', 'filename', 'original_name', 'type', 'file_size', 'mime_type'];
        $values = [
            $data['user_id'],
            $data['uploaded_by'],
            $data['upload_type'],
            $data['filename'],
            $data['original_name'],
            $data['type'],
            $data['file_size'],
            $data['mime_type']
        ];

        // Ajouter category si fournie
        if (isset($data['category'])) {
            $columns[] = 'category';
            $values[] = $data['category'];
        }

        $placeholders = array_fill(0, count($columns), '?');
        $sql = "INSERT INTO documents (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($values);

        return $this->db->lastInsertId();
    }

    public function deleteDocument($id)
    {
        $stmt = $this->db->prepare("DELETE FROM documents WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function markDocumentAsViewed($id, $viewer = 'user')
    {
        $field = $viewer === 'admin' ? 'viewed_by_admin' : 'viewed_by_user';
        $stmt = $this->db->prepare("UPDATE documents SET $field = 1 WHERE id = ?");
        return $stmt->execute([$id]);
    }

    // ========== PAYSLIPS ==========

    public function getAllPayslips()
    {
        $stmt = $this->db->prepare("
            SELECT p.*, u.first_name, u.last_name, u.email
            FROM payslips p
            JOIN users u ON p.user_id = u.id
            ORDER BY p.period DESC, u.last_name ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserPayslips($userId)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM payslips
            WHERE user_id = ?
            ORDER BY period DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPayslipById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM payslips WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function addPayslip($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO payslips (user_id, period, month_year, filename, original_name, display_name, file_size, uploaded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $data['user_id'],
            $data['period'],
            $data['month_year'],
            $data['filename'],
            $data['original_name'],
            $data['display_name'],
            $data['file_size'],
            $data['uploaded_by']
        ]);

        return $this->db->lastInsertId();
    }

    public function deletePayslip($id)
    {
        $stmt = $this->db->prepare("DELETE FROM payslips WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function markPayslipAsViewed($id, $userId)
    {
        $stmt = $this->db->prepare("
            UPDATE payslips
            SET is_viewed = 1, first_viewed_at = IFNULL(first_viewed_at, NOW())
            WHERE id = ? AND user_id = ?
        ");
        return $stmt->execute([$id, $userId]);
    }

    // ========== USERS/EMPLOYEES ==========

    public function getAllEmployees()
    {
        $stmt = $this->db->prepare("
            SELECT u.id, u.first_name, u.last_name, u.email,
                   (SELECT COUNT(*) FROM documents WHERE user_id = u.id) as docs_count,
                   (SELECT COUNT(*) FROM payslips WHERE user_id = u.id) as payslips_count
            FROM users u
            WHERE u.status = 'active'
            AND u.role IN ('consultant', 'employee', 'user', 'staff')
            ORDER BY u.last_name, u.first_name
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // ========== PUBLIC DOCUMENTS ==========

    public function getPublicDocuments()
    {
        $stmt = $this->db->prepare("
            SELECT * FROM public_documents
            WHERE is_active = 1
            ORDER BY created_at DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function addPublicDocument($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO public_documents (title, description, filename, original_name, file_size, mime_type, category, uploaded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $data['title'],
            $data['description'],
            $data['filename'],
            $data['original_name'],
            $data['file_size'],
            $data['mime_type'],
            $data['category'],
            $data['uploaded_by']
        ]);

        return $this->db->lastInsertId();
    }

    public function incrementDownloadCount($id)
    {
        $stmt = $this->db->prepare("UPDATE public_documents SET downloads = downloads + 1 WHERE id = ?");
        return $stmt->execute([$id]);
    }
}