<?php

namespace Controllers;

use Services\FinancialService;

class DashboardController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function getKPIs($period = null)
    {
        // Par défaut, utiliser le mois précédent car les CRAs du mois en cours ne sont pas encore disponibles
        $period = $period ?: date('Y-m', strtotime('-1 month'));

        // Utiliser FinancialService pour tous les calculs
        $kpis = FinancialService::calculateDashboardKPIs($this->db, $period);

        // Ajouter les graphiques
        $graphiques = [
            'ca_evolution' => FinancialService::getCAEvolution($this->db, 6),
            'repartition_tjm' => [] // À implémenter si nécessaire
        ];

        return [
            'success' => true,
            'kpis' => $kpis,
            'graphiques' => $graphiques
        ];
    }

    public function getTopRentables($period = null)
    {
        $period = $period ?: date('Y-m', strtotime('-1 month'));
        $data = FinancialService::getTopRentableConsultants($this->db, $period, 5);
        return ['success' => true, 'data' => $data];
    }

    public function getMoinsRentables($period = null)
    {
        $period = $period ?: date('Y-m', strtotime('-1 month'));
        $data = FinancialService::getLeastRentableConsultants($this->db, $period, 5);
        return ['success' => true, 'data' => $data];
    }

    public function getInterContrats()
    {
        $data = FinancialService::getIntercontractConsultants($this->db);
        return ['success' => true, 'data' => $data];
    }
}