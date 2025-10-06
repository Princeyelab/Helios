<?php

namespace Models;

use PDO;

class Notification
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findAll($limit = null, $offset = 0)
    {
        $sql = "SELECT * FROM notifications ORDER BY created_at DESC";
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
        $stmt = $this->db->prepare("SELECT * FROM notifications WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO notifications (user_id, type, title, message, link, is_read)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['user_id'] ?? null,
            $data['type'] ?? null,
            $data['title'] ?? null,
            $data['message'] ?? null,
            $data['link'] ?? null,
            $data['is_read'] ?? 0
        ]);
        return $this->db->lastInsertId();
    }

    public function createNotification($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO notifications (user_id, type, title, content, link, is_read, is_popup, popup_data, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $data['user_id'] ?? null,
            $data['type'] ?? null,
            $data['title'] ?? null,
            $data['content'] ?? $data['message'] ?? null,
            $data['link'] ?? null,
            $data['is_read'] ?? 0,
            $data['is_popup'] ?? 0,
            $data['popup_data'] ?? null
        ]);
        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $sql = "UPDATE notifications SET ";
        $params = [];
        $setParts = [];

        foreach (['user_id', 'type', 'title', 'message', 'link', 'is_read'] as $field) {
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
        $stmt = $this->db->prepare("DELETE FROM notifications WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function getUnreadCount($userId)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count
                FROM notifications
                WHERE user_id = ? AND (is_read = 0 OR is_read IS NULL)
            ");
            $stmt->execute([$userId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result['count'] ?? 0;
        } catch (\Exception $e) {
            return 0;
        }
    }

    public function getUserNotifications($userId, $limit = 50, $offset = 0)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM notifications
                WHERE user_id = ?
                ORDER BY created_at DESC
                LIMIT ? OFFSET ?
            ");
            $stmt->bindValue(1, $userId, PDO::PARAM_INT);
            $stmt->bindValue(2, $limit, PDO::PARAM_INT);
            $stmt->bindValue(3, $offset, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return [];
        }
    }

    public function markAsRead($notificationId, $userId)
    {
        $stmt = $this->db->prepare("
            UPDATE notifications
            SET is_read = 1, shown_popup = 1
            WHERE id = ? AND user_id = ?
        ");
        return $stmt->execute([$notificationId, $userId]);
    }

    public function markAllAsRead($userId)
    {
        $stmt = $this->db->prepare("
            UPDATE notifications
            SET is_read = 1, shown_popup = 1
            WHERE user_id = ? AND is_read = 0
        ");
        return $stmt->execute([$userId]);
    }

    public function deleteUserNotification($notificationId, $userId)
    {
        $stmt = $this->db->prepare("
            DELETE FROM notifications
            WHERE id = ? AND user_id = ?
        ");
        return $stmt->execute([$notificationId, $userId]);
    }

    public function cleanOldNotifications($days = 30)
    {
        $stmt = $this->db->prepare("
            DELETE FROM notifications
            WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            AND is_read = 1
        ");
        $stmt->execute([$days]);
        return $stmt->rowCount();
    }

    public function getUserNotificationStats($userId)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT
                    COUNT(*) as total,
                    SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) as unread,
                    SUM(CASE WHEN is_read = 1 THEN 1 ELSE 0 END) as read,
                    SUM(CASE WHEN is_popup = 1 AND shown_popup = 0 THEN 1 ELSE 0 END) as pending_popups
                FROM notifications
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return ['total' => 0, 'unread' => 0, 'read' => 0, 'pending_popups' => 0];
        }
    }
}
