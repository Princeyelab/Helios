<?php

namespace Controllers;

use Models\Client;

class ClientController
{
    private $model;

    public function __construct($db)
    {
        $this->model = new Client($db);
    }

    public function list()
    {
        $clients = $this->model->findAll();
        return ['success' => true, 'clients' => $clients];
    }

    public function get($id)
    {
        $client = $this->model->findById($id);
        if (!$client) {
            return ['success' => false, 'error' => 'Client non trouvé'];
        }

        $client['consultants'] = $this->model->getConsultants($id);
        return ['success' => true, 'client' => $client];
    }

    public function create($data)
    {
        // Vérifier les droits
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        // Vérifier si le nom existe déjà
        if ($this->model->findByName($data['name'] ?? '')) {
            return ['success' => false, 'error' => 'Un client avec ce nom existe déjà'];
        }

        if (empty($data['name'])) {
            return ['success' => false, 'error' => 'Le nom du client est requis'];
        }

        $id = $this->model->create($data);
        return ['success' => true, 'message' => 'Client créé', 'id' => $id];
    }

    public function update($id, $data)
    {
        // Vérifier les droits
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        // Si le nom est modifié, vérifier qu'il n'existe pas
        if (isset($data['name'])) {
            $existing = $this->model->findByName($data['name']);
            if ($existing && $existing['id'] != $id) {
                return ['success' => false, 'error' => 'Un client avec ce nom existe déjà'];
            }
        }

        if ($this->model->update($id, $data)) {
            return ['success' => true, 'message' => 'Client mis à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function delete($id)
    {
        // Vérifier les droits
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        // Vérifier qu'il n'y a pas de consultants
        if ($this->model->hasConsultants($id)) {
            return ['success' => false, 'error' => 'Impossible de supprimer un client avec des consultants'];
        }

        if ($this->model->delete($id)) {
            return ['success' => true, 'message' => 'Client supprimé'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la suppression'];
    }

    public function consultants($id)
    {
        $consultants = $this->model->getConsultants($id);
        return ['success' => true, 'consultants' => $consultants];
    }

    public function stats()
    {
        // Obtenir le client le plus rentable et le TJM moyen depuis les CRAs
        $mostProfitable = $this->model->getMostProfitableClient();
        $avgTjm = $this->model->getAverageTjmFromCRA();

        return [
            'success' => true,
            'mostProfitableClient' => $mostProfitable,
            'avgTjm' => $avgTjm
        ];
    }
}