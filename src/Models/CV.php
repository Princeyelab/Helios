<?php

namespace Models;

use PDO;

class CV
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findAll($limit = null, $offset = 0)
    {
        $sql = "SELECT * FROM cvs ORDER BY created_at DESC";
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
        $stmt = $this->db->prepare("SELECT * FROM cvs WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO cvs (candidate_name, email, phone, position, experience_years, skills, cv_file, status, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['candidate_name'] ?? null,
            $data['email'] ?? null,
            $data['phone'] ?? null,
            $data['position'] ?? null,
            $data['experience_years'] ?? null,
            $data['skills'] ?? null,
            $data['cv_file'] ?? null,
            $data['status'] ?? null,
            $data['notes'] ?? null
        ]);
        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $sql = "UPDATE cvs SET ";
        $params = [];
        $setParts = [];

        foreach (['candidate_name', 'email', 'phone', 'position', 'experience_years', 'skills', 'cv_file', 'status', 'notes'] as $field) {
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
        $stmt = $this->db->prepare("DELETE FROM cvs WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
