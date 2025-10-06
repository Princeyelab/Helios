<?php

namespace Controllers;

use Models\Request;
use Helpers\PathHelper;
use Services\WebSocketNotificationService;

class RequestController
{
    private $model;
    private $wsService;

    public function __construct($db)
    {
        $this->model = new Request($db);
        $this->wsService = new WebSocketNotificationService();
    }

    /**
     * Récupérer tous les types de demandes
     */
    public function getRequestTypes()
    {
        try {
            $types = $this->model->getRequestTypes();
            return ['success' => true, 'types' => $types];
        } catch (\Exception $e) {
            error_log("Erreur getRequestTypes: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la récupération des types'];
        }
    }

    /**
     * Récupérer les demandes (utilisateur ou admin)
     */
    public function getRequests()
    {
        try {
            $userId = $_SESSION['user_id'];
            $isAdmin = $_SESSION['role'] === 'admin' || $_SESSION['is_admin'] == 1;

            $filters = [
                'status' => $_POST['status'] ?? null,
                'type_id' => $_POST['type_id'] ?? null,
                'urgency' => $_POST['urgency'] ?? null,
                'search' => $_POST['search'] ?? null
            ];

            if ($isAdmin) {
                $filters['user_id'] = $_POST['user_id'] ?? null;
                $requests = $this->model->getAllRequests($filters);
            } else {
                $requests = $this->model->getUserRequests($userId, $filters);
            }

            return [
                'success' => true,
                'requests' => $requests,
                'isAdmin' => $isAdmin
            ];
        } catch (\Exception $e) {
            error_log("Erreur getRequests: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la récupération des demandes'];
        }
    }

    /**
     * Récupérer une demande par ID
     */
    public function getRequestDetails()
    {
        try {
            $requestId = $_POST['request_id'] ?? 0;
            $userId = $_SESSION['user_id'];
            $isAdmin = $_SESSION['role'] === 'admin' || $_SESSION['is_admin'] == 1;

            if (!$this->model->canUserViewRequest($requestId, $userId, $isAdmin)) {
                return ['success' => false, 'error' => 'Accès refusé'];
            }

            $request = $this->model->getRequestById($requestId);
            if (!$request) {
                return ['success' => false, 'error' => 'Demande introuvable'];
            }

            $history = $this->model->getRequestHistory($requestId);
            $attachments = $this->model->getAttachments($requestId);

            return [
                'success' => true,
                'request' => $request,
                'history' => $history,
                'attachments' => $attachments,
                'canEdit' => $this->model->canUserEditRequest($requestId, $userId),
                'isAdmin' => $isAdmin
            ];
        } catch (\Exception $e) {
            error_log("Erreur getRequestDetails: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la récupération des détails'];
        }
    }

    /**
     * Créer une nouvelle demande
     */
    public function createRequest()
    {
        try {
            $data = [
                'user_id' => $_SESSION['user_id'],
                'type_id' => $_POST['type_id'] ?? null,
                'title' => $_POST['title'] ?? null,
                'description' => $_POST['description'] ?? null,
                'amount' => $_POST['amount'] ?? null,
                'currency' => $_POST['currency'] ?? 'EUR',
                'urgency' => $_POST['urgency'] ?? 'normal',
                'priority' => $_POST['priority'] ?? 5,
                'expected_date' => $_POST['expected_date'] ?? null,
                'justification' => $_POST['justification'] ?? null
            ];

            // Validation
            if (empty($data['type_id']) || empty($data['title'])) {
                return ['success' => false, 'error' => 'Type et titre requis'];
            }

            $requestId = $this->model->createRequest($data);

            // Gérer les fichiers uploadés
            if (isset($_FILES['attachments'])) {
                $this->handleFileUploads($requestId, $_FILES['attachments']);
            }

            return [
                'success' => true,
                'message' => 'Demande créée avec succès',
                'request_id' => $requestId
            ];
        } catch (\Exception $e) {
            error_log("Erreur createRequest: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la création'];
        }
    }

    /**
     * Mettre à jour une demande
     */
    public function updateRequest()
    {
        try {
            $requestId = $_POST['request_id'] ?? 0;
            $userId = $_SESSION['user_id'];

            if (!$this->model->canUserEditRequest($requestId, $userId)) {
                return ['success' => false, 'error' => 'Modification non autorisée'];
            }

            $data = [
                'title' => $_POST['title'] ?? null,
                'description' => $_POST['description'] ?? null,
                'amount' => $_POST['amount'] ?? null,
                'urgency' => $_POST['urgency'] ?? null,
                'expected_date' => $_POST['expected_date'] ?? null,
                'justification' => $_POST['justification'] ?? null
            ];

            // Filtrer les valeurs nulles
            $data = array_filter($data, function($value) {
                return $value !== null;
            });

            if ($this->model->updateRequest($requestId, $data)) {
                // Gérer les nouveaux fichiers
                if (isset($_FILES['attachments'])) {
                    $this->handleFileUploads($requestId, $_FILES['attachments']);
                }

                return ['success' => true, 'message' => 'Demande mise à jour'];
            }

            return ['success' => false, 'error' => 'Échec de la mise à jour'];
        } catch (\Exception $e) {
            error_log("Erreur updateRequest: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
        }
    }

    /**
     * Soumettre une demande
     */
    public function submitRequest()
    {
        try {
            $requestId = $_POST['request_id'] ?? 0;
            $userId = $_SESSION['user_id'];

            if (!$this->model->canUserEditRequest($requestId, $userId)) {
                return ['success' => false, 'error' => 'Action non autorisée'];
            }

            if ($this->model->submitRequest($requestId)) {
                // Récupérer les détails pour la notification
                $request = $this->model->getRequestById($requestId);

                // Envoyer notification aux admins
                $this->sendNotificationToAdmins('new_request', $request);

                return ['success' => true, 'message' => 'Demande soumise avec succès'];
            }

            return ['success' => false, 'error' => 'Échec de la soumission'];
        } catch (\Exception $e) {
            error_log("Erreur submitRequest: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la soumission'];
        }
    }

    /**
     * Approuver une demande (admin)
     */
    public function approveRequest()
    {
        try {
            if ($_SESSION['role'] !== 'admin' && $_SESSION['is_admin'] != 1) {
                return ['success' => false, 'error' => 'Accès refusé'];
            }

            $requestId = $_POST['request_id'] ?? 0;
            $reviewerId = $_SESSION['user_id'];
            $notes = $_POST['notes'] ?? null;
            $approvedAmount = $_POST['approved_amount'] ?? null;

            if ($this->model->approveRequest($requestId, $reviewerId, $notes, $approvedAmount)) {
                // Récupérer les détails pour la notification
                $request = $this->model->getRequestById($requestId);

                // Notifier l'utilisateur
                $this->sendNotificationToUser($request['user_id'], 'request_approved', $request);

                return ['success' => true, 'message' => 'Demande approuvée'];
            }

            return ['success' => false, 'error' => 'Échec de l\'approbation'];
        } catch (\Exception $e) {
            error_log("Erreur approveRequest: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de l\'approbation'];
        }
    }

    /**
     * Rejeter une demande (admin)
     */
    public function rejectRequest()
    {
        try {
            if ($_SESSION['role'] !== 'admin' && $_SESSION['is_admin'] != 1) {
                return ['success' => false, 'error' => 'Accès refusé'];
            }

            $requestId = $_POST['request_id'] ?? 0;
            $reviewerId = $_SESSION['user_id'];
            $reason = $_POST['reason'] ?? 'Raison non spécifiée';

            if ($this->model->rejectRequest($requestId, $reviewerId, $reason)) {
                // Récupérer les détails pour la notification
                $request = $this->model->getRequestById($requestId);

                // Notifier l'utilisateur
                $this->sendNotificationToUser($request['user_id'], 'request_rejected', $request);

                return ['success' => true, 'message' => 'Demande rejetée'];
            }

            return ['success' => false, 'error' => 'Échec du rejet'];
        } catch (\Exception $e) {
            error_log("Erreur rejectRequest: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors du rejet'];
        }
    }

    /**
     * Annuler une demande
     */
    public function cancelRequest()
    {
        try {
            $requestId = $_POST['request_id'] ?? 0;
            $userId = $_SESSION['user_id'];

            if ($this->model->cancelRequest($requestId, $userId)) {
                return ['success' => true, 'message' => 'Demande annulée'];
            }

            return ['success' => false, 'error' => 'Impossible d\'annuler cette demande'];
        } catch (\Exception $e) {
            error_log("Erreur cancelRequest: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de l\'annulation'];
        }
    }

    /**
     * Ajouter un commentaire
     */
    public function addComment()
    {
        try {
            $requestId = $_POST['request_id'] ?? 0;
            $userId = $_SESSION['user_id'];
            $comment = $_POST['comment'] ?? '';
            $isAdmin = $_SESSION['role'] === 'admin' || $_SESSION['is_admin'] == 1;

            if (!$this->model->canUserViewRequest($requestId, $userId, $isAdmin)) {
                return ['success' => false, 'error' => 'Accès refusé'];
            }

            if (empty($comment)) {
                return ['success' => false, 'error' => 'Commentaire vide'];
            }

            if ($this->model->addHistoryComment($requestId, $userId, $comment)) {
                // Notifier les parties concernées
                $request = $this->model->getRequestById($requestId);
                if ($isAdmin && $request['user_id'] != $userId) {
                    $this->sendNotificationToUser($request['user_id'], 'new_comment', $request);
                } elseif (!$isAdmin) {
                    $this->sendNotificationToAdmins('new_comment', $request);
                }

                return ['success' => true, 'message' => 'Commentaire ajouté'];
            }

            return ['success' => false, 'error' => 'Échec de l\'ajout'];
        } catch (\Exception $e) {
            error_log("Erreur addComment: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de l\'ajout du commentaire'];
        }
    }

    /**
     * Récupérer les statistiques
     */
    public function getStats()
    {
        try {
            $userId = $_SESSION['user_id'];
            $isAdmin = $_SESSION['role'] === 'admin' || $_SESSION['is_admin'] == 1;

            $stats = $this->model->getRequestStats($userId, $isAdmin);

            return ['success' => true, 'stats' => $stats];
        } catch (\Exception $e) {
            error_log("Erreur getStats: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la récupération des statistiques'];
        }
    }

    /**
     * Gérer l'upload de fichiers
     */
    private function handleFileUploads($requestId, $files)
    {
        $uploadDir = PathHelper::getRequestsPath() . DIRECTORY_SEPARATOR;
        PathHelper::ensureDirectoryExists($uploadDir);

        // Gérer les fichiers multiples
        if (is_array($files['name'])) {
            for ($i = 0; $i < count($files['name']); $i++) {
                if ($files['error'][$i] === UPLOAD_ERR_OK) {
                    $fileName = uniqid() . '_' . basename($files['name'][$i]);
                    $targetPath = $uploadDir . $fileName;

                    if (move_uploaded_file($files['tmp_name'][$i], $targetPath)) {
                        $this->model->addAttachment(
                            $requestId,
                            $fileName,
                            $files['name'][$i],
                            $files['size'][$i],
                            $files['type'][$i],
                            $_SESSION['user_id']
                        );
                    }
                }
            }
        } else {
            // Fichier unique
            if ($files['error'] === UPLOAD_ERR_OK) {
                $fileName = uniqid() . '_' . basename($files['name']);
                $targetPath = $uploadDir . $fileName;

                if (move_uploaded_file($files['tmp_name'], $targetPath)) {
                    $this->model->addAttachment(
                        $requestId,
                        $fileName,
                        $files['name'],
                        $files['size'],
                        $files['type'],
                        $_SESSION['user_id']
                    );
                }
            }
        }
    }

    /**
     * Supprimer une pièce jointe
     */
    public function deleteAttachment()
    {
        try {
            $attachmentId = $_POST['attachment_id'] ?? 0;
            $requestId = $_POST['request_id'] ?? 0;
            $userId = $_SESSION['user_id'];

            if (!$this->model->canUserEditRequest($requestId, $userId)) {
                return ['success' => false, 'error' => 'Action non autorisée'];
            }

            // Récupérer le fichier avant suppression
            $attachments = $this->model->getAttachments($requestId);
            $attachment = array_filter($attachments, function($a) use ($attachmentId) {
                return $a['id'] == $attachmentId;
            });

            if (!empty($attachment)) {
                $attachment = array_values($attachment)[0];
                $filePath = PathHelper::getRequestsPath() . DIRECTORY_SEPARATOR . $attachment['filename'];

                // Supprimer de la BDD
                if ($this->model->deleteAttachment($attachmentId, $requestId)) {
                    // Supprimer le fichier physique
                    if (file_exists($filePath)) {
                        unlink($filePath);
                    }
                    return ['success' => true, 'message' => 'Pièce jointe supprimée'];
                }
            }

            return ['success' => false, 'error' => 'Échec de la suppression'];
        } catch (\Exception $e) {
            error_log("Erreur deleteAttachment: " . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la suppression'];
        }
    }

    /**
     * Envoyer notification aux admins
     */
    private function sendNotificationToAdmins($type, $request)
    {
        try {
            // Récupérer les admins
            global $pdo;
            $stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'admin' OR is_admin = 1");
            $stmt->execute();
            $admins = $stmt->fetchAll(\PDO::FETCH_COLUMN);

            if (!empty($admins)) {
                $notificationData = [
                    'type' => $type,
                    'title' => $this->getNotificationTitle($type),
                    'content' => $this->getNotificationContent($type, $request),
                    'link' => '/requests#request-' . $request['id'],
                    'icon' => '📋',
                    'priority' => $request['urgency'] === 'urgent' ? 'high' : 'normal',
                    'target_users' => $admins,
                    'request_id' => $request['id']
                ];

                $this->wsService->sendModuleNotification('requests', $admins, $notificationData);
            }
        } catch (\Exception $e) {
            error_log("Erreur sendNotificationToAdmins: " . $e->getMessage());
        }
    }

    /**
     * Envoyer notification à un utilisateur
     */
    private function sendNotificationToUser($userId, $type, $request)
    {
        try {
            $notificationData = [
                'type' => $type,
                'title' => $this->getNotificationTitle($type),
                'content' => $this->getNotificationContent($type, $request),
                'link' => '/requests#request-' . $request['id'],
                'icon' => $this->getNotificationIcon($type),
                'priority' => 'normal',
                'target_users' => [$userId],
                'request_id' => $request['id']
            ];

            $this->wsService->sendModuleNotification('requests', [$userId], $notificationData);
        } catch (\Exception $e) {
            error_log("Erreur sendNotificationToUser: " . $e->getMessage());
        }
    }

    private function getNotificationTitle($type)
    {
        $titles = [
            'new_request' => 'Nouvelle demande',
            'request_approved' => 'Demande approuvée',
            'request_rejected' => 'Demande rejetée',
            'new_comment' => 'Nouveau commentaire'
        ];
        return $titles[$type] ?? 'Notification';
    }

    private function getNotificationContent($type, $request)
    {
        $contents = [
            'new_request' => "Nouvelle demande: {$request['title']}",
            'request_approved' => "Votre demande '{$request['title']}' a été approuvée",
            'request_rejected' => "Votre demande '{$request['title']}' a été rejetée",
            'new_comment' => "Nouveau commentaire sur: {$request['title']}"
        ];
        return $contents[$type] ?? 'Mise à jour de votre demande';
    }

    private function getNotificationIcon($type)
    {
        $icons = [
            'request_approved' => '✅',
            'request_rejected' => '❌',
            'new_comment' => '💬'
        ];
        return $icons[$type] ?? '📋';
    }
}