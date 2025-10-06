<?php
// Script to export database via PhpMyAdmin container
$dbHost = 'helios-mysql';
$dbName = 'helios_esn';
$dbUser = 'root';
$dbPass = '';

try {
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Get all tables
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    $dump = "-- Helios ESN Database Dump\n";
    $dump .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
    $dump .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
    $dump .= "SET time_zone = \"+00:00\";\n\n";
    $dump .= "USE `helios_esn`;\n\n";

    foreach ($tables as $table) {
        // Table structure
        $createTable = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
        $dump .= "-- Table structure for `$table`\n";
        $dump .= "DROP TABLE IF EXISTS `$table`;\n";
        $dump .= $createTable[1] . ";\n\n";

        // Table data
        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            $dump .= "-- Data for table `$table`\n";
            foreach ($rows as $row) {
                $values = array_map(function($value) use ($pdo) {
                    if ($value === null) return 'NULL';
                    return $pdo->quote($value);
                }, array_values($row));
                $dump .= "INSERT INTO `$table` VALUES (" . implode(',', $values) . ");\n";
            }
            $dump .= "\n";
        }
    }

    file_put_contents('dump_final.sql', $dump);
    echo "Database exported successfully to dump_final.sql\n";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>