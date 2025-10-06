<?php
/**
 * Script d'exécution de migration - Production
 */

try {
    $pdo = new PDO('mysql:host=flyittaflyuser.mysql.db;dbname=flyittaflyuser;charset=utf8mb4', 'flyittaflyuser', 'HelloLyon2024');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "✓ Connexion établie\n";

    $sql = file_get_contents('/tmp/migrate_tjm_unification.sql');

    echo "✓ Fichier SQL chargé\n";

    // Exécuter les requêtes
    $pdo->exec($sql);

    echo "✓ Migration exécutée avec succès\n";

} catch (Exception $e) {
    echo "❌ Erreur: " . $e->getMessage() . "\n";
    exit(1);
}
