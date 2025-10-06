<?php

namespace Models;

use PDO;

class Chat
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        // S'assurer que la connexion utilise UTF-8mb4 pour supporter tous les caractères
        try {
            $this->db->exec("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");
            $this->db->exec("SET CHARACTER SET utf8mb4");
            $this->db->exec("SET character_set_connection = 'utf8mb4'");
            $this->db->exec("SET character_set_results = 'utf8mb4'");
            $this->db->exec("SET character_set_client = 'utf8mb4'");
        } catch (\Exception $e) {
            error_log("Erreur configuration UTF-8: " . $e->getMessage());
        }
    }

    // Gestion des chats/conversations
    public function getUserChats($userId)
    {
        $stmt = $this->db->prepare("
            SELECT c.*, cm.role, cm.joined_at,
                   (SELECT COUNT(*) FROM chat_messages WHERE chat_id = c.id AND is_read = 0 AND sender_id != ?) as unread_count
            FROM chats c
            JOIN chat_members cm ON c.id = cm.chat_id
            WHERE cm.user_id = ? AND cm.left_at IS NULL
            ORDER BY c.last_message_time DESC
        ");
        $stmt->execute([$userId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserConversations($userId)
    {
        $stmt = $this->db->prepare("
            SELECT
                c.id,
                c.name,
                c.type,
                c.last_message,
                c.last_activity,
                CASE
                    WHEN c.type = 'private' THEN (
                        SELECT CONCAT(u.first_name, ' ', u.last_name)
                        FROM chat_members cm2
                        JOIN users u ON cm2.user_id = u.id
                        WHERE cm2.chat_id = c.id
                        AND cm2.user_id != ?
                        LIMIT 1
                    )
                    ELSE c.name
                END as display_name,
                CASE
                    WHEN c.type = 'private' THEN (
                        SELECT CONCAT(LEFT(u.first_name, 1), LEFT(u.last_name, 1))
                        FROM chat_members cm2
                        JOIN users u ON cm2.user_id = u.id
                        WHERE cm2.chat_id = c.id
                        AND cm2.user_id != ?
                        LIMIT 1
                    )
                    ELSE LEFT(c.name, 2)
                END as avatar,
                CASE
                    WHEN c.type = 'private' THEN (
                        SELECT u.id
                        FROM chat_members cm2
                        JOIN users u ON cm2.user_id = u.id
                        WHERE cm2.chat_id = c.id
                        AND cm2.user_id != ?
                        LIMIT 1
                    )
                    ELSE null
                END as userId,
                (SELECT COUNT(*)
                 FROM chat_messages msg
                 WHERE msg.chat_id = c.id
                 AND msg.sender_id != ?
                 AND msg.created_at > IFNULL(
                     (SELECT last_read_at
                      FROM chat_members
                      WHERE chat_id = c.id AND user_id = ?),
                     '1970-01-01'
                 )) as unread_count
            FROM chats c
            JOIN chat_members cm ON c.id = cm.chat_id
            WHERE cm.user_id = ?
            AND c.archived = 0
            ORDER BY c.last_activity DESC
        ");
        $stmt->execute([$userId, $userId, $userId, $userId, $userId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getChatById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM chats WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function createChat($data)
    {
        $this->db->beginTransaction();
        try {
            // Créer le chat
            $stmt = $this->db->prepare("
                INSERT INTO chats (name, type, created_by)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([
                $data['name'] ?? null,
                $data['type'] ?? 'private',
                $data['created_by']
            ]);
            $chatId = $this->db->lastInsertId();

            // Ajouter les membres
            if (!empty($data['members'])) {
                $this->addChatMembers($chatId, $data['members']);
            }

            $this->db->commit();
            return $chatId;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function addChatMembers($chatId, $userIds)
    {
        $stmt = $this->db->prepare("
            INSERT INTO chat_members (chat_id, user_id, role)
            VALUES (?, ?, ?)
        ");

        foreach ($userIds as $userId) {
            $role = isset($userId['role']) ? $userId['role'] : 'member';
            $id = is_array($userId) ? $userId['id'] : $userId;
            $stmt->execute([$chatId, $id, $role]);
        }
    }

    // Gestion des messages
    public function getChatMessages($chatId, $limit = 50, $offset = 0)
    {
        $stmt = $this->db->prepare("
            SELECT m.*, CONCAT(u.first_name, ' ', u.last_name) as sender_name, CONCAT(LEFT(u.first_name, 1), LEFT(u.last_name, 1)) as avatar
            FROM chat_messages m
            JOIN users u ON m.sender_id = u.id
            WHERE m.chat_id = ? AND m.deleted = 0
            ORDER BY m.sent_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$chatId, $limit, $offset]);
        return array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function sendMessage($data)
    {
        $this->db->beginTransaction();
        try {
            // Insérer le message
            $stmt = $this->db->prepare("
                INSERT INTO chat_messages (chat_id, sender_id, message, attachment)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                $data['chat_id'],
                $data['sender_id'],
                $data['message'],
                $data['attachment'] ?? null
            ]);
            $messageId = $this->db->lastInsertId();

            // Mettre à jour le dernier message du chat
            $stmt = $this->db->prepare("
                UPDATE chats
                SET last_message = ?, last_message_time = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$data['message'], $data['chat_id']]);

            // Marquer comme non lu pour les autres membres
            $this->markUnreadForOthers($data['chat_id'], $data['sender_id']);

            $this->db->commit();
            return $messageId;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function markAsRead($chatId, $userId)
    {
        $stmt = $this->db->prepare("
            UPDATE chat_messages
            SET is_read = 1
            WHERE chat_id = ? AND sender_id != ?
        ");
        return $stmt->execute([$chatId, $userId]);
    }

    public function markUnreadForOthers($chatId, $senderId)
    {
        $stmt = $this->db->prepare("
            UPDATE chat_members
            SET last_read_at = DATE_SUB(NOW(), INTERVAL 1 SECOND)
            WHERE chat_id = ? AND user_id != ?
        ");
        return $stmt->execute([$chatId, $senderId]);
    }

    public function deleteMessage($messageId, $userId)
    {
        $this->db->beginTransaction();
        try {
            // Récupérer le message avant suppression pour obtenir le fichier associé et le chat_id
            $stmt = $this->db->prepare("
                SELECT message, chat_id
                FROM chat_messages
                WHERE id = ? AND sender_id = ?
            ");
            $stmt->execute([$messageId, $userId]);
            $message = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$message) {
                $this->db->rollBack();
                return ['success' => false, 'filename' => null];
            }

            $chatId = $message['chat_id'];
            $filename = null;
            if (preg_match('/\[FILE:([^:]+):([^\]]+)\]/', $message['message'], $matches)) {
                $filename = $matches[1];
            }

            // Marquer le message comme supprimé dans la BDD
            $stmt = $this->db->prepare("
                UPDATE chat_messages
                SET deleted = 1
                WHERE id = ? AND sender_id = ?
            ");
            $result = $stmt->execute([$messageId, $userId]);

            // Mettre à jour le dernier message du chat
            $this->updateLastMessage($chatId);

            $this->db->commit();

            // Retourner le nom du fichier pour suppression physique
            return [
                'success' => $result,
                'filename' => $filename,
                'chat_id' => $chatId
            ];
        } catch (\Exception $e) {
            $this->db->rollBack();
            error_log("Erreur deleteMessage: " . $e->getMessage());
            return ['success' => false, 'filename' => null];
        }
    }

    public function editMessage($messageId, $userId, $newMessage)
    {
        $stmt = $this->db->prepare("
            UPDATE chat_messages
            SET message = ?, edited = 1, edited_at = NOW()
            WHERE id = ? AND sender_id = ?
        ");
        return $stmt->execute([$newMessage, $messageId, $userId]);
    }

    // Gestion du statut de frappe
    public function setTypingStatus($chatId, $userId, $isTyping)
    {
        if ($isTyping) {
            $stmt = $this->db->prepare("
                INSERT INTO chat_typing (chat_id, user_id)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE started_at = NOW()
            ");
            return $stmt->execute([$chatId, $userId]);
        } else {
            $stmt = $this->db->prepare("
                DELETE FROM chat_typing
                WHERE chat_id = ? AND user_id = ?
            ");
            return $stmt->execute([$chatId, $userId]);
        }
    }

    public function getTypingUsers($chatId, $excludeUserId = null)
    {
        $sql = "SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) as name
                FROM chat_typing ct
                JOIN users u ON ct.user_id = u.id
                WHERE ct.chat_id = ? AND ct.started_at > DATE_SUB(NOW(), INTERVAL 5 SECOND)";

        $params = [$chatId];

        if ($excludeUserId) {
            $sql .= " AND ct.user_id != ?";
            $params[] = $excludeUserId;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Gestion des membres
    public function getChatMembers($chatId)
    {
        $stmt = $this->db->prepare("
            SELECT cm.*, CONCAT(u.first_name, ' ', u.last_name) as name, CONCAT(LEFT(u.first_name, 1), LEFT(u.last_name, 1)) as avatar, 'online' as status
            FROM chat_members cm
            JOIN users u ON cm.user_id = u.id
            WHERE cm.chat_id = ? AND cm.left_at IS NULL
            ORDER BY cm.role DESC, u.first_name
        ");
        $stmt->execute([$chatId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function isChatMember($chatId, $userId)
    {
        $stmt = $this->db->prepare("
            SELECT 1 FROM chat_members
            WHERE chat_id = ? AND user_id = ? AND left_at IS NULL
        ");
        $stmt->execute([$chatId, $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public function getAllUsers()
    {
        $stmt = $this->db->prepare("
            SELECT
                id,
                first_name,
                last_name,
                email,
                role,
                is_staff
            FROM users
            WHERE archived = 0
            ORDER BY first_name, last_name
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function leaveChat($chatId, $userId)
    {
        $stmt = $this->db->prepare("
            UPDATE chat_members
            SET left_at = NOW()
            WHERE chat_id = ? AND user_id = ?
        ");
        return $stmt->execute([$chatId, $userId]);
    }

    // Récupérer les messages avec fichiers d'un utilisateur dans un chat
    public function getUserMessagesWithFiles($chatId, $userId)
    {
        $stmt = $this->db->prepare("
            SELECT message
            FROM chat_messages
            WHERE chat_id = ? AND sender_id = ? AND deleted = 0
            AND message LIKE '%[FILE:%'
        ");
        $stmt->execute([$chatId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Supprimer tous les messages d'un utilisateur dans un chat
    public function deleteUserMessages($chatId, $userId)
    {
        $stmt = $this->db->prepare("
            UPDATE chat_messages
            SET deleted = 1
            WHERE chat_id = ? AND sender_id = ?
        ");
        $result = $stmt->execute([$chatId, $userId]);

        // Mettre à jour le dernier message après suppression
        if ($result) {
            $this->updateLastMessage($chatId);
        }

        return $result;
    }

    // Mettre à jour le dernier message d'un chat
    private function updateLastMessage($chatId)
    {
        // Récupérer le dernier message non supprimé
        $stmt = $this->db->prepare("
            SELECT message, sent_at
            FROM chat_messages
            WHERE chat_id = ? AND deleted = 0
            ORDER BY sent_at DESC
            LIMIT 1
        ");
        $stmt->execute([$chatId]);
        $lastMessage = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($lastMessage) {
            // Mettre à jour avec le nouveau dernier message
            $stmt = $this->db->prepare("
                UPDATE chats
                SET last_message = ?, last_message_time = ?
                WHERE id = ?
            ");
            $stmt->execute([$lastMessage['message'], $lastMessage['sent_at'], $chatId]);
        } else {
            // Plus de messages, réinitialiser
            $stmt = $this->db->prepare("
                UPDATE chats
                SET last_message = NULL, last_message_time = NULL
                WHERE id = ?
            ");
            $stmt->execute([$chatId]);
        }
    }


    public function getUnreadChatsCount($userId)
    {
        try {
            // D'abord essayer avec la table chat_unread si elle existe
            $stmt = $this->db->prepare("
                SELECT COUNT(DISTINCT chat_id) FROM chat_unread
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);
            return $stmt->fetchColumn() ?: 0;
        } catch (\Exception $e) {
            // Fallback : compter depuis les messages directement
            try {
                $stmt = $this->db->prepare("
                    SELECT COUNT(DISTINCT cm.chat_id) as count
                    FROM chat_messages cm
                    INNER JOIN chat_members cmem ON cm.chat_id = cmem.chat_id
                    WHERE cmem.user_id = ?
                        AND cm.sender_id != ?
                        AND (cm.is_read = 0 OR cm.is_read IS NULL)
                ");
                $stmt->execute([$userId, $userId]);
                return $stmt->fetchColumn() ?: 0;
            } catch (\Exception $e2) {
                return 0;
            }
        }
    }

    /**
     * Récupérer les informations d'un utilisateur
     */
    public function getUserInfo($userId)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT id, first_name, last_name, email, avatar, status
                FROM users
                WHERE id = ?
            ");
            $stmt->execute([$userId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            error_log("Erreur getUserInfo: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Vérifier si une conversation privée existe entre deux utilisateurs
     */
    public function getPrivateChatBetweenUsers($userId1, $userId2)
    {
        $stmt = $this->db->prepare("
            SELECT c.id
            FROM chats c
            WHERE c.type = 'private'
            AND EXISTS (
                SELECT 1 FROM chat_members cm1
                WHERE cm1.chat_id = c.id AND cm1.user_id = ?
            )
            AND EXISTS (
                SELECT 1 FROM chat_members cm2
                WHERE cm2.chat_id = c.id AND cm2.user_id = ?
            )
            LIMIT 1
        ");
        $stmt->execute([$userId1, $userId2]);
        return $stmt->fetchColumn();
    }
}