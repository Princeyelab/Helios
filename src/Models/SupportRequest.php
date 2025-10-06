<?php

namespace Models;

use PDO;

class SupportRequest
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findAll($limit = null, $offset = 0)
    {
        $sql = "SELECT * FROM support_requests ORDER BY created_at DESC";
        if ($limit) {
            $sql .= " LIMIT ? OFFSET ?";
        }
        $stmt = $this->db->prepare($sql);
        if ($limit) {
            $stmt->execute([$limit, $offset]);
        } else {
            $stmt->execute();
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM support_requests WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO support_requests (user_id, category, subject, description, priority, status, assigned_to)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['user_id'] ?? null,
            $data['category'] ?? null,
            $data['subject'] ?? null,
            $data['description'] ?? null,
            $data['priority'] ?? null,
            $data['status'] ?? null,
            $data['assigned_to'] ?? null
        ]);
        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $sql = "UPDATE support_requests SET ";
        $params = [];
        $setParts = [];

        foreach (['user_id', 'category', 'subject', 'description', 'priority', 'status', 'assigned_to'] as $field) {
            if (isset($data[$field])) {
                $setParts[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($setParts)) return false;

        $sql .= implode(', ', $setParts) . " WHERE id = ?";
        $params[] = $id;

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM support_requests WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
