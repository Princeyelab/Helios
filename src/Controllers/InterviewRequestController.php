<?php

namespace Controllers;

use Models\InterviewRequest;

class InterviewRequestController
{
    private $model;

    public function __construct($db)
    {
        $this->model = new InterviewRequest($db);
    }

    public function list()
    {
        $items = $this->model->findAll();
        return ['success' => true, 'data' => $items];
    }

    public function get($id)
    {
        $item = $this->model->findById($id);
        if (!$item) {
            return ['success' => false, 'error' => 'Non trouvé'];
        }
        return ['success' => true, 'data' => $item];
    }

    public function create($data)
    {
        // Validation basique
        if (empty($data)) {
            return ['success' => false, 'error' => 'Données manquantes'];
        }

        $id = $this->model->create($data);
        return ['success' => true, 'message' => 'Créé avec succès', 'id' => $id];
    }

    public function update($id, $data)
    {
        if ($this->model->update($id, $data)) {
            return ['success' => true, 'message' => 'Mis à jour avec succès'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function delete($id)
    {
        // Vérification des droits (à adapter)
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        if ($this->model->delete($id)) {
            return ['success' => true, 'message' => 'Supprimé avec succès'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la suppression'];
    }
}
