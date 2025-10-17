<?php

namespace Models;

use PDO;
use Exception;

class Profile {
    private $pdo;

    public function __construct() {
        // Utiliser la fonction getDB() définie dans database.php
        require_once __DIR__ . '/../config/database.php';
        $this->pdo = getDB();

        if (!$this->pdo) {
            throw new Exception("Impossible de se connecter à la base de données");
        }
    }

    // Get complete profile information
    public function getProfile($userId) {
        try {
            // Get user basic info - Simplifier la requête pour éviter les erreurs
            $stmt = $this->pdo->prepare("
                SELECT u.*
                FROM users u
                WHERE u.id = ?
            ");
            $stmt->execute([$userId]);
            $profile = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$profile) {
                return null;
            }

            // Get skills
            $stmt = $this->pdo->prepare("
                SELECT skill_name, level
                FROM user_skills
                WHERE user_id = ?
                ORDER BY level DESC, skill_name
            ");
            $stmt->execute([$userId]);
            $profile['skills'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Get languages
            $stmt = $this->pdo->prepare("
                SELECT language, level
                FROM user_languages
                WHERE user_id = ?
                ORDER BY level DESC
            ");
            $stmt->execute([$userId]);
            $profile['languages'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Get certifications
            $stmt = $this->pdo->prepare("
                SELECT * FROM user_certifications
                WHERE user_id = ?
                ORDER BY obtained_date DESC
            ");
            $stmt->execute([$userId]);
            $profile['certifications'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Get documents
            $stmt = $this->pdo->prepare("
                SELECT * FROM user_documents
                WHERE user_id = ?
                ORDER BY upload_date DESC
            ");
            $stmt->execute([$userId]);
            $profile['documents'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Get recent activity
            $stmt = $this->pdo->prepare("
                SELECT * FROM user_activity
                WHERE user_id = ?
                ORDER BY activity_date DESC
                LIMIT 10
            ");
            $stmt->execute([$userId]);
            $profile['activities'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Get current project info - Commenté car les tables peuvent ne pas exister
            // $stmt = $this->pdo->prepare("
            //     SELECT p.*, c.name as client_name
            //     FROM projects p
            //     LEFT JOIN clients c ON p.client_id = c.id
            //     WHERE p.id IN (
            //         SELECT project_id FROM project_assignments
            //         WHERE user_id = ? AND end_date IS NULL
            //     )
            // ");
            // $stmt->execute([$userId]);
            // $profile['current_project'] = $stmt->fetch(PDO::FETCH_ASSOC);
            $profile['current_project'] = null; // Temporairement

            return $profile;

        } catch (Exception $e) {
            error_log("Error getting profile: " . $e->getMessage());
            return null;
        }
    }

    // Update profile field
    public function updateField($userId, $field, $value) {
        try {
            $allowedFields = [
                'first_name', 'last_name', 'email', 'phone', 'position',
                'department', 'city', 'country', 'bio', 'linkedin', 'github',
                'emergency_contact', 'emergency_phone', 'tjm', 'hire_date', 'salary',
                'contract_type', 'status'
            ];

            if (!in_array($field, $allowedFields)) {
                throw new Exception("Field not allowed for update");
            }

            $stmt = $this->pdo->prepare("UPDATE users SET $field = ? WHERE id = ?");
            $result = $stmt->execute([$value, $userId]);

            if ($result) {
                $this->logActivity($userId, 'profile_update', "Updated $field");
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error updating profile field: " . $e->getMessage());
            return false;
        }
    }

    // Update profile photo
    public function updatePhoto($userId, $photoPath) {
        try {
            $stmt = $this->pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
            $result = $stmt->execute([$photoPath, $userId]);

            if ($result) {
                $this->logActivity($userId, 'photo_update', 'Updated profile photo');
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error updating photo: " . $e->getMessage());
            return false;
        }
    }

    // Add skill
    public function addSkill($userId, $skill, $level = 50) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO user_skills (user_id, skill_name, level)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE level = VALUES(level)
            ");
            $result = $stmt->execute([$userId, $skill, $level]);

            if ($result) {
                $this->logActivity($userId, 'skill_add', "Added skill: $skill");
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error adding skill: " . $e->getMessage());
            return false;
        }
    }

    // Remove skill
    public function removeSkill($userId, $skill) {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM user_skills
                WHERE user_id = ? AND skill_name = ?
            ");
            return $stmt->execute([$userId, $skill]);

        } catch (Exception $e) {
            error_log("Error removing skill: " . $e->getMessage());
            return false;
        }
    }

    // Add language
    public function addLanguage($userId, $language, $level) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO user_languages (user_id, language, level)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE level = VALUES(level)
            ");
            $result = $stmt->execute([$userId, $language, $level]);

            if ($result) {
                $this->logActivity($userId, 'language_add', "Added language: $language");
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error adding language: " . $e->getMessage());
            return false;
        }
    }

    // Add certification
    public function addCertification($userId, $data) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO user_certifications
                (user_id, name, issuer, obtained_date, expiry_date, credential_id, credential_url)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $result = $stmt->execute([
                $userId,
                $data['name'],
                $data['issuer'] ?? null,
                $data['obtained_date'],
                $data['expiry_date'] ?? null,
                $data['credential_id'] ?? null,
                $data['credential_url'] ?? null
            ]);

            if ($result) {
                $this->logActivity($userId, 'certification_add', "Added certification: {$data['name']}");
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error adding certification: " . $e->getMessage());
            return false;
        }
    }

    // Remove certification
    public function removeCertification($userId, $certificationId) {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM user_certifications
                WHERE user_id = ? AND id = ?
            ");
            $result = $stmt->execute([$userId, $certificationId]);

            if ($result) {
                $this->logActivity($userId, 'certification_removed', "Removed certification ID: $certificationId");
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error removing certification: " . $e->getMessage());
            return false;
        }
    }

    // Upload document
    public function uploadDocument($userId, $data) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO user_documents
                (user_id, document_type, document_name, file_path, upload_date)
                VALUES (?, ?, ?, ?, NOW())
            ");

            $result = $stmt->execute([
                $userId,
                $data['type'],
                $data['name'],
                $data['path']
            ]);

            if ($result) {
                $this->logActivity($userId, 'document_upload', "Uploaded document: {$data['name']}");
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error uploading document: " . $e->getMessage());
            return false;
        }
    }

    // Get user documents
    public function getDocuments($userId, $type = null) {
        try {
            if ($type) {
                $stmt = $this->pdo->prepare("
                    SELECT * FROM user_documents
                    WHERE user_id = ? AND document_type = ?
                    ORDER BY upload_date DESC
                ");
                $stmt->execute([$userId, $type]);
            } else {
                $stmt = $this->pdo->prepare("
                    SELECT * FROM user_documents
                    WHERE user_id = ?
                    ORDER BY upload_date DESC
                ");
                $stmt->execute([$userId]);
            }

            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Error getting documents: " . $e->getMessage());
            return [];
        }
    }

    // Update password
    public function updatePassword($userId, $currentPassword, $newPassword) {
        try {
            // Verify current password
            $stmt = $this->pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!password_verify($currentPassword, $user['password_hash'])) {
                throw new Exception("Current password is incorrect");
            }

            // Update password
            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $this->pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $result = $stmt->execute([$newHash, $userId]);

            if ($result) {
                $this->logActivity($userId, 'password_change', 'Changed password');
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error updating password: " . $e->getMessage());
            throw $e;
        }
    }

    // Update notification settings
    public function updateNotificationSettings($userId, $settings) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO user_settings (user_id, setting_key, setting_value)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");

            foreach ($settings as $key => $value) {
                $stmt->execute([$userId, $key, $value]);
            }

            return true;

        } catch (Exception $e) {
            error_log("Error updating notification settings: " . $e->getMessage());
            return false;
        }
    }

    // Get notification settings
    public function getNotificationSettings($userId) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT setting_key, setting_value
                FROM user_settings
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);

            $settings = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }

            // Set defaults if not exists
            $defaults = [
                'email_notifications' => '1',
                'cra_reminders' => '1',
                'training_alerts' => '0',
                'request_updates' => '1'
            ];

            foreach ($defaults as $key => $value) {
                if (!isset($settings[$key])) {
                    $settings[$key] = $value;
                }
            }

            return $settings;

        } catch (Exception $e) {
            error_log("Error getting notification settings: " . $e->getMessage());
            return [];
        }
    }

    // Export user data
    public function exportUserData($userId) {
        try {
            $profile = $this->getProfile($userId);

            // Remove sensitive information
            unset($profile['password_hash']);

            return $profile;

        } catch (Exception $e) {
            error_log("Error exporting user data: " . $e->getMessage());
            return null;
        }
    }

    // Log user activity
    private function logActivity($userId, $type, $description) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO user_activity
                (user_id, activity_type, description, activity_date)
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([$userId, $type, $description]);

        } catch (Exception $e) {
            error_log("Error logging activity: " . $e->getMessage());
        }
    }

    // Get skill statistics
    public function getSkillStats($userId) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    AVG(level) as avg_level,
                    MAX(level) as max_level,
                    MIN(level) as min_level,
                    COUNT(*) as total_skills
                FROM user_skills
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);

            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Error getting skill stats: " . $e->getMessage());
            return null;
        }
    }

    // Search profiles
    public function searchProfiles($criteria) {
        try {
            $query = "
                SELECT u.id, u.first_name, u.last_name, u.position, u.department, u.avatar
                FROM users u
                WHERE u.status = 'active'
            ";

            $params = [];

            if (!empty($criteria['skill'])) {
                $query .= " AND u.id IN (
                    SELECT user_id FROM user_skills
                    WHERE skill_name LIKE ?
                )";
                $params[] = '%' . $criteria['skill'] . '%';
            }

            if (!empty($criteria['department'])) {
                $query .= " AND u.department = ?";
                $params[] = $criteria['department'];
            }

            if (!empty($criteria['language'])) {
                $query .= " AND u.id IN (
                    SELECT user_id FROM user_languages
                    WHERE language = ?
                )";
                $params[] = $criteria['language'];
            }

            $query .= " ORDER BY u.last_name, u.first_name";

            $stmt = $this->pdo->prepare($query);
            $stmt->execute($params);

            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Error searching profiles: " . $e->getMessage());
            return [];
        }
    }
}