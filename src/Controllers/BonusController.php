<?php

namespace Controllers;

use Models\Bonus;

class BonusController
{
    private $model;

    public function __construct($db)
    {
        $this->model = new Bonus($db);
    }

    public function getBonusTypes()
    {
        $types = $this->model->getBonusTypes();
        return ['success' => true, 'types' => $types];
    }

    public function getEmployeeBonuses()
    {
        $employeeId = $_POST['employee_id'] ?? null;
        $period = $_POST['period'] ?? null;

        // Si pas admin, voir seulement ses propres bonus
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            $employeeId = $_SESSION['user_id'];
        }

        $bonuses = $this->model->getEmployeeBonuses($employeeId, $period);
        return ['success' => true, 'bonuses' => $bonuses];
    }

    public function createBonus($data)
    {
        // Vérification des droits
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        $id = $this->model->createEmployeeBonus($data);
        return ['success' => true, 'message' => 'Prime créée', 'id' => $id];
    }

    public function approveBonus()
    {
        // Vérification des droits
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        $id = $_POST['id'] ?? 0;
        $approvedBy = $_SESSION['user_id'];

        if ($this->model->approveBonus($id, $approvedBy)) {
            return ['success' => true, 'message' => 'Prime approuvée'];
        }
        return ['success' => false, 'error' => 'Erreur lors de l\'approbation'];
    }

    public function getUserBonuses()
    {
        $userId = $_POST['user_id'] ?? $_SESSION['user_id'];
        $period = $_POST['period'] ?? date('Y-m');

        // Si pas admin, voir seulement ses propres bonus
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            $userId = $_SESSION['user_id'];
        }

        $bonuses = $this->model->getUserBonuses($userId, $period);
        return ['success' => true, 'bonuses' => $bonuses];
    }

    public function updateUserBonuses()
    {
        // Vérification des droits
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        $userId = $_POST['user_id'] ?? 0;
        $period = $_POST['period'] ?? date('Y-m');
        $bonuses = $_POST['bonuses'] ?? [];

        if ($this->model->updateUserBonuses($userId, $period, $bonuses)) {
            return ['success' => true, 'message' => 'Primes mises à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function getBonusSummary()
    {
        // Vérification des droits
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        $period = $_POST['period'] ?? date('Y-m');
        $summary = $this->model->getBonusSummary($period);
        return ['success' => true, 'summary' => $summary];
    }
}