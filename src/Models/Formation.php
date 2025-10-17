<?php

namespace Models;

use PDO;

class Formation
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Récupérer toutes les catégories de formation
     */
    public function getCategories()
    {
        $stmt = $this->db->prepare("
            SELECT id, name, description, icon, color
            FROM formation_categories
            WHERE is_active = 1
            ORDER BY name
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer toutes les formations avec filtres
     */
    public function getFormations($filters = [])
    {
        $sql = "
            SELECT
                f.*,
                fc.name as category_name,
                fc.icon as category_icon,
                fc.color as category_color,
                CONCAT(u.first_name, ' ', u.last_name) as created_by_name,
                COUNT(DISTINCT fe.user_id) as enrolled_count,
                COUNT(DISTINCT CASE WHEN fe.status = 'completed' THEN fe.user_id END) as completed_count,
                AVG(fe.employee_rating) as avg_rating
            FROM formations f
            JOIN formation_categories fc ON f.category_id = fc.id
            LEFT JOIN users u ON f.created_by = u.id
            LEFT JOIN formation_enrollments fe ON f.id = fe.formation_id
            WHERE 1=1
        ";

        $params = [];

        // Filtres
        if (!empty($filters['status'])) {
            $sql .= " AND f.status = ?";
            $params[] = $filters['status'];
        } else {
            $sql .= " AND f.status != 'archived'";
        }

        if (!empty($filters['category_id'])) {
            $sql .= " AND f.category_id = ?";
            $params[] = $filters['category_id'];
        }

        if (!empty($filters['format'])) {
            $sql .= " AND f.format = ?";
            $params[] = $filters['format'];
        }

        if (!empty($filters['level'])) {
            $sql .= " AND f.level = ?";
            $params[] = $filters['level'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (f.title LIKE ? OR f.description LIKE ? OR f.provider LIKE ?)";
            $search = '%' . $filters['search'] . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        if (!empty($filters['upcoming'])) {
            $sql .= " AND f.start_date >= CURDATE()";
        }

        $sql .= " GROUP BY f.id ORDER BY f.start_date ASC, f.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer une formation par ID
     */
    public function getFormationById($id)
    {
        $stmt = $this->db->prepare("
            SELECT
                f.*,
                fc.name as category_name,
                fc.icon as category_icon,
                fc.color as category_color,
                CONCAT(u.first_name, ' ', u.last_name) as created_by_name,
                COUNT(DISTINCT fe.user_id) as enrolled_count,
                COUNT(DISTINCT CASE WHEN fe.status = 'completed' THEN fe.user_id END) as completed_count,
                COUNT(DISTINCT CASE WHEN fe.status = 'registered' THEN fe.user_id END) as pending_count,
                AVG(fe.employee_rating) as avg_rating,
                COUNT(DISTINCT fe_rated.user_id) as rating_count
            FROM formations f
            JOIN formation_categories fc ON f.category_id = fc.id
            LEFT JOIN users u ON f.created_by = u.id
            LEFT JOIN formation_enrollments fe ON f.id = fe.formation_id
            LEFT JOIN formation_enrollments fe_rated ON f.id = fe_rated.formation_id AND fe_rated.employee_rating IS NOT NULL
            WHERE f.id = ?
            GROUP BY f.id
        ");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Créer une nouvelle formation
     */
    public function createFormation($data)
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                INSERT INTO formations (
                    category_id, title, description, objectives, prerequisites,
                    duration, format, provider, provider_website, level,
                    price, currency, max_participants, certification, certification_name,
                    location, language, status, start_date, end_date,
                    registration_deadline, image_url, created_by
                ) VALUES (
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?
                )
            ");

            $stmt->execute([
                $data['category_id'],
                $data['title'],
                $data['description'] ?? null,
                $data['objectives'] ?? null,
                $data['prerequisites'] ?? null,
                $data['duration'] ?? null,
                $data['format'] ?? 'presentiel',
                $data['provider'] ?? null,
                $data['provider_website'] ?? null,
                $data['level'] ?? 'debutant',
                $data['price'] ?? null,
                $data['currency'] ?? 'EUR',
                $data['max_participants'] ?? null,
                $data['certification'] ?? false,
                $data['certification_name'] ?? null,
                $data['location'] ?? null,
                $data['language'] ?? 'Français',
                $data['status'] ?? 'draft',
                $data['start_date'] ?? null,
                $data['end_date'] ?? null,
                $data['registration_deadline'] ?? null,
                $data['image_url'] ?? null,
                $data['created_by']
            ]);

            $formationId = $this->db->lastInsertId();

            // Ajouter les compétences si fournies
            if (!empty($data['skills'])) {
                $this->addFormationSkills($formationId, $data['skills']);
            }

            $this->db->commit();
            return $formationId;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Mettre à jour une formation
     */
    public function updateFormation($id, $data)
    {
        $sql = "UPDATE formations SET ";
        $params = [];
        $updates = [];

        $allowedFields = [
            'category_id', 'title', 'description', 'objectives', 'prerequisites',
            'duration', 'format', 'provider', 'provider_website', 'level',
            'price', 'currency', 'max_participants', 'certification', 'certification_name',
            'location', 'language', 'status', 'start_date', 'end_date',
            'registration_deadline', 'image_url'
        ];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $updates[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($updates)) {
            return false;
        }

        $sql .= implode(', ', $updates);
        $sql .= ", updated_at = NOW() WHERE id = ?";
        $params[] = $id;

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Inscrire un utilisateur à une formation
     */
    public function enrollUser($formationId, $userId, $managerId = null)
    {
        $this->db->beginTransaction();
        try {
            // Vérifier si déjà inscrit
            $stmt = $this->db->prepare("
                SELECT id FROM formation_enrollments
                WHERE formation_id = ? AND user_id = ?
            ");
            $stmt->execute([$formationId, $userId]);
            if ($stmt->fetch()) {
                throw new \Exception("L'utilisateur est déjà inscrit à cette formation");
            }

            // Vérifier les places disponibles
            $stmt = $this->db->prepare("
                SELECT f.max_participants,
                       COUNT(fe.id) as current_enrolled
                FROM formations f
                LEFT JOIN formation_enrollments fe ON f.id = fe.formation_id
                    AND fe.status NOT IN ('cancelled', 'rejected')
                WHERE f.id = ?
                GROUP BY f.id
            ");
            $stmt->execute([$formationId]);
            $formation = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($formation['max_participants'] &&
                $formation['current_enrolled'] >= $formation['max_participants']) {
                throw new \Exception("Cette formation est complète");
            }

            // Créer l'inscription
            $stmt = $this->db->prepare("
                INSERT INTO formation_enrollments (
                    formation_id, user_id, status, manager_id, manager_approval
                ) VALUES (
                    ?, ?, 'registered', ?, ?
                )
            ");

            $managerApproval = $managerId ? 'pending' : 'approved';
            $stmt->execute([$formationId, $userId, $managerId, $managerApproval]);

            $enrollmentId = $this->db->lastInsertId();

            $this->db->commit();
            return $enrollmentId;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Annuler une inscription
     */
    public function cancelEnrollment($enrollmentId, $reason = null)
    {
        $stmt = $this->db->prepare("
            UPDATE formation_enrollments
            SET status = 'cancelled',
                cancellation_date = NOW(),
                cancellation_reason = ?
            WHERE id = ?
        ");
        return $stmt->execute([$reason, $enrollmentId]);
    }

    /**
     * Approuver/Rejeter une inscription (manager)
     */
    public function reviewEnrollment($enrollmentId, $managerId, $approval, $comment = null)
    {
        $stmt = $this->db->prepare("
            UPDATE formation_enrollments
            SET manager_approval = ?,
                manager_id = ?,
                manager_comment = ?,
                manager_approval_date = NOW(),
                status = CASE
                    WHEN ? = 'approved' THEN 'confirmed'
                    WHEN ? = 'rejected' THEN 'cancelled'
                    ELSE status
                END
            WHERE id = ?
        ");
        return $stmt->execute([$approval, $managerId, $comment, $approval, $approval, $enrollmentId]);
    }

    /**
     * Récupérer les inscriptions d'un utilisateur
     */
    public function getUserEnrollments($userId, $status = null)
    {
        $sql = "
            SELECT
                fe.*,
                f.title,
                f.description,
                f.start_date,
                f.end_date,
                f.duration,
                f.format,
                f.level,
                f.location,
                f.provider,
                fc.name as category_name,
                fc.icon as category_icon,
                fc.color as category_color,
                CONCAT(m.first_name, ' ', m.last_name) as manager_name
            FROM formation_enrollments fe
            JOIN formations f ON fe.formation_id = f.id
            JOIN formation_categories fc ON f.category_id = fc.id
            LEFT JOIN users m ON fe.manager_id = m.id
            WHERE fe.user_id = ?
        ";

        $params = [$userId];

        if ($status) {
            $sql .= " AND fe.status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY f.start_date DESC, fe.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer les formations à approuver (manager)
     */
    public function getPendingApprovals($managerId = null)
    {
        $sql = "
            SELECT
                fe.*,
                f.title,
                f.start_date,
                f.price,
                f.duration,
                f.provider,
                CONCAT(u.first_name, ' ', u.last_name) as employee_name,
                u.department
            FROM formation_enrollments fe
            JOIN formations f ON fe.formation_id = f.id
            JOIN users u ON fe.user_id = u.id
            WHERE fe.manager_approval = 'pending'
        ";

        $params = [];

        if ($managerId) {
            $sql .= " AND (fe.manager_id = ? OR fe.manager_id IS NULL)";
            $params[] = $managerId;
        }

        $sql .= " ORDER BY fe.created_at ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Marquer une formation comme complétée
     */
    public function completeEnrollment($enrollmentId, $attendancePercentage = null, $score = null)
    {
        $stmt = $this->db->prepare("
            UPDATE formation_enrollments
            SET status = 'completed',
                completion_date = NOW(),
                attendance_percentage = ?,
                score = ?
            WHERE id = ?
        ");
        return $stmt->execute([$attendancePercentage, $score, $enrollmentId]);
    }

    /**
     * Ajouter un feedback sur une formation
     */
    public function addFeedback($enrollmentId, $rating, $feedback)
    {
        $stmt = $this->db->prepare("
            UPDATE formation_enrollments
            SET employee_rating = ?,
                employee_feedback = ?
            WHERE id = ? AND status = 'completed'
        ");
        return $stmt->execute([$rating, $feedback, $enrollmentId]);
    }

    /**
     * Ajouter des compétences à une formation
     */
    public function addFormationSkills($formationId, $skills)
    {
        $stmt = $this->db->prepare("
            INSERT INTO formation_skills (formation_id, skill_name, skill_category, skill_level)
            VALUES (?, ?, ?, ?)
        ");

        foreach ($skills as $skill) {
            $stmt->execute([
                $formationId,
                $skill['name'],
                $skill['category'] ?? null,
                $skill['level'] ?? null
            ]);
        }
    }

    /**
     * Récupérer les compétences d'une formation
     */
    public function getFormationSkills($formationId)
    {
        $stmt = $this->db->prepare("
            SELECT skill_name, skill_category, skill_level
            FROM formation_skills
            WHERE formation_id = ?
            ORDER BY skill_name
        ");
        $stmt->execute([$formationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer les participants d'une formation
     */
    public function getFormationParticipants($formationId)
    {
        $stmt = $this->db->prepare("
            SELECT
                fe.*,
                CONCAT(u.first_name, ' ', u.last_name) as participant_name,
                u.email,
                u.department,
                u.position
            FROM formation_enrollments fe
            JOIN users u ON fe.user_id = u.id
            WHERE fe.formation_id = ?
            ORDER BY fe.status, u.last_name, u.first_name
        ");
        $stmt->execute([$formationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Statistiques des formations
     */
    public function getFormationStats($year = null)
    {
        $year = $year ?: date('Y');

        $stmt = $this->db->prepare("
            SELECT
                COUNT(DISTINCT f.id) as total_formations,
                COUNT(DISTINCT CASE WHEN f.status = 'published' THEN f.id END) as active_formations,
                COUNT(DISTINCT fe.user_id) as total_participants,
                COUNT(DISTINCT CASE WHEN fe.status = 'completed' THEN fe.user_id END) as completed_participants,
                AVG(fe.employee_rating) as avg_satisfaction,
                SUM(CASE WHEN fe.status = 'completed' THEN f.price ELSE 0 END) as total_cost,
                COUNT(DISTINCT CASE WHEN fe.certificate_issued = 1 THEN fe.id END) as certificates_issued
            FROM formations f
            LEFT JOIN formation_enrollments fe ON f.id = fe.formation_id
            WHERE YEAR(f.start_date) = ?
        ");
        $stmt->execute([$year]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer le budget formation
     */
    public function getFormationBudget($year = null, $department = null)
    {
        $year = $year ?: date('Y');

        $sql = "SELECT * FROM formation_budgets WHERE year = ?";
        $params = [$year];

        if ($department) {
            $sql .= " AND department = ?";
            $params[] = $department;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Vérifier les permissions
     */
    public function canUserEnroll($formationId, $userId)
    {
        // Vérifier si la formation accepte encore des inscriptions
        $stmt = $this->db->prepare("
            SELECT 1 FROM formations
            WHERE id = ?
            AND status = 'published'
            AND (registration_deadline IS NULL OR registration_deadline >= CURDATE())
        ");
        $stmt->execute([$formationId]);
        return $stmt->fetchColumn() !== false;
    }

    public function canUserManageFormation($formationId, $userId)
    {
        // Vérifier si l'utilisateur est créateur ou admin
        $stmt = $this->db->prepare("
            SELECT 1 FROM formations
            WHERE id = ? AND created_by = ?
        ");
        $stmt->execute([$formationId, $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Rechercher des formations pour l'autocomplétion
     */
    public function searchFormationsForAutocomplete($query)
    {
        $stmt = $this->db->prepare("
            SELECT
                f.id,
                f.title,
                f.provider,
                fc.name as category_name,
                fc.icon as category_icon,
                fc.color as category_color,
                f.level,
                f.format
            FROM formations f
            JOIN formation_categories fc ON f.category_id = fc.id
            WHERE (f.title LIKE ? OR f.provider LIKE ? OR fc.name LIKE ?)
            AND f.status = 'published'
            ORDER BY f.title ASC
            LIMIT 10
        ");

        $searchTerm = '%' . $query . '%';
        $stmt->execute([$searchTerm, $searchTerm, $searchTerm]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}