<?php

namespace Controllers;

use Services\FinancialService;
use Services\CacheService;

class DashboardController
{
    private $db;
    private $cacheTTL = 300; // 5 minutes de cache

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function getKPIs($period = null)
    {
        // Par défaut, utiliser le mois précédent car les CRAs du mois en cours ne sont pas encore disponibles
        $period = $period ?: date('Y-m', strtotime('-1 month'));

        $cacheKey = "dashboard_kpis_{$period}";

        return CacheService::remember($cacheKey, function() use ($period) {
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
        }, $this->cacheTTL);
    }

    public function getTopRentables($period = null)
    {
        $period = $period ?: date('Y-m', strtotime('-1 month'));
        $cacheKey = "dashboard_top_rentables_{$period}";

        return CacheService::remember($cacheKey, function() use ($period) {
            $data = FinancialService::getTopRentableConsultants($this->db, $period, 5);
            return ['success' => true, 'data' => $data];
        }, $this->cacheTTL);
    }

    public function getMoinsRentables($period = null)
    {
        $period = $period ?: date('Y-m', strtotime('-1 month'));
        $cacheKey = "dashboard_moins_rentables_{$period}";

        return CacheService::remember($cacheKey, function() use ($period) {
            $data = FinancialService::getLeastRentableConsultants($this->db, $period, 5);
            return ['success' => true, 'data' => $data];
        }, $this->cacheTTL);
    }

    public function getInterContrats()
    {
        $cacheKey = "dashboard_inter_contrats";

        return CacheService::remember($cacheKey, function() {
            $data = FinancialService::getIntercontractConsultants($this->db);
            return ['success' => true, 'data' => $data];
        }, $this->cacheTTL);
    }

    /**
     * Invalider le cache du dashboard
     */
    public function invalidateCache()
    {
        return CacheService::invalidateByPrefix('dashboard_');
    }
}