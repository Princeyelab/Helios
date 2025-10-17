<?php

namespace Services;

use PDO;

class FinancialService {

    const CHARGES_FRANCE = 0.134; // 13.4% charges patronales France
    const CHARGES_SUISSE_AVS = 0.0530; // AVS/AI/APG Suisse
    const CHARGES_SUISSE_AC = 0.0110; // AC Suisse
    const CHARGES_SUISSE_LPP = 0.0780; // LPP Suisse (moyenne)
    const CHARGES_SUISSE_TOTAL = 0.1340; // 13.4% total charges Suisse
    const JOURS_TRAVAIL_MOIS = 18; // Base 18 jours par mois
    const JOURS_OUVRES_MOIS = 20; // Jours ouvrés par mois

    // ============================================
    // CALCULS DE BASE (déjà existants)
    // ============================================

    /**
     * Calcule le coût employeur mensuel
     */
    public static function getCoutEmployeurMensuel($salaire, $pays = 'Suisse') {
        $tauxCharges = self::getTauxCharges($pays);
        return $salaire * (1 + $tauxCharges);
    }

    /**
     * Calcule le coût employeur journalier
     */
    public static function getCoutEmployeurJournalier($salaire, $pays = 'Suisse') {
        return self::getCoutEmployeurMensuel($salaire, $pays) / self::JOURS_TRAVAIL_MOIS;
    }

    /**
     * Calcule la marge mensuelle (TJM * jours travaillés - coût employeur)
     */
    public static function getMargeMensuelle($tjm, $salaire, $pays = 'Suisse', $joursFactures = null) {
        if ($joursFactures === null) {
            $joursFactures = self::JOURS_TRAVAIL_MOIS;
        }

        $recette = $tjm * $joursFactures;
        $cout = self::getCoutEmployeurMensuel($salaire, $pays);

        return $recette - $cout;
    }

    /**
     * Calcule le taux de marge en pourcentage
     */
    public static function getTauxMarge($tjm, $salaire, $pays = 'Suisse', $joursFactures = null) {
        if ($joursFactures === null) {
            $joursFactures = self::JOURS_TRAVAIL_MOIS;
        }

        $recette = $tjm * $joursFactures;
        if ($recette == 0) return 0;

        $cout = self::getCoutEmployeurMensuel($salaire, $pays);
        return (($recette - $cout) / $recette) * 100;
    }

    /**
     * Retourne le taux de charges en fonction du pays
     */
    public static function getTauxCharges($pays) {
        $paysFrance = ['France', 'france', 'FR', 'fr', '🇫🇷'];
        return in_array($pays, $paysFrance) ? self::CHARGES_FRANCE : self::CHARGES_SUISSE_TOTAL;
    }

    /**
     * Retourne le multiplicateur de charges (1 + taux)
     */
    public static function getMultiplicateurCharges($pays) {
        return 1 + self::getTauxCharges($pays);
    }

    /**
     * Formate un montant en euros
     */
    public static function formatMontant($montant) {
        return number_format($montant, 0, ',', ' ') . ' €';
    }

    /**
     * Formate un pourcentage
     */
    public static function formatPourcentage($pourcentage) {
        return number_format($pourcentage, 1, ',', ' ') . ' %';
    }

    /**
     * Calcule la perte pour un consultant en intercontrat
     */
    public static function getPerteIntercontrat($salaire, $pays, $joursIntercontrat) {
        $coutJournalier = self::getCoutEmployeurJournalier($salaire, $pays);
        return $coutJournalier * $joursIntercontrat;
    }

    /**
     * Calcule le TJM minimum pour rentabilité
     */
    public static function getTjmMinimum($salaire, $pays = 'Suisse', $tauxMargeMinimum = 0.10) {
        $coutJournalier = self::getCoutEmployeurJournalier($salaire, $pays);
        return $coutJournalier * (1 + $tauxMargeMinimum);
    }

    /**
     * Retourne l'emoji du drapeau selon le pays
     */
    public static function getDrapeau($pays) {
        $paysFrance = ['France', 'france', 'FR', 'fr'];
        return in_array($pays, $paysFrance) ? '🇫🇷' : '🇨🇭';
    }

