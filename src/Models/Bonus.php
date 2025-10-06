<?php

namespace Models;

use PDO;

class Bonus
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    // Gestion des types de bonus
    public function getBonusTypes($activeOnly = true)
    {
        $sql = "SELECT * FROM bonus_types";
        if ($activeOnly) {
            $sql .= " WHERE active = 1";
        }
        $sql .= " ORDER BY name";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createBonusType($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO bonus_types (name, description, active)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([
            $data['name'],
            $data['description'] ?? null,
            $data['active'] ?? 1
        ]);
        return $this->db->lastInsertId();
    }

    // Gestion des bonus employés
    public function getEmployeeBonuses($employeeId = null, $period = null)
    {
        $sql = "SELECT eb.*, bt.name as bonus_type,
                       CONCAT(u.first_name, ' ', u.last_name) as employee_name,
                       CONCAT(a.first_name, ' ', a.last_name) as approved_by_name
                FROM employee_bonuses eb
                JOIN bonus_types bt ON eb.bonus_type_id = bt.id
                JOIN users u ON eb.employee_id = u.id
                LEFT JOIN users a ON eb.approved_by = a.id
                WHERE 1=1";

        $params = [];

        if ($employeeId) {
            $sql .= " AND eb.employee_id = ?";
            $params[] = $employeeId;
        }

        if ($period) {
            $sql .= " AND eb.period = ?";
            $params[] = $period;
        }

        $sql .= " ORDER BY eb.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createEmployeeBonus($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO employee_bonuses (employee_id, bonus_type_id, amount, period, description, status)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['employee_id'],
            $data['bonus_type_id'],
            $data['amount'],
            $data['period'],
            $data['description'] ?? null,
            $data['status'] ?? 'pending'
        ]);
        return $this->db->lastInsertId();
    }

    public function approveBonus($id, $approvedBy)
    {
        $stmt = $this->db->prepare("
            UPDATE employee_bonuses
            SET status = 'approved', approved_by = ?, approved_at = NOW()
            WHERE id = ?
        ");
        return $stmt->execute([$approvedBy, $id]);
    }

    public function getUserBonuses($userId, $period)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM user_bonuses
            WHERE user_id = ? AND period = ?
        ");
        $stmt->execute([$userId, $period]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function updateUserBonuses($userId, $period, $bonuses)
    {
        // Calculer le total
        $total = 0;
        foreach ($bonuses as $amount) {
            $total += floatval($amount);
        }

        $stmt = $this->db->prepare("
            INSERT INTO user_bonuses (user_id, period, assiduity_bonus, performance_bonus,
                                     project_bonus, exceptional_bonus, total_bonus)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                assiduity_bonus = VALUES(assiduity_bonus),
                performance_bonus = VALUES(performance_bonus),
                project_bonus = VALUES(project_bonus),
                exceptional_bonus = VALUES(exceptional_bonus),
                total_bonus = VALUES(total_bonus)
        ");

        return $stmt->execute([
            $userId,
            $period,
            $bonuses['assiduity_bonus'] ?? 0,
            $bonuses['performance_bonus'] ?? 0,
            $bonuses['project_bonus'] ?? 0,
            $bonuses['exceptional_bonus'] ?? 0,
            $total
        ]);
    }

    public function getBonusSummary($period)
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(DISTINCT employee_id) as total_employees,
                   SUM(amount) as total_amount,
                   AVG(amount) as avg_amount,
                   MAX(amount) as max_amount,
                   MIN(amount) as min_amount
            FROM employee_bonuses
            WHERE period = ? AND status = 'approved'
        ");
        $stmt->execute([$period]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}