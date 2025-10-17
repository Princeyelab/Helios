<?php
// Script pour récupérer les IDs des utilisateurs actifs
try {
    $pdo = new PDO('mysql:host=db;dbname=helios_db', 'root', 'root_super_secure_password_2025');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Récupérer les utilisateurs actifs (avec les bonnes colonnes)
    $stmt = $pdo->query("SELECT id, CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) as name, email FROM users WHERE status = 'active' LIMIT 10");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "Utilisateurs trouvés dans la base:\n";
    echo "================================\n";
    foreach ($users as $user) {
        echo "ID: {$user['id']} - {$user['email']} - {$user['name']}\n";
    }

    // Créer un fichier JSON d'exemple avec des documents pour ces utilisateurs
    $documents = [];
    $docTypes = ['contract', 'payslip', 'certificate', 'id_card', 'cv', 'other'];
    $docNames = [
        'contract' => 'Contrat de travail',
        'payslip' => 'Fiche de paie',
        'certificate' => 'Certificat',
        'id_card' => 'Carte identité',
        'cv' => 'Curriculum Vitae',
        'other' => 'Document administratif'
    ];

    foreach ($users as $index => $user) {
        // Créer 2-3 documents par utilisateur
        $numDocs = rand(2, 3);
        for ($i = 0; $i < $numDocs; $i++) {
            $type = $docTypes[array_rand($docTypes)];
            $filename = 'doc_' . $user['id'] . '_' . uniqid() . '.pdf';

            $documents[] = [
                'id' => count($documents) + 1,
                'user_id' => $user['id'],
                'uploaded_by' => 1, // Admin
                'upload_type' => 'admin',
                'filename' => $filename,
                'encrypted_path' => $filename,
                'original_name' => $docNames[$type] . ' - ' . $user['email'],
                'type' => $type,
                'category' => null,
                'version' => 1,
                'is_latest' => 1,
                'file_size' => rand(100000, 5000000), // Entre 100KB et 5MB
                'mime_type' => 'application/pdf',
                'verification_status' => 'verified',
                'created_at' => date('Y-m-d H:i:s', strtotime('-' . rand(1, 30) . ' days')),
                'updated_at' => null,
                'archived' => 0,
                'viewed_by_admin' => rand(0, 1),
                'viewed_by_user' => rand(0, 1),
                'viewed_by_employee' => rand(0, 1),
                'notification_sent' => 1,
                'description' => 'Document importé depuis la production'
            ];
        }
    }

    // Sauvegarder le JSON
    $jsonFile = '/var/www/html/documents_export_prod.json';
    file_put_contents($jsonFile, json_encode($documents, JSON_PRETTY_PRINT));

    echo "\n\nFichier JSON créé avec " . count($documents) . " documents\n";
    echo "Fichier: documents_export_prod.json\n";

} catch (Exception $e) {
    echo "Erreur: " . $e->getMessage() . "\n";
}