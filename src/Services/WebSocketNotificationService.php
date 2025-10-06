<?php

namespace Services;

use Exception;

class WebSocketNotificationService
{
    private $wsHost;
    private $wsPort;

    public function __construct()
    {
        $this->wsHost = getenv('WS_HOST') ?: 'localhost';
        $this->wsPort = getenv('WS_PORT') ?: 8081;
    }

    /**
     * Envoyer une notification à un module spécifique
     */
    public function sendModuleNotification($module, array $targetUsers, array $notification)
    {
        $payload = [
            'type' => 'module_notification',
            'module' => $module,
            'targetUsers' => $targetUsers,
            'notification' => $notification
        ];

        return $this->sendToWebSocket($payload);
    }

    /**
     * Envoyer une notification broadcast
     */
    public function sendBroadcastNotification(array $notification, array $excludeUsers = [])
    {
        $payload = [
            'type' => 'broadcast_notification',
            'notification' => $notification,
            'excludeUsers' => $excludeUsers
        ];

        return $this->sendToWebSocket($payload);
    }

    /**
     * Envoyer une notification de document
     */
    public function sendDocumentNotification($targetUserId, $documentType, $documentName)
    {
        $payload = [
            'type' => 'document_notification',
            'targetUserId' => $targetUserId,
            'documentType' => $documentType,
            'documentName' => $documentName,
            'notificationType' => $documentType === 'payslip' ? 'payslip_uploaded' : 'document_uploaded'
        ];

        return $this->sendToWebSocket($payload);
    }

    /**
     * Envoyer des données au serveur WebSocket
     */
    private function sendToWebSocket(array $payload)
    {
        try {
            $context = stream_context_create();
            stream_context_set_option($context, 'ssl', 'verify_peer', false);
            stream_context_set_option($context, 'ssl', 'verify_peer_name', false);

            $fp = @stream_socket_client(
                "tcp://{$this->wsHost}:{$this->wsPort}",
                $errno,
                $errstr,
                5,
                STREAM_CLIENT_CONNECT,
                $context
            );

            if (!$fp) {
                throw new Exception("Impossible de se connecter au serveur WebSocket: $errstr ($errno)");
            }

            // Handshake WebSocket simplifié
            $key = base64_encode(openssl_random_pseudo_bytes(16));
            $headers = "GET / HTTP/1.1\r\n" .
                      "Host: {$this->wsHost}:{$this->wsPort}\r\n" .
                      "Upgrade: websocket\r\n" .
                      "Connection: Upgrade\r\n" .
                      "Sec-WebSocket-Key: $key\r\n" .
                      "Sec-WebSocket-Version: 13\r\n\r\n";

            fwrite($fp, $headers);

            // Lire la réponse du handshake
            $response = '';
            while (!feof($fp)) {
                $line = fgets($fp);
                $response .= $line;
                if ($line === "\r\n") break;
            }

            // Vérifier le handshake
            if (!preg_match('/HTTP\/1\.1 101/', $response)) {
                fclose($fp);
                throw new Exception("Handshake WebSocket échoué");
            }

            // Encoder et envoyer le message
            $json = json_encode($payload);
            $frame = $this->encodeWebSocketFrame($json);
            fwrite($fp, $frame);

            // Fermer la connexion
            fclose($fp);

            return true;

        } catch (Exception $e) {
            error_log("WebSocket Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Encoder une trame WebSocket
     */
    private function encodeWebSocketFrame($payload)
    {
        $length = strlen($payload);

        if ($length <= 125) {
            $header = pack('CC', 0x81, 0x80 | $length);
        } elseif ($length <= 65535) {
            $header = pack('CCn', 0x81, 0xFE | 0x80, $length);
        } else {
            $header = pack('CCNN', 0x81, 0xFF | 0x80, 0, $length);
        }

        $mask = pack('N', rand());
        $masked = '';

        for ($i = 0; $i < $length; $i++) {
            $masked .= $payload[$i] ^ $mask[$i % 4];
        }

        return $header . $mask . $masked;
    }

    /**
     * Envoyer une notification à des utilisateurs spécifiques
     */
    public function notifyUsers(array $userIds, $title, $message, $type = 'info', $link = null)
    {
        $notification = [
            'title' => $title,
            'content' => $message,
            'type' => $type,
            'link' => $link,
            'icon' => $this->getIconForType($type),
            'timestamp' => time()
        ];

        $payload = [
            'type' => 'user_notification',
            'targetUsers' => $userIds,
            'notification' => $notification
        ];

        return $this->sendToWebSocket($payload);
    }

    /**
     * Envoyer une notification à un rôle spécifique
     */
    public function notifyRole($role, $title, $message, $type = 'info', $link = null)
    {
        $notification = [
            'title' => $title,
            'content' => $message,
            'type' => $type,
            'link' => $link,
            'icon' => $this->getIconForType($type),
            'timestamp' => time()
        ];

        $payload = [
            'type' => 'role_notification',
            'targetRole' => $role,
            'notification' => $notification
        ];

        return $this->sendToWebSocket($payload);
    }

    /**
     * Obtenir l'icône selon le type
     */
    private function getIconForType($type)
    {
        $icons = [
            'success' => '✅',
            'error' => '❌',
            'warning' => '⚠️',
            'info' => 'ℹ️',
            'document' => '📄',
            'payment' => '💰',
            'leave' => '🏖️',
            'project' => '📋',
            'deadline' => '⏰',
            'chat' => '💬'
        ];

        return $icons[$type] ?? '🔔';
    }
}