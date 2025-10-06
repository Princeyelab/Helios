<?php
session_start();
require_once __DIR__ . '/config/database.php';

// Sécurité : vérifier qu'on est admin
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    die("Accès refusé. Seuls les administrateurs peuvent exécuter ce script.");
}

echo "<!DOCTYPE html>
<html>
<head>
    <title>Import CSV Users</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .success { color: green; }
        .error { color: red; }
        .update { color: orange; }
        .skip { color: gray; }
    </style>
</head>
<body>
<h1>Import des données utilisateurs depuis CSV</h1>";

try {
    $db = getDB();

    // Vérifier si la colonne hire_date existe, sinon l'ajouter
    $stmt = $db->prepare("SHOW COLUMNS FROM users LIKE 'hire_date'");
    $stmt->execute();
    if (!$stmt->fetch()) {
        echo "<p>Ajout de la colonne hire_date...</p>";
        $db->exec("ALTER TABLE users ADD COLUMN hire_date DATE DEFAULT NULL AFTER created_at");
    }

    // Vérifier si la colonne country existe (déjà créée précédemment)
    $stmt = $db->prepare("SHOW COLUMNS FROM users LIKE 'country'");
    $stmt->execute();
    if (!$stmt->fetch()) {
        echo "<p>Ajout de la colonne country...</p>";
        $db->exec("ALTER TABLE users ADD COLUMN country VARCHAR(100) DEFAULT 'Suisse'");
    }

    // Lire le fichier CSV
    $csvFile = 'C:\Users\tarik\Downloads\Fiche contact - Fly IT - ressources.csv';
    if (!file_exists($csvFile)) {
        die("<p class='error'>Fichier CSV non trouvé : $csvFile</p>");
    }

    $handle = fopen($csvFile, 'r');
    if (!$handle) {
        die("<p class='error'>Impossible d'ouvrir le fichier CSV</p>");
    }

    // Lire l'en-tête
    $header = fgetcsv($handle, 0, ',');

    // Trouver les indices des colonnes importantes
    $indices = [
        'nom' => array_search('Nom', $header),
        'prenom' => array_search('Prénom', $header),
        'email' => array_search('Email 1', $header),
        'telephone' => array_search('Téléphone 1', $header),
        'salaire' => array_search('Salaires', $header),
        'date_demarrage' => array_search('Date de démarrage', $header),
        'ville' => array_search('Ville', $header),
        'pays' => array_search('Pays', $header),
        'adresse' => array_search('Adresse', $header),
        'code_postal' => array_search('Code Postal', $header),
        'fonction' => array_search('Fonction', $header),
        'titre' => array_search('Titre', $header),
        'etat' => array_search('État', $header),
    ];

    echo "<table>";
    echo "<tr><th>Nom</th><th>Prénom</th><th>Email</th><th>Salaire</th><th>Date démarrage</th><th>Pays</th><th>Action</th></tr>";

    $updated = 0;
    $created = 0;
    $skipped = 0;

    // Lire chaque ligne
    while (($data = fgetcsv($handle, 0, ',')) !== FALSE) {
        $nom = trim($data[$indices['nom']] ?? '');
        $prenom = trim($data[$indices['prenom']] ?? '');
        $email = trim($data[$indices['email']] ?? '');

        if (empty($nom) || empty($prenom)) {
            continue; // Ignorer les lignes sans nom/prénom
        }

        // Nettoyer le salaire (enlever €, espaces, etc.)
        $salaire = $data[$indices['salaire']] ?? '';
        $salaire = preg_replace('/[^0-9]/', '', $salaire);
        $salaire = !empty($salaire) ? intval($salaire) : null;

        // Formater la date de démarrage
        $dateStr = $data[$indices['date_demarrage']] ?? '';
        $hire_date = null;
        if (!empty($dateStr)) {
            // Essayer différents formats
            $formats = ['d/m/Y', 'Y-m-d', 'd/m/y', 'd.m.Y'];
            foreach ($formats as $format) {
                $date = DateTime::createFromFormat($format, $dateStr);
                if ($date) {
                    $hire_date = $date->format('Y-m-d');
                    break;
                }
            }
        }

        // Déterminer le pays
        $pays = $data[$indices['pays']] ?? 'Suisse';
        $country = (stripos($pays, 'France') !== false) ? 'France' : 'Suisse';

        // Autres champs
        $telephone = $data[$indices['telephone']] ?? '';
        $ville = $data[$indices['ville']] ?? '';
        $adresse = $data[$indices['adresse']] ?? '';
        $code_postal = $data[$indices['code_postal']] ?? '';
        $fonction = $data[$indices['fonction']] ?? '';
        $titre = $data[$indices['titre']] ?? '';

        echo "<tr>";
        echo "<td>$nom</td>";
        echo "<td>$prenom</td>";
        echo "<td>$email</td>";
        echo "<td>" . ($salaire ? "$salaire €" : '-') . "</td>";
        echo "<td>" . ($hire_date ?? '-') . "</td>";
        echo "<td>$country</td>";

        // Vérifier si l'utilisateur existe
        $stmt = $db->prepare("SELECT id FROM users WHERE (email = ? OR (first_name = ? AND last_name = ?))");
        $stmt->execute([$email, $prenom, $nom]);
        $user = $stmt->fetch();

        if ($user) {
            // Mettre à jour l'utilisateur existant
            $updates = [];
            $params = [];

            if ($salaire) {
                $updates[] = "salary = ?";
                $params[] = $salaire;
            }
            if ($hire_date) {
                $updates[] = "hire_date = ?";
                $params[] = $hire_date;
            }
            if ($country) {
                $updates[] = "country = ?";
                $params[] = $country;
            }
            if ($ville) {
                $updates[] = "city = ?";
                $params[] = $ville;
            }
            if ($telephone) {
                $updates[] = "phone = ?";
                $params[] = $telephone;
            }
            if ($adresse) {
                $updates[] = "address = ?";
                $params[] = $adresse;
            }
            if ($code_postal) {
                $updates[] = "postal_code = ?";
                $params[] = $code_postal;
            }
            if ($titre || $fonction) {
                $updates[] = "position = ?";
                $params[] = $titre ?: $fonction;
            }

            if (!empty($updates)) {
                $params[] = $user['id'];
                $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
                echo "<td class='update'>✓ Mis à jour</td>";
                $updated++;
            } else {
                echo "<td class='skip'>- Aucune modification</td>";
                $skipped++;
            }
        } else if (!empty($email)) {
            // Créer un nouvel utilisateur (seulement si on a un email)
            $password_hash = password_hash('Helios2024!', PASSWORD_DEFAULT);
            $role = 'user'; // Par défaut
            $status = 'active';

            // Déterminer le rôle basé sur le titre
            if (stripos($titre, 'directeur') !== false || $nom === 'GILANI') {
                $role = 'admin';
            } else if (stripos($titre, 'manager') !== false || stripos($titre, 'responsable') !== false) {
                $role = 'manager';
            }

            $stmt = $db->prepare("
                INSERT INTO users (
                    first_name, last_name, email, password_hash, role, status,
                    salary, hire_date, country, city, phone, address, postal_code, position, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");

            $stmt->execute([
                $prenom, $nom, $email, $password_hash, $role, $status,
                $salaire, $hire_date, $country, $ville, $telephone, $adresse, $code_postal, $titre ?: $fonction
            ]);

            echo "<td class='success'>✓ Créé</td>";
            $created++;
        } else {
            echo "<td class='skip'>- Email manquant</td>";
            $skipped++;
        }

        echo "</tr>";
    }

    echo "</table>";

    fclose($handle);

    echo "<div style='margin-top: 20px; padding: 15px; background: #f0f8ff; border-radius: 5px;'>";
    echo "<h3>Résumé de l'import :</h3>";
    echo "<p class='success'>✓ Utilisateurs créés : $created</p>";
    echo "<p class='update'>✓ Utilisateurs mis à jour : $updated</p>";
    echo "<p class='skip'>- Utilisateurs ignorés : $skipped</p>";
    echo "</div>";

} catch (Exception $e) {
    echo "<p class='error'>Erreur : " . $e->getMessage() . "</p>";
}
?>

<p style="margin-top: 30px;">
    <a href="/dashboard" style="padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px;">
        Retour au Dashboard
    </a>
</p>
</body>
</html>