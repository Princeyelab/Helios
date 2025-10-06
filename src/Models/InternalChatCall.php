<?php

namespace Models;

use PDO;

class InternalChatCall
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findAll($limit = null, $offset = 0)
    {
        $sql = "SELECT * FROM internal_chat_calls ORDER BY created_at DESC";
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
        $stmt = $this->db->prepare("SELECT * FROM internal_chat_calls WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO internal_chat_calls (caller_id, receiver_id, channel_id, call_type, status, duration)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['caller_id'] ?? null,
            $data['receiver_id'] ?? null,
            $data['channel_id'] ?? null,
            $data['call_type'] ?? null,
            $data['status'] ?? null,
            $data['duration'] ?? null
        ]);
        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $sql = "UPDATE internal_chat_calls SET ";
        $params = [];
        $setParts = [];

        foreach (['caller_id', 'receiver_id', 'channel_id', 'call_type', 'status', 'duration'] as $field) {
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
        $stmt = $this->db->prepare("DELETE FROM internal_chat_calls WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
