<?php
namespace App\Controllers;

use App\Models\PrimeModel;
use App\Models\UserModel;

class PrimesController {
    private $primeModel;
    private $userModel;

    public function __construct() {
        $this->primeModel = new PrimeModel();
        $this->userModel = new UserModel();
    }

    // Liste toutes les primes
    public function list() {
        try {
            $userRole = $_SESSION['role'] ?? 'employee';
            $userId = $_SESSION['user_id'] ?? null;

            if ($userRole === 'admin' || $userRole === 'hr') {
                // Admin et RH voient toutes les primes
                $primes = $this->primeModel->getAllPrimes();
            } else {
                // Les employés ne voient que leurs primes
                $primes = $this->primeModel->getUserPrimes($userId);
            }

            $this->sendResponse(true, ['primes' => $primes]);
        } catch (\Exception $e) {
            $this->sendResponse(false, null, 'Erreur lors de la récupération des primes: ' . $e->getMessage());
        }
    }

    // Créer une nouvelle prime (admin/RH uniquement)
    public function create() {
        try {
            $userRole = $_SESSION['role'] ?? 'employee';

            if ($userRole !== 'admin' && $userRole !== 'hr') {
                $this->sendResponse(false, null, 'Accès non autorisé');
                return;
            }

            $data = [
                'user_id' => $_POST['user_id'] ?? null,
                'type' => $_POST['type'] ?? '',
                'amount' => $_POST['amount'] ?? 0,
                'period' => $_POST['period'] ?? date('Y-m'),
                'description' => $_POST['description'] ?? '',
                'status' => 'pending'
            ];

            $id = $this->primeModel->createPrime($data);

            $this->sendResponse(true, ['id' => $id, 'message' => 'Prime créée avec succès']);
        } catch (\Exception $e) {
            $this->sendResponse(false, null, 'Erreur lors de la création: ' . $e->getMessage());
        }
    }

    // Mettre à jour une prime
    public function update() {
        try {
            $userRole = $_SESSION['role'] ?? 'employee';

            if ($userRole !== 'admin' && $userRole !== 'hr') {
                $this->sendResponse(false, null, 'Accès non autorisé');
                return;
            }

            $id = $_POST['id'] ?? null;
            $data = [
                'user_id' => $_POST['user_id'] ?? null,
                'type' => $_POST['type'] ?? '',
                'amount' => $_POST['amount'] ?? 0,
                'period' => $_POST['period'] ?? '',
                'description' => $_POST['description'] ?? '',
                'status' => $_POST['status'] ?? 'pending'
            ];

            $this->primeModel->updatePrime($id, $data);

            $this->sendResponse(true, ['message' => 'Prime mise à jour']);
        } catch (\Exception $e) {
            $this->sendResponse(false, null, 'Erreur lors de la mise à jour: ' . $e->getMessage());
        }
    }

    // Approuver une prime
    public function approve() {
        try {
            $userRole = $_SESSION['role'] ?? 'employee';

            if ($userRole !== 'admin' && $userRole !== 'hr') {
                $this->sendResponse(false, null, 'Accès non autorisé');
                return;
            }

            $id = $_POST['id'] ?? null;
            $approverId = $_SESSION['user_id'] ?? null;

            $this->primeModel->approvePrime($id, $approverId);

            $this->sendResponse(true, ['message' => 'Prime approuvée']);
        } catch (\Exception $e) {
            $this->sendResponse(false, null, 'Erreur lors de l\'approbation: ' . $e->getMessage());
        }
    }

    // Rejeter une prime
    public function reject() {
        try {
            $userRole = $_SESSION['role'] ?? 'employee';

            if ($userRole !== 'admin' && $userRole !== 'hr') {
                $this->sendResponse(false, null, 'Accès non autorisé');
                return;
            }

            $id = $_POST['id'] ?? null;

            $this->primeModel->rejectPrime($id);

            $this->sendResponse(true, ['message' => 'Prime rejetée']);
        } catch (\Exception $e) {
            $this->sendResponse(false, null, 'Erreur lors du rejet: ' . $e->getMessage());
        }
    }

    // Marquer une prime comme payée
    public function markAsPaid() {
        try {
            $userRole = $_SESSION['role'] ?? 'employee';

            if ($userRole !== 'admin' && $userRole !== 'hr') {
                $this->sendResponse(false, null, 'Accès non autorisé');
                return;
            }

            $id = $_POST['id'] ?? null;

            $this->primeModel->markAsPaid($id);

            $this->sendResponse(true, ['message' => 'Prime marquée comme payée']);
        } catch (\Exception $e) {
            $this->sendResponse(false, null, 'Erreur: ' . $e->getMessage());
        }
    }

    // Supprimer une prime
    public function delete() {
        try {
            $userRole = $_SESSION['role'] ?? 'employee';

            if ($userRole !== 'admin' && $userRole !== 'hr') {
                $this->sendResponse(false, null, 'Accès non autorisé');
                return;
            }

            $id = $_POST['id'] ?? null;

            $this->primeModel->deletePrime($id);

            $this->sendResponse(true, ['message' => 'Prime supprimée']);
        } catch (\Exception $e) {
            $this->sendResponse(false, null, 'Erreur lors de la suppression: ' . $e->getMessage());
        }
    }

    // Obtenir les statistiques
    public function stats() {
        try {
            $userRole = $_SESSION['role'] ?? 'employee';
            $userId = $_SESSION['user_id'] ?? null;

            if ($userRole === 'admin' || $userRole === 'hr') {
                $stats = $this->primeModel->getGlobalStats();
            } else {
                $stats = $this->primeModel->getUserStats($userId);
            }

            $this->sendResponse(true, $stats);
        } catch (\Exception $e) {
            $this->sendResponse(false, null, 'Erreur: ' . $e->getMessage());
        }
    }

    private function sendResponse($success, $data = null, $error = null) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => $success,
            'data' => $data,
            'error' => $error
        ]);
        exit;
    }
}