<?php

namespace Controllers;

use Models\Notification;
use Services\WebSocketNotificationService;
use PDO;

class NotificationController
{
    private $model;
    private $db;
    private $wsService;

    public function __construct($db)
    {
        $this->db = $db;
        $this->model = new Notification($db);
        $this->wsService = new WebSocketNotificationService();
    }

    public function list()
    {
        $items = $this->model->findAll();
        return ['success' => true, 'data' => $items];
    }

    public function get($id)
    {
        $item = $this->model->findById($id);
        if (!$item) {
            return ['success' => false, 'error' => 'Non trouvé'];
        }
        return ['success' => true, 'data' => $item];
    }

    public function create($data)
    {
        // Validation basique
        if (empty($data)) {
            return ['success' => false, 'error' => 'Données manquantes'];
        }

        $id = $this->model->create($data);
        return ['success' => true, 'message' => 'Créé avec succès', 'id' => $id];
    }

    public function update($id, $data)
    {
        if ($this->model->update($id, $data)) {
            return ['success' => true, 'message' => 'Mis à jour avec succès'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function delete($id)
    {
        // Vérification des droits (à adapter)
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        if ($this->model->delete($id)) {
            return ['success' => true, 'message' => 'Supprimé avec succès'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la suppression'];
    }

    public function getUnreadCount()
    {
        $userId = $_SESSION['user_id'] ?? 0;
        $count = $this->model->getUnreadCount($userId);
        return ['success' => true, 'count' => $count];
    }

    /**
     * Récupérer les notifications d'un utilisateur
     */
    public function getUserNotifications($userId = null)
    {
        try {
            $userId = $userId ?: ($_SESSION['user_id'] ?? null);

            if (!$userId) {
                return ['success' => false, 'error' => 'Utilisateur non connecté'];
            }

            $notifications = $this->model->getUserNotifications($userId);
            $unreadCount = $this->model->getUnreadCount($userId);

            return [
                'success' => true,
                'data' => [
                    'notifications' => $notifications,
                    'unread_count' => $unreadCount
                ]
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Créer une notification pour un module spécifique (incluant Chat)
     */
    public function createModuleNotification($module, $data)
    {
        try {
            $targetUsers = $data['target_users'] ?? [];
            $notification = [
                'type' => $data['type'] ?? "module_{$module}",
                'title' => $data['title'] ?? "Notification $module",
                'content' => $data['content'] ?? '',
                'link' => $data['link'] ?? null,
                'icon' => $data['icon'] ?? $this->getModuleIcon($module),
                'priority' => $data['priority'] ?? 'normal',
                'color' => $data['color'] ?? $this->getModuleColor($module)
            ];

            // Sauvegarder en BDD
            $notificationIds = [];
            foreach ($targetUsers as $userId) {
                $notificationIds[] = $this->model->createNotification([
                    'user_id' => $userId,
                    'type' => $notification['type'],
                    'title' => $notification['title'],
                    'content' => $notification['content'],
                    'link' => $notification['link'],
                    'is_popup' => 1,
                    'popup_data' => json_encode([
                        'module' => $module,
                        'icon' => $notification['icon'],
                        'priority' => $notification['priority'],
                        'color' => $notification['color']
                    ])
                ]);
            }

            // Envoyer via WebSocket
            $this->wsService->sendModuleNotification($module, $targetUsers, $notification);

            return [
                'success' => true,
                'data' => [
                    'notification_ids' => $notificationIds,
                    'users_notified' => count($targetUsers)
                ]
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Créer une notification broadcast
     */
    public function createBroadcastNotification($data)
    {
        try {
            $notification = [
                'type' => 'broadcast',
                'title' => $data['title'] ?? 'Annonce',
                'content' => $data['content'] ?? '',
                'link' => $data['link'] ?? null,
                'icon' => $data['icon'] ?? '📢',
                'priority' => $data['priority'] ?? 'high',
                'color' => $data['color'] ?? 'red'
            ];

            $excludeUsers = $data['exclude_users'] ?? [];

            // Récupérer tous les utilisateurs actifs
            $stmt = $this->db->query("SELECT id FROM users WHERE status = 'active'");
            $allUsers = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $targetUsers = array_diff($allUsers, $excludeUsers);

            // Sauvegarder en BDD
            foreach ($targetUsers as $userId) {
                $this->model->createNotification([
                    'user_id' => $userId,
                    'type' => 'broadcast',
                    'title' => $notification['title'],
                    'content' => $notification['content'],
                    'link' => $notification['link'],
                    'is_popup' => 1,
                    'popup_data' => json_encode([
                        'broadcast' => true,
                        'icon' => $notification['icon'],
                        'priority' => $notification['priority'],
                        'color' => $notification['color']
                    ])
                ]);
            }

            // Envoyer via WebSocket
            $this->wsService->sendBroadcastNotification($notification, $excludeUsers);

            return [
                'success' => true,
                'data' => [
                    'users_notified' => count($targetUsers),
                    'notification' => $notification
                ]
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Marquer une notification comme lue
     */
    public function markAsRead($notificationId)
    {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return ['success' => false, 'error' => 'Utilisateur non connecté'];
            }

            $this->model->markAsRead($notificationId, $userId);

            return ['success' => true, 'message' => 'Notification marquée comme lue'];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Marquer toutes les notifications comme lues
     */
    public function markAllAsRead()
    {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return ['success' => false, 'error' => 'Utilisateur non connecté'];
            }

            $this->model->markAllAsRead($userId);

            return ['success' => true, 'message' => 'Toutes les notifications marquées comme lues'];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Notifications automatiques pour les modules
     */
    public function sendAutomaticNotification($module, $event, $data)
    {
        try {
            $notification = $this->buildAutomaticNotification($module, $event, $data);

            if (!$notification) {
                return ['success' => false, 'error' => 'Type de notification non supporté'];
            }

            return $this->createModuleNotification($module, $notification);
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Construire une notification automatique selon le module et l'événement
     */
    private function buildAutomaticNotification($module, $event, $data)
    {
        $notifications = [
            'chat' => [
                'new_message' => [
                    'title' => 'Nouveau message',
                    'content' => "{$data['sender']} vous a envoyé un message",
                    'icon' => '💬'
                ],
                'mention' => [
                    'title' => 'Vous avez été mentionné',
                    'content' => "{$data['sender']} vous a mentionné dans {$data['room']}",
                    'icon' => '@'
                ],
                'video_call' => [
                    'title' => 'Appel vidéo entrant',
                    'content' => "{$data['caller']} vous appelle",
                    'icon' => '📹'
                ],
                'audio_call' => [
                    'title' => 'Appel audio entrant',
                    'content' => "{$data['caller']} vous appelle",
                    'icon' => '📞'
                ]
            ],
            'documents' => [
                'uploaded' => [
                    'title' => 'Nouveau document',
                    'content' => "Un nouveau document a été ajouté : {$data['name']}",
                    'icon' => '📄'
                ],
                'payslip' => [
                    'title' => 'Nouvelle fiche de paie',
                    'content' => "Votre fiche de paie de {$data['month']} est disponible",
                    'icon' => '💰'
                ]
            ],
            'leaves' => [
                'requested' => [
                    'title' => 'Nouvelle demande de congé',
                    'content' => "{$data['employee']} a demandé un congé du {$data['start']} au {$data['end']}",
                    'icon' => '🏖️'
                ],
                'approved' => [
                    'title' => 'Congé approuvé',
                    'content' => 'Votre demande de congé a été approuvée',
                    'icon' => '✅'
                ],
                'rejected' => [
                    'title' => 'Congé refusé',
                    'content' => 'Votre demande de congé a été refusée',
                    'icon' => '❌'
                ]
            ],
            'projects' => [
                'assigned' => [
                    'title' => 'Nouveau projet assigné',
                    'content' => "Vous avez été assigné au projet : {$data['project']}",
                    'icon' => '📋'
                ],
                'deadline' => [
                    'title' => 'Deadline approchante',
                    'content' => "Le projet {$data['project']} arrive à échéance le {$data['deadline']}",
                    'icon' => '⏰'
                ]
            ],
            'cra' => [
                'reminder' => [
                    'title' => 'CRA à remplir',
                    'content' => "N'oubliez pas de remplir votre CRA pour {$data['period']}",
                    'icon' => '📝'
                ],
                'validated' => [
                    'title' => 'CRA validé',
                    'content' => "Votre CRA de {$data['period']} a été validé",
                    'icon' => '✅'
                ]
            ],
            'employees' => [
                'new_hire' => [
                    'title' => 'Nouveau collaborateur',
                    'content' => "{$data['name']} a rejoint l'équipe",
                    'icon' => '👥'
                ],
                'birthday' => [
                    'title' => 'Anniversaire',
                    'content' => "C'est l'anniversaire de {$data['name']} aujourd'hui !",
                    'icon' => '🎂'
                ]
            ]
        ];

        if (!isset($notifications[$module][$event])) {
            return null;
        }

        $template = $notifications[$module][$event];

        return [
            'type' => "{$module}_{$event}",
            'title' => $template['title'],
            'content' => $template['content'],
            'icon' => $template['icon'],
            'link' => $data['link'] ?? "/{$module}",
            'target_users' => $data['target_users'] ?? [],
            'priority' => $data['priority'] ?? 'normal',
            'color' => $this->getModuleColor($module)
        ];
    }

    /**
     * Obtenir l'icône par défaut d'un module
     */
    private function getModuleIcon($module)
    {
        $icons = [
            'dashboard' => '📊',
            'documents' => '📄',
            'employees' => '👥',
            'projects' => '📋',
            'leaves' => '🏖️',
            'clients' => '🏢',
            'cra' => '📝',
            'formations' => '🎓',
            'invoices' => '💰',
            'chat' => '💬'
        ];

        return $icons[$module] ?? '🔔';
    }

    /**
     * Obtenir la couleur par défaut d'un module
     */
    private function getModuleColor($module)
    {
        $colors = [
            'dashboard' => 'blue',
            'documents' => 'green',
            'employees' => 'purple',
            'projects' => 'orange',
            'leaves' => 'teal',
            'clients' => 'indigo',
            'cra' => 'yellow',
            'formations' => 'pink',
            'invoices' => 'emerald',
            'chat' => 'cyan'
        ];

        return $colors[$module] ?? 'gray';
    }
}
