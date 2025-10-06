<?php

namespace Controllers;

use Models\Prime;
use PDO;

class PrimeController
{
    private $model;
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->model = new Prime($db);
    }

    /**
     * Récupérer les types de primes
     */
    public function getPrimeTypes()
    {
        try {
            $types = $this->model->getPrimeTypes();
            return [
                'success' => true,
                'data' => $types
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération des types: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer toutes les primes
     */
    public function getPrimes()
    {
        try {
            $filters = [
                'user_id' => $_GET['user_id'] ?? null,
                'status' => $_GET['status'] ?? null,
                'type_id' => $_GET['type_id'] ?? null,
                'period_year' => $_GET['year'] ?? null,
                'period_month' => $_GET['month'] ?? null,
                'department' => $_GET['department'] ?? null,
                'search' => $_GET['search'] ?? null
            ];

            // Si pas admin, voir seulement ses primes
            $isAdmin = isset($_SESSION['is_staff']) && $_SESSION['is_staff'];
            if (!$isAdmin) {
                $filters['user_id'] = $_SESSION['user_id'];
            }

            $primes = $this->model->getPrimes($filters);

            return [
                'success' => true,
                'data' => $primes
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération des primes: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer une prime spécifique
     */
    public function getPrime($id)
    {
        try {
            $prime = $this->model->getPrimeById($id);

            if (!$prime) {
                return [
                    'success' => false,
                    'error' => 'Prime non trouvée'
                ];
            }

            // Vérifier les permissions
            $userId = $_SESSION['user_id'];
            $isAdmin = isset($_SESSION['is_staff']) && $_SESSION['is_staff'];

            if (!$this->model->canUserViewPrime($id, $userId, $isAdmin)) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            // Ajouter l'historique
            $prime['history'] = $this->model->getPrimeHistory($id);

            return [
                'success' => true,
                'data' => $prime
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Créer une nouvelle prime
     */
    public function createPrime()
    {
        try {
            // Vérifier les permissions (admin ou manager)
            if (!isset($_SESSION['is_staff']) || !$_SESSION['is_staff']) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $data = $_POST;
            $data['created_by'] = $_SESSION['user_id'];

            // Calculer le montant si non fourni
            if (empty($data['amount'])) {
                $data['amount'] = $this->model->calculatePrimeAmount(
                    $data['user_id'],
                    $data['type_id'],
                    [
                        'year' => $data['period_year'] ?? date('Y'),
                        'month' => $data['period_month'] ?? date('n')
                    ]
                );
            }

            $primeId = $this->model->createPrime($data);

            // Notification
            $this->sendNotificationNewPrime($primeId);

            return [
                'success' => true,
                'data' => ['id' => $primeId],
                'message' => 'Prime créée avec succès'
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur lors de la création: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Mettre à jour une prime
     */
    public function updatePrime($id)
    {
        try {
            // Vérifier les permissions
            $userId = $_SESSION['user_id'];
            $isAdmin = isset($_SESSION['is_staff']) && $_SESSION['is_staff'];

            if (!$isAdmin && !$this->model->canUserManagePrime($id, $userId)) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $data = $_POST;
            $result = $this->model->updatePrime($id, $data);

            if ($result) {
                return [
                    'success' => true,
                    'message' => 'Prime mise à jour avec succès'
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Aucune modification effectuée'
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Soumettre une prime pour approbation
     */
    public function submitPrime($id)
    {
        try {
            $result = $this->model->submitPrime($id);

            if ($result) {
                // Notification aux approbateurs
                $this->sendNotificationForApproval($id);

                return [
                    'success' => true,
                    'message' => 'Prime soumise pour approbation'
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Impossible de soumettre la prime'
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Approuver une prime
     */
    public function approvePrime($id)
    {
        try {
            // Vérifier les permissions
            if (!isset($_SESSION['is_staff']) || !$_SESSION['is_staff']) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $approverId = $_SESSION['user_id'];
            $notes = $_POST['notes'] ?? null;

            $result = $this->model->approvePrime($id, $approverId, $notes);

            if ($result) {
                // Notification à l'employé
                $this->sendNotificationApproved($id);

                return [
                    'success' => true,
                    'message' => 'Prime approuvée avec succès'
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Impossible d\'approuver la prime'
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Rejeter une prime
     */
    public function rejectPrime($id)
    {
        try {
            // Vérifier les permissions
            if (!isset($_SESSION['is_staff']) || !$_SESSION['is_staff']) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $approverId = $_SESSION['user_id'];
            $reason = $_POST['reason'] ?? 'Non spécifiée';

            $result = $this->model->rejectPrime($id, $approverId, $reason);

            if ($result) {
                // Notification à l'employé
                $this->sendNotificationRejected($id);

                return [
                    'success' => true,
                    'message' => 'Prime rejetée'
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Impossible de rejeter la prime'
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Marquer une prime comme payée
     */
    public function payPrime($id)
    {
        try {
            // Vérifier les permissions
            if (!isset($_SESSION['is_staff']) || !$_SESSION['is_staff']) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $paymentDate = $_POST['payment_date'] ?? date('Y-m-d');
            $paymentReference = $_POST['payment_reference'] ?? null;

            $result = $this->model->markAsPaid($id, $paymentDate, $paymentReference);

            if ($result) {
                // Notification à l'employé
                $this->sendNotificationPaid($id);

                return [
                    'success' => true,
                    'message' => 'Prime marquée comme payée'
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Impossible de marquer la prime comme payée'
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Annuler une prime
     */
    public function cancelPrime($id)
    {
        try {
            $userId = $_SESSION['user_id'];
            $reason = $_POST['reason'] ?? null;

            // Vérifier les permissions
            $isAdmin = isset($_SESSION['is_staff']) && $_SESSION['is_staff'];
            if (!$isAdmin && !$this->model->canUserManagePrime($id, $userId)) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $result = $this->model->cancelPrime($id, $userId, $reason);

            if ($result) {
                return [
                    'success' => true,
                    'message' => 'Prime annulée'
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Impossible d\'annuler la prime'
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Calculer le montant d'une prime
     */
    public function calculateAmount()
    {
        try {
            $userId = $_POST['user_id'] ?? $_SESSION['user_id'];
            $typeId = $_POST['type_id'];
            $period = [
                'year' => $_POST['year'] ?? date('Y'),
                'month' => $_POST['month'] ?? date('n')
            ];

            $amount = $this->model->calculatePrimeAmount($userId, $typeId, $period);

            return [
                'success' => true,
                'data' => ['amount' => $amount]
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur calcul: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer les objectifs
     */
    public function getObjectives()
    {
        try {
            $userId = $_GET['user_id'] ?? $_SESSION['user_id'];
            $year = $_GET['year'] ?? date('Y');

            $objectives = $this->model->getUserObjectives($userId, $year);

            return [
                'success' => true,
                'data' => $objectives
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Mettre à jour un objectif
     */
    public function updateObjective($id)
    {
        try {
            $achievedValue = $_POST['achieved_value'];

            $result = $this->model->updateObjective($id, $achievedValue);

            if ($result) {
                return [
                    'success' => true,
                    'message' => 'Objectif mis à jour'
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Erreur lors de la mise à jour'
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer les statistiques
     */
    public function getStats()
    {
        try {
            $filters = [
                'year' => $_GET['year'] ?? date('Y'),
                'department' => $_GET['department'] ?? null
            ];

            $stats = $this->model->getPrimeStats($filters);

            return [
                'success' => true,
                'data' => $stats
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer les primes d'un utilisateur
     */
    public function getUserPrimes()
    {
        try {
            $userId = $_GET['user_id'] ?? $_SESSION['user_id'];
            $year = $_GET['year'] ?? null;

            // Vérifier les permissions si ce n'est pas ses propres primes
            if ($userId != $_SESSION['user_id']) {
                $isAdmin = isset($_SESSION['is_staff']) && $_SESSION['is_staff'];
                if (!$isAdmin) {
                    return [
                        'success' => false,
                        'error' => 'Permissions insuffisantes'
                    ];
                }
            }

            $primes = $this->model->getUserPrimes($userId, $year);

            // Calculer le total
            $total = array_reduce($primes, function($sum, $prime) {
                return $sum + ($prime['status'] === 'paid' ? $prime['amount'] : 0);
            }, 0);

            return [
                'success' => true,
                'data' => [
                    'primes' => $primes,
                    'total' => $total
                ]
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer le budget
     */
    public function getBudget()
    {
        try {
            $year = $_GET['year'] ?? date('Y');
            $department = $_GET['department'] ?? null;

            $budget = $this->model->getPrimeBudget($year, $department);

            return [
                'success' => true,
                'data' => $budget
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Notifications WebSocket
     */
    private function sendNotificationNewPrime($primeId)
    {
        try {
            $prime = $this->model->getPrimeById($primeId);

            $notification = [
                'type' => 'new_prime',
                'title' => 'Nouvelle prime créée',
                'message' => "Une prime de {$prime['amount']}€ a été créée",
                'prime_id' => $primeId,
                'amount' => $prime['amount']
            ];

            // Notifier l'employé
            $this->sendWebSocketMessage("user_{$prime['user_id']}", $notification);

            // Enregistrer en BDD
            global $pdo;
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, message, data, module)
                VALUES (?, 'info', ?, ?, ?, 'primes')
            ");
            $stmt->execute([
                $prime['user_id'],
                $notification['title'],
                $notification['message'],
                json_encode(['prime_id' => $primeId])
            ]);
        } catch (\Exception $e) {
            error_log("Erreur notification nouvelle prime: " . $e->getMessage());
        }
    }

    private function sendNotificationForApproval($primeId)
    {
        try {
            $prime = $this->model->getPrimeById($primeId);

            $notification = [
                'type' => 'approval_required',
                'title' => 'Prime à approuver',
                'message' => "Une prime de {$prime['amount']}€ pour {$prime['employee_name']} nécessite votre approbation",
                'prime_id' => $primeId
            ];

            // Notifier les admins
            global $pdo;
            $stmt = $pdo->prepare("SELECT id FROM users WHERE is_staff = 1");
            $stmt->execute();
            $admins = $stmt->fetchAll(PDO::FETCH_COLUMN);

            foreach ($admins as $adminId) {
                $this->sendWebSocketMessage("user_$adminId", $notification);
            }
        } catch (\Exception $e) {
            error_log("Erreur notification approbation: " . $e->getMessage());
        }
    }

    private function sendNotificationApproved($primeId)
    {
        try {
            $prime = $this->model->getPrimeById($primeId);

            $notification = [
                'type' => 'prime_approved',
                'title' => 'Prime approuvée',
                'message' => "Votre prime de {$prime['amount']}€ a été approuvée",
                'prime_id' => $primeId
            ];

            $this->sendWebSocketMessage("user_{$prime['user_id']}", $notification);
        } catch (\Exception $e) {
            error_log("Erreur notification approuvée: " . $e->getMessage());
        }
    }

    private function sendNotificationRejected($primeId)
    {
        try {
            $prime = $this->model->getPrimeById($primeId);

            $notification = [
                'type' => 'prime_rejected',
                'title' => 'Prime rejetée',
                'message' => "Votre prime a été rejetée: {$prime['rejection_reason']}",
                'prime_id' => $primeId
            ];

            $this->sendWebSocketMessage("user_{$prime['user_id']}", $notification);
        } catch (\Exception $e) {
            error_log("Erreur notification rejet: " . $e->getMessage());
        }
    }

    private function sendNotificationPaid($primeId)
    {
        try {
            $prime = $this->model->getPrimeById($primeId);

            $notification = [
                'type' => 'prime_paid',
                'title' => 'Prime payée',
                'message' => "Votre prime de {$prime['amount']}€ a été versée",
                'prime_id' => $primeId
            ];

            $this->sendWebSocketMessage("user_{$prime['user_id']}", $notification);
        } catch (\Exception $e) {
            error_log("Erreur notification paiement: " . $e->getMessage());
        }
    }

    private function sendWebSocketMessage($channel, $data)
    {
        try {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => 'Content-Type: application/json',
                    'content' => json_encode([
                        'channel' => $channel,
                        'message' => $data
                    ])
                ]
            ]);

            @file_get_contents('http://localhost:8082/send', false, $context);
        } catch (\Exception $e) {
            error_log("Erreur WebSocket: " . $e->getMessage());
        }
    }
}