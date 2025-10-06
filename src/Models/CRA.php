<?php

namespace Models;

use PDO;

class CRA
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function getConsultantsWithCRA($period)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT
                    u.id, u.first_name, u.last_name, u.email,
                    COALESCE(u.tjm, 450) as tjm,
                    COALESCE(u.salary, 4500) as salaire_actuel,
                    COALESCE(u.position, 'Consultant') as position,
                    COALESCE(u.assignmentId, 0) as client_id,
                    COALESCE(c.name, 'Non assigné') as client_name,
                    '' as consultant_reference,
                    COALESCE(u.projet, '') as projet,
                    COALESCE(ret.days, cra_sum.jours_travailles, 0) as total_days,
                    COALESCE(ret.amount, 0) as retenue,
                    COALESCE(u.salary, 4500) as salary,
                    COALESCE(u.country, 'CH') as country,
                    COALESCE(u.avs_rate, 5.30) as avs_rate,
                    COALESCE(u.lpp_rate, 7.80) as lpp_rate,
                    COALESCE(u.contractType, 'CDI') as contractType
                FROM users u
                LEFT JOIN consultant_retenues ret ON u.id = ret.consultant_id AND ret.period = ?
                LEFT JOIN (
                    SELECT userId as user_id, COUNT(DISTINCT date) as jours_travailles
                    FROM cras
                    WHERE period = ? AND type = 1
                    GROUP BY userId
                ) cra_sum ON u.id = cra_sum.user_id
                LEFT JOIN clients c ON u.assignmentId = c.id
                WHERE (u.status = 'active' OR u.status IS NULL)
                    AND (u.role = 'consultant' OR u.role = 'employee' OR u.role = 'user')
                    AND u.assignmentId IS NOT NULL
                    AND u.contractType IN ('CDI', 'Freelance')
                ORDER BY u.last_name, u.first_name
            ");
            $stmt->execute([$period, $period]);
            $consultants = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Calculer les charges pour chaque consultant
            foreach ($consultants as &$consultant) {
                $salaire = $consultant['salary'];

                // Les freelances n'ont pas de charges, seulement un markup
                if ($consultant['contractType'] === 'Freelance') {
                    $consultant['charges'] = 0;
                    $consultant['charges_type'] = 'Freelance (pas de charges)';
                    // Le markup sera géré dans le calcul du CA (tjm * jours)
                } elseif ($consultant['country'] === 'FR') {
                    // Charges françaises (environ 42% du salaire brut)
                    $consultant['charges'] = $salaire * 0.42;
                    $consultant['charges_type'] = 'Charges sociales FR';
                } else {
                    // Charges suisses (AVS + LPP)
                    $avs = $salaire * ($consultant['avs_rate'] / 100);
                    $lpp = $salaire * ($consultant['lpp_rate'] / 100);
                    $consultant['charges'] = $avs + $lpp;
                    $consultant['charges_type'] = 'AVS/LPP';
                }
            }

            return $consultants;
        } catch (\Exception $e) {
            error_log("Error in getConsultantsWithCRA: " . $e->getMessage());
            return [];
        }
    }

    public function getUserCRA($userId, $period)
    {
        $stmt = $this->db->prepare("
            SELECT date, type, description
            FROM cras
            WHERE userId = ? AND period = ?
            ORDER BY date
        ");
        $stmt->execute([$userId, $period]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserCRAs($userId, $period)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT date, type, description
                FROM cras
                WHERE userId = ? AND period = ?
                ORDER BY date
            ");
            $stmt->execute([$userId, $period]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return [];
        }
    }


    public function updateConsultantClient($consultantId, $clientId)
    {
        $stmt = $this->db->prepare("UPDATE users SET assignmentId = ? WHERE id = ?");
        $stmt->execute([$clientId, $consultantId]);
    }

    public function updateConsultantTJM($consultantId, $tjm)
    {
        $stmt = $this->db->prepare("UPDATE users SET tjm = ? WHERE id = ?");
        $stmt->execute([$tjm, $consultantId]);
    }

    public function updateConsultantDays($consultantId, $period, $days)
    {
        // D'abord essayer de mettre à jour
        $stmt = $this->db->prepare("
            UPDATE consultant_retenues
            SET days = ?
            WHERE consultant_id = ? AND period = ?
        ");
        $stmt->execute([$days, $consultantId, $period]);

        // Si aucune ligne affectée, faire un INSERT
        if ($stmt->rowCount() === 0) {
            $stmt = $this->db->prepare("
                INSERT INTO consultant_retenues (consultant_id, period, amount, days)
                VALUES (?, ?, 0, ?)
            ");
            $stmt->execute([$consultantId, $period, $days]);
        }
    }

    public function updateConsultantRetenue($consultantId, $period, $amount)
    {
        // D'abord essayer de mettre à jour
        $stmt = $this->db->prepare("
            UPDATE consultant_retenues
            SET amount = ?
            WHERE consultant_id = ? AND period = ?
        ");
        $stmt->execute([$amount, $consultantId, $period]);

        // Si aucune ligne affectée, faire un INSERT
        if ($stmt->rowCount() === 0) {
            $stmt = $this->db->prepare("
                INSERT INTO consultant_retenues (consultant_id, period, amount, days)
                VALUES (?, ?, ?, 0)
            ");
            $stmt->execute([$consultantId, $period, $amount]);
        }
    }

    public function getInvoiceData($consultantId, $period)
    {
        try {
            $stmt = $this->db->prepare("
                SELECT
                    u.*,
                    c.name as client_name,
                    c.address as client_address,
                    c.email as client_email,
                    c.tva as client_tva,
                    '' as consultant_reference,
                    u.projet,
                    (SELECT SUM(CASE WHEN type < 3 THEN type ELSE 0 END)
                     FROM cras
                     WHERE userId = u.id AND period = ?) as total_days,
                    COALESCE(ret.amount, 0) as retenue
                FROM users u
                LEFT JOIN clients c ON u.assignmentId = c.id
                LEFT JOIN consultant_retenues ret ON u.id = ret.consultant_id AND ret.period = ?
                WHERE u.id = ?
            ");
            $stmt->execute([$period, $period, $consultantId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function fillAllWorkingDays($period, $days = 18)
    {
        try {
            // Récupérer tous les consultants actifs
            $stmt = $this->db->prepare("
                SELECT id FROM users
                WHERE (role = 'consultant' OR role = 'employee' OR role = 'user')
                AND (status = 'active' OR status IS NULL)
            ");
            $stmt->execute();
            $consultants = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $updated = 0;
            foreach ($consultants as $consultant) {
                $this->updateConsultantDays($consultant['id'], $period, $days);
                $updated++;
            }

            return $updated;
        } catch (\Exception $e) {
            return 0;
        }
    }


    public function updateWorkingDays($consultantId, $days, $period)
    {
        // Simplement appeler updateConsultantDays pour mettre à jour la colonne days
        $this->updateConsultantDays($consultantId, $period, $days);
        return true;
    }


    public function saveCRA($userId, $date, $type, $period, $description = '')
    {
        // Vérifier si une entrée existe
        $stmt = $this->db->prepare("SELECT id FROM cras WHERE userId = ? AND date = ?");
        $stmt->execute([$userId, $date]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($type == 0) {
            // Supprimer si type = 0
            if ($existing) {
                $stmt = $this->db->prepare("DELETE FROM cras WHERE id = ?");
                $stmt->execute([$existing['id']]);
            }
        } else {
            if ($existing) {
                // Mettre à jour
                $stmt = $this->db->prepare("UPDATE cras SET type = ?, description = ? WHERE id = ?");
                $stmt->execute([$type, $description, $existing['id']]);
            } else {
                // Créer
                $stmt = $this->db->prepare("
                    INSERT INTO cras (userId, period, date, type, description)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$userId, $period, $date, $type, $description]);
            }
        }

        return true;
    }

    public function updateTJM($consultantId, $tjm)
    {
        $stmt = $this->db->prepare("UPDATE users SET tjm = ? WHERE id = ?");
        return $stmt->execute([$tjm, $consultantId]);
    }

    public function updateRetenue($consultantId, $retenue, $period)
    {
        // Vérifier si une retenue existe
        $stmt = $this->db->prepare("SELECT id FROM consultant_retenues WHERE consultant_id = ? AND period = ?");
        $stmt->execute([$consultantId, $period]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $stmt = $this->db->prepare("UPDATE consultant_retenues SET amount = ? WHERE consultant_id = ? AND period = ?");
            $stmt->execute([$retenue, $consultantId, $period]);
        } else {
            $stmt = $this->db->prepare("INSERT INTO consultant_retenues (consultant_id, period, amount) VALUES (?, ?, ?)");
            $stmt->execute([$consultantId, $period, $retenue]);
        }

        return true;
    }

    public function updateReference($consultantId, $reference)
    {
        $stmt = $this->db->prepare("UPDATE users SET consultant_reference = ? WHERE id = ?");
        return $stmt->execute([$reference, $consultantId]);
    }

    public function updateProject($consultantId, $project)
    {
        $stmt = $this->db->prepare("UPDATE users SET projet = ? WHERE id = ?");
        return $stmt->execute([$project, $consultantId]);
    }

    public function updateSalary($consultantId, $salary)
    {
        $stmt = $this->db->prepare("UPDATE users SET salary = ? WHERE id = ?");
        return $stmt->execute([$salary, $consultantId]);
    }

    public function getMassesSalariales()
    {
        try {
            // Masse salariale des consultants en mission (exclut les freelances)
            $stmt = $this->db->prepare("
                SELECT SUM(COALESCE(salary, 4500)) as masse_mission
                FROM users
                WHERE (role = 'consultant' OR role = 'employee')
                AND assignmentId IS NOT NULL
                AND (status = 'active' OR status IS NULL)
                AND COALESCE(contractType, 'CDI') != 'Freelance'
            ");
            $stmt->execute();
            $masseMission = $stmt->fetch(PDO::FETCH_ASSOC)['masse_mission'] ?? 0;

            // Masse salariale du staff (admin et autres)
            $stmt = $this->db->prepare("
                SELECT SUM(COALESCE(salary, 4500)) as masse_staff
                FROM users
                WHERE role IN ('admin', 'manager', 'staff', 'rh', 'comptable')
                AND (status = 'active' OR status IS NULL)
            ");
            $stmt->execute();
            $masseStaff = $stmt->fetch(PDO::FETCH_ASSOC)['masse_staff'] ?? 0;

            // Masse salariale bench (consultants sans mission, exclut les freelances)
            $stmt = $this->db->prepare("
                SELECT SUM(COALESCE(salary, 4500)) as masse_bench
                FROM users
                WHERE (role = 'consultant' OR role = 'employee')
                AND (assignmentId IS NULL OR assignmentId = 0)
                AND (status = 'active' OR status IS NULL)
                AND COALESCE(contractType, 'CDI') != 'Freelance'
            ");
            $stmt->execute();
            $masseBench = $stmt->fetch(PDO::FETCH_ASSOC)['masse_bench'] ?? 0;

            // Calculer les charges totales pour tous les employés (exclut les freelances)
            $stmt = $this->db->prepare("
                SELECT
                    SUM(
                        CASE
                            WHEN COALESCE(contractType, 'CDI') = 'Freelance' THEN 0
                            WHEN COALESCE(country, 'CH') = 'FR' THEN COALESCE(salary, 4500) * 0.42
                            ELSE COALESCE(salary, 4500) * (COALESCE(avs_rate, 5.30) + COALESCE(lpp_rate, 7.80)) / 100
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
}