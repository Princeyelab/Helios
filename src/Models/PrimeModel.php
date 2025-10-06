<?php
namespace App\Models;

use PDO;

class PrimeModel {
    private $db;

    public function __construct() {
        $this->db = \Database::getInstance()->getConnection();
    }

    // Récupérer toutes les primes avec infos utilisateur
    public function getAllPrimes() {
        $sql = "SELECT p.*,
                u.first_name, u.last_name, u.email,
                a.first_name as approver_first_name, a.last_name as approver_last_name
                FROM primes p
                LEFT JOIN users u ON p.user_id = u.id
                LEFT JOIN users a ON p.approved_by = a.id
                ORDER BY p.created_at DESC";

        $stmt = $this->db->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Récupérer les primes d'un utilisateur
    public function getUserPrimes($userId) {
        $sql = "SELECT p.*,
                a.first_name as approver_first_name, a.last_name as approver_last_name
                FROM primes p
                LEFT JOIN users a ON p.approved_by = a.id
                WHERE p.user_id = :user_id
                ORDER BY p.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Créer une prime
    public function createPrime($data) {
        $sql = "INSERT INTO primes (user_id, type, amount, period, description, status)
                VALUES (:user_id, :type, :amount, :period, :description, :status)";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($data);
        return $this->db->lastInsertId();
    }

    // Mettre à jour une prime
    public function updatePrime($id, $data) {
        $sql = "UPDATE primes
                SET user_id = :user_id,
                    type = :type,
                    amount = :amount,
                    period = :period,
                    description = :description,
                    status = :status
                WHERE id = :id";

        $data['id'] = $id;
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($data);
    }

    // Approuver une prime
    public function approvePrime($id, $approverId) {
        $sql = "UPDATE primes
                SET status = 'approved',
                    approved_by = :approver_id,
                    approved_date = NOW()
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'id' => $id,
            'approver_id' => $approverId
        ]);
    }

    // Rejeter une prime
    public function rejectPrime($id) {
        $sql = "UPDATE primes SET status = 'rejected' WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute(['id' => $id]);
    }

    // Marquer comme payée
    public function markAsPaid($id) {
        $sql = "UPDATE primes
                SET status = 'paid',
                    paid_date = NOW()
                WHERE id = :id AND status = 'approved'";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute(['id' => $id]);
    }

    // Supprimer une prime
    public function deletePrime($id) {
        $sql = "DELETE FROM primes WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute(['id' => $id]);
    }

    // Statistiques globales
    public function getGlobalStats() {
        $stats = [];

        // Total des primes
        $sql = "SELECT
                COUNT(*) as total,
                SUM(amount) as total_amount,
                AVG(amount) as avg_amount
                FROM primes";
        $stats['global'] = $this->db->query($sql)->fetch(PDO::FETCH_ASSOC);

        // Par statut
        $sql = "SELECT status, COUNT(*) as count, SUM(amount) as total
                FROM primes
                GROUP BY status";
        $stats['by_status'] = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        // Par type
        $sql = "SELECT type, COUNT(*) as count, SUM(amount) as total
                FROM primes
                GROUP BY type";
        $stats['by_type'] = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        // Ce mois-ci
        $sql = "SELECT COUNT(*) as count, SUM(amount) as total
                FROM primes
                WHERE MONTH(created_at) = MONTH(CURRENT_DATE())
                AND YEAR(created_at) = YEAR(CURRENT_DATE())";
        $stats['this_month'] = $this->db->query($sql)->fetch(PDO::FETCH_ASSOC);

        return $stats;
    }

    // Statistiques utilisateur
    public function getUserStats($userId) {
        $stats = [];

        // Total des primes de l'utilisateur
        $sql = "SELECT
                COUNT(*) as total,
                SUM(amount) as total_amount,
                AVG(amount) as avg_amount
                FROM primes
                WHERE user_id = :user_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['user_id' => $userId]);
        $stats['global'] = $stmt->fetch(PDO::FETCH_ASSOC);

        // Par statut
        $sql = "SELECT status, COUNT(*) as count, SUM(amount) as total
                FROM primes
                WHERE user_id = :user_id
                GROUP BY status";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['user_id' => $userId]);
        $stats['by_status'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $stats;
    }
}