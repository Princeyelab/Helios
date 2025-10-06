<?php

namespace Models;

use PDO;

class Invoice
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findAll($limit = null, $offset = 0)
    {
        $sql = "SELECT * FROM invoices ORDER BY created_at DESC";
        if ($limit) {
            $sql .= " LIMIT ? OFFSET ?";
        }
        $stmt = $this->db->prepare($sql);
        if ($limit) {
            $stmt->execute([$limit, $offset]);
        } else {
            $stmt->execute();
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM invoices WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("
            INSERT INTO invoices (invoice_number, client_id, period, amount_ht, tva_rate, tva_amount, amount_ttc, status, due_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['invoice_number'] ?? null,
            $data['client_id'] ?? null,
            $data['period'] ?? null,
            $data['amount_ht'] ?? null,
            $data['tva_rate'] ?? null,
            $data['tva_amount'] ?? null,
            $data['amount_ttc'] ?? null,
            $data['status'] ?? null,
            $data['due_date'] ?? null
        ]);
        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $sql = "UPDATE invoices SET ";
        $params = [];
        $setParts = [];

        foreach (['invoice_number', 'client_id', 'period', 'amount_ht', 'tva_rate', 'tva_amount', 'amount_ttc', 'status', 'due_date'] as $field) {
            if (isset($data[$field])) {
                $setParts[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($setParts)) return false;

        $sql .= implode(', ', $setParts) . " WHERE id = ?";
        $params[] = $id;

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM invoices WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
