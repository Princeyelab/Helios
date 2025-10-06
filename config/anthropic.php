<?php
/**
 * Configuration pour l'API Anthropic Claude
 *
 * Pour obtenir une clé API :
 * 1. Créer un compte sur https://console.anthropic.com
 * 2. Générer une clé API dans les paramètres
 * 3. Remplacer 'YOUR_API_KEY_HERE' par votre clé
 */

return [
    // Clé API Anthropic - Utilise la variable d'environnement ou cherche dans $_ENV
    'api_key' => getenv('ANTHROPIC_API_KEY') ?: ($_ENV['ANTHROPIC_API_KEY'] ?? ''),

    // Modèle à utiliser (claude-3-haiku est plus rapide et économique)
    'model' => 'claude-3-haiku-20240307',

    // Activation de la détection automatique
    'auto_detection_enabled' => true,

    // Seuil de confiance minimum pour appliquer la détection
    'confidence_threshold' => 0.6,

    // Types de fichiers à analyser
    'supported_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'pdf'],

    // Catégories uniques (un seul document de chaque type par utilisateur)
    'unique_categories' => ['identity', 'bank', 'social'],

    // Limites
    'max_file_size' => 10 * 1024 * 1024, // 10 MB pour l'analyse
    'api_timeout' => 30, // secondes

    // Mode debug (logs détaillés)
    'debug' => false
];