    // ============================================
    // KPIs DASHBOARD
    // ============================================

    /**
     * Calcule les KPIs du dashboard pour une période donnée
     * @param PDO $db Connexion base de données
     * @param string $period Période au format YYYY-MM
     * @return array KPIs: ca_mensuel, evolution_ca, consultants_actifs, tjm_moyen, taux_occupation
     */
    public static function calculateDashboardKPIs($db, $period) {
        try {
            $previousPeriod = date('Y-m', strtotime($period . ' -1 month'));

            // CA mensuel RÉEL depuis les CRAs et factures
            $stmt = $db->prepare("
                SELECT
                    SUM(cra_count.jours_factures * COALESCE(u.tjm, 450)) as ca_mensuel
                FROM users u
                LEFT JOIN (
                    SELECT userId, COUNT(DISTINCT date) as jours_factures
                    FROM cras
                    WHERE period = :period AND type = 1
                    GROUP BY userId
                ) cra_count ON u.id = cra_count.userId
                WHERE u.status = 'active'
                AND u.role IN ('consultant', 'employee', 'user')
                AND u.assignmentId IS NOT NULL
            ");
            $stmt->execute(['period' => $period]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $caMensuel = $result['ca_mensuel'] ?? 0;

            // CA mois précédent RÉEL
            $stmt = $db->prepare("
                SELECT
                    SUM(cra_count.jours_factures * COALESCE(u.tjm, 450)) as ca_mensuel
                FROM users u
                LEFT JOIN (
                    SELECT userId, COUNT(DISTINCT date) as jours_factures
                    FROM cras
                    WHERE period = :period AND type = 1
                    GROUP BY userId
                ) cra_count ON u.id = cra_count.userId
                WHERE u.status = 'active'
                AND u.role IN ('consultant', 'employee', 'user')
                AND u.assignmentId IS NOT NULL
            ");
            $stmt->execute(['period' => $previousPeriod]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $caPrevious = $result['ca_mensuel'] ?? 0;

            // Évolution
            $evolutionCa = 0;
            if ($caPrevious > 0) {
                $evolutionCa = round((($caMensuel - $caPrevious) / $caPrevious) * 100, 1);
            }

            // Consultants actifs
            $stmt = $db->prepare("
                SELECT COUNT(DISTINCT u.id) as count
                FROM users u
                INNER JOIN cras c ON u.id = c.userId
                WHERE u.status = 'active'
                AND u.role IN ('consultant', 'employee', 'user')
                AND c.period = :period
                AND c.type = 1
            ");
            $stmt->execute(['period' => $period]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $consultantsActifs = $result['count'] ?? 0;

            // TJM moyen RÉEL
            $stmt = $db->prepare("
                SELECT AVG(u.tjm) as tjm_moyen
                FROM users u
                INNER JOIN cras c ON u.id = c.userId
                WHERE u.status = 'active'
                AND u.role IN ('consultant', 'employee', 'user')
                AND c.period = :period
                AND c.type = 1
                AND u.tjm IS NOT NULL
                AND u.tjm > 0
            ");
            $stmt->execute(['period' => $period]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $tjmMoyen = round($result['tjm_moyen'] ?? 450);

            // Taux d'occupation - calculé uniquement sur les consultants avec CRAs
            $stmt = $db->prepare("
                SELECT
                    COUNT(DISTINCT u.id) as total_consultants,
                    SUM(CASE WHEN c.type = 1 THEN 1 ELSE 0 END) as jours_travailles
                FROM users u
                INNER JOIN cras c ON u.id = c.userId AND c.period = :period
                WHERE u.status = 'active'
                AND u.role IN ('consultant', 'employee', 'user')
            ");
            $stmt->execute(['period' => $period]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            $joursOuvres = 20;
            $totalJoursPossibles = ($result['total_consultants'] ?? 1) * $joursOuvres;
            $joursEffectifs = $result['jours_travailles'] ?? 0;
            $tauxOccupation = $totalJoursPossibles > 0 ? round(($joursEffectifs / $totalJoursPossibles) * 100) : 0;

            return [
                'ca_mensuel' => round($caMensuel),
                'evolution_ca' => $evolutionCa,
                'consultants_actifs' => $consultantsActifs,
                'tjm_moyen' => $tjmMoyen,
                'taux_occupation' => $tauxOccupation
            ];
        } catch (\Exception $e) {
            error_log("Error in calculateDashboardKPIs: " . $e->getMessage());
            return [
                'ca_mensuel' => 0,
                'evolution_ca' => 0,
                'consultants_actifs' => 0,
                'tjm_moyen' => 0,
                'taux_occupation' => 0
            ];
        }
    }

    /**
     * Récupère les consultants les plus rentables
     */
    public static function getTopRentableConsultants($db, $period, $limit = 5) {
        try {
            $stmt = $db->prepare("
                SELECT
                    u.id,
                    u.first_name,
                    u.last_name,
                    COALESCE(u.position, 'Consultant') as poste,
                    COALESCE(u.tjm, 450) as tjm,
                    COALESCE(c.name, 'Non assigné') as client,
                    (COALESCE(u.tjm, 450) * 20 - COALESCE(u.salary, 45000)/12) as marge_brute
                FROM users u
                LEFT JOIN clients c ON u.assignmentId = c.id
                WHERE u.status = 'active'
                    AND u.role IN ('consultant', 'employee', 'user')
                    AND u.assignmentId IS NOT NULL
                    AND u.contractType IN ('CDI', 'Freelance')
                ORDER BY marge_brute DESC
                LIMIT ?
            ");
            $stmt->execute([$limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Récupère les consultants les moins rentables
     */
    public static function getLeastRentableConsultants($db, $period, $limit = 5) {
        try {
            $stmt = $db->prepare("
                SELECT
                    u.id, u.first_name, u.last_name,
                    COALESCE(u.position, 'Consultant') as poste,
                    COALESCE(u.tjm, 450) as tjm,
                    COALESCE(c.name, 'Non assigné') as client,
                    (COALESCE(u.tjm, 450) * 20 - COALESCE(u.salary, 45000)/12) as marge_brute
                FROM users u
                LEFT JOIN clients c ON u.assignmentId = c.id
                WHERE u.status = 'active'
                    AND u.role IN ('consultant', 'employee', 'user')
                    AND u.assignmentId IS NOT NULL
                    AND u.contractType IN ('CDI', 'Freelance')
                ORDER BY marge_brute ASC
                LIMIT ?
            ");
            $stmt->execute([$limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Récupère les consultants en intercontrat
     */
    public static function getIntercontractConsultants($db) {
        try {
            $stmt = $db->prepare("
                SELECT
                    u.id,
                    u.first_name,
                    u.last_name,
                    COALESCE(u.position, 'Consultant') as poste,
                    COALESCE(u.salary, 45000) as salaire,
                    CASE
                        WHEN u.created_at IS NOT NULL THEN DATEDIFF(NOW(), u.created_at)
                        ELSE FLOOR(RAND() * 30) + 5
                    END as jours_intercontrat,
                    COALESCE(u.salary, 45000) as cout_total,
                    ROUND(COALESCE(u.salary, 45000)/12, 2) as perte_mensuelle
                FROM users u
                WHERE u.status = 'active'
                    AND u.role IN ('consultant', 'employee', 'user')
                    AND (u.assignmentId IS NULL OR u.assignmentId = 0 OR u.assignmentId = '')
                    AND (u.contractType IS NULL OR u.contractType NOT IN ('Alternance', 'Stage', 'Apprentissage'))
                ORDER BY jours_intercontrat DESC
                LIMIT 10
            ");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Évolution du CA sur N mois
     */
    public static function getCAEvolution($db, $months = 6) {
        try {
            $data = [];
            for ($i = $months - 1; $i >= 0; $i--) {
                $period = date('Y-m', strtotime("-$i months"));
                $monthName = date('M', strtotime("-$i months"));

                $stmt = $db->prepare("
                    SELECT
                        SUM(cra_count.jours_factures * COALESCE(u.tjm, 450)) as ca_mensuel
                    FROM users u
                    LEFT JOIN (
                        SELECT userId, COUNT(DISTINCT date) as jours_factures
                        FROM cras
                        WHERE period = :period AND type = 1
                        GROUP BY userId
                    ) cra_count ON u.id = cra_count.userId
                    WHERE u.status = 'active'
                    AND u.role IN ('consultant', 'employee', 'user')
                    AND u.assignmentId IS NOT NULL
                ");
                $stmt->execute(['period' => $period]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);

                $ca = $result['ca_mensuel'] ?? 0;

                $data[] = [
                    'mois' => $monthName,
                    'ca_mensuel' => round($ca)
                ];
            }
            return $data;
        } catch (\Exception $e) {
            return [];
        }
    }

    // ============================================
    // KPIs CRA / REPORTING
    // ============================================

    /**
     * Calcule les KPIs détaillés pour le module CRA
     * @param array $consultants Liste des consultants avec leurs données
     * @return array KPIs détaillés (CA, marges, charges, primes)
     */
    public static function calculateCRAKPIs($consultants) {
        $totalCA = 0;
        $consultantSalariesMission = 0;
        $consultantSalariesBench = 0;
        $totalBonuses = 0;
        $bonusRecipients = [];
        $chargesSwiss = 0;
        $chargesFrance = 0;
        $consultantsSwiss = 0;
        $consultantsFrance = 0;

        foreach ($consultants as $consultant) {
            $jours = floatval($consultant['total_days'] ?? $consultant['jours_travailles'] ?? 0);
            $tjm = floatval($consultant['tjm']);
            $retenue = floatval($consultant['retenue'] ?? 0);
            $salaire = floatval($consultant['salaire_actuel'] ?? 4500);

            // Salaire journalier
            $salaireJournalier = $salaire / 20;

            // Déterminer le pays (Gabriella en France, autres en Suisse)
            $isInFrance = (strtolower($consultant['first_name']) == 'gabriella');

            if ($isInFrance) {
                $consultantsFrance++;
                $chargesFrance += $salaire * self::CHARGES_FRANCE;
            } else {
                $consultantsSwiss++;
                $chargesSwiss += $salaire * self::CHARGES_SUISSE_TOTAL;
            }

            // CA et salaires
            if ($consultant['client_id'] > 0 && $consultant['client_id'] != 7 && $jours > 0) {
                // En mission
                $caConsultant = ($jours * $tjm) - $retenue;
                $totalCA += $caConsultant;
                $consultantSalariesMission += $salaireJournalier * $jours;
            } else if ($consultant['client_id'] == 7 || $consultant['client_id'] == 0) {
                // En intercontrat/bench
                $consultantSalariesBench += $salaire;
            }

            // Primes d'assiduité
            $bonusAmount = 0;
            if ($jours >= 20) $bonusAmount = 200;
            else if ($jours >= 19) $bonusAmount = 150;
            else if ($jours >= 18) $bonusAmount = 100;

            if ($bonusAmount > 0) {
                $totalBonuses += $bonusAmount;
                $bonusRecipients[] = [
                    'name' => $consultant['first_name'] . ' ' . $consultant['last_name'],
                    'amount' => $bonusAmount,
                    'color' => $bonusAmount === 200 ? 'green' : ($bonusAmount === 150 ? 'yellow' : 'orange')
                ];
            }
        }

        $totalCharges = $chargesSwiss + $chargesFrance;
        $marge = $totalCA - $consultantSalariesMission - $consultantSalariesBench - $totalCharges - $totalBonuses;

        return [
            'totalCA' => $totalCA,
            'consultantSalariesMission' => $consultantSalariesMission,
            'consultantSalariesBench' => $consultantSalariesBench,
            'totalBonuses' => $totalBonuses,
            'totalCharges' => $totalCharges,
            'totalSalariesAll' => $consultantSalariesMission + $consultantSalariesBench,
            'marge' => $marge,
            'bonusRecipients' => $bonusRecipients,
            'chargesSwiss' => $chargesSwiss,
            'chargesFrance' => $chargesFrance,
            'consultantsSwiss' => $consultantsSwiss,
            'consultantsFrance' => $consultantsFrance
        ];
    }

    /**
     * Calcule les masses salariales
     * @param PDO $db Connexion base de données
     * @return array Masses salariales détaillées
     */
    public static function getMassesSalariales($db) {
        try {
            // Masse salariale des consultants en mission (exclut les freelances)
            $stmt = $db->prepare("
                SELECT SUM(COALESCE(salary, 4500)) as masse_mission
                FROM users
                WHERE (role = 'consultant' OR role = 'employee')
                AND assignmentId IS NOT NULL
                AND (status = 'active' OR status IS NULL)
                AND COALESCE(contractType, 'CDI') != 'Freelance'
            ");
            $stmt->execute();
            $masseMission = $stmt->fetch(PDO::FETCH_ASSOC)['masse_mission'] ?? 0;

            // Masse salariale du staff
            $stmt = $db->prepare("
                SELECT SUM(COALESCE(salary, 4500)) as masse_staff
                FROM users
                WHERE role IN ('admin', 'manager', 'staff', 'rh', 'comptable')
                AND (status = 'active' OR status IS NULL)
            ");
            $stmt->execute();
            $masseStaff = $stmt->fetch(PDO::FETCH_ASSOC)['masse_staff'] ?? 0;

            // Masse salariale bench
            $stmt = $db->prepare("
                SELECT SUM(COALESCE(salary, 4500)) as masse_bench
                FROM users
                WHERE (role = 'consultant' OR role = 'employee')
                AND (assignmentId IS NULL OR assignmentId = 0)
                AND (status = 'active' OR status IS NULL)
                AND COALESCE(contractType, 'CDI') != 'Freelance'
            ");
            $stmt->execute();
            $masseBench = $stmt->fetch(PDO::FETCH_ASSOC)['masse_bench'] ?? 0;

            // Charges totales
            $stmt = $db->prepare("
                SELECT
                    SUM(
                        CASE
                            WHEN COALESCE(contractType, 'CDI') = 'Freelance' THEN 0
                            WHEN COALESCE(country, 'CH') = 'FR' THEN COALESCE(salary, 4500) * " . self::CHARGES_FRANCE . "
                            ELSE COALESCE(salary, 4500) * " . self::CHARGES_SUISSE_TOTAL . "
                        END
                    ) as charges_totales
                FROM users
                WHERE (status = 'active' OR status IS NULL)
            ");
            $stmt->execute();
            $chargesTotales = $stmt->fetch(PDO::FETCH_ASSOC)['charges_totales'] ?? 0;

            $masseTotale = $masseMission + $masseStaff + $masseBench;

            return [
                'masse_mission' => $masseMission,
                'masse_staff' => $masseStaff,
                'masse_bench' => $masseBench,
                'masse_totale' => $masseTotale,
                'charges_totales' => $chargesTotales,
                'cout_total' => $masseTotale + $chargesTotales
            ];
        } catch (\Exception $e) {
            error_log("Error in getMassesSalariales: " . $e->getMessage());
            return [
                'masse_mission' => 0,
                'masse_staff' => 0,
                'masse_bench' => 0,
                'masse_totale' => 0,
                'charges_totales' => 0,
                'cout_total' => 0
            ];
        }
    }

    /**
     * Calcule les primes d'assiduité pour un consultant
     * @param int $joursFactures Nombre de jours facturés
     * @return int Montant de la prime
     */
    public static function calculateBonusAmount($joursFactures) {
        if ($joursFactures >= 20) return 200;
        if ($joursFactures >= 19) return 150;
        if ($joursFactures >= 18) return 100;
        return 0;
    }

    /**
     * Calcule les charges sociales pour un consultant
     * @param float $salaire Salaire mensuel
     * @param string $pays Pays (CH/FR)
     * @param string $contractType Type de contrat
     * @return array [charges, charges_type]
     */
    public static function calculateCharges($salaire, $pays = 'CH', $contractType = 'CDI') {
        // Les freelances n'ont pas de charges
        if ($contractType === 'Freelance') {
            return [
                'charges' => 0,
                'charges_type' => 'Freelance (pas de charges)'
            ];
        }

        if ($pays === 'FR') {
            return [
                'charges' => $salaire * self::CHARGES_FRANCE,
                'charges_type' => 'Charges sociales FR'
            ];
        }

        // Suisse
        return [
            'charges' => $salaire * self::CHARGES_SUISSE_TOTAL,
            'charges_type' => 'AVS/LPP/AC'
        ];
    }
}