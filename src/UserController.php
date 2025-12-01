<?php

class UserController {
    private $user;

    public function __construct(User $user) {
        $this->user = $user;
    }

    public function signup() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = $_POST['email'];
            $password = $_POST['password'];
            $retype_password = $_POST['retype_password'];
            Logger::log("Attempting to sign up user with email: {$email}");

            $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

            if ($password !== $retype_password) {
                Logger::log("User signup failed for email: {$email} - passwords do not match", 'ERROR');
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Passwords do not match.']);
                    exit;
                }
                $_SESSION['error'] = 'Passwords do not match.';
                return;
            }

            if ($this->user->create($email, $password)) {
                $user = $this->user->findByEmail($email);
                $_SESSION['user_id'] = $user['id'];
                Logger::log("User signed up successfully. User ID: {$user['id']}");
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'redirect' => BASE_URL . 'inboxes']);
                    exit;
                }
                header('Location: ' . BASE_URL . 'home');
                exit;
            } else {
                Logger::log("User signup failed for email: {$email}", 'ERROR');
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Registration failed. Please try again.']);
                    exit;
                }
                $_SESSION['error'] = 'Registration failed. Please try again.';
            }
        }
    }

    public function login() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = $_POST['email'];
            $password = $_POST['password'];
            Logger::log("Attempting to log in user with email: {$email}");

            $user = $this->user->findByEmail($email);

            $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

            if ($user && $this->user->verifyPassword($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                Logger::log("User logged in successfully. User ID: {$user['id']}");
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'redirect' => BASE_URL . 'inboxes']);
                    exit;
                }
                header('Location: ' . BASE_URL . 'inboxes');
                exit;
            } else {
                Logger::log("User login failed for email: {$email}", 'ERROR');
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
                    exit;
                }
                $_SESSION['error'] = 'Invalid email or password.';
            }
        }
    }

    public function logout() {
        $userId = $_SESSION['user_id'] ?? 'guest';
        Logger::log("User logged out. User ID: {$userId}");
        session_destroy();
        header('Location: ' . BASE_URL . 'login');
        exit;
    }

    public function accountSettings() {
        if (!isset($_SESSION['user_id'])) {
            Logger::log('Attempt to access account settings without being logged in.', 'ERROR');
            header('Location: ' . BASE_URL . 'login');
            exit;
        }

        $userId = $_SESSION['user_id'];
        Logger::log("User {$userId} accessed account settings.");

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['change_email'])) {
                $newEmail = $_POST['email'];
                Logger::log("User {$userId} attempting to change email to {$newEmail}");
                if ($this->user->updateEmail($userId, $newEmail)) {
                    $_SESSION['message'] = 'Email updated successfully!';
                    Logger::log("User {$userId} successfully changed email to {$newEmail}");
                } else {
                    $_SESSION['error'] = 'Failed to update email.';
                    Logger::log("User {$userId} failed to change email to {$newEmail}", 'ERROR');
                }
            } elseif (isset($_POST['change_password'])) {
                Logger::log("User {$userId} attempting to change password.");
                $user = $this->user->findById($userId);
                if ($this->user->verifyPassword($_POST['current_password'], $user['password'])) {
                    if ($_POST['new_password'] === $_POST['retype_new_password']) {
                        if ($this->user->updatePassword($userId, $_POST['new_password'])) {
                            $_SESSION['message'] = 'Password updated successfully!';
                            Logger::log("User {$userId} successfully changed password.");
                        } else {
                            $_SESSION['error'] = 'Failed to update password.';
                            Logger::log("User {$userId} failed to update password.", 'ERROR');
                        }
                    } else {
                        $_SESSION['error'] = 'New passwords do not match.';
                        Logger::log("User {$userId} failed to change password because new passwords did not match.", 'ERROR');
                    }
                } else {
                    $_SESSION['error'] = 'Incorrect current password.';
                    Logger::log("User {$userId} failed to change password because current password was incorrect.", 'ERROR');
                }
            }
            header('Location: ' . BASE_URL . 'account-settings');
            exit;
        }
    }

    public function updateEmailAjax() {
        header('Content-Type: application/json');
        if (!isset($_SESSION['user_id'])) {
            Logger::log('Attempt to update email via AJAX without being logged in.', 'ERROR');
            echo json_encode(['success' => false, 'message' => 'User not logged in.']);
            exit;
        }

        $userId = $_SESSION['user_id'];
        Logger::log("User {$userId} attempting to update email via AJAX.");

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $newEmail = $_POST['email'] ?? '';

            if (empty($newEmail) || !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                Logger::log("User {$userId} failed to update email via AJAX due to invalid email address: {$newEmail}", 'ERROR');
                echo json_encode(['success' => false, 'message' => 'Invalid email address.']);
                exit;
            }

            // Check if email already exists
            if ($this->user->findByEmail($newEmail)) {
                Logger::log("User {$userId} failed to update email via AJAX because email already exists: {$newEmail}", 'ERROR');
                echo json_encode(['success' => false, 'message' => 'Email already in use.']);
                exit;
            }

            if ($this->user->updateEmail($userId, $newEmail)) {
                // Update session email as well
                $_SESSION['user_email'] = $newEmail;
                Logger::log("User {$userId} successfully updated email to {$newEmail} via AJAX");
                echo json_encode(['success' => true, 'message' => 'Email updated successfully!', 'newEmail' => $newEmail]);
            } else {
                Logger::log("User {$userId} failed to update email to {$newEmail} via AJAX", 'ERROR');
                echo json_encode(['success' => false, 'message' => 'Failed to update email.']);
            }
        } else {
            Logger::log("Invalid request method for updating email via AJAX for user {$userId}", 'ERROR');
            echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
        }
        exit;
    }

    public function changePasswordAjax() {
        header('Content-Type: application/json');
        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['success' => false, 'message' => 'User not logged in.']);
            exit;
        }

        $userId = $_SESSION['user_id'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $retypeNewPassword = $_POST['retype_new_password'] ?? '';

            $user = $this->user->findById($userId);

            if (!$user || !$this->user->verifyPassword($currentPassword, $user['password'])) {
                Logger::log("User {$userId} failed to change password: Incorrect current password.", 'ERROR');
                echo json_encode(['success' => false, 'message' => 'Incorrect current password.']);
                exit;
            }

            if ($newPassword !== $retypeNewPassword) {
                Logger::log("User {$userId} failed to change password: New passwords do not match.", 'ERROR');
                echo json_encode(['success' => false, 'message' => 'New passwords do not match.']);
                exit;
            }

            if (empty($newPassword)) {
                echo json_encode(['success' => false, 'message' => 'New password cannot be empty.']);
                exit;
            }

            if ($this->user->updatePassword($userId, $newPassword)) {
                Logger::log("User {$userId} successfully changed password via AJAX.");
                echo json_encode(['success' => true, 'message' => 'Password updated successfully!']);
            } else {
                Logger::log("User {$userId} failed to update password via AJAX.", 'ERROR');
                echo json_encode(['success' => false, 'message' => 'Failed to update password.']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
        }
        exit;
    }
}