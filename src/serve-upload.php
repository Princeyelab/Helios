<?php
/**
 * Script pour servir les fichiers depuis le dossier uploads
 * Accès : /serve-upload.php?path=chat/filename.png
 */

// Récupérer le chemin demandé
$path = $_GET['path'] ?? '';

// Sécurité : empêcher la traversée de répertoires
$path = str_replace(['..', '\\'], '', $path);
$path = trim($path, '/');

if (empty($path)) {
    http_response_code(400);
    die('Chemin invalide');
}

// Construire le chemin complet
$fullPath = dirname(__DIR__) . '/uploads/' . $path;

// Vérifier que le fichier existe
if (!file_exists($fullPath) || !is_file($fullPath)) {
    http_response_code(404);
    die('Fichier non trouvé');
}

// Déterminer le type MIME
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $fullPath);
finfo_close($finfo);

// Envoyer les headers appropriés
header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($fullPath));
header('Cache-Control: public, max-age=3600');

// Envoyer le fichier
readfile($fullPath);