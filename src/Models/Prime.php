<?php

namespace Models;

use PDO;

class Prime
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Récupérer tous les types de primes
     */
    public function getPrimeTypes($activeOnly = true)
    {
        $sql = "SELECT * FROM prime_types";
        if ($activeOnly) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY frequency, name";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer toutes les primes avec filtres
     */
    public function getPrimes($filters = [])
    {
        $sql = "
            SELECT
                p.*,
                pt.name as type_name,
                pt.icon as type_icon,
                pt.color as type_color,
                pt.frequency,
                CONCAT(u.first_name, ' ', u.last_name) as employee_name,
                u.email as employee_email,
                u.department,
                u.position,
                CONCAT(c.first_name, ' ', c.last_name) as created_by_name,
                CONCAT(a.first_name, ' ', a.last_name) as approved_by_name
            FROM primes p
            JOIN prime_types pt ON p.type_id = pt.id
            JOIN users u ON p.user_id = u.id
            LEFT JOIN users c ON p.created_by = c.id
            LEFT JOIN users a ON p.approved_by = a.id
            WHERE 1=1
        ";

        $params = [];

        // Filtres
        if (!empty($filters['user_id'])) {
            $sql .= " AND p.user_id = ?";
            $params[] = $filters['user_id'];
        }

        if (!empty($filters['status'])) {
            $sql .= " AND p.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['type_id'])) {
            $sql .= " AND p.type_id = ?";
            $params[] = $filters['type_id'];
        }

        if (!empty($filters['period_year'])) {
            $sql .= " AND p.period_year = ?";
            $params[] = $filters['period_year'];
        }

        if (!empty($filters['period_month'])) {
            $sql .= " AND p.period_month = ?";
            $params[] = $filters['period_month'];
        }

        if (!empty($filters['department'])) {
            $sql .= " AND u.department = ?";
            $params[] = $filters['department'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR p.reference LIKE ?)";
            $search = '%' . $filters['search'] . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $sql .= " ORDER BY p.period_year DESC, p.period_month DESC, p.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer une prime par ID
     */
    public function getPrimeById($id)
    {
        $stmt = $this->db->prepare("
            SELECT
                p.*,
                pt.name as type_name,
                pt.icon as type_icon,
                pt.color as type_color,
                pt.frequency,
                pt.calculation_type,
                CONCAT(u.first_name, ' ', u.last_name) as employee_name,
                u.email as employee_email,
                u.department,
                u.position,
                u.salary as base_salary,
                CONCAT(c.first_name, ' ', c.last_name) as created_by_name,
                CONCAT(a.first_name, ' ', a.last_name) as approved_by_name
            FROM primes p
            JOIN prime_types pt ON p.type_id = pt.id
            JOIN users u ON p.user_id = u.id
            LEFT JOIN users c ON p.created_by = c.id
            LEFT JOIN users a ON p.approved_by = a.id
            WHERE p.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Créer une nouvelle prime
     */
    public function createPrime($data)
    {
        $this->db->beginTransaction();
        try {
            // Générer une référence unique
            $reference = 'PRM' . date('Ym') . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);

            $stmt = $this->db->prepare("
                INSERT INTO primes (
                    reference, user_id, type_id, period_month, period_year,
                    amount, currency, status, justification, performance_score,
                    objectives_achieved, created_by, notes
                ) VALUES (
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?
                )
            ");

            $stmt->execute([
                $reference,
                $data['user_id'],
                $data['type_id'],
                $data['period_month'] ?? date('n'),
                $data['period_year'] ?? date('Y'),
                $data['amount'],
                $data['currency'] ?? 'EUR',
                $data['status'] ?? 'draft',
                $data['justification'] ?? null,
                $data['performance_score'] ?? null,
                $data['objectives_achieved'] ?? null,
                $data['created_by'],
                $data['notes'] ?? null
            ]);

            $primeId = $this->db->lastInsertId();

            // Ajouter à l'historique
            $this->addHistory($primeId, $data['created_by'], 'created', null, 'Prime créée');

            $this->db->commit();
            return $primeId;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Mettre à jour une prime
     */
    public function updatePrime($id, $data)
    {
        $sql = "UPDATE primes SET ";
        $params = [];
        $updates = [];

        $allowedFields = [
            'amount', 'justification', 'performance_score',
            'objectives_achieved', 'notes', 'period_month', 'period_year'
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
     * Soumettre une prime pour approbation
     */
    public function submitPrime($id)
    {
        $stmt = $this->db->prepare("
            UPDATE primes
            SET status = 'pending', updated_at = NOW()
            WHERE id = ? AND status = 'draft'
        ");
        return $stmt->execute([$id]);
    }

    /**
     * Approuver une prime
     */
    public function approvePrime($id, $approverId, $notes = null)
    {
        $stmt = $this->db->prepare("
            UPDATE primes
            SET
                status = 'approved',
                approved_by = ?,
                approved_at = NOW(),
                notes = CONCAT(IFNULL(notes, ''), '\n[Approuvé] ', ?),
                updated_at = NOW()
            WHERE id = ? AND status = 'pending'
        ");

        $approvalNote = date('Y-m-d H:i') . ' - ' . ($notes ?? 'Approuvé');
        return $stmt->execute([$approverId, $approvalNote, $id]);
    }

    /**
     * Rejeter une prime
     */
    public function rejectPrime($id, $approverId, $reason)
    {
        $stmt = $this->db->prepare("
            UPDATE primes
            SET
                status = 'rejected',
                approved_by = ?,
                approved_at = NOW(),
                rejection_reason = ?,
                updated_at = NOW()
            WHERE id = ? AND status = 'pending'
        ");
        return $stmt->execute([$approverId, $reason, $id]);
    }

    /**
     * Marquer une prime comme payée
     */
    public function markAsPaid($id, $paymentDate = null, $paymentReference = null)
    {
        $this->db->beginTransaction();
        try {
            // Mettre à jour le statut de la prime
            $stmt = $this->db->prepare("
                UPDATE primes
                SET
                    status = 'paid',
                    payment_date = ?,
                    updated_at = NOW()
                WHERE id = ? AND status = 'approved'
            ");
            $stmt->execute([$paymentDate ?? date('Y-m-d'), $id]);

            // Enregistrer le paiement
            if ($paymentReference) {
                $prime = $this->getPrimeById($id);
                $stmt = $this->db->prepare("
                    INSERT INTO prime_payments (
                        prime_id, payment_method, payment_reference,
                        payment_date, amount, currency
                    ) VALUES (?, 'virement', ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $id,
                    $paymentReference,
                    $paymentDate ?? date('Y-m-d'),
                    $prime['amount'],
                    $prime['currency'] ?? 'EUR'
                ]);
            }

            $this->db->commit();
            return true;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Annuler une prime
     */
    public function cancelPrime($id, $userId, $reason = null)
    {
        $stmt = $this->db->prepare("
            UPDATE primes
            SET
                status = 'cancelled',
                notes = CONCAT(IFNULL(notes, ''), '\n[Annulé] ', ?),
                updated_at = NOW()
            WHERE id = ? AND status IN ('draft', 'pending')
        ");

        $cancellationNote = date('Y-m-d H:i') . ' - ' . ($reason ?? 'Prime annulée');
        return $stmt->execute([$cancellationNote, $id]);
    }

    /**
     * Calculer le montant d'une prime
     */
    public function calculatePrimeAmount($userId, $typeId, $period = null)
    {
        // Récupérer le type de prime
        $stmt = $this->db->prepare("SELECT * FROM prime_types WHERE id = ?");
        $stmt->execute([$typeId]);
        $type = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$type) {
            return 0;
        }

        // Récupérer les infos de l'utilisateur
        $stmt = $this->db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        $amount = 0;

        switch ($type['calculation_type']) {
            case 'fixed':
                $amount = $type['base_amount'] ?? 0;
                break;

            case 'percentage':
                $baseSalary = $user['salary'] ?? 0;
                $rate = $type['percentage_rate'] ?? 0;
                $amount = $baseSalary * ($rate / 100);
                break;

            case 'performance':
                $amount = $this->calculatePerformanceBonus($userId, $period);
                break;

            case 'formula':
                $amount = $this->applyCalculationRules($userId, $typeId, $period);
                break;
        }

        return round($amount, 2);
    }

    /**
     * Calculer le bonus de performance
     */
    private function calculatePerformanceBonus($userId, $period = null)
    {
        $year = $period['year'] ?? date('Y');
        $month = $period['month'] ?? date('n');

        // Récupérer les évaluations de performance
        $stmt = $this->db->prepare("
            SELECT
                pe.*,
                pc.weight,
                pc.target_value
            FROM performance_evaluations pe
            JOIN performance_criteria pc ON pe.criteria_id = pc.id
            WHERE pe.user_id = ?
            AND pe.period_year = ?
            AND pe.period_month = ?
        ");
        $stmt->execute([$userId, $year, $month]);
        $evaluations = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($evaluations)) {
            return 0;
        }

        // Calculer le score pondéré
        $totalScore = 0;
        $totalWeight = 0;

        foreach ($evaluations as $eval) {
            $score = $eval['score'] ?? 0;
            $weight = $eval['weight'] ?? 1;
            $totalScore += $score * $weight;
            $totalWeight += $weight;
        }

        $averageScore = $totalWeight > 0 ? $totalScore / $totalWeight : 0;

        // Récupérer le salaire de base pour le calcul
        $stmt = $this->db->prepare("SELECT salary FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $baseSalary = $user['salary'] ?? 0;

        // Appliquer le pourcentage basé sur le score (max 20% du salaire)
        $bonusPercentage = min($averageScore / 100 * 20, 20);

        return $baseSalary * ($bonusPercentage / 100);
    }

    /**
     * Appliquer les règles de calcul
     */
    private function applyCalculationRules($userId, $typeId, $period = null)
    {
        // Récupérer les règles de calcul
        $stmt = $this->db->prepare("
            SELECT * FROM prime_calculation_rules
            WHERE type_id = ? AND is_active = 1
            ORDER BY priority DESC
        ");
        $stmt->execute([$typeId]);
        $rules = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $amount = 0;

        foreach ($rules as $rule) {
            // Appliquer la logique de la règle
            // Ceci est une implémentation simplifiée
            if ($rule['condition_type'] === 'threshold') {
                $amount = $rule['min_amount'] ?? 0;
            }
        }

        return $amount;
    }

    /**
     * Récupérer les objectifs d'un utilisateur
     */
    public function getUserObjectives($userId, $year = null)
    {
        $year = $year ?: date('Y');

        $stmt = $this->db->prepare("
            SELECT *
            FROM prime_objectives
            WHERE user_id = ? AND year = ?
            ORDER BY quarter, title
        ");
        $stmt->execute([$userId, $year]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mettre à jour un objectif
     */
    public function updateObjective($id, $achievedValue)
    {
        $stmt = $this->db->prepare("
            UPDATE prime_objectives
            SET
                achieved_value = ?,
                status = CASE
                    WHEN ? >= target_value THEN 'achieved'
                    ELSE 'in_progress'
                END,
                updated_at = NOW()
            WHERE id = ?
        ");
        return $stmt->execute([$achievedValue, $achievedValue, $id]);
    }

    /**
     * Récupérer le budget des primes
     */
    public function getPrimeBudget($year = null, $department = null)
    {
        $year = $year ?: date('Y');

        $sql = "SELECT * FROM prime_budgets WHERE year = ?";
        $params = [$year];

        if ($department) {
            $sql .= " AND (department = ? OR department IS NULL)";
            $params[] = $department;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Récupérer les statistiques des primes
     */
    public function getPrimeStats($filters = [])
    {
        $year = $filters['year'] ?? date('Y');

        // Stats globales
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) as total_primes,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
                COUNT(CASE WHEN status = 'paid' THEN 1 END) as paid_count,
                SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as total_paid,
                SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END) as total_pending,
                AVG(CASE WHEN status = 'paid' THEN amount END) as avg_amount,
                COUNT(DISTINCT user_id) as beneficiaries
            FROM primes
            WHERE period_year = ?
        ");
        $stmt->execute([$year]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);

        // Stats par type
        $stmt = $this->db->prepare("
            SELECT
                pt.name as type_name,
                pt.icon,
                pt.color,
                COUNT(p.id) as count,
                SUM(p.amount) as total,
                AVG(p.amount) as average
            FROM prime_types pt
            LEFT JOIN primes p ON pt.id = p.type_id
                AND p.period_year = ?
                AND p.status = 'paid'
            GROUP BY pt.id
            ORDER BY total DESC
        ");
        $stmt->execute([$year]);
        $stats['by_type'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Stats par mois
        $stmt = $this->db->prepare("
            SELECT
                period_month as month,
                COUNT(*) as count,
                SUM(amount) as total
            FROM primes
            WHERE period_year = ? AND status = 'paid'
            GROUP BY period_month
            ORDER BY period_month
        ");
        $stmt->execute([$year]);
        $stats['by_month'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Budget
        $stats['budget'] = $this->getPrimeBudget($year);

        return $stats;
    }

    /**
     * Récupérer les primes d'un utilisateur
     */
    public function getUserPrimes($userId, $year = null)
    {
        $sql = "
            SELECT
                p.*,
                pt.name as type_name,
                pt.icon as type_icon,
                pt.color as type_color
            FROM primes p
            JOIN prime_types pt ON p.type_id = pt.id
            WHERE p.user_id = ?
        ";

        $params = [$userId];

        if ($year) {
            $sql .= " AND p.period_year = ?";
            $params[] = $year;
        }

        $sql .= " ORDER BY p.period_year DESC, p.period_month DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ajouter une entrée à l'historique
     */
    private function addHistory($primeId, $userId, $action, $oldValue = null, $newValue = null, $comment = null)
    {
        $stmt = $this->db->prepare("
            INSERT INTO prime_history (prime_id, user_id, action, old_value, new_value, comment)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        return $stmt->execute([$primeId, $userId, $action, $oldValue, $newValue, $comment]);
    }

    /**
     * Récupérer l'historique d'une prime
     */
    public function getPrimeHistory($primeId)
    {
        $stmt = $this->db->prepare("
            SELECT
                ph.*,
                CONCAT(u.first_name, ' ', u.last_name) as user_name
            FROM prime_history ph
            JOIN users u ON ph.user_id = u.id
            WHERE ph.prime_id = ?
            ORDER BY ph.created_at DESC
        ");
        $stmt->execute([$primeId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Vérifier les permissions
     */
    public function canUserManagePrime($primeId, $userId)
    {
        $stmt = $this->db->prepare("
            SELECT 1 FROM primes
            WHERE id = ? AND (created_by = ? OR user_id = ?)
        ");
        $stmt->execute([$primeId, $userId, $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public function canUserViewPrime($primeId, $userId, $isAdmin = false)
    {
        if ($isAdmin) {
            return true;
        }

        return $this->canUserManagePrime($primeId, $userId);
    }
}