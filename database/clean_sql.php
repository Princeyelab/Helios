<?php
// Script pour nettoyer le fichier SQL et enlever les DEFINER et procédures

$inputFile = __DIR__ . '/helios_complete.sql';
$outputFile = __DIR__ . '/helios_clean.sql';

$content = file_get_contents($inputFile);

// Enlever toutes les lignes DEFINER
$content = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s*/i', '', $content);

// Enlever les procédures stockées (entre DELIMITER $$ et DELIMITER ;)
$content = preg_replace('/DELIMITER\s+\$\$.*?DELIMITER\s+;/is', '', $content);

// Enlever les triggers s'il y en a
$content = preg_replace('/CREATE\s+TRIGGER.*?END;/is', '', $content);

// Remplacer le nom de la base de données
$content = str_replace('flyittaflyuser', 'helios_db', $content);

// Enlever les commentaires de la base de données source
$content = preg_replace('/--\s+Database:\s+`flyittaflyuser`.*?\n/i', '', $content);

// S'assurer qu'on utilise bien helios_db
$content = "-- Base de données Helios ESN\n" .
          "-- Import complet depuis Connect\n\n" .
          "USE helios_db;\n\n" .
          $content;

// Écrire le fichier nettoyé
file_put_contents($outputFile, $content);

echo "Fichier SQL nettoyé créé : helios_clean.sql\n";
echo "Taille originale : " . filesize($inputFile) . " octets\n";
echo "Taille nettoyée : " . filesize($outputFile) . " octets\n";
?>