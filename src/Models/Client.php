<?php

namespace Models;

use PDO;

class Client
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findAll()
    {
        $stmt = $this->db->prepare("
            SELECT c.*, COUNT(DISTINCT u.id) as consultant_count
            FROM clients c
            LEFT JOIN users u ON u.assignmentId = c.id AND u.status = 'active'
            GROUP BY c.id
            ORDER BY c.name
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById($id)
    {
        $stmt = $this->db->prepare("
            SELECT c.*, COUNT(DISTINCT u.id) as consultant_count
            FROM clients c
            LEFT JOIN users u ON u.assignmentId = c.id AND u.status = 'active'
            WHERE c.id = ?
            GROUP BY c.id
        ");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function findByName($name)
    {
        $stmt = $this->db->prepare("SELECT * FROM clients WHERE name = ?");
        $stmt->execute([$name]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO clients (name, address, email, tva, devise, commercial_name, commercial_email,
                                commercial_tel, compta_email, compta_tel, projet, reference_command, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        $stmt->execute([
            $data['name'],
            $data['address'] ?? '',
            $data['email'] ?? '',
            $data['tva'] ?? '',
            $data['devise'] ?? 'EUR',
            $data['commercial_name'] ?? '',
            $data['commercial_email'] ?? '',
            $data['commercial_tel'] ?? '',
            $data['compta_email'] ?? '',
            $data['compta_tel'] ?? '',
            $data['projet'] ?? '',
            $data['reference_command'] ?? ''
        ]);

        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $fields = [];
        $values = [];

        $allowedFields = ['name', 'address', 'email', 'tva', 'devise',
                         'commercial_name', 'commercial_email', 'commercial_tel',
                         'compta_email', 'compta_tel', 'projet', 'reference_command'];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = ?";
                $values[] = $data[$field];
            }
        }

        if (empty($fields)) {
            return false;
        }

        $values[] = $id;
        $sql = "UPDATE clients SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($values);
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM clients WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function getConsultants($id)
    {
        $stmt = $this->db->prepare("
            SELECT u.id, u.nom, u.prenom, u.email, u.tjm,
                   c.projet, u.position
            FROM users u
            LEFT JOIN clients c ON c.id = u.assignmentId
            WHERE u.assignmentId = ? AND u.status = 'active'
            ORDER BY u.nom, u.prenom
        ");
        $stmt->execute([$id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function hasConsultants($id)
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM users WHERE assignmentId = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['count'] > 0;
    }

    public function getMostProfitableClient()
    {
        // Calculer le client le plus rentable basé sur les CRAs (jours facturés * TJM)
        $stmt = $this->db->prepare("
            SELECT
                c.id,
                c.name,
                COUNT(DISTINCT u.id) as consultant_count,
                SUM(cra_data.total_days * COALESCE(u.tjm, 450)) as total_revenue
            FROM clients c
            INNER JOIN users u ON u.assignmentId = c.id
            LEFT JOIN (
                SELECT userId, COUNT(DISTINCT date) as total_days
                FROM cras
                WHERE type = 1
                GROUP BY userId
            ) cra_data ON u.id = cra_data.userId
            WHERE u.status = 'active'
            GROUP BY c.id, c.name
            ORDER BY total_revenue DESC
            LIMIT 1
        ");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getAverageTjmFromCRA()
    {
        // Calculer le TJM moyen basé sur les consultants actifs avec des CRAs
        $stmt = $this->db->prepare("
            SELECT AVG(u.tjm) as avg_tjm
            FROM users u
            INNER JOIN (
                SELECT DISTINCT userId
                FROM cras
                WHERE type = 1
            ) cra_users ON u.id = cra_users.userId
            WHERE u.status = 'active'
            AND u.assignmentId IS NOT NULL
            AND u.tjm IS NOT NULL
            AND u.tjm > 0
        ");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['avg_tjm'] ? round($result['avg_tjm']) : 0;
    }
}