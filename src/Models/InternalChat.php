<?php

namespace Models;

use PDO;

class InternalChat
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findAll($limit = null, $offset = 0)
    {
        $sql = "SELECT * FROM internal_chat_messages ORDER BY created_at DESC";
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
        $stmt = $this->db->prepare("SELECT * FROM internal_chat_messages WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO internal_chat_messages (channel_id, sender_id, receiver_id, message, type, file_path, is_read)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['channel_id'] ?? null,
            $data['sender_id'] ?? null,
            $data['receiver_id'] ?? null,
            $data['message'] ?? null,
            $data['type'] ?? null,
            $data['file_path'] ?? null,
            $data['is_read'] ?? null
        ]);
        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $sql = "UPDATE internal_chat_messages SET ";
        $params = [];
        $setParts = [];

        foreach (['channel_id', 'sender_id', 'receiver_id', 'message', 'type', 'file_path', 'is_read'] as $field) {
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
        $stmt = $this->db->prepare("DELETE FROM internal_chat_messages WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
