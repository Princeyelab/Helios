<?php
require 'vendor/autoload.php';

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;

class ChatWebSocketServer implements MessageComponentInterface {
    protected $clients;
    protected $userConnections = [];
    protected $typingUsers = [];
    protected $roomUsers = [];
    protected $moduleRooms = [];
    protected $notificationChannels = [];
    protected $db;

    public function __construct() {
        $this->clients = new \SplObjectStorage;
        $this->initDatabase();
        $this->initModuleRooms();
    }

    private function initDatabase() {
        try {
            $host = getenv('DB_HOST') ?: 'db';
            $dbname = getenv('DB_NAME') ?: 'helios_db';
            $user = getenv('DB_USER') ?: 'helios_user';
            $pass = getenv('DB_PASS') ?: 'helios_password';

            $this->db = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
            $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (\Exception $e) {
            echo "Database connection failed: " . $e->getMessage() . "\n";
            $this->db = null;
        }
    }

    private function initModuleRooms() {
        $modules = ['dashboard', 'documents', 'employees', 'projects', 'leaves', 'clients', 'cra', 'formations', 'invoices'];
        foreach ($modules as $module) {
            $this->moduleRooms[$module] = [];
            $this->notificationChannels[$module] = [];
        }
    }

    public function onOpen(ConnectionInterface $conn) {
        $this->clients->attach($conn);
        $conn->send(json_encode([
            'type' => 'connected',
            'id' => $conn->resourceId,
            'message' => 'Connected to chat server'
        ]));
        echo "New connection! ({$conn->resourceId})\n";
    }

    public function onMessage(ConnectionInterface $from, $msg) {
        $data = json_decode($msg);

        if (!$data || !isset($data->type)) {
            return;
        }

        switch ($data->type) {
            case 'auth':
                $this->handleAuth($from, $data);
                break;

            case 'message':
                $this->handleMessage($from, $data);
                break;

            case 'typing':
                $this->handleTyping($from, $data);
                break;

            case 'join_room':
                $this->handleJoinRoom($from, $data);
                break;

            case 'leave_room':
                $this->handleLeaveRoom($from, $data);
                break;

            case 'webrtc_offer':
            case 'webrtc_answer':
            case 'webrtc_ice':
                $this->handleWebRTC($from, $data);
                break;

            case 'presence':
                $this->handlePresence($from, $data);
                break;

            case 'document_notification':
                $this->handleDocumentNotification($from, $data);
                break;

            case 'module_notification':
                $this->handleModuleNotification($from, $data);
                break;

            case 'broadcast_notification':
                $this->handleBroadcastNotification($from, $data);
                break;

            case 'subscribe_module':
                $this->handleSubscribeModule($from, $data);
                break;

            case 'unsubscribe_module':
                $this->handleUnsubscribeModule($from, $data);
                break;
        }
    }

    private function handleAuth($conn, $data) {
        $userId = $data->userId ?? null;
        if ($userId) {
            $this->userConnections[$userId] = $conn;
            $conn->userId = $userId;
            $conn->username = $data->username ?? 'User';

            // Notify all users about online status
            $this->broadcastPresence($userId, 'online');

            // Send current online users to the new connection
            $onlineUsers = array_keys($this->userConnections);
            $conn->send(json_encode([
                'type' => 'online_users',
                'users' => $onlineUsers
            ]));
        }
    }

    private function handleMessage($from, $data) {
        $message = [
            'type' => 'message',
            'userId' => $from->userId ?? null,
            'username' => $from->username ?? 'Anonymous',
            'message' => $data->message ?? '',
            'roomId' => $data->roomId ?? 'global',
            'timestamp' => time(),
            'messageType' => $data->messageType ?? 'text'
        ];

        // If it's a GIF message
        if ($data->messageType === 'gif') {
            $message['gifUrl'] = $data->gifUrl ?? '';
        }

        // If it's a reply
        if (isset($data->replyTo)) {
            $message['replyTo'] = $data->replyTo;
        }

        // Broadcast to room or specific user
        if (isset($data->targetUserId)) {
            // Private message
            $targetConn = $this->userConnections[$data->targetUserId] ?? null;
            if ($targetConn) {
                $targetConn->send(json_encode($message));
            }
            $from->send(json_encode($message)); // Echo back to sender
        } else {
            // Room message
            $this->broadcastToRoom($message, $data->roomId ?? 'global');
        }
    }

    private function handleTyping($from, $data) {
        $roomId = $data->roomId ?? 'global';
        $isTyping = $data->isTyping ?? false;

        if ($isTyping) {
            $this->typingUsers[$roomId][$from->userId] = [
                'username' => $from->username,
                'timestamp' => time()
            ];
        } else {
            unset($this->typingUsers[$roomId][$from->userId]);
        }

        // Broadcast typing status to room
        $typingData = [
            'type' => 'typing',
            'roomId' => $roomId,
            'typingUsers' => array_values($this->typingUsers[$roomId] ?? [])
        ];

        $this->broadcastToRoom($typingData, $roomId, $from);
    }

    private function handleJoinRoom($conn, $data) {
        $roomId = $data->roomId ?? 'global';

        if (!isset($this->roomUsers[$roomId])) {
            $this->roomUsers[$roomId] = [];
        }

        $this->roomUsers[$roomId][$conn->userId] = $conn;

        // Notify room members
        $this->broadcastToRoom([
            'type' => 'user_joined',
            'userId' => $conn->userId,
            'username' => $conn->username,
            'roomId' => $roomId
        ], $roomId);
    }

    private function handleLeaveRoom($conn, $data) {
        $roomId = $data->roomId ?? 'global';

        if (isset($this->roomUsers[$roomId][$conn->userId])) {
            unset($this->roomUsers[$roomId][$conn->userId]);

            // Notify room members
            $this->broadcastToRoom([
                'type' => 'user_left',
                'userId' => $conn->userId,
                'username' => $conn->username,
                'roomId' => $roomId
            ], $roomId);
        }
    }

    private function handleWebRTC($from, $data) {
        $targetUserId = $data->targetUserId ?? null;

        if ($targetUserId && isset($this->userConnections[$targetUserId])) {
            $message = [
                'type' => $data->type,
                'fromUserId' => $from->userId,
                'data' => $data->data ?? null
            ];

            if ($data->type === 'webrtc_offer') {
                $message['offer'] = $data->offer;
            } elseif ($data->type === 'webrtc_answer') {
                $message['answer'] = $data->answer;
            } elseif ($data->type === 'webrtc_ice') {
                $message['candidate'] = $data->candidate;
            }

            $this->userConnections[$targetUserId]->send(json_encode($message));
        }
    }

    private function handlePresence($from, $data) {
        $status = $data->status ?? 'online';
        $this->broadcastPresence($from->userId, $status);
    }

    private function handleModuleNotification($from, $data) {
        $module = $data->module ?? null;
        $targetUsers = $data->targetUsers ?? [];
        $notification = $data->notification ?? null;

        if (!$module || !$notification) {
            return;
        }

        // Sauvegarder en BDD si possible
        if ($this->db) {
            $this->saveNotificationToDB($notification, $targetUsers, $module);
        }

        // Envoyer aux utilisateurs connectés
        foreach ($targetUsers as $userId) {
            if (isset($this->userConnections[$userId])) {
                $this->userConnections[$userId]->send(json_encode([
                    'type' => 'module_notification',
                    'module' => $module,
                    'notification' => $notification,
                    'timestamp' => time()
                ]));
            }
        }

        // Envoyer aussi aux utilisateurs abonnés au module
        if (isset($this->notificationChannels[$module])) {
            foreach ($this->notificationChannels[$module] as $conn) {
                if (!in_array($conn->userId ?? 0, $targetUsers)) {
                    $conn->send(json_encode([
                        'type' => 'module_notification',
                        'module' => $module,
                        'notification' => $notification,
                        'timestamp' => time()
                    ]));
                }
            }
        }
    }

    private function handleBroadcastNotification($from, $data) {
        $notification = $data->notification ?? null;
        $excludeUsers = $data->excludeUsers ?? [];

        if (!$notification) {
            return;
        }

        // Sauvegarder pour tous les utilisateurs en BDD
        if ($this->db) {
            $this->saveBroadcastNotificationToDB($notification, $excludeUsers);
        }

        // Broadcast à tous les utilisateurs connectés
        foreach ($this->userConnections as $userId => $conn) {
            if (!in_array($userId, $excludeUsers)) {
                $conn->send(json_encode([
                    'type' => 'broadcast_notification',
                    'notification' => $notification,
                    'timestamp' => time()
                ]));
            }
        }
    }

    private function handleSubscribeModule($from, $data) {
        $module = $data->module ?? null;

        if ($module && isset($this->moduleRooms[$module])) {
            $this->moduleRooms[$module][$from->userId ?? $from->resourceId] = $from;
            $this->notificationChannels[$module][$from->userId ?? $from->resourceId] = $from;

            $from->send(json_encode([
                'type' => 'subscribed_to_module',
                'module' => $module,
                'status' => 'success'
            ]));
        }
    }

    private function handleUnsubscribeModule($from, $data) {
        $module = $data->module ?? null;

        if ($module && isset($this->moduleRooms[$module])) {
            unset($this->moduleRooms[$module][$from->userId ?? $from->resourceId]);
            unset($this->notificationChannels[$module][$from->userId ?? $from->resourceId]);

            $from->send(json_encode([
                'type' => 'unsubscribed_from_module',
                'module' => $module,
                'status' => 'success'
            ]));
        }
    }

    private function saveNotificationToDB($notification, $targetUsers, $module) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO notifications (user_id, type, title, content, link, is_read, is_popup, popup_data, created_at)
                VALUES (?, ?, ?, ?, ?, 0, 1, ?, NOW())
            ");

            $popupData = json_encode([
                'module' => $module,
                'priority' => $notification->priority ?? 'normal',
                'icon' => $notification->icon ?? '🔔',
                'color' => $notification->color ?? 'blue'
            ]);

            foreach ($targetUsers as $userId) {
                $stmt->execute([
                    $userId,
                    $notification->type ?? 'module_notification',
                    $notification->title ?? 'Notification',
                    $notification->content ?? '',
                    $notification->link ?? null,
                    $popupData
                ]);
            }
        } catch (\Exception $e) {
            echo "Failed to save notification to DB: " . $e->getMessage() . "\n";
        }
    }

    private function saveBroadcastNotificationToDB($notification, $excludeUsers = []) {
        try {
            // Récupérer tous les utilisateurs
            $stmt = $this->db->query("SELECT id FROM users WHERE status = 'active'");
            $users = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $insertStmt = $this->db->prepare("
                INSERT INTO notifications (user_id, type, title, content, link, is_read, is_popup, popup_data, created_at)
                VALUES (?, ?, ?, ?, ?, 0, 1, ?, NOW())
            ");

            $popupData = json_encode([
                'broadcast' => true,
                'priority' => $notification->priority ?? 'high',
                'icon' => $notification->icon ?? '📢',
                'color' => $notification->color ?? 'red'
            ]);

            foreach ($users as $userId) {
                if (!in_array($userId, $excludeUsers)) {
                    $insertStmt->execute([
                        $userId,
                        'broadcast',
                        $notification->title ?? 'Annonce',
                        $notification->content ?? '',
                        $notification->link ?? null,
                        $popupData
                    ]);
                }
            }
        } catch (\Exception $e) {
            echo "Failed to save broadcast notification to DB: " . $e->getMessage() . "\n";
        }
    }

    private function handleDocumentNotification($from, $data) {
        // Notification pour un upload de document
        $targetUserId = $data->targetUserId ?? null;
        $documentType = $data->documentType ?? 'document';
        $documentName = $data->documentName ?? 'Document';
        $notificationType = $data->notificationType ?? 'document_uploaded';

        if ($targetUserId && isset($this->userConnections[$targetUserId])) {
            $notification = [
                'type' => 'notification',
                'notificationType' => $notificationType,
                'title' => 'Nouveau document',
                'message' => $documentType === 'payslip'
                    ? "Une nouvelle fiche de paie a été ajoutée : $documentName"
                    : "Un nouveau document a été ajouté : $documentName",
                'documentName' => $documentName,
                'documentType' => $documentType,
                'timestamp' => time(),
                'icon' => $documentType === 'payslip' ? '📄' : '📎',
                'sound' => true
            ];

            // Envoyer la notification au destinataire
            $this->userConnections[$targetUserId]->send(json_encode($notification));

            // Confirmer à l'émetteur
            $from->send(json_encode([
                'type' => 'notification_sent',
                'targetUserId' => $targetUserId,
                'status' => 'success'
            ]));
        } else {
            // Si l'utilisateur n'est pas connecté, renvoyer un statut
            $from->send(json_encode([
                'type' => 'notification_sent',
                'targetUserId' => $targetUserId,
                'status' => 'offline'
            ]));
        }
    }

    private function broadcastPresence($userId, $status) {
        $message = json_encode([
            'type' => 'presence',
            'userId' => $userId,
            'status' => $status
        ]);

        foreach ($this->clients as $client) {
            $client->send($message);
        }
    }

    private function broadcastToRoom($message, $roomId, $exclude = null) {
        $roomUsers = $this->roomUsers[$roomId] ?? [];

        foreach ($roomUsers as $userId => $conn) {
            if ($exclude === null || $conn !== $exclude) {
                $conn->send(json_encode($message));
            }
        }
    }

    public function onClose(ConnectionInterface $conn) {
        $this->clients->detach($conn);

        // Remove from user connections
        if (isset($conn->userId)) {
            unset($this->userConnections[$conn->userId]);

            // Remove from all rooms
            foreach ($this->roomUsers as $roomId => &$users) {
                unset($users[$conn->userId]);
            }

            // Remove from module rooms
            foreach ($this->moduleRooms as $module => &$users) {
                unset($users[$conn->userId]);
            }

            // Remove from notification channels
            foreach ($this->notificationChannels as $module => &$users) {
                unset($users[$conn->userId]);
            }

            // Remove from typing users
            foreach ($this->typingUsers as $roomId => &$users) {
                unset($users[$conn->userId]);
            }

            // Notify offline status
            $this->broadcastPresence($conn->userId, 'offline');
        }

        echo "Connection {$conn->resourceId} has disconnected\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e) {
        echo "An error has occurred: {$e->getMessage()}\n";
        $conn->close();
    }
}

// Run the server
$server = IoServer::factory(
    new HttpServer(
        new WsServer(
            new ChatWebSocketServer()
        )
    ),
    8081
);

echo "WebSocket server running on port 8081...\n";
$server->run();