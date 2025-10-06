<?php

namespace Controllers;

use Models\Chat;
use PDO;

/**
 * Server-Sent Events Controller
 * Alternative intelligente aux WebSockets pour le chat temps réel
 */
class SseController extends BaseController
{
    private $chatModel;
    private $lastEventId = 0;

    public function __construct($db)
    {
        parent::__construct($db);
        $this->chatModel = new Chat($db);
    }

    /**
     * Stream des événements SSE
     */
    public function stream()
    {
        // Headers SSE
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no'); // Pour Nginx

        // Désactiver la limite de temps
        set_time_limit(0);

        // Flush immédiatement
        ob_end_flush();
        flush();

        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            $this->sendEvent('error', ['message' => 'Non authentifié']);
            exit;
        }

        // Envoyer un ping initial
        $this->sendEvent('connected', [
            'message' => 'SSE connecté',
            'userId' => $userId,
            'time' => time()
        ]);

        $lastCheck = time();
        $reconnectTime = 3000; // 3 secondes

        // Boucle principale
        while (true) {
            // Vérifier la connexion client
            if (connection_aborted()) {
                break;
            }

            // Récupérer les nouveaux messages
            $this->checkNewMessages($userId, $lastCheck);

            // Récupérer les utilisateurs en ligne
            $this->checkOnlineUsers();

            // Récupérer les notifications
            $this->checkNotifications($userId, $lastCheck);

            // Heartbeat pour maintenir la connexion
            if (time() - $lastCheck > 30) {
                $this->sendEvent('heartbeat', ['time' => time()]);
                $lastCheck = time();
            }

            // Pause de 2 secondes entre chaque vérification
            sleep(2);

            // Flush pour s'assurer que les données sont envoyées
            flush();
        }
    }

    /**
     * Vérifier les nouveaux messages
     */
    private function checkNewMessages($userId, &$lastCheck)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT m.*, c.id as chat_id,
                       u.first_name, u.last_name,
                       CONCAT(u.first_name, ' ', u.last_name) as sender_name
                FROM chat_messages m
                JOIN chats c ON m.chat_id = c.id
                JOIN chat_members cm ON c.id = cm.chat_id
                JOIN users u ON m.sender_id = u.id
                WHERE cm.user_id = ?
                AND m.created_at > FROM_UNIXTIME(?)
                AND m.sender_id != ?
                ORDER BY m.created_at DESC
                LIMIT 10
            ");

            $stmt->execute([$userId, $lastCheck, $userId]);
            $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($messages as $message) {
                $this->sendEvent('message', [
                    'id' => $message['id'],
                    'chatId' => $message['chat_id'],
                    'senderId' => $message['sender_id'],
                    'senderName' => $message['sender_name'],
                    'message' => $message['message'],
                    'timestamp' => strtotime($message['created_at']),
                    'attachment' => $message['attachment']
                ]);
            }

            if (count($messages) > 0) {
                $lastCheck = time();
            }
        } catch (\Exception $e) {
            error_log("SSE checkNewMessages error: " . $e->getMessage());
        }
    }

    /**
     * Vérifier les utilisateurs en ligne
     */
    private function checkOnlineUsers()
    {
        try {
            // Marquer l'utilisateur comme en ligne
            if (isset($_SESSION['user_id'])) {
                $stmt = $this->db->prepare("
                    UPDATE users
                    SET last_activity = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$_SESSION['user_id']]);
            }

            // Récupérer les utilisateurs actifs (5 dernières minutes)
            $stmt = $this->db->prepare("
                SELECT id, CONCAT(first_name, ' ', last_name) as name
                FROM users
                WHERE last_activity > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                AND status = 'active'
            ");
            $stmt->execute();
            $onlineUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $this->sendEvent('online_users', [
                'users' => array_column($onlineUsers, 'id'),
                'count' => count($onlineUsers)
            ]);
        } catch (\Exception $e) {
            error_log("SSE checkOnlineUsers error: " . $e->getMessage());
        }
    }

    /**
     * Vérifier les notifications
     */
    private function checkNotifications($userId, &$lastCheck)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM notifications
                WHERE user_id = ?
                AND created_at > FROM_UNIXTIME(?)
                AND is_read = 0
                ORDER BY created_at DESC
                LIMIT 5
            ");

            $stmt->execute([$userId, $lastCheck]);
            $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($notifications as $notification) {
                $this->sendEvent('notification', [
                    'id' => $notification['id'],
                    'type' => $notification['type'],
                    'title' => $notification['title'],
                    'content' => $notification['content'],
                    'link' => $notification['link'],
                    'timestamp' => strtotime($notification['created_at'])
                ]);
            }
        } catch (\Exception $e) {
            error_log("SSE checkNotifications error: " . $e->getMessage());
        }
    }

    /**
     * Envoyer un événement SSE
     */
    private function sendEvent($type, $data)
    {
        $this->lastEventId++;

        echo "id: {$this->lastEventId}\n";
        echo "event: {$type}\n";
        echo "data: " . json_encode($data) . "\n\n";

        flush();
    }

    /**
     * Endpoint pour les requêtes AJAX (fallback)
     */
    public function poll()
    {
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return $this->jsonResponse(false, 'Non authentifié');
        }

        $lastCheck = $_POST['last_check'] ?? time() - 60;

        // Récupérer les nouveaux messages
        $stmt = $this->db->prepare("
            SELECT m.*, c.id as chat_id,
                   CONCAT(u.first_name, ' ', u.last_name) as sender_name
            FROM chat_messages m
            JOIN chats c ON m.chat_id = c.id
            JOIN chat_members cm ON c.id = cm.chat_id
            JOIN users u ON m.sender_id = u.id
            WHERE cm.user_id = ?
            AND m.created_at > FROM_UNIXTIME(?)
            AND m.sender_id != ?
            ORDER BY m.created_at DESC
            LIMIT 20
        ");

        $stmt->execute([$userId, $lastCheck, $userId]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Récupérer les utilisateurs en ligne
        $stmt = $this->db->prepare("
            SELECT id FROM users
            WHERE last_activity > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
            AND status = 'active'
        ");
        $stmt->execute();
        $onlineUsers = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return $this->jsonResponse(true, null, [
            'messages' => $messages,
            'online_users' => $onlineUsers,
            'timestamp' => time()
        ]);
    }
}