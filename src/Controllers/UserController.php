<?php

namespace Controllers;

use Models\User;
use Services\FinancialService;

class UserController
{
    private $model;

    public function __construct($db)
    {
        $this->model = new User($db);
    }

    public function list($params = [])
    {
        // Paramètres de pagination
        $page = intval($params['page'] ?? $_GET['page'] ?? 1);
        $limit = intval($params['limit'] ?? $_GET['limit'] ?? 50);
        $search = $params['search'] ?? $_GET['search'] ?? '';
        $filterRole = $params['role'] ?? $_GET['role'] ?? '';
        $filterClient = $params['client'] ?? $_GET['client'] ?? '';
        $filterStatus = $params['status'] ?? $_GET['status'] ?? '';

        // Paramètres de tri
        $sortBy = $params['sortBy'] ?? $_GET['sortBy'] ?? '';
        $sortOrder = $params['sortOrder'] ?? $_GET['sortOrder'] ?? '';

        // Pagination forcée pour éviter la surcharge mémoire
        if ($limit > 100) $limit = 100;
        if ($page < 1) $page = 1;

        $offset = ($page - 1) * $limit;

        // Récupérer les utilisateurs avec pagination et tri
        $result = $this->model->findAllPaginated($offset, $limit, $search, $filterRole, $filterClient, $filterStatus, $sortBy, $sortOrder);
        $users = $result['users'];
        $total = $result['total'];

        // Ajouter les calculs financiers pour chaque utilisateur
        foreach ($users as &$user) {
            if (isset($user['salary']) && isset($user['tjm'])) {
                $pays = $user['country'] ?? 'Suisse';
                $salaire = floatval($user['salary']);
                $tjm = floatval($user['tjm']);

                // Utiliser le service financier pour les calculs
                $user['cout_employeur_mensuel'] = FinancialService::getCoutEmployeurMensuel($salaire, $pays);
                $user['cout_employeur_journalier'] = FinancialService::getCoutEmployeurJournalier($salaire, $pays);
                $user['marge_mensuelle'] = FinancialService::getMargeMensuelle($tjm, $salaire, $pays);
                $user['taux_marge'] = FinancialService::getTauxMarge($tjm, $salaire, $pays);
                $user['charges_rate'] = FinancialService::getTauxCharges($pays) * 100; // en pourcentage
                $user['drapeau'] = FinancialService::getDrapeau($pays);
            }
        }

        return [
            'success' => true,
            'users' => $users,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'totalPages' => ceil($total / $limit)
            ]
        ];
    }

    public function get($id)
    {
        $user = $this->model->findById($id);
        if (!$user) {
            return ['success' => false, 'error' => 'Utilisateur non trouvé'];
        }
        return ['success' => true, 'user' => $user];
    }

    public function create($data)
    {
        // Validations des champs requis
        if (empty($data['first_name']) || empty($data['last_name'])) {
            return ['success' => false, 'error' => 'Le prénom et le nom sont requis'];
        }

        if (empty($data['email'])) {
            return ['success' => false, 'error' => 'L\'email est requis'];
        }

        if (empty($data['country'])) {
            return ['success' => false, 'error' => 'Le pays de rattachement est requis'];
        }

        // Vérifier si l'email existe déjà
        if ($this->model->findByEmail($data['email'])) {
            return ['success' => false, 'error' => 'Cet email existe déjà'];
        }

        $id = $this->model->create($data);
        return ['success' => true, 'message' => 'Utilisateur créé', 'id' => $id];
    }

    public function update($id, $data)
    {
        // Vérifier que l'utilisateur existe
        if (!$this->model->findById($id)) {
            return ['success' => false, 'error' => 'Utilisateur non trouvé'];
        }

        if ($this->model->update($id, $data)) {
            return ['success' => true, 'message' => 'Utilisateur mis à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function delete($id)
    {
        if ($id == $_SESSION['user_id']) {
            return ['success' => false, 'error' => 'Vous ne pouvez pas supprimer votre propre compte'];
        }

        // Vérifier que l'utilisateur existe
        if (!$this->model->findById($id)) {
            return ['success' => false, 'error' => 'Utilisateur non trouvé'];
        }

        if ($this->model->delete($id)) {
            return ['success' => true, 'message' => 'Utilisateur supprimé'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la suppression'];
    }

    public function stats()
    {
        $stats = $this->model->getStats();
        return ['success' => true, 'stats' => $stats];
    }

    public function login($email, $password)
    {
        $user = $this->model->authenticate($email, $password);
        if (!$user) {
            return ['success' => false, 'error' => 'Identifiants invalides'];
        }

        // Créer la session (support both firstname/lastname and first_name/last_name)
        $_SESSION['user_id'] = $user['id'];
        $firstName = $user['firstname'] ?? $user['first_name'] ?? '';
        $lastName = $user['lastname'] ?? $user['last_name'] ?? '';
        $_SESSION['user_name'] = trim($firstName . ' ' . $lastName);
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['authenticated'] = true;

        return ['success' => true, 'redirect' => '/dashboard'];
    }

    public function logout()
    {
        session_destroy();
        return ['success' => true, 'redirect' => '/login'];
    }

    public function impersonate($targetUserId)
    {
        // Vérifier que l'utilisateur actuel est admin
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès refusé. Seuls les administrateurs peuvent utiliser cette fonctionnalité.'];
        }

        // Vérifier que l'utilisateur cible existe
        $targetUser = $this->model->findById($targetUserId);
        if (!$targetUser) {
            return ['success' => false, 'error' => 'Utilisateur cible introuvable'];
        }

        // Sauvegarder les infos de l'admin original
        $_SESSION['original_admin_id'] = $_SESSION['user_id'];
        $_SESSION['original_admin_name'] = $_SESSION['user_name'];
        $_SESSION['original_admin_role'] = $_SESSION['user_role'];
        $_SESSION['original_admin_email'] = $_SESSION['user_email'];

        // Remplacer par les infos de l'utilisateur cible
        $_SESSION['user_id'] = $targetUser['id'];
        $_SESSION['user_name'] = $targetUser['first_name'] . ' ' . $targetUser['last_name'];
        $_SESSION['user_role'] = $targetUser['role'];
        $_SESSION['user_email'] = $targetUser['email'];
        $_SESSION['is_impersonating'] = true;

        return [
            'success' => true,
            'message' => 'Connexion en tant que ' . $targetUser['first_name'] . ' ' . $targetUser['last_name'],
            'redirect' => '/dashboard'
        ];
    }

    public function stopImpersonation()
    {
        // Vérifier qu'on est bien en mode impersonate
        if (!isset($_SESSION['is_impersonating']) || !$_SESSION['is_impersonating']) {
            return ['success' => false, 'error' => 'Pas en mode impersonate'];
        }

        // Restaurer les infos de l'admin original
        $_SESSION['user_id'] = $_SESSION['original_admin_id'];
        $_SESSION['user_name'] = $_SESSION['original_admin_name'];
        $_SESSION['user_role'] = $_SESSION['original_admin_role'];
        $_SESSION['user_email'] = $_SESSION['original_admin_email'];

        // Nettoyer les variables temporaires
        unset($_SESSION['original_admin_id']);
        unset($_SESSION['original_admin_name']);
        unset($_SESSION['original_admin_role']);
        unset($_SESSION['original_admin_email']);
        unset($_SESSION['is_impersonating']);

        return ['success' => true, 'message' => 'Retour au compte administrateur', 'redirect' => '/users'];
    }

    public function updateField($userId, $field, $value)
    {
        // Vérifier les permissions
        if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_id'] != $userId) {
            return ['success' => false, 'error' => 'Permissions insuffisantes'];
        }

        // Liste des champs autorisés pour l'inline editing
        $allowedFields = ['email', 'salary', 'tjm', 'assignmentId', 'role'];

        if (!in_array($field, $allowedFields)) {
            return ['success' => false, 'error' => 'Champ non autorisé'];
        }

        // Validation spécifique par champ
        if ($field === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Email invalide'];
        }

        if (($field === 'salary' || $field === 'tjm') && $value && !is_numeric($value)) {
            return ['success' => false, 'error' => 'Valeur numérique requise'];
        }

        if ($field === 'role' && !in_array($value, ['admin', 'consultant', 'user', 'employee'])) {
            return ['success' => false, 'error' => 'Rôle invalide'];
        }

        // Mettre à jour le champ
        $data = [$field => $value];

        if ($this->model->update($userId, $data)) {
            return ['success' => true, 'message' => 'Champ mis à jour'];
        }

        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }
}