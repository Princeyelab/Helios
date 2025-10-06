<?php

namespace Controllers;

use Models\Chat;
use Helpers\PathHelper;
use Services\WebSocketNotificationService;

class ChatController
{
    private $model;
    private $wsService;

    public function __construct($db)
    {
        $this->model = new Chat($db);
        $this->wsService = new WebSocketNotificationService();
    }

    public function getUserChats()
    {
        $userId = $_SESSION['user_id'];
        $chats = $this->model->getUserChats($userId);
        return ['success' => true, 'chats' => $chats];
    }

    public function getConversations()
    {
        $userId = $_SESSION['user_id'];
        $conversations = $this->model->getUserConversations($userId);
        return ['success' => true, 'conversations' => $conversations];
    }

    public function getUsers()
    {
        $users = $this->model->getAllUsers();
        return ['success' => true, 'users' => $users];
    }

    public function getChatMessages()
    {
        $chatId = $_POST['chat_id'] ?? 0;
        $limit = $_POST['limit'] ?? 50;
        $offset = $_POST['offset'] ?? 0;

        // Vérifier que l'utilisateur est membre du chat
        if (!$this->model->isChatMember($chatId, $_SESSION['user_id'])) {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        $messages = $this->model->getChatMessages($chatId, $limit, $offset);

        // Marquer les messages comme lus
        $this->model->markAsRead($chatId, $_SESSION['user_id']);

        // Envoyer notification de lecture
        $this->sendReadReceiptNotification($chatId);

        return ['success' => true, 'messages' => $messages];
    }

    public function sendMessage()
    {
        $data = [
            'chat_id' => $_POST['chat_id'] ?? 0,
            'sender_id' => $_SESSION['user_id'],
            'message' => $_POST['message'] ?? '',
            'attachment' => $_POST['attachment'] ?? null
        ];

        // Vérifier que l'utilisateur est membre du chat
        if (!$this->model->isChatMember($data['chat_id'], $data['sender_id'])) {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        $messageId = $this->model->sendMessage($data);

        if ($messageId) {
            // Envoyer notification WebSocket aux autres membres du chat
            $this->sendMessageNotification($data['chat_id'], $data['sender_id'], $data['message']);
        }

        return ['success' => true, 'message' => 'Message envoyé', 'messageId' => $messageId];
    }

    public function createChat()
    {
        $data = [
            'name' => $_POST['name'] ?? null,
            'type' => $_POST['type'] ?? 'private',
            'created_by' => $_SESSION['user_id'],
            'members' => []
        ];

        // Parser les membres (peuvent être passés comme JSON ou array)
        $members = $_POST['members'] ?? [];
        if (is_string($members)) {
            $members = json_decode($members, true) ?? [];
        }

        // Ajouter le créateur comme membre admin
        $data['members'][] = [
            'id' => $_SESSION['user_id'],
            'role' => 'admin'
        ];

        // Ajouter les autres membres
        foreach ($members as $memberId) {
            if ($memberId != $_SESSION['user_id']) {
                $data['members'][] = [
                    'id' => $memberId,
                    'role' => 'member'
                ];
            }
        }

        $chatId = $this->model->createChat($data);
        return ['success' => true, 'message' => 'Chat créé', 'id' => $chatId];
    }

    public function editMessage()
    {
        $messageId = $_POST['message_id'] ?? 0;
        $newMessage = $_POST['new_message'] ?? '';
        $userId = $_SESSION['user_id'];

        if ($this->model->editMessage($messageId, $userId, $newMessage)) {
            return ['success' => true, 'message' => 'Message modifié'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la modification'];
    }

    public function deleteMessage()
    {
        $messageId = $_POST['message_id'] ?? 0;
        $userId = $_SESSION['user_id'] ?? 0;

        if (!$messageId || !$userId) {
            return ['success' => false, 'error' => 'Paramètres manquants'];
        }

        try {
            $result = $this->model->deleteMessage($messageId, $userId);

            if ($result['success']) {
                // Si le message contenait un fichier, le supprimer physiquement
                if (!empty($result['filename'])) {
                    // Sécurité : nettoyer le nom du fichier pour éviter la traversée de répertoires
                    $filename = basename($result['filename']);

                    // S'assurer que le fichier est dans le bon dossier
                    $uploadDir = PathHelper::getChatPath() . DIRECTORY_SEPARATOR;
                    $filePath = $uploadDir . $filename;

                    // Vérifier que le fichier est bien dans le dossier autorisé
                    if (strpos(realpath($filePath), realpath($uploadDir)) === 0 && file_exists($filePath)) {
                        if (unlink($filePath)) {
                            error_log("Fichier supprimé : $filePath");
                        } else {
                            error_log("Impossible de supprimer le fichier : $filePath");
                        }
                    } else {
                        error_log("Fichier introuvable ou chemin non autorisé : $filePath");
                    }
                }

                return ['success' => true, 'message' => 'Message supprimé'];
            } else {
                return ['success' => false, 'error' => 'Message introuvable ou accès refusé'];
            }
        } catch (\Exception $e) {
            error_log('Erreur suppression message: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la suppression'];
        }
    }

    public function setTypingStatus()
    {
        $chatId = $_POST['chat_id'] ?? 0;
        $isTyping = $_POST['is_typing'] ?? false;
        $userId = $_SESSION['user_id'];

        $this->model->setTypingStatus($chatId, $userId, $isTyping);
        return ['success' => true];
    }

    public function getTypingUsers()
    {
        $chatId = $_POST['chat_id'] ?? 0;
        $userId = $_SESSION['user_id'];

        $users = $this->model->getTypingUsers($chatId, $userId);
        return ['success' => true, 'users' => $users];
    }

    public function getChatMembers()
    {
        $chatId = $_POST['chat_id'] ?? 0;

        // Vérifier que l'utilisateur est membre du chat
        if (!$this->model->isChatMember($chatId, $_SESSION['user_id'])) {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        $members = $this->model->getChatMembers($chatId);
        return ['success' => true, 'members' => $members];
    }

    public function leaveChat()
    {
        $chatId = $_POST['chat_id'] ?? 0;
        $userId = $_SESSION['user_id'];

        if ($this->model->leaveChat($chatId, $userId)) {
            return ['success' => true, 'message' => 'Vous avez quitté le chat'];
        }
        return ['success' => false, 'error' => 'Erreur'];
    }

    public function getUnreadCount()
    {
        $userId = $_SESSION['user_id'];
        $count = $this->model->getUnreadChatsCount($userId);
        return ['success' => true, 'count' => $count];
    }

    /**
     * Envoyer une notification de nouveau message
     */
    private function sendMessageNotification($chatId, $senderId, $message)
    {
        try {
            // Récupérer les informations sur l'expéditeur
            $senderInfo = $this->getSenderInfo($senderId);

            // Récupérer les membres du chat (sauf l'expéditeur)
            $members = $this->model->getChatMembers($chatId);
            $targetUsers = [];

            foreach ($members as $member) {
                if ($member['user_id'] != $senderId) {
                    $targetUsers[] = $member['user_id'];
                }
            }

            if (!empty($targetUsers)) {
                // Préparer les données de notification
                $notificationData = [
                    'type' => 'new_message',
                    'title' => 'Nouveau message',
                    'content' => $senderInfo['name'] . ': ' . substr($message, 0, 50) . (strlen($message) > 50 ? '...' : ''),
                    'link' => '/chat-enhanced',
                    'icon' => '💬',
                    'priority' => 'normal',
                    'target_users' => $targetUsers,
                    'sender' => $senderInfo['name'],
                    'chat_id' => $chatId
                ];

                // Envoyer via WebSocket
                $this->wsService->sendModuleNotification('chat', $targetUsers, $notificationData);
            }
        } catch (\Exception $e) {
            error_log("Erreur lors de l'envoi de notification chat: " . $e->getMessage());
        }
    }

    /**
     * Envoyer notification de frappe
     */
    public function sendTypingNotification()
    {
        try {
            $chatId = $_POST['chat_id'] ?? 0;
            $isTyping = $_POST['is_typing'] ?? false;
            $userId = $_SESSION['user_id'];

            // Récupérer les membres du chat (sauf l'utilisateur qui tape)
            $members = $this->model->getChatMembers($chatId);
            $targetUsers = [];

            foreach ($members as $member) {
                if ($member['user_id'] != $userId) {
                    $targetUsers[] = $member['user_id'];
                }
            }

            if (!empty($targetUsers)) {
                $senderInfo = $this->getSenderInfo($userId);

                $notificationData = [
                    'type' => 'typing_indicator',
                    'title' => $isTyping ? 'En train d\'écrire' : 'Arrêt de frappe',
                    'content' => $senderInfo['name'] . ($isTyping ? ' est en train d\'écrire...' : ' a arrêté d\'écrire'),
                    'link' => '/chat-enhanced',
                    'icon' => '✏️',
                    'priority' => 'low',
                    'target_users' => $targetUsers,
                    'sender' => $senderInfo['name'],
                    'chat_id' => $chatId,
                    'is_typing' => $isTyping
                ];

                $this->wsService->sendModuleNotification('chat', $targetUsers, $notificationData);
            }

            return ['success' => true];
        } catch (\Exception $e) {
            error_log("Erreur notification typing: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Envoyer notification de présence
     */
    public function sendPresenceNotification($status = 'online')
    {
        try {
            $userId = $_SESSION['user_id'];
            $senderInfo = $this->getSenderInfo($userId);

            // Récupérer tous les chats de l'utilisateur
            $userChats = $this->model->getUserChats($userId);
            $allMembers = [];

            foreach ($userChats as $chat) {
                $members = $this->model->getChatMembers($chat['id']);
                foreach ($members as $member) {
                    if ($member['user_id'] != $userId) {
                        $allMembers[] = $member['user_id'];
                    }
                }
            }

            $targetUsers = array_unique($allMembers);

            if (!empty($targetUsers)) {
                $notificationData = [
                    'type' => 'user_presence',
                    'title' => $status === 'online' ? 'Utilisateur en ligne' : 'Utilisateur hors ligne',
                    'content' => $senderInfo['name'] . ' est ' . ($status === 'online' ? 'en ligne' : 'hors ligne'),
                    'link' => '/chat-enhanced',
                    'icon' => $status === 'online' ? '🟢' : '🔴',
                    'priority' => 'low',
                    'target_users' => $targetUsers,
                    'sender' => $senderInfo['name'],
                    'user_id' => $userId,
                    'status' => $status
                ];

                $this->wsService->sendModuleNotification('chat', $targetUsers, $notificationData);
            }

            return ['success' => true];
        } catch (\Exception $e) {
            error_log("Erreur notification presence: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Envoyer notification de lecture de message
     */
    public function sendReadReceiptNotification($chatId)
    {
        try {
            $userId = $_SESSION['user_id'];
            $senderInfo = $this->getSenderInfo($userId);

            // Récupérer les membres du chat (sauf l'utilisateur qui a lu)
            $members = $this->model->getChatMembers($chatId);
            $targetUsers = [];

            foreach ($members as $member) {
                if ($member['user_id'] != $userId) {
                    $targetUsers[] = $member['user_id'];
                }
            }

            if (!empty($targetUsers)) {
                $notificationData = [
                    'type' => 'message_read',
                    'title' => 'Message lu',
                    'content' => $senderInfo['name'] . ' a lu vos messages',
                    'link' => '/chat-enhanced',
                    'icon' => '👁️',
                    'priority' => 'low',
                    'target_users' => $targetUsers,
                    'sender' => $senderInfo['name'],
                    'chat_id' => $chatId,
                    'reader_id' => $userId
                ];

                $this->wsService->sendModuleNotification('chat', $targetUsers, $notificationData);
            }

            return ['success' => true];
        } catch (\Exception $e) {
            error_log("Erreur notification read receipt: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Supprimer une conversation
     */
    public function deleteChat()
    {
        $chatId = $_POST['chat_id'] ?? 0;
        $userId = $_SESSION['user_id'];

        // Vérifier que l'utilisateur est membre du chat
        if (!$this->model->isChatMember($chatId, $userId)) {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        // Récupérer tous les messages avec fichiers de cette conversation appartenant à l'utilisateur
        $messagesWithFiles = $this->model->getUserMessagesWithFiles($chatId, $userId);

        // Supprimer les fichiers physiques
        if ($messagesWithFiles) {
            $uploadDir = PathHelper::getChatPath() . DIRECTORY_SEPARATOR;

            foreach ($messagesWithFiles as $message) {
                if (preg_match('/\[FILE:([^:]+):([^\]]+)\]/', $message['message'], $matches)) {
                    $filename = basename($matches[1]);
                    $filePath = $uploadDir . $filename;

                    if (strpos(realpath($filePath), realpath($uploadDir)) === 0 && file_exists($filePath)) {
                        unlink($filePath);
                        error_log("Fichier supprimé (conversation) : $filePath");
                    }
                }
            }
        }

        // Marquer les messages de l'utilisateur comme supprimés
        $this->model->deleteUserMessages($chatId, $userId);

        // Quitter le chat (soft delete)
        if ($this->model->leaveChat($chatId, $userId)) {
            return ['success' => true, 'message' => 'Conversation et fichiers supprimés'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la suppression'];
    }

    /**
     * Uploader un fichier
     */
    public function uploadFile()
    {
        if (!isset($_FILES['file'])) {
            return ['success' => false, 'error' => 'Aucun fichier envoyé'];
        }

        $file = $_FILES['file'];
        $chatId = $_POST['chat_id'] ?? 0;

        // Vérifier les erreurs d'upload PHP
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMessages = [
                UPLOAD_ERR_INI_SIZE => 'Le fichier dépasse la taille max définie dans PHP',
                UPLOAD_ERR_FORM_SIZE => 'Le fichier dépasse la taille max du formulaire',
                UPLOAD_ERR_PARTIAL => 'Le fichier n\'a été que partiellement téléchargé',
                UPLOAD_ERR_NO_FILE => 'Aucun fichier n\'a été téléchargé',
                UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant',
                UPLOAD_ERR_CANT_WRITE => 'Échec de l\'écriture du fichier sur le disque',
                UPLOAD_ERR_EXTENSION => 'Une extension PHP a arrêté l\'upload'
            ];
            $errorMsg = $errorMessages[$file['error']] ?? 'Erreur inconnue';
            error_log("Erreur upload: " . $errorMsg . " (code: " . $file['error'] . ")");
            return ['success' => false, 'error' => $errorMsg];
        }

        // Vérifier que l'utilisateur est membre du chat
        if (!$this->model->isChatMember($chatId, $_SESSION['user_id'])) {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        // Créer le dossier uploads/chat si nécessaire
        $uploadDir = PathHelper::getChatPath() . DIRECTORY_SEPARATOR;
        PathHelper::ensureDirectoryExists($uploadDir);

        // Générer un nom unique pour le fichier
        $fileName = uniqid() . '_' . basename($file['name']);
        $targetPath = $uploadDir . $fileName;

        // Déplacer le fichier
        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            // Vérifier que le fichier a bien été créé
            if (file_exists($targetPath)) {
                error_log("Upload réussi: $targetPath (taille: " . filesize($targetPath) . " octets)");
                // Utiliser BASE_PATH pour l'URL
                $basePath = defined('BASE_PATH') ? BASE_PATH : '';
                return [
                    'success' => true,
                    'filename' => $fileName,
                    'original_name' => $file['name'],
                    'url' => $basePath . '/uploads/chat/' . $fileName
                ];
            } else {
                error_log("Erreur: Le fichier n'existe pas après move_uploaded_file: $targetPath");
                return ['success' => false, 'error' => 'Le fichier n\'a pas été créé'];
            }
        }

        error_log("Erreur move_uploaded_file: " . $file['tmp_name'] . " vers " . $targetPath);
        return ['success' => false, 'error' => 'Erreur lors de l\'upload: ' . error_get_last()['message']];
    }

    /**
     * Vérifier ou créer une conversation privée
     */
    public function getOrCreatePrivateChat()
    {
        $userId1 = $_SESSION['user_id'];
        $userId2 = $_POST['user_id'] ?? 0;

        if (!$userId2) {
            return ['success' => false, 'error' => 'Utilisateur non spécifié'];
        }

        // Vérifier si une conversation privée existe déjà
        $existingChatId = $this->model->getPrivateChatBetweenUsers($userId1, $userId2);

        if ($existingChatId) {
            return ['success' => true, 'chat_id' => $existingChatId, 'existing' => true];
        }

        // Créer une nouvelle conversation privée
        $data = [
            'type' => 'private',
            'created_by' => $userId1,
            'members' => []
        ];

        // Ajouter les deux utilisateurs
        $data['members'][] = ['id' => $userId1, 'role' => 'member'];
        $data['members'][] = ['id' => $userId2, 'role' => 'member'];

        $chatId = $this->model->createChat($data);
        return ['success' => true, 'chat_id' => $chatId, 'existing' => false];
    }

    /**
     * Récupérer les informations sur l'utilisateur
     */
    private function getSenderInfo($userId)
    {
        try {
            // Utiliser la méthode du modèle pour obtenir les infos utilisateur
            $userInfo = $this->model->getUserInfo($userId);

            if ($userInfo) {
                return [
                    'id' => $userId,
                    'name' => $userInfo['first_name'] . ' ' . $userInfo['last_name'],
                    'email' => $userInfo['email']
                ];
            }
        } catch (\Exception $e) {
            error_log("Erreur getSenderInfo: " . $e->getMessage());
        }

        return [
            'id' => $userId,
            'name' => 'Utilisateur',
            'email' => ''
        ];
    }
}