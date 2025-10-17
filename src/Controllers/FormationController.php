<?php

namespace Controllers;

use Models\Formation;
use PDO;

class FormationController
{
    private $model;
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->model = new Formation($db);
    }

    /**
     * Récupérer les catégories de formation
     */
    public function getCategories()
    {
        try {
            $categories = $this->model->getCategories();
            return [
                'success' => true,
                'data' => $categories
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération des catégories: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer toutes les formations
     */
    public function getFormations()
    {
        try {
            $filters = [
                'status' => $_GET['status'] ?? null,
                'category_id' => $_GET['category_id'] ?? null,
                'format' => $_GET['format'] ?? null,
                'level' => $_GET['level'] ?? null,
                'search' => $_GET['search'] ?? null,
                'upcoming' => isset($_GET['upcoming']) ? filter_var($_GET['upcoming'], FILTER_VALIDATE_BOOLEAN) : false
            ];

            $formations = $this->model->getFormations($filters);

            return [
                'success' => true,
                'data' => $formations
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération des formations: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Autocomplétion pour la recherche de formations
     */
    public function autocomplete()
    {
        try {
            $query = $_GET['query'] ?? $_GET['q'] ?? '';

            if (strlen($query) < 2) {
                return [
                    'success' => true,
                    'data' => []
                ];
            }

            // Rechercher dans les formations existantes
            $formations = $this->model->searchFormationsForAutocomplete($query);

            return [
                'success' => true,
                'data' => $formations
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur lors de l\'autocomplétion: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer une formation spécifique
     */
    public function getFormation($id)
    {
        try {
            $formation = $this->model->getFormationById($id);

            if (!$formation) {
                return [
                    'success' => false,
                    'error' => 'Formation non trouvée'
                ];
            }

            // Ajouter les compétences
            $formation['skills'] = $this->model->getFormationSkills($id);

            // Vérifier si l'utilisateur est inscrit
            $userId = $_SESSION['user_id'] ?? 0;
            $userEnrollments = $this->model->getUserEnrollments($userId);
            $formation['is_enrolled'] = false;
            $formation['enrollment_status'] = null;

            foreach ($userEnrollments as $enrollment) {
                if ($enrollment['formation_id'] == $id) {
                    $formation['is_enrolled'] = true;
                    $formation['enrollment_status'] = $enrollment['status'];
                    $formation['enrollment_id'] = $enrollment['id'];
                    break;
                }
            }

            // Si admin ou créateur, ajouter les participants
            $isAdmin = isset($_SESSION['is_staff']) && $_SESSION['is_staff'];
            $isCreator = $formation['created_by'] == $userId;

            if ($isAdmin || $isCreator) {
                $formation['participants'] = $this->model->getFormationParticipants($id);
            }

            return [
                'success' => true,
                'data' => $formation
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération de la formation: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Créer une nouvelle formation
     */
    public function createFormation()
    {
        try {
            // Vérifier les permissions
            if (!isset($_SESSION['is_staff']) || !$_SESSION['is_staff']) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $data = $_POST;
            $data['created_by'] = $_SESSION['user_id'];

            // Parser les compétences si fournies
            if (!empty($data['skills'])) {
                $data['skills'] = json_decode($data['skills'], true);
            }

            $formationId = $this->model->createFormation($data);

            // Notification aux utilisateurs
            $this->sendNotificationNewFormation($formationId);

            return [
                'success' => true,
                'data' => ['id' => $formationId],
                'message' => 'Formation créée avec succès'
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur lors de la création de la formation: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Mettre à jour une formation
     */
    public function updateFormation($id)
    {
        try {
            // Vérifier les permissions
            $userId = $_SESSION['user_id'];
            $isAdmin = isset($_SESSION['is_staff']) && $_SESSION['is_staff'];

            if (!$isAdmin && !$this->model->canUserManageFormation($id, $userId)) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $data = $_POST;

            // Parser les compétences si fournies
            if (!empty($data['skills'])) {
                $skills = json_decode($data['skills'], true);
                // Supprimer les anciennes et ajouter les nouvelles
                $this->db->exec("DELETE FROM formation_skills WHERE formation_id = $id");
                $this->model->addFormationSkills($id, $skills);
                unset($data['skills']);
            }

            $result = $this->model->updateFormation($id, $data);

            if ($result) {
                return [
                    'success' => true,
                    'message' => 'Formation mise à jour avec succès'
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
                'error' => 'Erreur lors de la mise à jour: ' . $e->getMessage()
            ];
        }
    }

    /**
     * S'inscrire à une formation
     */
    public function enrollFormation($id)
    {
        try {
            $userId = $_SESSION['user_id'];

            // Vérifier si la formation accepte les inscriptions
            if (!$this->model->canUserEnroll($id, $userId)) {
                return [
                    'success' => false,
                    'error' => 'Les inscriptions sont fermées pour cette formation'
                ];
            }

            // Déterminer si approbation manager nécessaire
            $managerId = $_POST['manager_id'] ?? null;

            $enrollmentId = $this->model->enrollUser($id, $userId, $managerId);

            // Notifications
            $this->sendNotificationEnrollment($id, $userId, $managerId);

            return [
                'success' => true,
                'data' => ['enrollment_id' => $enrollmentId],
                'message' => $managerId ?
                    'Inscription soumise pour approbation' :
                    'Inscription confirmée avec succès'
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Annuler une inscription
     */
    public function cancelEnrollment($id)
    {
        try {
            $enrollmentId = $_POST['enrollment_id'] ?? null;
            $reason = $_POST['reason'] ?? null;

            if (!$enrollmentId) {
                return [
                    'success' => false,
                    'error' => 'ID d\'inscription manquant'
                ];
            }

            // Vérifier les permissions
            $userId = $_SESSION['user_id'];
            $stmt = $this->db->prepare("
                SELECT user_id FROM formation_enrollments WHERE id = ?
            ");
            $stmt->execute([$enrollmentId]);
            $enrollment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$enrollment || $enrollment['user_id'] != $userId) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $result = $this->model->cancelEnrollment($enrollmentId, $reason);

            if ($result) {
                return [
                    'success' => true,
                    'message' => 'Inscription annulée avec succès'
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Erreur lors de l\'annulation'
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
     * Approuver/Rejeter une inscription (manager)
     */
    public function reviewEnrollment($enrollmentId)
    {
        try {
            $managerId = $_SESSION['user_id'];
            $approval = $_POST['approval'] ?? 'rejected';
            $comment = $_POST['comment'] ?? null;

            // Vérifier les permissions
            if (!isset($_SESSION['is_staff']) || !$_SESSION['is_staff']) {
                // Vérifier si c'est bien le manager assigné
                $stmt = $this->db->prepare("
                    SELECT manager_id FROM formation_enrollments WHERE id = ?
                ");
                $stmt->execute([$enrollmentId]);
                $enrollment = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$enrollment || $enrollment['manager_id'] != $managerId) {
                    return [
                        'success' => false,
                        'error' => 'Permissions insuffisantes'
                    ];
                }
            }

            $result = $this->model->reviewEnrollment($enrollmentId, $managerId, $approval, $comment);

            if ($result) {
                // Notification à l'employé
                $this->sendNotificationReview($enrollmentId, $approval);

                return [
                    'success' => true,
                    'message' => 'Inscription ' . ($approval == 'approved' ? 'approuvée' : 'rejetée')
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Erreur lors du traitement'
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
     * Récupérer les inscriptions d'un utilisateur
     */
    public function getUserEnrollments()
    {
        try {
            $userId = $_GET['user_id'] ?? $_SESSION['user_id'];
            $status = $_GET['status'] ?? null;

            // Vérifier les permissions si c'est pour un autre utilisateur
            if ($userId != $_SESSION['user_id']) {
                $isAdmin = isset($_SESSION['is_staff']) && $_SESSION['is_staff'];
                if (!$isAdmin) {
                    return [
                        'success' => false,
                        'error' => 'Permissions insuffisantes'
                    ];
                }
            }

            $enrollments = $this->model->getUserEnrollments($userId, $status);

            return [
                'success' => true,
                'data' => $enrollments
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Récupérer les demandes en attente (manager)
     */
    public function getPendingApprovals()
    {
        try {
            $managerId = $_SESSION['user_id'];
            $isAdmin = isset($_SESSION['is_staff']) && $_SESSION['is_staff'];

            $approvals = $this->model->getPendingApprovals($isAdmin ? null : $managerId);

            return [
                'success' => true,
                'data' => $approvals
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Marquer une formation comme complétée
     */
    public function completeFormation()
    {
        try {
            $enrollmentId = $_POST['enrollment_id'];
            $attendance = $_POST['attendance_percentage'] ?? null;
            $score = $_POST['score'] ?? null;

            // Vérifier les permissions (admin ou formateur)
            if (!isset($_SESSION['is_staff']) || !$_SESSION['is_staff']) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            $result = $this->model->completeEnrollment($enrollmentId, $attendance, $score);

            if ($result) {
                return [
                    'success' => true,
                    'message' => 'Formation marquée comme complétée'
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
     * Ajouter un feedback
     */
    public function addFeedback()
    {
        try {
            $enrollmentId = $_POST['enrollment_id'];
            $rating = $_POST['rating'];
            $feedback = $_POST['feedback'] ?? '';

            // Vérifier que c'est bien l'utilisateur inscrit
            $userId = $_SESSION['user_id'];
            $stmt = $this->db->prepare("
                SELECT user_id, status FROM formation_enrollments WHERE id = ?
            ");
            $stmt->execute([$enrollmentId]);
            $enrollment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$enrollment || $enrollment['user_id'] != $userId) {
                return [
                    'success' => false,
                    'error' => 'Permissions insuffisantes'
                ];
            }

            if ($enrollment['status'] != 'completed') {
                return [
                    'success' => false,
                    'error' => 'La formation doit être complétée pour laisser un avis'
                ];
            }

            $result = $this->model->addFeedback($enrollmentId, $rating, $feedback);

            if ($result) {
                return [
                    'success' => true,
                    'message' => 'Avis ajouté avec succès'
                ];
            } else {
                return [
                    'success' => false,
                    'error' => 'Erreur lors de l\'ajout de l\'avis'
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
            $year = $_GET['year'] ?? date('Y');
            $stats = $this->model->getFormationStats($year);

            // Ajouter le budget si admin
            if (isset($_SESSION['is_staff']) && $_SESSION['is_staff']) {
                $stats['budget'] = $this->model->getFormationBudget($year);
            }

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
     * Notifications WebSocket
     */
    private function sendNotificationNewFormation($formationId)
    {
        try {
            $formation = $this->model->getFormationById($formationId);

            $notification = [
                'type' => 'new_formation',
                'title' => 'Nouvelle formation disponible',
                'message' => "La formation \"{$formation['title']}\" est maintenant disponible",
                'formation_id' => $formationId,
                'category' => $formation['category_name']
            ];

            // Envoyer via WebSocket à tous les utilisateurs
            $this->sendWebSocketMessage('broadcast', $notification);

            // Enregistrer en BDD
            global $pdo;
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, message, data, module)
                SELECT id, 'info', ?, ?, ?, 'formations'
                FROM users WHERE archived = 0
            ");
            $stmt->execute([
                $notification['title'],
                $notification['message'],
                json_encode(['formation_id' => $formationId])
            ]);
        } catch (\Exception $e) {
            error_log("Erreur notification nouvelle formation: " . $e->getMessage());
        }
    }

    private function sendNotificationEnrollment($formationId, $userId, $managerId = null)
    {
        try {
            $formation = $this->model->getFormationById($formationId);

            // Notification à l'utilisateur
            $userNotification = [
                'type' => 'enrollment_confirmed',
                'title' => 'Inscription confirmée',
                'message' => "Votre inscription à la formation \"{$formation['title']}\" est confirmée",
                'formation_id' => $formationId
            ];

            if ($managerId) {
                $userNotification['title'] = 'Inscription en attente';
                $userNotification['message'] = "Votre inscription à la formation \"{$formation['title']}\" est en attente d'approbation";
                $userNotification['type'] = 'enrollment_pending';

                // Notification au manager
                $managerNotification = [
                    'type' => 'approval_required',
                    'title' => 'Approbation requise',
                    'message' => "Une inscription à la formation \"{$formation['title']}\" nécessite votre approbation",
                    'formation_id' => $formationId
                ];

                $this->sendWebSocketMessage("user_$managerId", $managerNotification);
            }

            $this->sendWebSocketMessage("user_$userId", $userNotification);
        } catch (\Exception $e) {
            error_log("Erreur notification inscription: " . $e->getMessage());
        }
    }

    private function sendNotificationReview($enrollmentId, $approval)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT fe.user_id, f.title
                FROM formation_enrollments fe
                JOIN formations f ON fe.formation_id = f.id
                WHERE fe.id = ?
            ");
            $stmt->execute([$enrollmentId]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);

            $notification = [
                'type' => $approval == 'approved' ? 'enrollment_approved' : 'enrollment_rejected',
                'title' => $approval == 'approved' ? 'Inscription approuvée' : 'Inscription rejetée',
                'message' => "Votre inscription à la formation \"{$data['title']}\" a été " .
                             ($approval == 'approved' ? 'approuvée' : 'rejetée')
            ];

            $this->sendWebSocketMessage("user_{$data['user_id']}", $notification);
        } catch (\Exception $e) {
            error_log("Erreur notification review: " . $e->getMessage());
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

    /**
     * Rechercher des formations sur les sites partenaires
     */
    public function searchExternalFormations()
    {
        try {
            $query = $_GET['query'] ?? '';
            $platform = $_GET['platform'] ?? 'all'; // 'all', 'coursera', 'udemy', 'linkedin', 'openclassrooms'

            if (empty($query)) {
                return [
                    'success' => false,
                    'error' => 'Le terme de recherche est requis'
                ];
            }

            $results = [];

            // Recherche sur les différentes plateformes
            if ($platform === 'all' || $platform === 'coursera') {
                $results['coursera'] = $this->searchCoursera($query);
            }

            if ($platform === 'all' || $platform === 'udemy') {
                $results['udemy'] = $this->searchUdemy($query);
            }

            if ($platform === 'all' || $platform === 'linkedin') {
                $results['linkedin'] = $this->searchLinkedInLearning($query);
            }

            if ($platform === 'all' || $platform === 'openclassrooms') {
                $results['openclassrooms'] = $this->searchOpenClassrooms($query);
            }

            return [
                'success' => true,
                'data' => [
                    'query' => $query,
                    'results' => $results,
                    'total_count' => array_sum(array_map(function($r) {
                        return count($r);
                    }, $results))
                ]
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Erreur lors de la recherche: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Rechercher sur Coursera (via API non officielle - scraping léger)
     */
    private function searchCoursera($query)
    {
        try {
            $url = "https://www.coursera.org/search?query=" . urlencode($query);

            return [
                [
                    'title' => 'Recherche Coursera',
                    'provider' => 'Coursera',
                    'url' => $url,
                    'description' => 'Cliquez pour voir les résultats sur Coursera',
                    'type' => 'external_link',
                    'icon' => 'bi-mortarboard',
                    'color' => '#0056D2'
                ]
            ];
        } catch (\Exception $e) {
            error_log("Erreur recherche Coursera: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Rechercher sur Udemy
     */
    private function searchUdemy($query)
    {
        try {
            $url = "https://www.udemy.com/courses/search/?q=" . urlencode($query);

            return [
                [
                    'title' => 'Recherche Udemy',
                    'provider' => 'Udemy',
                    'url' => $url,
                    'description' => 'Cliquez pour voir les résultats sur Udemy',
                    'type' => 'external_link',
                    'icon' => 'bi-play-circle',
                    'color' => '#A435F0'
                ]
            ];
        } catch (\Exception $e) {
            error_log("Erreur recherche Udemy: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Rechercher sur LinkedIn Learning
     */
    private function searchLinkedInLearning($query)
    {
        try {
            $url = "https://www.linkedin.com/learning/search?keywords=" . urlencode($query);

            return [
                [
                    'title' => 'Recherche LinkedIn Learning',
                    'provider' => 'LinkedIn Learning',
                    'url' => $url,
                    'description' => 'Cliquez pour voir les résultats sur LinkedIn Learning',
                    'type' => 'external_link',
                    'icon' => 'bi-linkedin',
                    'color' => '#0A66C2'
                ]
            ];
        } catch (\Exception $e) {
            error_log("Erreur recherche LinkedIn: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Rechercher sur OpenClassrooms
     */
    private function searchOpenClassrooms($query)
    {
        try {
            $url = "https://openclassrooms.com/fr/search?page=1&query=" . urlencode($query);

            return [
                [
                    'title' => 'Recherche OpenClassrooms',
                    'provider' => 'OpenClassrooms',
                    'url' => $url,
                    'description' => 'Cliquez pour voir les résultats sur OpenClassrooms (formations en français)',
                    'type' => 'external_link',
                    'icon' => 'bi-book',
                    'color' => '#7451EB'
                ]
            ];
        } catch (\Exception $e) {
            error_log("Erreur recherche OpenClassrooms: " . $e->getMessage());
            return [];
        }
    }
}