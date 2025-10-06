<?php

namespace Services;

use Exception;
use PDO;

/**
 * Service de détection intelligente de documents
 * Utilise l'API Claude d'Anthropic pour identifier automatiquement le type de document
 */
class DocumentDetectionService
{
    private $apiKey;
    private $db;
    private $apiUrl = 'https://api.anthropic.com/v1/messages';

    public function __construct(PDO $db = null)
    {
        // Charger la configuration
        $this->loadConfig();
        $this->db = $db;
    }

    /**
     * Charger la configuration depuis le fichier config
     */
    private function loadConfig()
    {
        $configFile = dirname(__DIR__, 2) . '/config/anthropic.php';
        if (file_exists($configFile)) {
            $config = require $configFile;
            $this->apiKey = $config['api_key'] ?? null;
        }
    }

    /**
     * Analyser un fichier uploadé et détecter son type
     * @param array $uploadedFile Le fichier $_FILES
     * @param int $userId L'ID de l'utilisateur
     * @return array Résultat de l'analyse
     */
    public function analyzeUploadedDocument($uploadedFile, $userId)
    {
        try {
            $extension = strtolower(pathinfo($uploadedFile['name'], PATHINFO_EXTENSION));

            // Pour les images, utiliser l'API Vision
            if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif'])) {
                return $this->analyzeImageWithAPI($uploadedFile['tmp_name'], $extension);
            }
            // Pour les PDF, extraire le texte d'abord
            elseif ($extension === 'pdf') {
                return $this->analyzePDF($uploadedFile['tmp_name']);
            }
            // Pour les autres types, analyse basique
            else {
                return $this->analyzeByFilename($uploadedFile['name']);
            }
        } catch (Exception $e) {
            error_log("Erreur détection document: " . $e->getMessage());
            // En cas d'erreur, retourner une analyse basique
            return $this->analyzeByFilename($uploadedFile['name']);
        }
    }

    /**
     * Analyser une image avec l'API Claude Vision
     */
    private function analyzeImageWithAPI($filepath, $extension)
    {
        // Si pas de clé API, utiliser la détection basique
        if (!$this->apiKey) {
            return $this->analyzeByContent(file_get_contents($filepath));
        }

        // Encoder l'image en base64
        $imageData = base64_encode(file_get_contents($filepath));
        $mediaType = ($extension === 'jpg') ? 'jpeg' : $extension;

        // Préparer la requête pour l'API
        $payload = [
            'model' => 'claude-3-haiku-20240307', // Modèle plus rapide et économique
            'max_tokens' => 200,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'image',
                            'source' => [
                                'type' => 'base64',
                                'media_type' => "image/$mediaType",
                                'data' => $imageData
                            ]
                        ],
                        [
                            'type' => 'text',
                            'text' => "Analyse ce document administratif et retourne UNIQUEMENT un JSON structuré avec ces informations:
                            {
                                \"document_type\": \"CNI|PASSEPORT|RIB|CARTE_VITALE|CONTRAT|AUTRE\",
                                \"person_name\": \"Prénom Nom (si lisible)\",
                                \"document_category\": \"identity|bank|social|contract|other\",
                                \"confidence_score\": 0.0 à 1.0,
                                \"suggested_name\": \"Nom descriptif suggéré en français\"
                            }
                            IMPORTANT: Réponds UNIQUEMENT avec le JSON, sans autre texte ni markdown."
                        ]
                    ]
                ]
            ],
            'temperature' => 0.1 // Réponse plus déterministe
        ];

        // Appel à l'API
        $response = $this->callAnthropicAPI($payload);

        if ($response && isset($response['content'][0]['text'])) {
            $jsonStr = $response['content'][0]['text'];
            // Nettoyer le JSON si nécessaire
            $jsonStr = trim(str_replace(['```json', '```', '\n'], '', $jsonStr));
            $result = json_decode($jsonStr, true);

            if ($result) {
                return [
                    'type' => $this->mapDocumentType($result['document_type']),
                    'category' => $result['document_category'] ?? 'other',
                    'original_name' => $result['suggested_name'] ?? 'Document',
                    'person_name' => $result['person_name'] ?? null,
                    'confidence' => $result['confidence_score'] ?? 0.5,
                    'is_duplicate' => false
                ];
            }
        }

        // Fallback si l'API échoue
        return $this->analyzeByContent(file_get_contents($filepath));
    }

    /**
     * Analyser un PDF
     */
    private function analyzePDF($filepath)
    {
        // Extraire le texte du PDF (nécessite pdftotext installé)
        $text = '';

        // Essayer d'extraire le texte
        if (function_exists('shell_exec')) {
            $text = shell_exec("pdftotext '$filepath' - 2>/dev/null");
        }

        if (!empty($text)) {
            return $this->analyzeTextContent($text);
        }

        // Si pas de texte extrait, traiter comme une image (PDF scanné)
        // Convertir la première page en image pour analyse
        if (function_exists('shell_exec')) {
            $tempImage = sys_get_temp_dir() . '/pdf_' . uniqid() . '.jpg';
            shell_exec("convert -density 150 '$filepath[0]' '$tempImage' 2>/dev/null");

            if (file_exists($tempImage)) {
                $result = $this->analyzeImageWithAPI($tempImage, 'jpg');
                unlink($tempImage);
                return $result;
            }
        }

        return $this->getDefaultAnalysis();
    }

    /**
     * Analyser le contenu texte
     */
    private function analyzeTextContent($text)
    {
        $text_lower = mb_strtolower($text);

        // Détection par mots-clés
        if (strpos($text_lower, 'carte nationale d\'identité') !== false ||
            strpos($text_lower, 'république française') !== false) {
            return [
                'type' => 'administrative',  // Valeur ENUM valide
                'category' => 'identity',
                'original_name' => "Carte d'identité",
                'confidence' => 0.95,
                'is_duplicate' => false
            ];
        }

        if (strpos($text_lower, 'passeport') !== false ||
            strpos($text_lower, 'passport') !== false) {
            return [
                'type' => 'administrative',  // Valeur ENUM valide
                'category' => 'identity',
                'original_name' => 'Passeport',
                'confidence' => 0.95,
                'is_duplicate' => false
            ];
        }

        if (strpos($text_lower, 'relevé d\'identité bancaire') !== false ||
            strpos($text_lower, 'iban') !== false ||
            strpos($text_lower, 'bic') !== false) {
            return [
                'type' => 'administrative',  // Valeur ENUM valide
                'category' => 'bank',
                'original_name' => 'RIB',
                'confidence' => 0.9,
                'is_duplicate' => false
            ];
        }

        if (strpos($text_lower, 'carte vitale') !== false ||
            strpos($text_lower, 'assurance maladie') !== false ||
            strpos($text_lower, 'sécurité sociale') !== false) {
            return [
                'type' => 'administrative',  // Valeur ENUM valide
                'category' => 'social',
                'original_name' => 'Carte vitale',
                'confidence' => 0.9,
                'is_duplicate' => false
            ];
        }

        if (strpos($text_lower, 'contrat de travail') !== false ||
            strpos($text_lower, 'contrat à durée') !== false) {
            return [
                'type' => 'contract',  // Valeur ENUM valide
                'category' => 'contract',
                'original_name' => 'Contrat de travail',
                'confidence' => 0.85,
                'is_duplicate' => false
            ];
        }

        if (strpos($text_lower, 'diplôme') !== false ||
            strpos($text_lower, 'certificat') !== false ||
            strpos($text_lower, 'attestation') !== false) {
            return [
                'type' => 'certificate',  // Valeur ENUM valide
                'category' => 'diploma',
                'original_name' => 'Diplôme/Certificat',
                'confidence' => 0.8,
                'is_duplicate' => false
            ];
        }

        return $this->getDefaultAnalysis();
    }

    /**
     * Analyse basique par nom de fichier
     */
    private function analyzeByFilename($filename)
    {
        $filename_lower = mb_strtolower($filename);

        if (strpos($filename_lower, 'cni') !== false ||
            strpos($filename_lower, 'identity') !== false ||
            strpos($filename_lower, 'identite') !== false) {
            return [
                'type' => 'administrative',  // Valeur ENUM valide
                'category' => 'identity',
                'original_name' => "Carte d'identité",
                'confidence' => 0.7,
                'is_duplicate' => false
            ];
        }

        if (strpos($filename_lower, 'passeport') !== false ||
            strpos($filename_lower, 'passport') !== false) {
            return [
                'type' => 'administrative',  // Valeur ENUM valide
                'category' => 'identity',
                'original_name' => 'Passeport',
                'confidence' => 0.7,
                'is_duplicate' => false
            ];
        }

        if (strpos($filename_lower, 'rib') !== false) {
            return [
                'type' => 'administrative',  // Valeur ENUM valide
                'category' => 'bank',
                'original_name' => 'RIB',
                'confidence' => 0.7,
                'is_duplicate' => false
            ];
        }

        if (strpos($filename_lower, 'vitale') !== false ||
            strpos($filename_lower, 'social') !== false) {
            return [
                'type' => 'administrative',  // Valeur ENUM valide
                'category' => 'social',
                'original_name' => 'Carte vitale',
                'confidence' => 0.7,
                'is_duplicate' => false
            ];
        }

        if (strpos($filename_lower, 'contrat') !== false ||
            strpos($filename_lower, 'contract') !== false) {
            return [
                'type' => 'contract',  // Valeur ENUM valide
                'category' => 'contract',
                'original_name' => 'Contrat',
                'confidence' => 0.6,
                'is_duplicate' => false
            ];
        }

        if (strpos($filename_lower, 'diplom') !== false ||
            strpos($filename_lower, 'certificat') !== false ||
            strpos($filename_lower, 'attestation') !== false) {
            return [
                'type' => 'certificate',  // Valeur ENUM valide
                'category' => 'diploma',
                'original_name' => 'Diplôme/Certificat',
                'confidence' => 0.6,
                'is_duplicate' => false
            ];
        }

        return $this->getDefaultAnalysis();
    }

    /**
     * Analyse basique par contenu binaire (pour images sans API)
     */
    private function analyzeByContent($content)
    {
        // Analyse très basique si pas d'API disponible
        // On pourrait implémenter une détection OCR locale ici
        return $this->getDefaultAnalysis();
    }

    /**
     * Vérifier si un document similaire existe déjà
     * @param int $userId ID de l'utilisateur
     * @param string $category Catégorie du document
     * @param string $checksum MD5 du fichier
     * @return bool|array False si pas de doublon, sinon info du doublon
     */
    public function checkForDuplicate($userId, $category, $checksum)
    {
        if (!$this->db) {
            return false;
        }

        try {
            // Chercher un document avec le même checksum pour cet utilisateur
            $stmt = $this->db->prepare("
                SELECT id, original_name, filename, created_at
                FROM documents
                WHERE user_id = ?
                AND MD5(CONCAT(user_id, filename)) = ?
                LIMIT 1
            ");
            $stmt->execute([$userId, $checksum]);

            $duplicate = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($duplicate) {
                return $duplicate;
            }

            // Chercher par catégorie pour éviter les doublons logiques
            // (ex: deux CNI différentes pour la même personne)
            if (in_array($category, ['identity', 'bank', 'social'])) {
                $stmt = $this->db->prepare("
                    SELECT id, original_name, filename, created_at
                    FROM documents
                    WHERE user_id = ?
                    AND category = ?
                    ORDER BY created_at DESC
                    LIMIT 1
                ");
                $stmt->execute([$userId, $category]);

                $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    return [
                        'id' => $existing['id'],
                        'original_name' => $existing['original_name'],
                        'filename' => $existing['filename'],
                        'is_category_duplicate' => true,
                        'message' => "Un document de type '$category' existe déjà pour cet utilisateur"
                    ];
                }
            }

            return false;
        } catch (Exception $e) {
            error_log("Erreur vérification doublon: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Appeler l'API Anthropic
     */
    private function callAnthropicAPI($payload)
    {
        if (!$this->apiKey) {
            return null;
        }

        $ch = curl_init($this->apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-API-Key: ' . $this->apiKey,
                'anthropic-version: 2023-06-01'
            ],
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            return json_decode($response, true);
        }

        error_log("Erreur API Anthropic: HTTP $httpCode - $response");
        return null;
    }

    /**
     * Mapper le type de document détecté vers les valeurs ENUM de la BDD
     */
    private function mapDocumentType($type)
    {
        // Mapping vers les valeurs acceptées par l'ENUM de la BDD
        // ENUM: ('contract','certificate','administrative','other')
        $mapping = [
            'CNI' => 'administrative',
            'PASSEPORT' => 'administrative',
            'RIB' => 'administrative',
            'CARTE_VITALE' => 'administrative',
            'CONTRAT' => 'contract',
            'DIPLOME' => 'certificate',
            'CERTIFICAT' => 'certificate',
            'AUTRE' => 'other'
        ];

        return $mapping[$type] ?? 'other';
    }

    /**
     * Retourner une analyse par défaut
     */
    private function getDefaultAnalysis()
    {
        return [
            'type' => 'other',  // Valeur ENUM valide : ('contract','certificate','administrative','other')
            'category' => 'other',
            'original_name' => 'Document',
            'confidence' => 0.1,
            'is_duplicate' => false
        ];
    }

    /**
     * Obtenir une suggestion de nom de fichier standardisé
     */
    public function getSuggestedFilename($userId, $category, $extension)
    {
        $prefix = strtoupper($category);
        $timestamp = time();
        $year = date('Y');

        // Format : CATEGORY_USERID_YEAR_TIMESTAMP.extension
        return "{$prefix}_{$userId}_{$year}_{$timestamp}.{$extension}";
    }
}