<?php

namespace Controllers;

use Models\Documents;
use Helpers\PathHelper;
use PDO;

class DocumentsController
{
    private $model;
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->model = new Documents($db);
    }

    /**
     * Récupérer tous les documents et fiches de paie
     */
    public function getDocuments()
    {
        $userId = $_SESSION['user_id'] ?? 0;
        $role = $_SESSION['user_role'] ?? 'user';

        if ($role === 'admin') {
            // Admin voit tous les documents
            $documents = $this->model->getAllDocuments();
            $payslips = $this->model->getAllPayslips();
            $employees = $this->model->getAllEmployees();
        } else {
            // Utilisateur voit ses propres documents
            $documents = $this->model->getUserDocuments($userId);
            $payslips = $this->model->getUserPayslips($userId);
            $employees = [];
        }

        // Compter les non-lus
        $notifications = [
            'documents' => count(array_filter($documents, fn($d) => !$d['viewed_by_user'])),
            'payslips' => count(array_filter($payslips, fn($p) => !$p['is_viewed']))
        ];

        return [
            'success' => true,
            'documents' => $documents,
            'payslips' => $payslips,
            'employees' => $employees,
            'notifications' => $notifications
        ];
    }

    /**
     * Récupérer mes documents personnels (employé)
     */
    public function getMyDocuments()
    {
        $userId = $_SESSION['user_id'] ?? 0;

        // Récupérer les documents de l'utilisateur
        $documents = $this->model->getUserDocuments($userId);
        $payslips = $this->model->getUserPayslips($userId);

        // Marquer comme vus
        foreach ($documents as &$doc) {
            if (!$doc['viewed_by_user']) {
                $this->model->markDocumentAsViewed($doc['id'], 'user');
            }
        }

        foreach ($payslips as &$payslip) {
            if (!$payslip['is_viewed']) {
                $this->model->markPayslipAsViewed($payslip['id'], $userId);
            }
        }

        return [
            'success' => true,
            'documents' => $documents,
            'payslips' => $payslips
        ];
    }

    /**
     * Récupérer la liste des employés (admin seulement)
     */
    public function getEmployees()
    {
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'error' => 'Accès refusé'];
        }

        $employees = $this->model->getAllEmployees();
        return ['success' => true, 'employees' => $employees];
    }

    /**
     * Upload d'un document
     */
    public function uploadDocument()
    {
        if (!isset($_FILES['file'])) {
            return ['success' => false, 'message' => 'Aucun fichier envoyé'];
        }

        $file = $_FILES['file'];
        $type = $_POST['type'] ?? 'other';
        $userId = $_POST['userId'] ?? $_SESSION['user_id'];

        // Si une catégorie est spécifiée dans les données du formulaire, l'utiliser
        $category = $_POST['category'] ?? null;

        // Vérifications
        if ($file['size'] > 26214400) { // 25MB
            return ['success' => false, 'message' => 'Fichier trop volumineux (max 25MB)'];
        }

        // === DÉTECTION INTELLIGENTE DU DOCUMENT ===
        try {
            require_once __DIR__ . '/../Services/DocumentDetectionService.php';
            $detectionService = new \Services\DocumentDetectionService($this->db);

            // Analyser le document uploadé
            $analysis = $detectionService->analyzeUploadedDocument($file, $userId);

            // Si la détection est fiable, utiliser les résultats
            if ($analysis['confidence'] > 0.6) {
                $type = $analysis['type'];
                $originalName = $analysis['original_name'];
                // Si la catégorie n'était pas déjà définie, utiliser celle détectée
                if (!$category) {
                    $category = $analysis['category'];
                }

                // Vérifier les doublons
                $checksum = md5_file($file['tmp_name']);
                $duplicate = $detectionService->checkForDuplicate($userId, $category, $checksum);

                if ($duplicate) {
                    // Si c'est un doublon exact, refuser l'upload
                    if (!isset($duplicate['is_category_duplicate'])) {
                        return [
                            'success' => false,
                            'message' => "Ce document existe déjà : {$duplicate['original_name']}",
                            'duplicate_id' => $duplicate['id']
                        ];
                    }
                    // Si c'est un document de même catégorie, avertir mais permettre le remplacement
                    else if (in_array($category, ['identity', 'bank', 'social'])) {
                        // Optionnel : proposer de remplacer l'ancien
                        error_log("Remplacement potentiel de {$duplicate['original_name']} pour l'utilisateur $userId");
                    }
                }
            } else {
                // Utiliser les valeurs par défaut si détection peu fiable
                // Si pas de catégorie définie depuis le formulaire, la déduire du type
                if (!$category) {
                    $category = $this->getCategoryFromType($type);
                }
                $originalName = $this->getDescriptiveName($category ?? $type);
            }
        } catch (Exception $e) {
            error_log("Erreur détection: " . $e->getMessage());
            // Continuer avec la méthode classique si la détection échoue
            if (!$category) {
                $category = $this->getCategoryFromType($type);
            }
            $originalName = $this->getDescriptiveName($category ?? $type);
        }

        // Créer le dossier si nécessaire (avec l'ID utilisateur)
        $uploadDir = PathHelper::getDocumentsPath() . DIRECTORY_SEPARATOR . $userId . DIRECTORY_SEPARATOR;
        PathHelper::ensureDirectoryExists($uploadDir);

        // Générer un nom de fichier standardisé
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $year = date('Y');

        // Si on a une catégorie détectée, l'utiliser pour le nom
        if (!empty($category)) {
            $documentType = strtoupper($category);
        } else {
            $documentType = $this->getStandardDocumentType($type);
        }

        // Nom unique avec timestamp pour éviter les conflits
        $timestamp = time();
        $filename = "{$documentType}_{$userId}_{$year}_{$timestamp}.{$extension}";

        $filepath = $uploadDir . $filename;

        // Upload
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            $documentId = $this->model->addDocument([
                'user_id' => $userId,
                'uploaded_by' => $_SESSION['user_id'],
                'upload_type' => $userId == $_SESSION['user_id'] ? 'self' : 'admin',
                'filename' => $filename,
                'original_name' => $originalName,
                'type' => $type,
                'category' => $category,
                'file_size' => $file['size'],
                'mime_type' => $file['type']
            ]);

            // Créer une notification si c'est l'admin qui upload pour un salarié
            if ($userId != $_SESSION['user_id'] && $_SESSION['user_role'] === 'admin') {
                $this->createNotification($userId, 'document', $originalName);
            }

            return [
                'success' => true,
                'message' => "Document '$originalName' uploadé avec succès",
                'id' => $documentId,
                'detected_type' => $category ?? $type,
                'confidence' => $analysis['confidence'] ?? 0
            ];
        }

        return ['success' => false, 'message' => 'Erreur lors de l\'upload'];
    }

    /**
     * Upload d'un document pour un utilisateur (admin)
     */
    public function uploadDocumentForUser()
    {
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'message' => 'Accès refusé'];
        }

        $_POST['userId'] = $_POST['userId'] ?? 0;
        return $this->uploadDocument();
    }

    /**
     * Upload d'une fiche de paie
     */
    public function uploadPayslip()
    {
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'message' => 'Accès refusé'];
        }

        if (!isset($_FILES['file'])) {
            return ['success' => false, 'message' => 'Aucun fichier envoyé'];
        }

        $file = $_FILES['file'];
        $userId = $_POST['userId'] ?? 0;
        $period = $_POST['period'] ?? date('Y-m');

        // Créer le dossier si nécessaire
        $uploadDir = PathHelper::getPayslipsPath() . DIRECTORY_SEPARATOR;
        PathHelper::ensureDirectoryExists($uploadDir);

        // Générer un nom selon la nomenclature FDP_USERID_ANNEE_MOIS.extension
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        list($year, $month) = explode('-', $period);
        $filename = "FDP_{$userId}_{$year}_{$month}.{$extension}";

        // Si le fichier existe déjà, ajouter un compteur
        $baseFilename = "FDP_{$userId}_{$year}_{$month}";
        $counter = 1;
        while (file_exists($uploadDir . $filename)) {
            $filename = "{$baseFilename}_{$counter}.{$extension}";
            $counter++;
        }

        $filepath = $uploadDir . $filename;

        // Upload
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            // Extraire le nom pour l'affichage
            $user = $this->model->getUserById($userId);
            $monthNames = ['01' => 'Janvier', '02' => 'Février', '03' => 'Mars', '04' => 'Avril',
                          '05' => 'Mai', '06' => 'Juin', '07' => 'Juillet', '08' => 'Août',
                          '09' => 'Septembre', '10' => 'Octobre', '11' => 'Novembre', '12' => 'Décembre'];

            list($year, $month) = explode('-', $period);
            $monthYear = $monthNames[$month] . ' ' . $year;
            $displayName = $user['first_name'] . ' ' . $user['last_name'] . ' - ' . $monthYear;

            // Nom descriptif pour l'affichage
            $originalName = 'Fiche de paie ' . $monthYear;

            $payslipId = $this->model->addPayslip([
                'user_id' => $userId,
                'period' => $period,
                'month_year' => $monthYear,
                'filename' => $filename,
                'original_name' => $originalName,
                'display_name' => $displayName,
                'file_size' => $file['size'],
                'uploaded_by' => $_SESSION['user_id']
            ]);

            // Créer une notification pour le salarié
            if ($payslipId) {
                $this->createNotification($userId, 'payslip', $originalName);
            }

            return ['success' => true, 'message' => "Fiche de paie de {$monthYear} uploadée avec succès", 'id' => $payslipId];
        }

        return ['success' => false, 'message' => 'Erreur lors de l\'upload'];
    }

    /**
     * Upload d'une fiche de paie pour un utilisateur (admin)
     */
    public function uploadPayslipForUser()
    {
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'message' => 'Accès refusé'];
        }

        return $this->uploadPayslip();
    }

    /**
     * Voir/télécharger un document
     */
    public function viewDocument()
    {
        $id = $_GET['id'] ?? 0;
        $type = $_GET['type'] ?? 'document';

        if ($type === 'document') {
            $document = $this->model->getDocumentById($id);
            if (!$document) {
                http_response_code(404);
                exit('Document non trouvé');
            }

            // Vérifier les droits
            if ($document['user_id'] != $_SESSION['user_id'] && $_SESSION['user_role'] !== 'admin') {
                http_response_code(403);
                exit('Accès refusé');
            }

            // Marquer comme vu
            if ($document['user_id'] == $_SESSION['user_id']) {
                $this->model->markDocumentAsViewed($id, 'user');
            } elseif ($_SESSION['user_role'] === 'admin') {
                $this->model->markDocumentAsViewed($id, 'admin');
            }

            // Chemin principal : dossier avec ID utilisateur
            $filepath = PathHelper::getDocumentsPath() . DIRECTORY_SEPARATOR . $document['user_id'] . DIRECTORY_SEPARATOR . $document['filename'];

            // Si le fichier n'existe pas avec l'ID, essayer avec encrypted_path
            if (!file_exists($filepath) && !empty($document['encrypted_path'])) {
                $filepath = PathHelper::getRootPath() . DIRECTORY_SEPARATOR . $document['encrypted_path'];
            }

            // Si toujours pas trouvé, essayer avec le nom de l'utilisateur (ancienne structure)
            if (!file_exists($filepath)) {
                $user = $this->model->getUserById($document['user_id']);
                if ($user) {
                    // Gérer les accents et caractères spéciaux pour l'ancienne structure
                    $firstName = $this->removeAccents($user['first_name']);
                    $lastName = $this->removeAccents($user['last_name']);
                    $userFolder = strtolower(str_replace(' ', '_', $firstName . '_' . $lastName));
                    $filepath = PathHelper::getDocumentsPath() . DIRECTORY_SEPARATOR . $userFolder . DIRECTORY_SEPARATOR . $document['filename'];
                }
            }

            // Dernier recours: essayer directement dans le dossier documents
            if (!file_exists($filepath)) {
                $filepath = PathHelper::getDocumentsPath() . DIRECTORY_SEPARATOR . $document['filename'];
            }
        } else {
            $payslip = $this->model->getPayslipById($id);
            if (!$payslip) {
                http_response_code(404);
                exit('Fiche non trouvée');
            }

            // Vérifier les droits
            if ($payslip['user_id'] != $_SESSION['user_id'] && $_SESSION['user_role'] !== 'admin') {
                http_response_code(403);
                exit('Accès refusé');
            }

            // Marquer comme vue
            if ($payslip['user_id'] == $_SESSION['user_id']) {
                $this->model->markPayslipAsViewed($id);
            }

            // Essayer d'abord dans le dossier payslips principal
            $filepath = PathHelper::getPayslipsPath() . DIRECTORY_SEPARATOR . $payslip['filename'];

            // Si le fichier n'existe pas, essayer avec l'ID utilisateur
            if (!file_exists($filepath)) {
                $filepath = PathHelper::getPayslipsPath() . DIRECTORY_SEPARATOR . $payslip['user_id'] . DIRECTORY_SEPARATOR . $payslip['filename'];
            }

            // Si toujours pas trouvé, essayer avec le nom de l'utilisateur
            if (!file_exists($filepath)) {
                $user = $this->model->getUserById($payslip['user_id']);
                if ($user) {
                    // Gérer les accents et caractères spéciaux
                    $firstName = $this->removeAccents($user['first_name']);
                    $lastName = $this->removeAccents($user['last_name']);
                    $userFolder = strtolower(str_replace(' ', '_', $firstName . '_' . $lastName));
                    $filepath = PathHelper::getPayslipsPath() . DIRECTORY_SEPARATOR . $userFolder . DIRECTORY_SEPARATOR . $payslip['filename'];
                }
            }
        }

        // Envoyer le fichier
        if (file_exists($filepath)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $filepath);
            finfo_close($finfo);

            header('Content-Type: ' . $mimeType);
            header('Content-Disposition: inline; filename="' . basename($filepath) . '"');
            header('Content-Length: ' . filesize($filepath));
            readfile($filepath);
            exit;
        }

        http_response_code(404);
        exit('Fichier non trouvé');
    }

    /**
     * Marquer comme vu
     */
    public function markAsViewed()
    {
        // Récupérer les données JSON ou POST
        $input = json_decode(file_get_contents('php://input'), true);
        $docId = $input['docId'] ?? $_POST['docId'] ?? 0;
        $type = $input['type'] ?? $_POST['type'] ?? 'document';

        if ($type === 'document') {
            $this->model->markDocumentAsViewed($docId, 'user');
        } else {
            $this->model->markPayslipAsViewed($docId);
        }

        return ['success' => true];
    }

    /**
     * Supprimer un document
     */
    public function deleteDocument()
    {
        // Récupérer les données JSON depuis le body de la requête
        $input = json_decode(file_get_contents('php://input'), true);
        $documentId = $input['documentId'] ?? $_POST['documentId'] ?? 0;
        $document = $this->model->getDocumentById($documentId);

        if (!$document) {
            return ['success' => false, 'message' => 'Document non trouvé'];
        }

        // Vérifier les droits (admin seulement)
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'message' => 'Accès refusé - Admin uniquement'];
        }

        // Supprimer le fichier physique - utiliser le même chemin que viewDocument
        $filepath = PathHelper::getDocumentsPath() . DIRECTORY_SEPARATOR . $document['user_id'] . DIRECTORY_SEPARATOR . $document['filename'];

        // Si le fichier n'existe pas avec l'ID, essayer avec encrypted_path
        if (!file_exists($filepath) && !empty($document['encrypted_path'])) {
            $filepath = PathHelper::getRootPath() . DIRECTORY_SEPARATOR . $document['encrypted_path'];
        }

        // Supprimer le fichier s'il existe
        if (file_exists($filepath)) {
            unlink($filepath);
        }

        // Supprimer de la BDD
        $this->model->deleteDocument($documentId);

        return ['success' => true, 'message' => 'Document supprimé avec succès'];
    }

    /**
     * Renommer un document (admin only)
     */
    public function renameDocument()
    {
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'message' => 'Accès refusé - Admin uniquement'];
        }

        // Récupérer les données JSON
        $input = json_decode(file_get_contents('php://input'), true);
        $documentId = $input['documentId'] ?? $_POST['documentId'] ?? 0;
        $newName = $input['newName'] ?? $_POST['newName'] ?? '';
        $type = $input['type'] ?? $_POST['type'] ?? 'document';

        // Validation
        if (empty($newName)) {
            return ['success' => false, 'message' => 'Le nouveau nom est requis'];
        }

        if (strlen($newName) > 255) {
            return ['success' => false, 'message' => 'Le nom est trop long (max 255 caractères)'];
        }

        try {
            if ($type === 'document') {
                // Récupérer le document
                $document = $this->model->getDocumentById($documentId);
                if (!$document) {
                    return ['success' => false, 'message' => 'Document non trouvé'];
                }

                // Mettre à jour le nom dans la BDD
                $stmt = $this->db->prepare("UPDATE documents SET original_name = ? WHERE id = ?");
                $stmt->execute([$newName, $documentId]);

                // Log de l'action
                error_log("Document #{$documentId} renommé par l'admin #{$_SESSION['user_id']}: '{$document['original_name']}' → '$newName'");

                return [
                    'success' => true,
                    'message' => 'Document renommé avec succès',
                    'oldName' => $document['original_name'],
                    'newName' => $newName
                ];

            } else if ($type === 'payslip') {
                // Récupérer la fiche de paie
                $payslip = $this->model->getPayslipById($documentId);
                if (!$payslip) {
                    return ['success' => false, 'message' => 'Fiche de paie non trouvée'];
                }

                // Mettre à jour le nom dans la BDD
                $stmt = $this->db->prepare("UPDATE payslips SET display_name = ? WHERE id = ?");
                $stmt->execute([$newName, $documentId]);

                return [
                    'success' => true,
                    'message' => 'Fiche de paie renommée avec succès',
                    'oldName' => $payslip['display_name'] ?? $payslip['month_year'],
                    'newName' => $newName
                ];
            }

            return ['success' => false, 'message' => 'Type de document non valide'];

        } catch (Exception $e) {
            error_log("Erreur renommage document: " . $e->getMessage());
            return ['success' => false, 'message' => 'Erreur lors du renommage'];
        }
    }

    /**
     * Supprimer une fiche de paie (admin only)
     */
    public function deletePayslip()
    {
        if ($_SESSION['user_role'] !== 'admin') {
            return ['success' => false, 'message' => 'Accès refusé'];
        }

        // Récupérer les données JSON depuis le body de la requête
        $input = json_decode(file_get_contents('php://input'), true);
        $payslipId = $input['payslipId'] ?? $_POST['payslipId'] ?? 0;
        $payslip = $this->model->getPayslipById($payslipId);

        if (!$payslip) {
            return ['success' => false, 'message' => 'Fiche non trouvée'];
        }

        // Supprimer le fichier - utiliser PathHelper
        $filepath = PathHelper::getPayslipsPath() . DIRECTORY_SEPARATOR . $payslip['filename'];

        // Si le fichier n'existe pas, essayer avec l'ID utilisateur
        if (!file_exists($filepath)) {
            $filepath = PathHelper::getPayslipsPath() . DIRECTORY_SEPARATOR . $payslip['user_id'] . DIRECTORY_SEPARATOR . $payslip['filename'];
        }

        if (file_exists($filepath)) {
            unlink($filepath);
        }

        // Supprimer de la BDD
        $this->model->deletePayslip($payslipId);

        return ['success' => true, 'message' => 'Fiche de paie supprimée avec succès'];
    }

    /**
     * Obtenir les catégories de documents
     */
    public function getCategories()
    {
        $categories = [
            ['code' => 'identity', 'name' => 'Pièce d\'identité', 'icon' => 'id-card', 'color' => '#8b5cf6'],
            ['code' => 'social', 'name' => 'Carte vitale', 'icon' => 'heart-pulse', 'color' => '#ef4444'],
            ['code' => 'rib', 'name' => 'RIB', 'icon' => 'building-columns', 'color' => '#3b82f6'],
            ['code' => 'diploma', 'name' => 'Diplômes', 'icon' => 'graduation-cap', 'color' => '#10b981'],
            ['code' => 'contract', 'name' => 'Contrats', 'icon' => 'file-contract', 'color' => '#06b6d4'],
            ['code' => 'other', 'name' => 'Autres', 'icon' => 'folder', 'color' => '#6b7280']
        ];

        return ['success' => true, 'categories' => $categories];
    }

    /**
     * Récupérer les documents par type pour le profil
     */
    public function getDocumentsByType()
    {
        $userId = $_SESSION['user_id'] ?? 0;
        $type = $_GET['type'] ?? 'all';

        try {
            // Mapper les types du profil vers les types de la BDD
            $typeMapping = [
                'cv' => 'cv',
                'contract' => 'contract',
                'certificate' => 'certificate',
                'payslip' => 'payslip'
            ];

            $documentType = $typeMapping[$type] ?? $type;

            // Requête pour récupérer les documents de ce type
            $stmt = $this->db->prepare("
                SELECT id, original_name as document_name, filename, type as document_type,
                       uploaded_at, file_size, mime_type
                FROM documents
                WHERE user_id = ? AND (type = ? OR category = ?)
                ORDER BY uploaded_at DESC
            ");

            $stmt->execute([$userId, $documentType, $documentType]);
            $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'success' => true,
                'documents' => $documents
            ];

        } catch (\Exception $e) {
            error_log("Erreur getDocumentsByType: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Erreur lors de la récupération des documents',
                'documents' => []
            ];
        }
    }

    /**
     * Télécharger un document depuis le profil
     */
    public function downloadDocument()
    {
        $id = $_GET['id'] ?? 0;

        // Utiliser la méthode viewDocument existante qui gère déjà le téléchargement
        return $this->viewDocument();
    }

    /**
     * Uploader un document depuis le profil
     */
    public function uploadProfileDocument()
    {
        if (!isset($_FILES['document'])) {
            return ['success' => false, 'error' => 'Aucun fichier envoyé'];
        }

        // Mapper le fichier vers le format attendu par uploadDocument
        $_FILES['file'] = $_FILES['document'];

        // Récupérer le type depuis le formulaire
        $type = $_POST['type'] ?? 'other';

        // Mapper les types du profil
        $typeMapping = [
            'cv' => 'cv',
            'contract' => 'contract',
            'certificate' => 'diploma',
            'other' => 'other'
        ];

        $_POST['type'] = $typeMapping[$type] ?? 'other';
        $_POST['category'] = $_POST['type'];

        // Utiliser la méthode existante
        return $this->uploadDocument();
    }

    /**
     * Obtenir le nombre de notifications
     */
    /**
     * Fonction pour enlever les accents
     */
    private function removeAccents($str) {
        $accents = ['À','Á','Â','Ã','Ä','Å','à','á','â','ã','ä','å','Ò','Ó','Ô','Õ','Ö','Ø','ò','ó','ô','õ','ö','ø','È','É','Ê','Ë','è','é','ê','ë','Ç','ç','Ì','Í','Î','Ï','ì','í','î','ï','Ù','Ú','Û','Ü','ù','ú','û','ü','ÿ','Ñ','ñ'];
        $sans = ['A','A','A','A','A','A','a','a','a','a','a','a','O','O','O','O','O','O','o','o','o','o','o','o','E','E','E','E','e','e','e','e','C','c','I','I','I','I','i','i','i','i','U','U','U','U','u','u','u','u','y','N','n'];
        return str_replace($accents, $sans, $str);
    }

    /**
     * Convertir le type de document vers la nomenclature standard
     */
    private function getStandardDocumentType($type) {
        $mapping = [
            'identity' => 'CNI',
            'social' => 'VITALE',
            'rib' => 'RIB',
            'diploma' => 'DIPLOME',
            'contract' => 'CONTRAT',
            'other' => 'DOC'
        ];

        return $mapping[$type] ?? 'DOC';
    }

    /**
     * Obtenir la catégorie basée sur le type
     */
    private function getCategoryFromType($type) {
        $mapping = [
            'administrative' => 'identity',
            'certificate' => 'diploma',
            'contract' => 'contract',
            'other' => 'other'
        ];

        return $mapping[$type] ?? $type;
    }

    /**
     * Obtenir un nom descriptif basé sur le type de document
     */
    private function getDescriptiveName($documentType) {
        $names = [
            'CNI' => 'Carte d\'identité',
            'identity' => 'Carte d\'identité',
            'VITALE' => 'Carte vitale',
            'social' => 'Carte vitale',
            'RIB' => 'RIB',
            'bank' => 'RIB',
            'DIPLOME' => 'Diplôme',
            'diploma' => 'Diplôme',
            'CONTRAT' => 'Contrat de travail',
            'contract' => 'Contrat de travail',
            'DOC' => 'Document',
            'other' => 'Document',
            'administrative' => 'Document administratif',
            'certificate' => 'Certificat'
        ];

        return $names[$documentType] ?? 'Document';
    }

    /**
     * Créer une notification pour un utilisateur
     */
    private function createNotification($userId, $type, $documentName) {
        try {
            // Vérifier si la table notifications existe
            $stmt = $this->db->prepare("SHOW TABLES LIKE 'notifications'");
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                $content = ($type === 'document')
                    ? "Un nouveau document a été ajouté : {$documentName}"
                    : "Une nouvelle fiche de paie est disponible : {$documentName}";

                $stmt = $this->db->prepare("
                    INSERT INTO notifications (user_id, type, title, content, link, is_read, created_at)
                    VALUES (?, ?, ?, ?, ?, 0, NOW())
                ");

                $title = ($type === 'document') ? 'Nouveau document' : 'Nouvelle fiche de paie';
                $link = ($type === 'document') ? '/documents' : '/documents#payslips-' . $userId;

                $stmt->execute([$userId, $type, $title, $content, $link]);

                // Optionnel : Envoyer une notification push si le système est configuré
                $this->sendPushNotification($userId, $title, $content);
            }
        } catch (Exception $e) {
            // Log l'erreur mais ne pas faire échouer l'upload
            error_log("Erreur création notification : " . $e->getMessage());
        }
    }

    /**
     * Envoyer une notification push via WebSocket
     */
    private function sendPushNotification($userId, $title, $message) {
        try {
            // Utiliser le service WebSocket pour envoyer la notification
            require_once __DIR__ . '/../Services/WebSocketNotificationService.php';
            $wsService = new \Services\WebSocketNotificationService();

            // Déterminer le type de document à partir du titre
            $documentType = strpos($title, 'fiche de paie') !== false ? 'payslip' : 'document';

            // Envoyer la notification via WebSocket
            $result = $wsService->sendDocumentNotification($userId, $documentType, $message);

            if ($result) {
                error_log("WebSocket notification envoyée pour user {$userId}: {$title}");
            } else {
                error_log("Échec envoi WebSocket notification pour user {$userId}");
            }
        } catch (Exception $e) {
            error_log("Erreur WebSocket notification: " . $e->getMessage());
        }
    }

    public function getNotificationCount()
    {
        $userId = $_SESSION['user_id'] ?? 0;

        $documents = $this->model->getUserDocuments($userId);
        $payslips = $this->model->getUserPayslips($userId);

        $notifications = [
            'documents' => count(array_filter($documents, fn($d) => !$d['viewed_by_user'])),
            'payslips' => count(array_filter($payslips, fn($p) => !$p['is_viewed']))
        ];

        return ['success' => true, 'notifications' => $notifications];
    }
}