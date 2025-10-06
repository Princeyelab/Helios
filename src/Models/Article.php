<?php

namespace Models;

use PDO;

class Article
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findAll($published = null)
    {
        $sql = "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as author_name
                FROM articles a
                LEFT JOIN users u ON a.author_id = u.id";

        if ($published !== null) {
            $sql .= " WHERE a.published = :published";
        }

        $sql .= " ORDER BY a.created_at DESC";

        $stmt = $this->db->prepare($sql);

        if ($published !== null) {
            $stmt->bindParam(':published', $published);
        }

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById($id)
    {
        $stmt = $this->db->prepare("
            SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as author_name
            FROM articles a
            LEFT JOIN users u ON a.author_id = u.id
            WHERE a.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO articles (title, content, category, author_id, published)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['title'],
            $data['content'],
            $data['category'] ?? 'Général',
            $data['author_id'],
            $data['published'] ?? 1
        ]);
        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $sql = "UPDATE articles SET ";
        $params = [];
        $setParts = [];

        foreach (['title', 'content', 'category', 'published'] as $field) {
            if (isset($data[$field])) {
                $setParts[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($setParts)) {
            return false;
        }

        $sql .= implode(', ', $setParts) . " WHERE id = ?";
        $params[] = $id;

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM articles WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function getCategories()
    {
        $stmt = $this->db->prepare("SELECT DISTINCT category FROM articles ORDER BY category");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}