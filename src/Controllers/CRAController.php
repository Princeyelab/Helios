<?php

namespace Controllers;

use Models\CRA;
use Models\Client;
use Models\CompanySettings;
use Helpers\PathHelper;
use Services\FinancialService;

class CRAController
{
    private $db;
    private $model;
    private $clientModel;

    public function __construct($db)
    {
        $this->db = $db;
        if ($db) {
            $this->model = new CRA($db);
            $this->clientModel = new Client($db);
        }
    }

    /**
     * Convertir UTF-8 vers ISO-8859-1 pour FPDF
     * Détecte automatiquement l'encodage source
     */
    private function convertEncoding($text)
    {
        if (empty($text)) {
            return $text;
        }

        // Détecter l'encodage actuel
        $encoding = mb_detect_encoding($text, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true);

        // Si c'est déjà en ISO-8859-1, pas besoin de convertir
        if ($encoding === 'ISO-8859-1' || $encoding === 'Windows-1252') {
            return $text;
        }

        // Convertir UTF-8 vers ISO-8859-1
        return mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
    }

    /**
     * Normalise un nom pour les noms de fichiers (retire accents et caractères spéciaux)
     */
    private function normalizeFilename($text)
    {
        // Convertir en minuscules (compatible avec ou sans mbstring)
        if (function_exists('mb_strtolower')) {
            $text = mb_strtolower($text, 'UTF-8');
        } else {
            $text = strtolower($text);
        }

        // Tableau de remplacement des caractères accentués
        $replacements = [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae',
            'ç' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ð' => 'd',
            'ñ' => 'n',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ý' => 'y', 'ÿ' => 'y',
            'þ' => 'th',
            'ß' => 'ss',
            'œ' => 'oe',
            // Caractères spéciaux supplémentaires
            'Ï' => 'i', 'ï' => 'i', 'Ë' => 'e', 'ë' => 'e'
        ];

        foreach ($replacements as $from => $to) {
            $text = str_replace($from, $to, $text);
        }

        // Remplacer les espaces par des tirets
        $text = str_replace(' ', '-', $text);

        // Supprimer tous les caractères non alphanumériques sauf les tirets
        $text = preg_replace('/[^a-z0-9\-]/', '', $text);

        // Supprimer les tirets multiples
        $text = preg_replace('/-+/', '-', $text);

        // Supprimer les tirets au début et à la fin
        $text = trim($text, '-');

        return $text;
    }

