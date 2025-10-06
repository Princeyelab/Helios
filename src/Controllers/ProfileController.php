<?php

namespace Controllers;

use Models\Profile;
use Helpers\PathHelper;
use Exception;

class ProfileController {
    private $profileModel;
    private $wsUrl = 'ws://localhost:8082';

    public function __construct() {
        $this->profileModel = new Profile();
    }

    // Get current user profile
    public function getProfile() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $profile = $this->profileModel->getProfile($userId);

            if (!$profile) {
                return $this->jsonResponse(['success' => false, 'error' => 'Profile not found']);
            }

            return $this->jsonResponse(['success' => true, 'data' => $profile]);

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Update profile field
    public function updateField() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $field = $_POST['field'] ?? null;
            $value = $_POST['value'] ?? null;

            if (!$field || $value === null) {
                return $this->jsonResponse(['success' => false, 'error' => 'Missing required fields']);
            }

            $result = $this->profileModel->updateField($userId, $field, $value);

            if ($result) {
                // Update session if needed
                if (in_array($field, ['first_name', 'last_name', 'email', 'phone', 'position', 'department', 'city'])) {
                    $_SESSION[$field] = $value;
                }

                $this->sendNotification($userId, 'profile_updated', "Profile field $field updated");

                return $this->jsonResponse(['success' => true, 'message' => 'Field updated successfully']);
            } else {
                return $this->jsonResponse(['success' => false, 'error' => 'Failed to update field']);
            }

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Upload profile photo
    public function uploadPhoto() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
                return $this->jsonResponse(['success' => false, 'error' => 'No file uploaded or upload error']);
            }

            $file = $_FILES['photo'];
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

            if (!in_array($file['type'], $allowedTypes)) {
                return $this->jsonResponse(['success' => false, 'error' => 'Invalid file type']);
            }

            // Max 5MB
            if ($file['size'] > 5 * 1024 * 1024) {
                return $this->jsonResponse(['success' => false, 'error' => 'File too large (max 5MB)']);
            }

            // Create upload directory if not exists
            $uploadDir = PathHelper::getAvatarsPath() . DIRECTORY_SEPARATOR;
            PathHelper::ensureDirectoryExists($uploadDir);

            // Generate unique filename
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'avatar_' . $userId . '_' . time() . '.' . $extension;
            $uploadPath = $uploadDir . $filename;

            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                // Update database - utiliser BASE_PATH pour l'URL
                $basePath = defined('BASE_PATH') ? BASE_PATH : '';
                $photoPath = $basePath . '/uploads/avatars/' . $filename;
                $result = $this->profileModel->updatePhoto($userId, $photoPath);

                if ($result) {
                    $_SESSION['avatar'] = $photoPath;
                    $this->sendNotification($userId, 'photo_updated', 'Profile photo updated');

                    return $this->jsonResponse([
                        'success' => true,
                        'message' => 'Photo uploaded successfully',
                        'path' => $photoPath
                    ]);
                }
            }

            return $this->jsonResponse(['success' => false, 'error' => 'Failed to upload photo']);

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Add skill
    public function addSkill() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $skill = $_POST['skill'] ?? null;
            $level = $_POST['level'] ?? 50;

            if (!$skill) {
                return $this->jsonResponse(['success' => false, 'error' => 'Skill name is required']);
            }

            $result = $this->profileModel->addSkill($userId, $skill, $level);

            if ($result) {
                $this->sendNotification($userId, 'skill_added', "Added skill: $skill");
                return $this->jsonResponse(['success' => true, 'message' => 'Skill added successfully']);
            } else {
                return $this->jsonResponse(['success' => false, 'error' => 'Failed to add skill']);
            }

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Remove skill
    public function removeSkill() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $skill = $_POST['skill'] ?? null;

            if (!$skill) {
                return $this->jsonResponse(['success' => false, 'error' => 'Skill name is required']);
            }

            $result = $this->profileModel->removeSkill($userId, $skill);

            if ($result) {
                return $this->jsonResponse(['success' => true, 'message' => 'Skill removed successfully']);
            } else {
                return $this->jsonResponse(['success' => false, 'error' => 'Failed to remove skill']);
            }

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Add language
    public function addLanguage() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $language = $_POST['language'] ?? null;
            $level = $_POST['level'] ?? 'B1';

            if (!$language) {
                return $this->jsonResponse(['success' => false, 'error' => 'Language is required']);
            }

            $result = $this->profileModel->addLanguage($userId, $language, $level);

            if ($result) {
                $this->sendNotification($userId, 'language_added', "Added language: $language");
                return $this->jsonResponse(['success' => true, 'message' => 'Language added successfully']);
            } else {
                return $this->jsonResponse(['success' => false, 'error' => 'Failed to add language']);
            }

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Add certification
    public function addCertification() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $data = [
                'name' => $_POST['name'] ?? null,
                'issuer' => $_POST['issuer'] ?? null,
                'obtained_date' => $_POST['obtained_date'] ?? null,
                'expiry_date' => $_POST['expiry_date'] ?? null,
                'credential_id' => $_POST['credential_id'] ?? null,
                'credential_url' => $_POST['credential_url'] ?? null
            ];

            if (!$data['name'] || !$data['obtained_date']) {
                return $this->jsonResponse(['success' => false, 'error' => 'Name and obtained date are required']);
            }

            $result = $this->profileModel->addCertification($userId, $data);

            if ($result) {
                $this->sendNotification($userId, 'certification_added', "Added certification: {$data['name']}");
                return $this->jsonResponse(['success' => true, 'message' => 'Certification added successfully']);
            } else {
                return $this->jsonResponse(['success' => false, 'error' => 'Failed to add certification']);
            }

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Upload document
    public function uploadDocument() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            if (!isset($_FILES['document']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
                return $this->jsonResponse(['success' => false, 'error' => 'No file uploaded or upload error']);
            }

            $file = $_FILES['document'];
            $type = $_POST['type'] ?? 'other';

            $allowedTypes = [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'image/jpeg',
                'image/png'
            ];

            if (!in_array($file['type'], $allowedTypes)) {
                return $this->jsonResponse(['success' => false, 'error' => 'Invalid file type']);
            }

            // Max 10MB
            if ($file['size'] > 10 * 1024 * 1024) {
                return $this->jsonResponse(['success' => false, 'error' => 'File too large (max 10MB)']);
            }

            // Create upload directory if not exists
            $uploadDir = PathHelper::getDocumentsPath() . DIRECTORY_SEPARATOR . $userId . DIRECTORY_SEPARATOR;
            PathHelper::ensureDirectoryExists($uploadDir);

            // Generate unique filename
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = $type . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
            $uploadPath = $uploadDir . $filename;

            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                // Save to database - utiliser BASE_PATH pour l'URL
                $basePath = defined('BASE_PATH') ? BASE_PATH : '';
                $data = [
                    'type' => $type,
                    'name' => $file['name'],
                    'path' => $basePath . '/uploads/documents/' . $userId . '/' . $filename
                ];

                $result = $this->profileModel->uploadDocument($userId, $data);

                if ($result) {
                    $this->sendNotification($userId, 'document_uploaded', "Document uploaded: {$file['name']}");

                    return $this->jsonResponse([
                        'success' => true,
                        'message' => 'Document uploaded successfully',
                        'path' => $data['path']
                    ]);
                }
            }

            return $this->jsonResponse(['success' => false, 'error' => 'Failed to upload document']);

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // View document
    public function viewDocument() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $documentId = $_GET['id'] ?? null;

            if (!$documentId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Document ID is required']);
            }

            $documents = $this->profileModel->getDocuments($userId);
            $document = array_filter($documents, fn($d) => $d['id'] == $documentId);

            if (empty($document)) {
                return $this->jsonResponse(['success' => false, 'error' => 'Document not found']);
            }

            $document = array_values($document)[0];
            $filePath = __DIR__ . '/../..' . $document['file_path'];

            if (!file_exists($filePath)) {
                return $this->jsonResponse(['success' => false, 'error' => 'File not found']);
            }

            // Serve the file
            $mimeType = mime_content_type($filePath);
            header('Content-Type: ' . $mimeType);
            header('Content-Disposition: inline; filename="' . $document['document_name'] . '"');
            readfile($filePath);
            exit;

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Change password
    public function changePassword() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $currentPassword = $_POST['current_password'] ?? null;
            $newPassword = $_POST['new_password'] ?? null;
            $confirmPassword = $_POST['confirm_password'] ?? null;

            if (!$currentPassword || !$newPassword || !$confirmPassword) {
                return $this->jsonResponse(['success' => false, 'error' => 'All fields are required']);
            }

            if ($newPassword !== $confirmPassword) {
                return $this->jsonResponse(['success' => false, 'error' => 'New passwords do not match']);
            }

            if (strlen($newPassword) < 8) {
                return $this->jsonResponse(['success' => false, 'error' => 'Password must be at least 8 characters']);
            }

            $result = $this->profileModel->updatePassword($userId, $currentPassword, $newPassword);

            if ($result) {
                $this->sendNotification($userId, 'password_changed', 'Password changed successfully');
                return $this->jsonResponse(['success' => true, 'message' => 'Password changed successfully']);
            } else {
                return $this->jsonResponse(['success' => false, 'error' => 'Failed to change password']);
            }

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Update notification settings
    public function updateNotifications() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $settings = [
                'email_notifications' => $_POST['email_notifications'] ?? '0',
                'cra_reminders' => $_POST['cra_reminders'] ?? '0',
                'training_alerts' => $_POST['training_alerts'] ?? '0',
                'request_updates' => $_POST['request_updates'] ?? '0'
            ];

            $result = $this->profileModel->updateNotificationSettings($userId, $settings);

            if ($result) {
                return $this->jsonResponse(['success' => true, 'message' => 'Notification settings updated']);
            } else {
                return $this->jsonResponse(['success' => false, 'error' => 'Failed to update settings']);
            }

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Get notification settings
    public function getNotifications() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $settings = $this->profileModel->getNotificationSettings($userId);
            return $this->jsonResponse(['success' => true, 'data' => $settings]);

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Export user data
    public function exportData() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $data = $this->profileModel->exportUserData($userId);

            if ($data) {
                // Generate JSON file
                $filename = 'user_data_' . $userId . '_' . date('Y-m-d') . '.json';
                header('Content-Type: application/json');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo json_encode($data, JSON_PRETTY_PRINT);
                exit;
            } else {
                return $this->jsonResponse(['success' => false, 'error' => 'Failed to export data']);
            }

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Get skill statistics
    public function getSkillStats() {
        try {
            $userId = $_SESSION['user_id'] ?? null;

            if (!$userId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $stats = $this->profileModel->getSkillStats($userId);
            return $this->jsonResponse(['success' => true, 'data' => $stats]);

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Search profiles (for team members)
    public function searchProfiles() {
        try {
            $criteria = [
                'skill' => $_GET['skill'] ?? null,
                'department' => $_GET['department'] ?? null,
                'language' => $_GET['language'] ?? null
            ];

            $profiles = $this->profileModel->searchProfiles($criteria);
            return $this->jsonResponse(['success' => true, 'data' => $profiles]);

        } catch (Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // Send WebSocket notification
    private function sendNotification($userId, $type, $message) {
        try {
            $notification = [
                'type' => 'profile_update',
                'subtype' => $type,
                'user_id' => $userId,
                'message' => $message,
                'timestamp' => time()
            ];

            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => 'Content-Type: application/json',
                    'content' => json_encode($notification)
                ]
            ]);

            @file_get_contents($this->wsUrl . '/notify', false, $context);

        } catch (Exception $e) {
            error_log("Failed to send WebSocket notification: " . $e->getMessage());
        }
    }

    // JSON response helper
    private function jsonResponse($data) {
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
}