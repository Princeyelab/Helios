<?php
/**
 * Migration initiale - Setup Helios v1.0.0
 */

class Migration_1_0_0 extends MigrationBase {

    public function up() {
        echo "  📦 Installation initiale Helios v1.0.0\n";

        // Vérifier/créer les tables principales
        $tables = [
            // Table users
            "CREATE TABLE IF NOT EXISTS `users` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `firstname` varchar(100) DEFAULT NULL,
                `lastname` varchar(100) DEFAULT NULL,
                `email` varchar(255) NOT NULL,
                `password` varchar(255) DEFAULT NULL,
                `role` enum('admin','consultant','rh','commercial') DEFAULT 'consultant',
                `status` enum('active','inactive') DEFAULT 'active',
                `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `last_login` datetime DEFAULT NULL,
                `avatar` varchar(255) DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `email` (`email`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            // Table company_settings
            "CREATE TABLE IF NOT EXISTS `company_settings` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `setting_key` varchar(100) NOT NULL,
                `setting_value` text,
                `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                `updated_by` int(11) DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `setting_key` (`setting_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            // Table clients
            "CREATE TABLE IF NOT EXISTS `clients` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL,
                `contact_name` varchar(255) DEFAULT NULL,
                `email` varchar(255) DEFAULT NULL,
                `phone` varchar(50) DEFAULT NULL,
                `address` text,
                `city` varchar(100) DEFAULT NULL,
                `country` varchar(100) DEFAULT NULL,
                `vat_number` varchar(50) DEFAULT NULL,
                `status` enum('active','inactive') DEFAULT 'active',
                `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            // Table consultants
            "CREATE TABLE IF NOT EXISTS `consultants` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) DEFAULT NULL,
                `client_id` int(11) DEFAULT NULL,
                `tjm` decimal(10,2) DEFAULT NULL,
                `start_date` date DEFAULT NULL,
                `end_date` date DEFAULT NULL,
                `status` enum('active','inactive','pending') DEFAULT 'active',
                PRIMARY KEY (`id`),
                KEY `user_id` (`user_id`),
                KEY `client_id` (`client_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        ];

        foreach ($tables as $sql) {
            $this->db->exec($sql);
        }

        // Insérer les paramètres société par défaut (Suisse)
        $settings = [
            'company_name' => 'FLY IT SWISS Sàrl',
            'company_address' => '12 Pl. de la Gare',
            'company_city' => '1003 Lausanne',
            'company_country' => 'Suisse',
            'company_ide' => 'CHE-447.130.824',
            'company_vat' => 'CHE-447.130.824 TVA',
            'company_rc' => 'CH-550-1234567-2',
            'company_email' => 'recrutement@fly-it.tech',
            'company_phone' => '+41 21 123 45 67',
            'bank_name' => 'Compte FLY IT SWISS Sàrl',
            'bank_iban' => 'CH31 0024 3243 6312 7001 C',
            'bank_bic' => 'UBSWCHZH80A',
            'payment_instructions' => 'Merci d\'indiquer le numéro de facture dans la référence du virement.',
            'invoice_footer_text' => 'Escompte pour règlement anticipé : 0%',
            'invoice_legal_text' => 'Sàrl - Capital: CHF 20\'000 - RC: CH-550-1234567-2'
        ];

        $stmt = $this->db->prepare("
            INSERT INTO company_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");

        foreach ($settings as $key => $value) {
            $stmt->execute([$key, $value]);
        }

        // Créer un utilisateur admin par défaut
        $adminPassword = password_hash('Admin2025!', PASSWORD_DEFAULT);
        $this->db->exec("
            INSERT IGNORE INTO users (email, password, firstname, lastname, role, status)
            VALUES ('admin@fly-it.tech', '$adminPassword', 'Admin', 'Helios', 'admin', 'active')
        ");

        echo "  ✅ Structure de base créée\n";
        echo "  ✅ Paramètres société configurés\n";
        echo "  ✅ Utilisateur admin créé (admin@fly-it.tech / Admin2025!)\n";
    }

    public function down() {
        // Rollback si nécessaire
        echo "  🔙 Rollback v1.0.0\n";
    }
}
?>