    // New simplified methods for the refactored CRA module
    public function getConsultants($period = null)
    {
        try {
            // Par défaut, utiliser le mois précédent
            $period = $period ?: date('Y-m', strtotime('-1 month'));
            $consultants = $this->model->getConsultantsWithCRA($period);

            // Vérifier l'existence de factures pour chaque consultant
            $uploadDir = PathHelper::getInvoicesPath() . DIRECTORY_SEPARATOR . $period . DIRECTORY_SEPARATOR;

            foreach ($consultants as &$consultant) {
                // Les noms dans la BD sont en MAJUSCULES, il faut les convertir en minuscules
                $lastName = strtolower($consultant['last_name']);
                $firstName = strtolower($consultant['first_name']);

                // Normaliser les noms pour correspondre aux fichiers
                $consultantNameNormalized = $this->normalizeFilename($lastName . '-' . $firstName);
                $consultantNameOriginal = strtolower(str_replace(' ', '-', $lastName . '-' . $firstName));

                // Chercher avec les deux patterns
                $patterns = [
                    $consultantNameNormalized . "-*.pdf",  // Sans accents
                    $consultantNameOriginal . "-*.pdf",     // Avec accents possibles
                ];

                $allFiles = [];
                foreach ($patterns as $pattern) {
                    $files = glob($uploadDir . $pattern);
                    if ($files) {
                        $allFiles = array_merge($allFiles, $files);
                    }
                }

                // Aussi chercher avec juste le nom de famille (pour être sûr)
                $lastNameOnly = strtolower(str_replace(' ', '-', $consultant['last_name']));
                $filesLastName = glob($uploadDir . $lastNameOnly . "-*.pdf");
                if ($filesLastName) {
                    foreach ($filesLastName as $file) {
                        $filename = basename($file);
                        // Vérifier que c'est bien ce consultant (nom ET prénom)
                        if (stripos($filename, $lastNameOnly . '-' . strtolower($consultant['first_name'])) === 0 ||
                            stripos($filename, $lastNameOnly . '-' . strtolower(str_replace(' ', '-', $consultant['first_name']))) === 0) {
                            $allFiles[] = $file;
                        }
                    }
                }

                // Supprimer les doublons
                $existingFiles = array_unique($allFiles);

                $consultant['hasInvoices'] = !empty($existingFiles);
                $consultant['invoiceCount'] = count($existingFiles);

                // Ajouter les calculs financiers
                if (isset($consultant['salary']) && isset($consultant['tjm'])) {
                    $pays = $consultant['country'] ?? 'Suisse';
                    $salaire = floatval($consultant['salary']);
                    $tjm = floatval($consultant['tjm']);

                    // Utiliser le service financier pour les calculs
                    $consultant['cout_employeur_mensuel'] = FinancialService::getCoutEmployeurMensuel($salaire, $pays);
                    $consultant['cout_employeur_journalier'] = FinancialService::getCoutEmployeurJournalier($salaire, $pays);
                    $consultant['marge_mensuelle'] = FinancialService::getMargeMensuelle($tjm, $salaire, $pays);
                    $consultant['taux_marge'] = FinancialService::getTauxMarge($tjm, $salaire, $pays);
                    $consultant['charges_rate'] = FinancialService::getTauxCharges($pays) * 100; // en pourcentage
                    $consultant['drapeau'] = FinancialService::getDrapeau($pays);
                }
            }

            // Ne pas ajouter les clients à chaque consultant (trop lourd)
            // Les clients seront chargés séparément

            return [
                'success' => true,
                'consultants' => $consultants
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    public function getMyCRAs($period = null)
    {
        try {
            $period = $period ?: date('Y-m', strtotime('-1 month'));
            $userId = $_SESSION['user_id'];
            $cras = $this->model->getUserCRAs($userId, $period);

            return [
                'success' => true,
                'cras' => $cras
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    public function getMassesSalariales()
    {
        try {
            // Utiliser FinancialService pour le calcul des masses salariales
            $masses = FinancialService::getMassesSalariales($this->db);
            return [
                'success' => true,
                'data' => $masses
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    public function saveCRA($date, $type, $period = null)
    {
        try {
            // Par défaut, utiliser le mois précédent
            $period = $period ?: date('Y-m', strtotime('-1 month'));
            $userId = $_SESSION['user_id'];
            $this->model->saveCRA($userId, $date, $type, $period);

            return [
                'success' => true
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    public function updateConsultantField($consultantId, $field, $value, $period = null)
    {
        try {
            // Par défaut, utiliser le mois précédent
            $period = $period ?: date('Y-m', strtotime('-1 month'));

            switch ($field) {
                case 'client_id':
                    $this->model->updateConsultantClient($consultantId, $value);
                    break;
                case 'tjm':
                    $this->model->updateConsultantTJM($consultantId, $value);
                    break;
                case 'days':
                    $this->model->updateConsultantDays($consultantId, $period, $value);
                    break;
                case 'retenue':
                    $this->model->updateConsultantRetenue($consultantId, $period, $value);
                    break;
            }

            return [
                'success' => true
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    public function getInvoiceData()
    {
        // Forcer les headers JSON pour éviter les erreurs HTML
        header('Content-Type: application/json; charset=utf-8');

        // Désactiver l'affichage des erreurs HTML
        ini_set('display_errors', 0);
        error_reporting(0);

        // Logs de débogage
        error_log("getInvoiceData called");

        try {
            // Validation des paramètres
            $consultantId = $_POST['consultantId'] ?? $_GET['consultantId'] ?? null;
            $period = $_POST['period'] ?? $_GET['period'] ?? null;

            error_log("getInvoiceData params: consultantId=$consultantId, period=$period");

            if (!$consultantId || $consultantId == 0) {
                error_log("getInvoiceData error: consultantId manquant ou invalide");
                return [
                    'success' => false,
                    'error' => 'ID consultant manquant ou invalide'
                ];
            }

            if (!$period) {
                $period = date('Y-m');
                error_log("getInvoiceData: period par défaut utilisée: $period");
            }

            // Vérifier que la connexion DB existe
            if (!$this->db) {
                error_log("getInvoiceData error: Connexion DB non disponible");
                return [
                    'success' => false,
                    'error' => 'Base de données non disponible'
                ];
            }

            // Récupérer les données du consultant et client
            $stmt = $this->db->prepare("
                SELECT
                    u.id, u.first_name, u.last_name, u.email,
                    COALESCE(u.tjm, 450) as tjm,
                    COALESCE(u.salary, 4500) as salary,
                    COALESCE(u.projet, '') as projet,
                    COALESCE(u.status, '') as statut,
                    COALESCE(c.name, '') as client_name,
                    COALESCE(c.address, '') as client_address,
                    COALESCE(c.tva, '') as client_tva,
                    COALESCE(c.id, 0) as client_id,
                    COALESCE(cr.amount, 0) as retenue,
                    COALESCE(cr.days, 0) as total_days
                FROM users u
                LEFT JOIN clients c ON u.assignmentId = c.id
                LEFT JOIN consultant_retenues cr ON cr.consultant_id = u.id AND cr.period = ?
                WHERE u.id = ?
            ");

            if (!$stmt) {
                error_log("getInvoiceData error: Échec de préparation de la requête SQL");
                return [
                    'success' => false,
                    'error' => 'Erreur de préparation de la requête'
                ];
            }

            $executeResult = $stmt->execute([$period, $consultantId]);
            if (!$executeResult) {
                $errorInfo = $stmt->errorInfo();
                error_log("getInvoiceData error: Échec d'exécution SQL: " . json_encode($errorInfo));
                return [
                    'success' => false,
                    'error' => 'Erreur d\'exécution de la requête'
                ];
            }

            $data = $stmt->fetch(\PDO::FETCH_ASSOC);
            error_log("getInvoiceData: données récupérées: " . ($data ? "OK" : "NULL"));

            if (!$data) {
                error_log("getInvoiceData error: Consultant $consultantId non trouvé");
                return [
                    'success' => false,
                    'error' => 'Consultant non trouvé'
                ];
            }

            // S'assurer que total_days est un nombre
            $data['total_days'] = floatval($data['total_days'] ?? 0);

            // Générer un numéro de facture
            $periodParts = explode('-', $period);
            if (count($periodParts) !== 2) {
                error_log("getInvoiceData error: Format de période invalide: $period");
                return [
                    'success' => false,
                    'error' => 'Format de période invalide'
                ];
            }

            [$year, $month] = $periodParts;
            $invoiceNumber = sprintf('F-%s-%02d-%04d', $year, $month, $consultantId);
            $data['invoice_number'] = $invoiceNumber;

            // Validation et nettoyage des données
            $data['client_name'] = trim($data['client_name'] ?? '');
            $data['client_address'] = trim($data['client_address'] ?? '');
            $data['client_tva'] = trim($data['client_tva'] ?? '');
            $data['projet'] = trim($data['projet'] ?? '');
            $data['tjm'] = floatval($data['tjm'] ?? 450);
            $data['salary'] = floatval($data['salary'] ?? 4500);
            $data['retenue'] = floatval($data['retenue'] ?? 0);

            error_log("getInvoiceData success: données pour consultant $consultantId");

            return [
                'success' => true,
                'data' => $data
            ];

        } catch (\PDOException $e) {
            error_log("getInvoiceData PDO error FULL: " . $e->getMessage() . " | Code: " . $e->getCode());
            return [
                'success' => false,
                'error' => 'Erreur SQL: ' . $e->getMessage()
            ];
        } catch (\Exception $e) {
            error_log("getInvoiceData error FULL: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Erreur: ' . $e->getMessage()
            ];
        }
    }

    public function generateInvoice()
    {
        // Les paramètres viennent de POST pour la modal
        $consultantId = $_POST['consultantId'] ?? $_GET['consultantId'] ?? 0;
        $period = $_POST['period'] ?? $_GET['period'] ?? date('Y-m');
        $invoiceData = isset($_POST['invoiceData']) ? json_decode($_POST['invoiceData'], true) : [];

        error_log("generateInvoice called with consultantId=$consultantId, period=$period");

        // Vérifier les droits admin
        $isAdmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') ||
                   (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

        if (!$isAdmin) {
            error_log("Access denied: role=" . ($_SESSION['role'] ?? 'none') . ", user_role=" . ($_SESSION['user_role'] ?? 'none'));
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Accès non autorisé']);
            return;
        }

        $fpdfPath = __DIR__ . '/../lib/fpdf.php';
        if (!file_exists($fpdfPath)) {
            error_log("FPDF not found at: $fpdfPath");
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'FPDF library not found']);
            return;
        }

        require_once $fpdfPath;

        try {
            error_log("Starting invoice generation process");

            // Récupérer les paramètres de société
            $companySettings = new CompanySettings($this->db);
            $settings = $companySettings->getAllSettings();

            // Valeurs par défaut en cas d'absence des paramètres
            $companyLogo = $settings['success'] ? ($settings['data']['company_logo'] ?? 'new-logo-for-pdf.png') : 'new-logo-for-pdf.png';
            $companyAddress = $settings['success'] ? ($settings['data']['company_address'] ?? '12 Pl. de la Gare') : '12 Pl. de la Gare';
            $companyCity = $settings['success'] ? ($settings['data']['company_city'] ?? '1003 Lausanne') : '1003 Lausanne';
            $companyCountry = $settings['success'] ? ($settings['data']['company_country'] ?? 'Suisse') : 'Suisse';
            $companyIde = $settings['success'] ? ($settings['data']['company_ide'] ?? 'CHE-447.130.824') : 'CHE-447.130.824';
            $companyVat = $settings['success'] ? ($settings['data']['company_vat'] ?? 'CHE-447.130.824 TVA') : 'CHE-447.130.824 TVA';
            $companyRc = $settings['success'] ? ($settings['data']['company_rc'] ?? 'CH-550-1234567-2') : 'CH-550-1234567-2';
            $companyEmail = $settings['success'] ? ($settings['data']['company_email'] ?? 'recrutement@fly-it.tech') : 'recrutement@fly-it.tech';
            $companyPhone = $settings['success'] ? ($settings['data']['company_phone'] ?? '0625101553') : '0625101553';
            $bankName = $settings['success'] ? ($settings['data']['bank_name'] ?? 'Compte FLY IT SWISS Sàrl') : 'Compte FLY IT SWISS Sàrl';
            $bankIban = $settings['success'] ? ($settings['data']['bank_iban'] ?? 'CH31 0024 3243 6312 7001 C') : 'CH31 0024 3243 6312 7001 C';
            $bankBic = $settings['success'] ? ($settings['data']['bank_bic'] ?? 'UBSWCHZH80A') : 'UBSWCHZH80A';
            $footerText1 = $settings['success'] ? ($settings['data']['invoice_footer_text'] ?? 'Escompte pour règlement anticipé : 0%') : 'Escompte pour règlement anticipé : 0%';
            $footerText2 = $settings['success'] ? ($settings['data']['invoice_footer_text2'] ?? 'En cas de retard de paiement, seront exigibles, conformément à l\'article L441-6 du code du commerce,') : 'En cas de retard de paiement, seront exigibles, conformément à l\'article L441-6 du code du commerce,';
            $paymentInstructions = $settings['success'] ? ($settings['data']['payment_instructions'] ?? '') : '';

            // Récupérer les données du consultant et client
            $invoiceResult = $this->getInvoiceData();

            if (!$invoiceResult['success']) {
                error_log("Failed to get invoice data: " . ($invoiceResult['error'] ?? 'Unknown error'));
                throw new \Exception($invoiceResult['error'] ?? 'Erreur lors de la récupération des données');
            }

            error_log("Invoice data retrieved successfully");

            $data = $invoiceResult['data'];

            if (!$data) {
                error_log("No data found for invoice");
                throw new \Exception('Données non trouvées');
            }

            error_log("Creating FPDF instance");

            // Générer le PDF (les polices de base sont intégrées dans FPDF)
            $pdf = new \FPDF('P', 'mm', 'A4');

            error_log("FPDF instance created");
            $pdf->AddPage();
            $pdf->SetAutoPageBreak(false);

            // Logo société - Taille réduite de 50 à 40
            // Chercher d'abord dans uploads/company/, puis dans assets/images/img/
            $logoPath = PathHelper::getCompanyPath() . DIRECTORY_SEPARATOR . $companyLogo;
            if (!file_exists($logoPath)) {
                $logoPath = PathHelper::getImagesPath() . DIRECTORY_SEPARATOR . $companyLogo;
            }
            if (file_exists($logoPath)) {
                $pdf->Image($logoPath, 10, 10, 40);
            }

            // Adresse de l'entreprise - Descendue de 48 à 55
            $pdf->SetXY(10, 55);
            $pdf->SetFont('Arial', '', 8);
            $pdf->SetTextColor(100, 100, 100);
            $pdf->Cell(50, 4, $this->convertEncoding($companyAddress), 0, 1);
            $pdf->Cell(50, 4, $this->convertEncoding($companyCity), 0, 1);
            $pdf->Cell(50, 4, $this->convertEncoding($companyCountry), 0, 1);
            $pdf->SetTextColor(0, 0, 0);

            // Date
            $pdf->SetXY(150, 10);
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(50, 5, 'Le ' . date('d/m/Y'), 0, 1, 'R');

            // Client - Utiliser les données de la modal
            $clientName = $invoiceData['clientName'] ?? $data['client_name'] ?? 'Client';
            $clientAddress = $invoiceData['clientAddress'] ?? $data['client_address'] ?? '';
            $clientTva = $invoiceData['clientTva'] ?? $data['client_tva'] ?? '';

            $pdf->SetXY(120, 40);
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->Cell(90, 6, $this->convertEncoding($clientName), 0, 1);
            $pdf->SetX(120);
            $pdf->SetFont('Arial', '', 10);
            $addressLines = explode("\n", $clientAddress);
            foreach ($addressLines as $line) {
                if (trim($line)) {
                    $pdf->Cell(90, 5, $this->convertEncoding(trim($line)), 0, 1);
                    $pdf->SetX(120);
                }
            }

            // Informations facture - Utiliser les données de la modal
            $pdf->SetY(80);
            $pdf->SetFont('Arial', '', 10);

            // Numéro de facture
            [$year, $month] = explode('-', $period);
            $invoiceNumber = $invoiceData['invoiceNumber'] ?? sprintf('F-%s-%02d-%04d', $year, $month, $consultantId);
            $purchaseOrder = $invoiceData['purchaseOrder'] ?? '';
            $projet = $invoiceData['projet'] ?? '';

            // TVA si renseignée
            if (!empty($clientTva)) {
                $pdf->Cell(40, 6, 'TVA :', 0, 0);
                $pdf->Cell(60, 6, $clientTva, 0, 1);
            }

            // Bon de commande
            if (!empty($purchaseOrder)) {
                $pdf->Cell(40, 6, 'Bon de commande :', 0, 0);
                $pdf->Cell(60, 6, $this->convertEncoding($purchaseOrder), 0, 1);
            }

            // Projet
            if (!empty($projet)) {
                $pdf->Cell(40, 6, 'Projet :', 0, 0);
                $pdf->Cell(60, 6, $this->convertEncoding($projet), 0, 1);
            }

            $pdf->Cell(40, 6, 'Facture :', 0, 0);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(60, 6, $invoiceNumber, 0, 1);

            // Période
            $pdf->SetFont('Arial', '', 10);
            $months = ['', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
                      'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
            $monthName = $months[intval($month)];
            $lastDay = date('t', strtotime($period . '-01'));

            $pdf->Cell(40, 6, $this->convertEncoding('Période :'), 0, 0);
            $pdf->Cell(60, 6, $this->convertEncoding("du 01/{$month}/{$year} au {$lastDay}/{$month}/{$year}"), 0, 1);
            $pdf->Cell(40, 6, 'Devise :', 0, 0);
            $pdf->Cell(60, 6, chr(128), 0, 1);

            // Tableau des prestations
            $pdf->Ln(10);
            $pdf->SetFillColor(240, 240, 240);
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->Cell(70, 8, 'Description', 1, 0, 'L', true);
            $pdf->Cell(25, 8, 'Tarif HT', 1, 0, 'C', true);
            $pdf->Cell(15, 8, 'Q', 1, 0, 'C', true);
            $pdf->Cell(20, 8, 'TVA', 1, 0, 'C', true);
            $pdf->Cell(30, 8, 'Montant HT', 1, 0, 'R', true);
            $pdf->Cell(30, 8, 'Montant TTC', 1, 1, 'R', true);

            // Ligne de prestation - Utiliser les données de la modal
            $pdf->SetFont('Arial', '', 9);
            $description = "Prestation de service, {$monthName} {$year}";
            $tjm = floatval($invoiceData['tjm'] ?? $data['tjm'] ?? 450);
            $days = floatval($invoiceData['days'] ?? $data['total_days'] ?? 0);
            $retenue = floatval($invoiceData['retenue'] ?? $data['retenue'] ?? 0);
            $totalHT = ($tjm * $days) - $retenue;
            $tva = 0;
            $totalTTC = $totalHT;

            $pdf->Cell(70, 8, $this->convertEncoding($description), 1, 0);
            $pdf->Cell(25, 8, number_format($tjm, 2, ',', ' '), 1, 0, 'R');
            $pdf->Cell(15, 8, number_format($days, 1), 1, 0, 'C');
            $pdf->Cell(20, 8, '0 %', 1, 0, 'C');
            $pdf->Cell(30, 8, number_format($totalHT, 2, ',', ' '), 1, 0, 'R');
            $pdf->Cell(30, 8, number_format($totalTTC, 2, ',', ' '), 1, 1, 'R');

            // Retenue si applicable
            if ($retenue > 0) {
                $pdf->SetFont('Arial', 'I', 8);
                $pdf->Cell(70, 6, $this->convertEncoding('Retenue appliquée'), 1, 0);
                $pdf->Cell(25, 6, '', 1, 0);
                $pdf->Cell(15, 6, '', 1, 0);
                $pdf->Cell(20, 6, '', 1, 0);
                $pdf->Cell(30, 6, '-' . number_format($retenue, 2, ',', ' '), 1, 0, 'R');
                $pdf->Cell(30, 6, '', 1, 1);
                $pdf->SetFont('Arial', '', 9);
            }

            // Totaux
            $pdf->Ln(5);
            $pdf->SetX(110);
            $pdf->SetFillColor(200, 200, 200);
            $pdf->Cell(50, 6, 'Total HT', 1, 0, 'L', true);
            $pdf->Cell(30, 6, number_format($totalHT, 2, ',', ' ') . ' ' . chr(128), 1, 1, 'R');

            $pdf->SetX(110);
            $pdf->Cell(50, 6, 'Total TVA 0 %', 1, 0, 'L', true);
            $pdf->Cell(30, 6, '0,00 ' . chr(128), 1, 1, 'R');

            $pdf->SetX(110);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(50, 8, 'Total TTC', 1, 0, 'L', true);
            $pdf->Cell(30, 8, number_format($totalTTC, 2, ',', ' ') . ' ' . chr(128), 1, 1, 'R');

            // Conditions de paiement
            $pdf->SetFont('Arial', '', 9);
            $pdf->Ln(10);
            $dueDate = date('d/m/Y', strtotime('+30 days'));
            $pdf->Cell(50, 5, $this->convertEncoding('Règlement attendu le :'), 0, 0);
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->Cell(50, 5, $dueDate, 0, 1);
            $pdf->SetFont('Arial', '', 9);
            $pdf->Cell(50, 5, $this->convertEncoding('Conditions de règlement :'), 0, 0);
            $pdf->Cell(50, 5, '30 jours fin de mois', 0, 1);
            $pdf->Cell(50, 5, $this->convertEncoding('Mode de règlement :'), 0, 0);
            $pdf->Cell(50, 5, 'Virement', 0, 1);

            // Détails
            $pdf->Ln(5);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(190, 6, $this->convertEncoding('Détails'), 0, 1);
            $pdf->SetFont('Arial', '', 9);
            $consultantName = $data['first_name'] . ' ' . $data['last_name'];
            $pdf->Cell(190, 5, $this->convertEncoding("{$consultantName} (Tarif HT : {$tjm} ") . chr(128) . $this->convertEncoding(", Durée : {$days} jours)"), 0, 1);

            // Coordonnées bancaires
            $pdf->Ln(5);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(190, 6, $this->convertEncoding('Coordonnées bancaires'), 0, 1);
            $pdf->SetFont('Arial', '', 9);
            $pdf->Cell(190, 5, $this->convertEncoding($bankName), 0, 1);
            $pdf->Cell(190, 5, 'IBAN - BIC ' . $bankIban . ' - ' . $bankBic, 0, 1);

            // Instructions de virement si présentes
            if (!empty($paymentInstructions)) {
                $pdf->Ln(3);
                $pdf->SetFont('Arial', 'I', 8);
                $pdf->MultiCell(190, 4, $this->convertEncoding($paymentInstructions), 0, 'L');
            }

            // Footer - Positionner tout en bas de la page (A4 = 297mm de haut)
            $pdf->SetY(272);
            $pdf->SetFont('Arial', 'I', 7);
            // Ligne 1: Escompte pour règlement anticipé : 0%
            $pdf->Cell(190, 4, "Escompte pour r" . chr(232) . "glement anticip" . chr(233) . " : 0%", 0, 1, 'C');
            // Ligne 2: En cas de retard, intérêts de retard selon art. 104 CO
            $pdf->Cell(190, 4, "En cas de retard, int" . chr(233) . "r" . chr(234) . "ts de retard selon art. 104 CO", 0, 1, 'C');
            // Ligne 3: une indemnité calculée sur la base de 3 fois le taux d'intérêts de retard légal en vigueur
            $pdf->Cell(190, 4, "une indemnit" . chr(233) . " calcul" . chr(233) . "e sur la base de 3 fois le taux d'int" . chr(233) . "r" . chr(234) . "ts de retard l" . chr(233) . "gal en vigueur", 0, 1, 'C');
            // Ligne 4: ainsi qu'une indemnité forfaitaire pour frais de recouvrement de 40 €
            $pdf->Cell(190, 4, "ainsi qu'une indemnit" . chr(233) . " forfaitaire pour frais de recouvrement de 40 " . chr(128) . ".", 0, 1, 'C');
            // Ligne 5: FLY IT SWISS sàrl - adresse complète
            $pdf->Cell(190, 4, "FLY IT SWISS s" . chr(224) . "rl - " . $companyAddress . " - " . $companyCity . " " . $companyCountry . " - " . $companyEmail . " - " . $companyPhone, 0, 1, 'C');
            // Ligne 6: Sàrl - IDE - TVA - RC
            $pdf->Cell(190, 4, "S" . chr(224) . "rl - IDE: " . $companyIde . " - TVA: " . $companyVat . " - RC: " . $companyRc, 0, 1, 'C');

            // Sauvegarder le PDF sur le serveur
            $uploadDir = PathHelper::getInvoicesPath() . DIRECTORY_SEPARATOR;
            PathHelper::ensureDirectoryExists($uploadDir);

            // Créer un sous-dossier pour la période
            $periodDir = $uploadDir . $period . '/';
            if (!file_exists($periodDir)) {
                mkdir($periodDir, 0777, true);
            }

            // Récupérer les infos pour le nommage (normalisé sans accents)
            $consultantName = $this->normalizeFilename($data['last_name'] . '-' . $data['first_name']);
            $clientName = $this->normalizeFilename($data['client_name'] ?? 'client');
            // Extraire mois et année de la période (format YYYY-MM)
            list($year, $month) = explode('-', $period);
            $monthNames = [
                '01' => 'janvier', '02' => 'fevrier', '03' => 'mars', '04' => 'avril',
                '05' => 'mai', '06' => 'juin', '07' => 'juillet', '08' => 'aout',
                '09' => 'septembre', '10' => 'octobre', '11' => 'novembre', '12' => 'decembre'
            ];
            $monthName = $monthNames[$month] ?? $month;

            // Format: nom-prénom-client-moisFacturation-année
            $baseFileName = "{$consultantName}-{$clientName}-{$monthName}-{$year}";
            $existingFiles = glob($periodDir . $baseFileName . "_*.pdf");
            $version = 1;

            if (count($existingFiles) > 0) {
                // Trouver la dernière version
                $versions = [];
                foreach ($existingFiles as $file) {
                    // Extraire le numéro de version du nom de fichier
                    // Pattern: nom-prenom-client-mois-annee_VERSION.pdf
                    preg_match('/_(\d+)\.pdf$/', $file, $matches);
                    if (isset($matches[1])) {
                        $versions[] = intval($matches[1]);
                    }
                }
                if (!empty($versions)) {
                    $version = max($versions) + 1;
                }

                // Si on a déjà 5 versions, supprimer la plus ancienne
                if (count($existingFiles) >= 5) {
                    sort($existingFiles);
                    unlink($existingFiles[0]);
                }
            }

            $fileName = $baseFileName . "_{$version}.pdf";
            $filePath = $periodDir . $fileName;

            // Nettoyer complètement l'output buffer pour éviter corruption PDF
            while (ob_get_level()) {
                ob_end_clean();
            }

            // Sauvegarder le fichier
            $pdf->Output('F', $filePath);

            // Forcer le téléchargement du PDF avec nom de fichier propre
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $invoiceNumber . '.pdf"');
            header('Content-Length: ' . filesize($filePath));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            readfile($filePath);
            exit;

        } catch (\Exception $e) {
            error_log("Error generating invoice: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => 'Erreur lors de la génération de la facture: ' . $e->getMessage()
            ]);
            return;
        }
    }

    public function generateAllInvoices()
    {
        $period = $_GET['period'] ?? date('Y-m');

        // Vérifier les droits admin
        $isAdmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') ||
                   (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

        if (!$isAdmin) {
            die('Accès non autorisé');
        }

        require_once __DIR__ . '/../lib/fpdf.php';

        try {
            // Récupérer tous les consultants avec des jours travaillés
            $consultants = $this->model->getConsultantsWithCRA($period);

            $pdf = new \FPDF('P', 'mm', 'A4');

            foreach ($consultants as $consultant) {
                if ($consultant['total_days'] <= 0 || !$consultant['client_id']) {
                    continue;
                }

                // Générer une page pour chaque consultant
                $pdf->AddPage();
                // ... (même code de génération que generateInvoice mais en boucle)
            }

            // Nettoyer l'output buffer pour compatibilité Adobe
            while (ob_get_level()) {
                ob_end_clean();
            }

            // Sauvegarder temporairement
            $tempFile = sys_get_temp_dir() . '/factures_' . $period . '_' . uniqid() . '.pdf';
            $pdf->Output('F', $tempFile);

            // Forcer le téléchargement avec nom de fichier propre
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="factures_' . $period . '.pdf"');
            header('Content-Length: ' . filesize($tempFile));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            readfile($tempFile);
            unlink($tempFile);
            exit;

        } catch (\Exception $e) {
            die('Erreur : ' . $e->getMessage());
        }
    }

    public function generateBulkInvoicesZip()
    {
        $period = $_POST['period'] ?? date('Y-m');
        $consultantIds = json_decode($_POST['consultantIds'] ?? '[]', true);

        // Vérifier les droits admin
        $isAdmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') ||
                   (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

        if (!$isAdmin) {
            die('Accès non autorisé');
        }

        if (empty($consultantIds)) {
            die('Aucun consultant sélectionné');
        }

        require_once __DIR__ . '/../lib/fpdf.php';

        try {
            // Récupérer les paramètres de société
            $companySettings = new CompanySettings($this->db);
            $settings = $companySettings->getAllSettings();

            // Valeurs par défaut en cas d'absence des paramètres
            $companyLogo = $settings['success'] ? ($settings['data']['company_logo'] ?? 'new-logo-for-pdf.png') : 'new-logo-for-pdf.png';
            $companyAddress = $settings['success'] ? ($settings['data']['company_address'] ?? '12 Pl. de la Gare') : '12 Pl. de la Gare';
            $companyCity = $settings['success'] ? ($settings['data']['company_city'] ?? '1003 Lausanne') : '1003 Lausanne';
            $companyCountry = $settings['success'] ? ($settings['data']['company_country'] ?? 'Suisse') : 'Suisse';

            // Créer un dossier temporaire pour les PDFs
            $tempDir = sys_get_temp_dir() . '/invoices_' . uniqid();
            if (!mkdir($tempDir, 0777, true)) {
                throw new \Exception('Impossible de créer le dossier temporaire');
            }

            $files = [];

            foreach ($consultantIds as $consultantId) {
                // Récupérer les données du consultant
                $stmt = $this->db->prepare("
                    SELECT
                        u.id, u.first_name, u.last_name, u.email,
                        COALESCE(u.tjm, 450) as tjm,
                        COALESCE(u.projet, '') as projet,
                        COALESCE(c.name, '') as client_name,
                        COALESCE(c.address, '') as client_address,
                        COALESCE(c.tva, '') as client_tva,
                        COALESCE(cr.amount, 0) as retenue,
                        COALESCE(cr.days, 0) as total_days
                    FROM users u
                    LEFT JOIN clients c ON u.assignmentId = c.id
                    LEFT JOIN consultant_retenues cr ON cr.consultant_id = u.id AND cr.period = ?
                    WHERE u.id = ?
                ");

                $stmt->execute([$period, $period, $consultantId]);
                $data = $stmt->fetch(\PDO::FETCH_ASSOC);

                if (!$data || $data['total_days'] <= 0) {
                    continue;
                }

                // Générer le PDF pour ce consultant
                $pdf = new \FPDF('P', 'mm', 'A4');
                $pdf->AddPage();
                $pdf->SetAutoPageBreak(false);

                // Logo société
                // Chercher d'abord dans uploads/company/, puis dans assets/images/img/
                $logoPath = PathHelper::getCompanyPath() . DIRECTORY_SEPARATOR . $companyLogo;
                if (!file_exists($logoPath)) {
                    $logoPath = PathHelper::getImagesPath() . DIRECTORY_SEPARATOR . $companyLogo;
                }
                if (file_exists($logoPath)) {
                    $pdf->Image($logoPath, 10, 10, 40);
                }

                // Adresse de l'entreprise
                $pdf->SetXY(10, 55);
                $pdf->SetFont('Arial', '', 8);
                $pdf->SetTextColor(100, 100, 100);
                $pdf->Cell(50, 4, $this->convertEncoding($companyAddress), 0, 1);
                $pdf->Cell(50, 4, $this->convertEncoding($companyCity), 0, 1);
                $pdf->Cell(50, 4, $this->convertEncoding($companyCountry), 0, 1);
                $pdf->SetTextColor(0, 0, 0);

                // Date
                $pdf->SetXY(150, 10);
                $pdf->SetFont('Arial', '', 10);
                $pdf->Cell(50, 5, 'Le ' . date('d/m/Y'), 0, 1, 'R');

                // Client
                $pdf->SetXY(120, 40);
                $pdf->SetFont('Arial', 'B', 11);
                $pdf->Cell(90, 6, $this->convertEncoding($data['client_name']), 0, 1);
                $pdf->SetX(120);
                $pdf->SetFont('Arial', '', 10);
                $addressLines = explode("\n", $data['client_address']);
                foreach ($addressLines as $line) {
                    if (trim($line)) {
                        $pdf->Cell(90, 5, $this->convertEncoding(trim($line)), 0, 1);
                        $pdf->SetX(120);
                    }
                }

                // Détails facture
                $pdf->SetY(80);
                [$year, $month] = explode('-', $period);
                $invoiceNumber = sprintf('F-%s-%02d-%04d', $year, $month, $consultantId);

                $pdf->Cell(40, 6, 'Facture :', 0, 0);
                $pdf->SetFont('Arial', 'B', 10);
                $pdf->Cell(60, 6, $invoiceNumber, 0, 1);
                $pdf->SetFont('Arial', '', 10);

                // Tableau
                $pdf->Ln(10);
                $pdf->SetFillColor(240, 240, 240);
                $pdf->SetFont('Arial', 'B', 9);
                $pdf->Cell(70, 8, 'Description', 1, 0, 'L', true);
                $pdf->Cell(25, 8, 'Tarif HT', 1, 0, 'C', true);
                $pdf->Cell(15, 8, 'Q', 1, 0, 'C', true);
                $pdf->Cell(20, 8, 'TVA', 1, 0, 'C', true);
                $pdf->Cell(30, 8, 'Montant HT', 1, 0, 'R', true);
                $pdf->Cell(30, 8, 'Montant TTC', 1, 1, 'R', true);

                $pdf->SetFont('Arial', '', 9);
                $months = ['', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
                          'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
                $description = "Prestation de service, {$months[intval($month)]} {$year}";
                $tjm = floatval($data['tjm']);
                $days = floatval($data['total_days']);
                $retenue = floatval($data['retenue']);
                $totalHT = ($tjm * $days) - $retenue;

                $pdf->Cell(70, 8, $this->convertEncoding($description), 1, 0);
                $pdf->Cell(25, 8, number_format($tjm, 2, ',', ' '), 1, 0, 'R');
                $pdf->Cell(15, 8, number_format($days, 1), 1, 0, 'C');
                $pdf->Cell(20, 8, '0 %', 1, 0, 'C');
                $pdf->Cell(30, 8, number_format($totalHT, 2, ',', ' '), 1, 0, 'R');
                $pdf->Cell(30, 8, number_format($totalHT, 2, ',', ' '), 1, 1, 'R');

                // Footer
                $pdf->SetY(272);
                $pdf->SetFont('Arial', 'I', 7);
                $pdf->Cell(190, 4, "FLY IT SWISS s" . chr(224) . "rl - " . $companyAddress . " - " . $companyCity . " " . $companyCountry, 0, 1, 'C');

                // Sauvegarder le PDF dans le dossier temporaire
                $filename = "invoice_{$data['first_name']}_{$data['last_name']}_{$period}.pdf";
                $filepath = $tempDir . '/' . $filename;
                $pdf->Output('F', $filepath);
                $files[] = $filepath;
            }

            if (empty($files)) {
                rmdir($tempDir);
                die('Aucune facture à générer');
            }

            // Créer le ZIP
            $zip = new \ZipArchive();
            $zipName = "factures_{$period}.zip";
            $zipPath = $tempDir . '/' . $zipName;

            if ($zip->open($zipPath, \ZipArchive::CREATE) !== TRUE) {
                throw new \Exception('Impossible de créer le fichier ZIP');
            }

            foreach ($files as $file) {
                $zip->addFile($file, basename($file));
            }

            $zip->close();

            // Envoyer le ZIP au navigateur
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $zipName . '"');
            header('Content-Length: ' . filesize($zipPath));
            readfile($zipPath);

            // Nettoyer les fichiers temporaires
            foreach ($files as $file) {
                unlink($file);
            }
            unlink($zipPath);
            rmdir($tempDir);

        } catch (\Exception $e) {
            die('Erreur : ' . $e->getMessage());
        }
    }



    public function getCraData($period = null)
    {
        // Par défaut, utiliser le mois précédent car les CRAs du mois en cours ne sont pas encore disponibles
        $period = $period ?: date('Y-m', strtotime('-1 month'));
        $userId = $_SESSION['user_id'];
        $userRole = $_SESSION['user_role'];

        if ($userRole === 'admin' || $userRole === 'manager') {
            // Mode admin : tous les consultants
            $consultants = $this->model->getConsultantsWithCRA($period);
            $clients = $this->clientModel->findAll();

            // Utiliser FinancialService pour calculer tous les KPIs
            $kpis = FinancialService::calculateCRAKPIs($consultants);

            return [
                'success' => true,
                'consultants' => $consultants,
                'availableClients' => $clients,
                'period' => $period,
                'totalCA' => $kpis['totalCA'],
                'consultantSalariesMission' => $kpis['consultantSalariesMission'],
                'consultantSalariesBench' => $kpis['consultantSalariesBench'],
                'totalBonuses' => $kpis['totalBonuses'],
                'totalCharges' => $kpis['totalCharges'],
                'totalSalariesAll' => $kpis['totalSalariesAll'],
                'marge' => $kpis['marge'],
                'bonusRecipients' => $kpis['bonusRecipients'],
                'chargesSwiss' => $kpis['chargesSwiss'],
                'chargesFrance' => $kpis['chargesFrance'],
                'consultantsSwiss' => $kpis['consultantsSwiss'],
                'consultantsFrance' => $kpis['consultantsFrance']
            ];
        } else {
            // Mode employé : seulement ses données
            $cras = $this->model->getUserCRA($userId, $period);
            return [
                'success' => true,
                'cras' => $cras,
                'period' => $period
            ];
        }
    }

    public function updateWorkingDays($consultantId, $days, $period = null)
    {
        // Par défaut, utiliser le mois précédent
        $period = $period ?: date('Y-m', strtotime('-1 month'));
        if ($this->model->updateWorkingDays($consultantId, $days, $period)) {
            return ['success' => true, 'message' => 'Jours travaillés mis à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function fillWorkingDays($period = null, $days = 18)
    {
        // Par défaut, utiliser le mois précédent
        $period = $period ?: date('Y-m', strtotime('-1 month'));
        $updated = $this->model->fillAllWorkingDays($period, $days);
        return [
            'success' => true,
            'message' => "$updated consultants mis à jour",
            'updated' => $updated
        ];
    }

    public function updateTJM($consultantId, $tjm)
    {
        if ($this->model->updateTJM($consultantId, $tjm)) {
            return ['success' => true, 'message' => 'TJM mis à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function updateRetenue($consultantId, $retenue, $period)
    {
        if ($this->model->updateRetenue($consultantId, $retenue, $period)) {
            return ['success' => true, 'message' => 'Retenue mise à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function updateReference($consultantId, $reference)
    {
        if ($this->model->updateReference($consultantId, $reference)) {
            return ['success' => true, 'message' => 'Référence mise à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function updateProject($consultantId, $project)
    {
        if ($this->model->updateProject($consultantId, $project)) {
            return ['success' => true, 'message' => 'Projet mis à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }

    public function updateSalary($consultantId, $salary)
    {
        if ($this->model->updateSalary($consultantId, $salary)) {
            return ['success' => true, 'message' => 'Salaire mis à jour'];
        }
        return ['success' => false, 'error' => 'Erreur lors de la mise à jour'];
    }


    public function listInvoices()
    {
        try {
            $consultantId = $_GET['consultantId'] ?? 0;
            $period = $_GET['period'] ?? date('Y-m');

            if (!$consultantId) {
                return ['success' => false, 'error' => 'ID consultant manquant'];
            }

            // Récupérer les infos du consultant pour construire le nom de fichier
            $stmt = $this->db->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
            $stmt->execute([$consultantId]);
            $consultant = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$consultant) {
                return ['success' => false, 'error' => 'Consultant non trouvé'];
            }

            // Construire le chemin du dossier des factures
            $uploadDir = PathHelper::getInvoicesPath() . DIRECTORY_SEPARATOR . $period . DIRECTORY_SEPARATOR;

            // Les noms dans la BD sont en MAJUSCULES, il faut les convertir en minuscules
            $lastName = strtolower($consultant['last_name']);
            $firstName = strtolower($consultant['first_name']);

            // Construire le nom de base normalisé comme dans generateInvoice
            $consultantNameNormalized = $this->normalizeFilename($lastName . '-' . $firstName);

            // Chercher aussi avec le nom original (pour les anciennes factures avec accents)
            $consultantNameOriginal = strtolower(str_replace(' ', '-', $lastName . '-' . $firstName));

            // Chercher toutes les factures pour ce consultant (version normalisée ET originale)
            $patternNormalized = $consultantNameNormalized . "-*.pdf";
            $patternOriginal = $consultantNameOriginal . "-*.pdf";

            $filesNormalized = glob($uploadDir . $patternNormalized) ?: [];
            $filesOriginal = glob($uploadDir . $patternOriginal) ?: [];

            // Combiner les résultats et supprimer les doublons
            $files = array_unique(array_merge($filesNormalized, $filesOriginal));

            $invoices = [];
            if ($files) {
                foreach ($files as $file) {
                    $filename = basename($file);
                    // Utiliser BASE_PATH pour construire l'URL correcte
                    $basePath = defined('BASE_PATH') ? BASE_PATH : '';
                    $invoices[] = [
                        'filename' => $filename,
                        'url' => $basePath . '/uploads/invoices/' . $period . '/' . $filename,
                        'date' => filemtime($file) * 1000, // Timestamp en millisecondes pour JS
                        'size' => filesize($file)
                    ];
                }

                // Trier par date de création (plus récent en premier)
                usort($invoices, function($a, $b) {
                    return $b['date'] - $a['date'];
                });
            }

            return [
                'success' => true,
                'invoices' => $invoices,
                'count' => count($invoices)
            ];

        } catch (\Exception $e) {
            error_log('Erreur listInvoices: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la récupération des factures'];
        }
    }

    public function deleteInvoice()
    {
        try {
            // Vérifier les droits admin
            $isAdmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') ||
                       (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

            if (!$isAdmin) {
                return ['success' => false, 'error' => 'Accès non autorisé'];
            }

            $consultantId = $_POST['consultantId'] ?? 0;
            $filename = $_POST['filename'] ?? '';
            $period = $_POST['period'] ?? date('Y-m');

            if (!$consultantId || !$filename) {
                return ['success' => false, 'error' => 'Paramètres manquants'];
            }

            // Récupérer les infos du consultant pour valider le nom de fichier
            $stmt = $this->db->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
            $stmt->execute([$consultantId]);
            $consultant = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$consultant) {
                return ['success' => false, 'error' => 'Consultant non trouvé'];
            }

            // Les noms dans la BD sont en MAJUSCULES, il faut les convertir en minuscules
            $lastName = strtolower($consultant['last_name']);
            $firstName = strtolower($consultant['first_name']);

            // Construire le nom de base du consultant normalisé
            $consultantNameNormalized = $this->normalizeFilename($lastName . '-' . $firstName);

            // Nom original avec accents
            $consultantNameOriginal = strtolower(str_replace(' ', '-', $lastName . '-' . $firstName));

            // Sécurité : vérifier que le nom du fichier commence par le nom du consultant (normalisé OU original)
            $validNormalized = preg_match("/^" . preg_quote($consultantNameNormalized, '/') . "-.*\.pdf$/", $filename);
            $validOriginal = preg_match("/^" . preg_quote($consultantNameOriginal, '/') . "-.*\.pdf$/i", $filename);

            if (!$validNormalized && !$validOriginal) {
                return ['success' => false, 'error' => 'Nom de fichier invalide'];
            }

            // Construire le chemin complet
            $uploadDir = PathHelper::getInvoicesPath() . DIRECTORY_SEPARATOR . $period . DIRECTORY_SEPARATOR;
            $filePath = $uploadDir . $filename;

            // Vérifier que le fichier existe et est dans le bon dossier
            if (!file_exists($filePath)) {
                return ['success' => false, 'error' => 'Fichier introuvable'];
            }

            // Vérifier que le chemin est bien dans le dossier uploads/invoices
            $realPath = realpath($filePath);
            $realUploadDir = realpath($uploadDir);
            // Si realpath échoue, c'est que le fichier n'existe pas
            if ($realPath === false) {
                return ['success' => false, 'error' => 'Fichier introuvable (chemin invalide)'];
            }
            if ($realUploadDir === false || strpos($realPath, $realUploadDir) !== 0) {
                return ['success' => false, 'error' => 'Chemin non autorisé'];
            }

            // Supprimer le fichier
            if (unlink($filePath)) {
                error_log("Facture supprimée : $filePath");
                return ['success' => true, 'message' => 'Facture supprimée avec succès'];
            } else {
                return ['success' => false, 'error' => 'Impossible de supprimer le fichier'];
            }

        } catch (\Exception $e) {
            error_log('Erreur deleteInvoice: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Erreur lors de la suppression'];
        }
    }

    /**
     * Générer une facture de test avec les paramètres de société actuels
     */
    public function generateTestInvoice()
    {
        // Vérifier les droits admin
        $isAdmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') ||
                   (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

        if (!$isAdmin) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Accès non autorisé']);
            return;
        }

        $fpdfPath = __DIR__ . '/../lib/fpdf.php';
        if (!file_exists($fpdfPath)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'FPDF library not found']);
            return;
        }

        require_once $fpdfPath;

        try {
            // Récupérer les données de test
            $testData = isset($_POST['testData']) ? json_decode($_POST['testData'], true) : [];

            // Récupérer les paramètres de société
            $companySettings = new CompanySettings($this->db);
            $settings = $companySettings->getAllSettings();

            // Valeurs par défaut avec les nouveaux champs
            $companyName = $settings['success'] ? ($settings['data']['company_name'] ?? 'FLY IT SWISS Sàrl') : 'FLY IT SWISS Sàrl';
            $companyAddress = $settings['success'] ? ($settings['data']['company_address'] ?? '12 Pl. de la Gare') : '12 Pl. de la Gare';
            $companyCity = $settings['success'] ? ($settings['data']['company_city'] ?? '1003 Lausanne') : '1003 Lausanne';
            $companyCountry = $settings['success'] ? ($settings['data']['company_country'] ?? 'Suisse') : 'Suisse';
            $companyIde = $settings['success'] ? ($settings['data']['company_ide'] ?? 'CHE-447.130.824') : 'CHE-447.130.824';
            $companyVat = $settings['success'] ? ($settings['data']['company_vat'] ?? 'CHE-447.130.824 TVA') : 'CHE-447.130.824 TVA';
            $companyRc = $settings['success'] ? ($settings['data']['company_rc'] ?? 'CH-550-1234567-2') : 'CH-550-1234567-2';
            $companyEmail = $settings['success'] ? ($settings['data']['company_email'] ?? 'recrutement@fly-it.tech') : 'recrutement@fly-it.tech';
            $companyPhone = $settings['success'] ? ($settings['data']['company_phone'] ?? '0625101553') : '0625101553';
            $bankName = $settings['success'] ? ($settings['data']['bank_name'] ?? 'Compte FLY IT SWISS Sàrl') : 'Compte FLY IT SWISS Sàrl';
            $bankIban = $settings['success'] ? ($settings['data']['bank_iban'] ?? 'CH31 0024 3243 6312 7001 C') : 'CH31 0024 3243 6312 7001 C';
            $bankBic = $settings['success'] ? ($settings['data']['bank_bic'] ?? 'UBSWCHZH80A') : 'UBSWCHZH80A';
            $paymentInstructions = $settings['success'] ? ($settings['data']['payment_instructions'] ?? '') : '';
            $footerText = $settings['success'] ? ($settings['data']['invoice_footer_text'] ?? '') : '';
            $legalText = $settings['success'] ? ($settings['data']['invoice_legal_text'] ?? '') : '';

            // Créer le PDF
            $pdf = new \FPDF('P', 'mm', 'A4');
            $pdf->AddPage();
            $pdf->SetAutoPageBreak(true, 20);

            // Header avec logo
            $logoPath = dirname(__DIR__) . '/assets/images/img/new-logo-for-pdf.png';
            if (file_exists($logoPath)) {
                $pdf->Image($logoPath, 10, 10, 40);
            }

            // Informations société (à droite)
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->SetXY(130, 10);
            $pdf->Cell(70, 6, $this->convertEncoding($companyName), 0, 1, 'R');
            $pdf->SetFont('Arial', '', 9);
            $pdf->SetX(130);
            $pdf->Cell(70, 5, $this->convertEncoding($companyAddress), 0, 1, 'R');
            $pdf->SetX(130);
            $pdf->Cell(70, 5, $this->convertEncoding("$companyCity, $companyCountry"), 0, 1, 'R');
            $pdf->SetX(130);
            $pdf->Cell(70, 5, $this->convertEncoding("Tél: $companyPhone"), 0, 1, 'R');
            $pdf->SetX(130);
            $pdf->Cell(70, 5, $this->convertEncoding("Email: $companyEmail"), 0, 1, 'R');

            $pdf->Ln(10);

            // Titre
            $pdf->SetFont('Arial', 'B', 16);
            $pdf->Cell(190, 10, $this->convertEncoding('FACTURE DE DÉMONSTRATION'), 0, 1, 'C');
            $pdf->Ln(5);

            // Informations client (test)
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->Cell(100, 6, $this->convertEncoding('CLIENT:'), 0, 1);
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(100, 5, $this->convertEncoding($testData['clientName']), 0, 1);
            $pdf->Cell(100, 5, $this->convertEncoding($testData['clientAddress']), 0, 1);
            $pdf->Cell(100, 5, $this->convertEncoding('TVA: ' . $testData['clientTva']), 0, 1);

            // Détails facture
            $pdf->SetXY(130, 75);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(30, 6, $this->convertEncoding('N° Facture:'), 0, 0);
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(40, 6, $this->convertEncoding($testData['invoiceNumber']), 0, 1);

            $pdf->SetX(130);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(30, 6, $this->convertEncoding('Date:'), 0, 0);
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(40, 6, date('d/m/Y'), 0, 1);

            $pdf->SetX(130);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(30, 6, $this->convertEncoding('Bon commande:'), 0, 0);
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(40, 6, $this->convertEncoding($testData['purchaseOrder']), 0, 1);

            $pdf->Ln(10);

            // Tableau des prestations
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->SetFillColor(240, 240, 240);
            $pdf->Cell(90, 8, $this->convertEncoding('Description'), 1, 0, 'C', true);
            $pdf->Cell(25, 8, $this->convertEncoding('Quantité'), 1, 0, 'C', true);
            $pdf->Cell(30, 8, $this->convertEncoding('Prix unitaire'), 1, 0, 'C', true);
            $pdf->Cell(25, 8, $this->convertEncoding('TVA (%)'), 1, 0, 'C', true);
            $pdf->Cell(30, 8, $this->convertEncoding('Total HT'), 1, 1, 'C', true);

            // Ligne de test
            $pdf->SetFont('Arial', '', 9);
            $totalHT = floatval($testData['tjm']) * floatval($testData['totalDays']);
            $pdf->Cell(90, 8, $this->convertEncoding($testData['projet']), 1, 0, 'L');
            $pdf->Cell(25, 8, $this->convertEncoding($testData['totalDays'] . ' jours'), 1, 0, 'C');
            $pdf->Cell(30, 8, $this->convertEncoding($testData['tjm'] . ' CHF'), 1, 0, 'R');
            $pdf->Cell(25, 8, '0%', 1, 0, 'C');
            $pdf->Cell(30, 8, $this->convertEncoding(number_format($totalHT, 2, '.', "'") . ' CHF'), 1, 1, 'R');

            $pdf->Ln(5);

            // Totaux
            $pdf->SetX(130);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(30, 6, $this->convertEncoding('Total HT:'), 0, 0);
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(40, 6, $this->convertEncoding(number_format($totalHT, 2, '.', "'") . ' CHF'), 0, 1, 'R');

            $pdf->SetX(130);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell(30, 6, $this->convertEncoding('TVA (0%):'), 0, 0);
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(40, 6, $this->convertEncoding('0.00 CHF'), 0, 1, 'R');

            $pdf->SetX(130);
            $pdf->SetFont('Arial', 'B', 12);
            $pdf->Cell(30, 8, $this->convertEncoding('TOTAL TTC:'), 0, 0);
            $pdf->SetFont('Arial', 'B', 12);
            $pdf->Cell(40, 8, $this->convertEncoding(number_format($totalHT, 2, '.', "'") . ' CHF'), 0, 1, 'R');

            $pdf->Ln(10);

            // Informations bancaires
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->Cell(190, 6, $this->convertEncoding('INFORMATIONS BANCAIRES'), 0, 1);
            $pdf->SetFont('Arial', '', 9);
            $pdf->Cell(190, 5, $this->convertEncoding("Banque: $bankName"), 0, 1);
            $pdf->Cell(190, 5, $this->convertEncoding("IBAN: $bankIban"), 0, 1);
            $pdf->Cell(190, 5, $this->convertEncoding("BIC/SWIFT: $bankBic"), 0, 1);

            // Instructions de paiement si présentes
            if (!empty($paymentInstructions)) {
                $pdf->Ln(5);
                $pdf->SetFont('Arial', 'B', 10);
                $pdf->Cell(190, 6, $this->convertEncoding('INSTRUCTIONS DE VIREMENT'), 0, 1);
                $pdf->SetFont('Arial', '', 9);
                $pdf->MultiCell(190, 5, $this->convertEncoding($paymentInstructions), 0, 'L');
            }

            // Position Y pour le pied de page
            $pdf->SetY(-50);

            // Texte de pied de page
            if (!empty($footerText)) {
                $pdf->SetFont('Arial', 'I', 8);
                $pdf->MultiCell(190, 4, $this->convertEncoding($footerText), 0, 'C');
                $pdf->Ln(2);
            }

            // Mentions légales
            if (!empty($legalText)) {
                $pdf->SetFont('Arial', '', 7);
                $pdf->MultiCell(190, 3, $this->convertEncoding($legalText), 0, 'C');
            } else {
                // Footer par défaut avec infos société suisses
                $pdf->SetFont('Arial', '', 7);
                $pdf->Cell(190, 4, "S" . chr(224) . "rl - IDE: " . $companyIde . " - TVA: " . $companyVat . " - RC: " . $companyRc, 0, 1, 'C');
            }

            // Nettoyer l'output buffer pour compatibilité Adobe
            while (ob_get_level()) {
                ob_end_clean();
            }

            // Sortie du PDF avec headers propres
            $filename = 'Facture_Test_' . date('Y-m-d') . '.pdf';
            $tempFile = sys_get_temp_dir() . '/' . $filename;
            $pdf->Output('F', $tempFile);

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($tempFile));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            readfile($tempFile);
            unlink($tempFile);
            exit;

        } catch (\Exception $e) {
            error_log('Erreur generateTestInvoice: ' . $e->getMessage());
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Erreur lors de la génération: ' . $e->getMessage()]);
        }
    }
}