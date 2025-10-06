<?php

namespace Controllers;

use Models\Article;

class ArticleController
{
    private $model;

    public function __construct($db)
    {
        $this->model = new Article($db);
    }

    public function list()
    {
        $articles = $this->model->findAll();
        return ['success' => true, 'articles' => $articles];
    }

    public function get($id)
    {
        $article = $this->model->findById($id);
        if (!$article) {
            return ['success' => false, 'error' => 'Article non trouvé'];
        }
        return ['success' => true, 'article' => $article];
    }

    public function create($data)
    {
        // Vérification des droits
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        $data['author_id'] = $_SESSION['user_id'];
        $id = $this->model->create($data);
        return ['success' => true, 'message' => 'Article créé', 'id' => $id];
    }

    public function update($id, $data)
    {
        // Vérification des droits
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'manager') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        if ($this->model->update($id, $data)) {
            return ['success' => true, 'message' => 'Article mis à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function delete($id)
    {
        // Vérification des droits
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        if ($this->model->delete($id)) {
            return ['success' => true, 'message' => 'Article supprimé'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la suppression'];
    }

    public function getCategories()
    {
        $categories = $this->model->getCategories();
        return ['success' => true, 'categories' => $categories];
    }
}