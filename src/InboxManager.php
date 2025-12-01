<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Webklex\PHPIMAP\ClientManager;

class InboxManager {
    private $pdo;
    private $logger;
    private $key;
    private $cipher = "AES-256-CBC";

    public function __construct(PDO $pdo, Logger $logger) {
        $this->pdo = $pdo;
        $this->logger = $logger;
        // Convert the hex key from the config into binary for openssl functions
        $this->key = hex2bin(ENCRYPTION_KEY);
    }

    private function encrypt($data) {
        $ivlen = openssl_cipher_iv_length($this->cipher);
        $iv = openssl_random_pseudo_bytes($ivlen);
        $ciphertext_raw = openssl_encrypt($data, $this->cipher, $this->key, OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $ciphertext_raw);
    }

    private function decrypt($data) {
        $c = base64_decode($data);
        $ivlen = openssl_cipher_iv_length($this->cipher);
        $iv = substr($c, 0, $ivlen);
        $ciphertext_raw = substr($c, $ivlen);
        return openssl_decrypt($ciphertext_raw, $this->cipher, $this->key, OPENSSL_RAW_DATA, $iv);
    }

    private function getNextInboxId(): int {
        $stmt = $this->pdo->query("SELECT MAX(id) as max_id FROM inboxes");
        $result = $stmt->fetch();
        $maxId = $result['max_id'] ?? 0;
        return max(1000000000, $maxId + 1);
    }

    public function addInbox(array $data, int $userId): bool {
        $this->logger->info("Attempting to add inbox for user {$userId} with provider {$data['provider']}.");

        if ($data['provider'] === 'gmail') {
            $email = $data['from_email_gmail'] ?? '';
            $password = $data['password_gmail'] ?? '';
            $from_name = $data['from_name_gmail'] ?? '';
        } else {
            $email = $data['from_email_custom'] ?? '';
            $password = $data['smtp_password_custom'] ?? ''; // Use SMTP password for storage
            $from_name = $data['from_name_custom'] ?? '';
        }

        if ($data['provider'] === 'custom') {
            $imap_host = $data['imap_host_custom'];
            $imap_port = $data['imap_port_custom'];
            $imap_security = $data['imap_security_custom'];
            $smtp_host = $data['smtp_host_custom'];
            $smtp_port = $data['smtp_port_custom'];
            $smtp_security = $data['smtp_security_custom'];
            $imap_username = $data['imap_username_custom'] ?? $email;
            $smtp_username = $data['smtp_username_custom'] ?? $email;
        } else {
            $imap_host = 'imap.gmail.com';
            $imap_port = 993;
            $imap_security = 'ssl';
            $smtp_host = 'smtp.gmail.com';
            $smtp_port = 587;
            $smtp_security = 'tls';
            $imap_username = $email;
            $smtp_username = $email;
        }

        $maxEmails = $data['max_emails'] ?? 50;

        $nextId = $this->getNextInboxId();

        $sql = "INSERT INTO inboxes (id, user_id, email_address, from_name, imap_host, imap_port, imap_security, imap_password_encrypted, imap_username, smtp_host, smtp_port, smtp_security, smtp_password_encrypted, smtp_username, max_emails_per_day)
                VALUES (:id, :user_id, :email, :from_name, :imap_host, :imap_port, :imap_security, :imap_pass, :imap_user, :smtp_host, :smtp_port, :smtp_security, :smtp_pass, :smtp_user, :max_emails)";

        try {
            $stmt = $this->pdo->prepare($sql);
            $params = [
                ':id' => $nextId,
                ':user_id' => $userId,
                ':email' => $email,
                ':from_name' => $from_name,
                ':imap_host' => $imap_host,
                ':imap_port' => $imap_port,
                ':imap_security' => $imap_security,
                ':imap_pass' => $this->encrypt($password),
                ':imap_user' => $imap_username,
                ':smtp_host' => $smtp_host,
                ':smtp_port' => $smtp_port,
                ':smtp_security' => $smtp_security,
                ':smtp_pass' => $this->encrypt($password),
                ':smtp_user' => $smtp_username,
                ':max_emails' => $maxEmails
            ];
            $this->logger->info("Inserting inbox with params: " . json_encode($params));
            $result = $stmt->execute($params);
            $this->logger->info("Inbox insertion for user {$userId} was " . ($result ? 'successful' : 'unsuccessful'));
            return $result;
        } catch (\PDOException $e) {
            $this->logger->error("Error adding inbox for user {$userId}: " . $e->getMessage());
            return false;
        }
    }

    public function getAllInboxes(int $userId): array {
        $this->logger->info("Getting all inboxes for user {$userId}");
        $stmt = $this->pdo->prepare("SELECT id, email_address, is_active FROM inboxes WHERE user_id = :user_id ORDER BY created_at DESC");
        $stmt->execute([':user_id' => $userId]);
        $inboxes = $stmt->fetchAll();
        $this->logger->info("Found " . count($inboxes) . " inboxes for user {$userId}");
        return $inboxes;
    }

    public function getInboxById(int $inboxId, int $userId): ?array {
        $this->logger->info("Fetching inbox {$inboxId} for user {$userId}.");

        $sql = "SELECT * FROM inboxes WHERE id = :id";
        $params = [':id' => $inboxId];

        if ($userId !== 0) {
            $sql .= " AND user_id = :user_id";
            $params[':user_id'] = $userId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $inbox = $stmt->fetch();

        if ($inbox) {
            $inbox['imap_password'] = $this->decrypt($inbox['imap_password_encrypted']);
            $inbox['smtp_password'] = $this->decrypt($inbox['smtp_password_encrypted']);
            unset($inbox['imap_password_encrypted']);
            unset($inbox['smtp_password_encrypted']);

            if ($inbox['imap_host'] === 'imap.gmail.com' && $inbox['smtp_host'] === 'smtp.gmail.com') {
                $inbox['connection_type'] = 'gmail';
            } else {
                $inbox['connection_type'] = 'custom';
            }

            $this->logger->info("Inbox {$inboxId} fetched successfully for user {$userId}.");
        } else {
            $this->logger->warning("Inbox {$inboxId} not found for user {$userId}.");
        }

        return $inbox ?: null;
    }

    public function deleteInbox(int $id, int $userId): bool {
        $this->logger->info("Attempting to delete inbox {$id} for user {$userId}");
        $stmt = $this->pdo->prepare("DELETE FROM inboxes WHERE id = :id AND user_id = :user_id");
        $stmt->execute([':id' => $id, ':user_id' => $userId]);
        
        $deleted = $stmt->rowCount() > 0;
        $this->logger->info("Inbox deletion for inbox {$id} and user {$userId} was " . ($deleted ? 'successful' : 'unsuccessful (0 rows affected)'));
        return $deleted;
    }

    public function toggleInboxStatus(int $inboxId, int $userId): array {
        $this->logger->info("Attempting to toggle inbox status for inbox {$inboxId} by user {$userId}.");

        $currentInbox = $this->getInboxById($inboxId, $userId);
        if (!$currentInbox) {
            return ['success' => false, 'message' => "Inbox not found."];
        }

        $newStatus = $currentInbox['is_active'] ? 0 : 1;

        $sql = "UPDATE inboxes SET is_active = :new_status WHERE id = :inbox_id AND user_id = :user_id";

        try {
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute([':new_status' => $newStatus, ':inbox_id' => $inboxId, ':user_id' => $userId]);
            if ($result) {
                $this->logger->info("Inbox status toggled successfully for inbox {$inboxId} by user {$userId}.");
                return ['success' => true, 'message' => 'Inbox status updated successfully!', 'new_status' => $newStatus];
            } else {
                $this->logger->error("Failed to toggle inbox status for inbox {$inboxId} by user {$userId}.");
                return ['success' => false, 'message' => 'Failed to update inbox status.'];
            }
        } catch (\PDOException $e) {
            $this->logger->error("Error toggling inbox status for inbox {$inboxId} by user {$userId}: " . $e->getMessage());
            return ['success' => false, 'message' => "Database error: " . $e->getMessage()];
        }
    }

    public function updateInboxSettings(int $inboxId, int $userId, array $data): array {
        $this->logger->info("Attempting to update inbox settings for inbox {$inboxId} by user {$userId}.");

        $currentInbox = $this->getInboxById($inboxId, $userId);
        if (!$currentInbox) {
            return ['success' => false, 'message' => "Inbox not found."];
        }

        $setClauses = [];
        $params = [
            ':inbox_id' => $inboxId,
            ':user_id' => $userId,
        ];

        if (isset($data['from_name'])) {
            $setClauses[] = 'from_name = :from_name';
            $params[':from_name'] = $data['from_name'];
        }
        if (isset($data['max_emails_per_day'])) {
            $setClauses[] = 'max_emails_per_day = :max_emails_per_day';
            $params[':max_emails_per_day'] = (int)$data['max_emails_per_day'];
        }
        
        // --- Sending Plan Settings ---
        if (isset($data['plan_type'])) {
            $setClauses[] = 'plan_type = :plan_type';
            $params[':plan_type'] = $data['plan_type'];

            if (isset($data['reply_rate_percentage'])) {
                $setClauses[] = 'reply_rate_percentage = :reply_rate_percentage';
                $params[':reply_rate_percentage'] = (int)$data['reply_rate_percentage'];
            }

            if ($data['plan_type'] === 'progressive') {
                if (isset($data['progressive_starting_baseline'])) {
                    $setClauses[] = 'starting_baseline = :starting_baseline';
                    $params[':starting_baseline'] = (int)$data['progressive_starting_baseline'];
                }
                if (isset($data['progressive_increase_per_day'])) {
                    $setClauses[] = 'increase_per_day = :increase_per_day';
                    $params[':increase_per_day'] = (int)$data['progressive_increase_per_day'];
                }
            } else {
                // For flat plan, ensure progressive fields are reset to NULL if they were previously set
                $setClauses[] = 'starting_baseline = NULL';
                $setClauses[] = 'increase_per_day = NULL';
            }
        }
        // --- End Sending Plan Settings ---

        if (isset($data['is_active'])) {
            $setClauses[] = 'is_active = :is_active';
            $params[':is_active'] = (int)$data['is_active'];
        }

        if (isset($data['imap_password']) && $data['imap_password'] !== $currentInbox['imap_password']) {
            $setClauses[] = 'imap_password_encrypted = :imap_password_encrypted';
            $params[':imap_password_encrypted'] = $this->encrypt($data['imap_password']);
            $this->logger->info("Inbox {$inboxId} IMAP password updated.");
        }

        if (isset($data['smtp_password']) && $data['smtp_password'] !== $currentInbox['smtp_password']) {
            $setClauses[] = 'smtp_password_encrypted = :smtp_password_encrypted';
            $params[':smtp_password_encrypted'] = $this->encrypt($data['smtp_password']);
            $this->logger->info("Inbox {$inboxId} SMTP password updated.");
        }

        if (isset($data['smtp_username'])) {
            $setClauses[] = 'smtp_username = :smtp_username';
            $params[':smtp_username'] = $data['smtp_username'];
        }
        if (isset($data['smtp_host'])) {
            $setClauses[] = 'smtp_host = :smtp_host';
            $params[':smtp_host'] = $data['smtp_host'];
        }
        if (isset($data['smtp_port'])) {
            $setClauses[] = 'smtp_port = :smtp_port';
            $params[':smtp_port'] = (int)$data['smtp_port'];
        }
        if (isset($data['smtp_security'])) {
            $setClauses[] = 'smtp_security = :smtp_security';
            $params[':smtp_security'] = $data['smtp_security'];
        }

        if (isset($data['imap_username'])) {
            $setClauses[] = 'imap_username = :imap_username';
            $params[':imap_username'] = $data['imap_username'];
        }
        if (isset($data['imap_host'])) {
            $setClauses[] = 'imap_host = :imap_host';
            $params[':imap_host'] = $data['imap_host'];
        }
        if (isset($data['imap_port'])) {
            $setClauses[] = 'imap_port = :imap_port';
            $params[':imap_port'] = (int)$data['imap_port'];
        }
        if (isset($data['imap_security'])) {
            $setClauses[] = 'imap_security = :imap_security';
            $params[':imap_security'] = $data['imap_security'];
        }

        // --- Template Selection Save Logic ---
        if (isset($data['selected_template_ids'])) {
            $templateIds = array_filter(array_map('intval', explode(',', $data['selected_template_ids'])));
            $this->saveInboxTemplates($inboxId, $templateIds);
            $this->logger->info("Templates saved for inbox {$inboxId}.");
        }
        // --- End Template Selection Save Logic ---

        if (empty($setClauses)) {
            $this->logger->info("No settings to update for inbox {$inboxId}.");
            return ['success' => true, 'message' => 'No settings changed.'];
        }

        $sql = "UPDATE inboxes SET " . implode(', ', $setClauses) . " WHERE id = :inbox_id AND user_id = :user_id";

        try {
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute($params);
            if ($result) {
                $this->logger->info("Inbox settings update for inbox {$inboxId} by user {$userId} was successful");
                return ['success' => true, 'message' => 'Settings updated successfully!'];
            } else {
                $this->logger->error("Inbox settings update for inbox {$inboxId} by user {$userId} failed.");
                return ['success' => false, 'message' => 'Failed to update settings in the database.'];
            }
        } catch (\PDOException $e) {
            $this->logger->error("Error updating inbox settings for inbox {$inboxId} by user {$userId}: " . $e->getMessage());
            return ['success' => false, 'message' => "Database error: " . $e->getMessage()];
        }
    }

    public function testConnection(array $data): array {
        $provider = $data['provider'] ?? 'gmail';

        if ($provider === 'gmail') {
            $email = $data['from_email_gmail'] ?? '';
            $password = $data['password_gmail'] ?? '';
            $from_name = $data['from_name_gmail'] ?? '';
        } else {
            $email = $data['from_email_custom'] ?? '';
            $password = $data['smtp_password_custom'] ?? '';
            $from_name = $data['from_name_custom'] ?? '';
        }

        $this->logger->info("Testing connection for email {$email} with provider {$provider}");

        if ($provider === 'gmail') {
            $smtpHost = 'smtp.gmail.com';
            $smtpPort = 587;
            $smtpSecurity = 'tls';
            $imapHost = 'imap.gmail.com';
            $imapPort = 993;
            $imapSecurity = 'ssl';
            $imapUsername = $email;
            $imapPassword = $password;
            $smtpUsername = $email;
            $smtpPassword = $password;
        } else { // Custom SMTP
            $smtpHost = $data['smtp_host_custom'] ?? '';
            $smtpPort = (int)($data['smtp_port_custom'] ?? 0);
            $smtpSecurity = $data['smtp_security_custom'] ?? '';
            $imapHost = $data['imap_host_custom'] ?? '';
            $imapPort = (int)($data['imap_port_custom'] ?? 0);
            $imapSecurity = $data['imap_security_custom'] ?? '';
            $imapUsername = !empty($data['imap_username_custom']) ? $data['imap_username_custom'] : ($data['from_email'] ?? '');
            $imapPassword = $data['imap_password_custom'] ?? '';
            $smtpUsername = !empty($data['smtp_username_custom']) ? $data['smtp_username_custom'] : ($data['from_email'] ?? '');
            $smtpPassword = $data['smtp_password_custom'] ?? '';
        }

        // --- SMTP Test ---
        $this->logger->info("Starting SMTP test for {$email} with host {$smtpHost} and port {$smtpPort}");
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = $smtpUsername;
            $mail->Password = $smtpPassword;
            $mail->SMTPSecure = $smtpSecurity === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $smtpPort;
            $mail->setFrom($email, $from_name);
            $mail->SMTPDebug = 0;

            ob_start();
            $mail->smtpConnect([
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ]);
            $debugOutput = ob_get_clean();
            $this->logger->info("SMTP Debug Output: " . $debugOutput);

            $mail->smtpClose();
            $this->logger->info("SMTP test for {$email} successful.");
        } catch (Exception $e) {
            $debugOutput = ob_get_clean();
            $this->logger->error("SMTP connection failed for {$email}: {$mail->ErrorInfo}");
            $this->logger->error("SMTP Debug Output: " . $debugOutput);
            return ['success' => false, 'message' => "SMTP connection failed: {$mail->ErrorInfo}"];
        }

        // --- IMAP Test using webklex/php-imap ---
        $this->logger->info("Starting IMAP test for {$email} with host {$imapHost} and port {$imapPort}");
        $cm = new ClientManager();
        try {
            $client = $cm->make([
                'host'          => $imapHost,
                'port'          => $imapPort,
                'encryption'    => $imapSecurity,
                'validate_cert' => false,
                'username'      => $imapUsername,
                'password'      => $imapPassword,
                'protocol'      => 'imap'
            ]);

            $client->connect();
            $client->disconnect();
            $this->logger->info("IMAP test for {$email} successful.");

        } catch (\Exception $e) {
            $errorMessage = $e->getMessage() ?: "Authentication failed or server connection error.";
            $this->logger->error("IMAP connection failed for {$email}: " . $errorMessage);
            return ['success' => false, 'message' => "IMAP connection failed: " . $errorMessage];
        }

        return ['success' => true, 'message' => 'SMTP and IMAP connections successful!'];
    }

    public function getInboxTemplateIds(int $inboxId): array {
        try {
            $stmt = $this->pdo->prepare("SELECT template_id FROM inbox_templates WHERE inbox_id = :inbox_id");
            $stmt->execute([':inbox_id' => $inboxId]);
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException $e) {
            $this->logger->error("Error fetching template IDs for inbox {$inboxId}: " . $e->getMessage());
            return [];
        }
    }

    public function saveInboxTemplates(int $inboxId, array $templateIds): bool {
        try {
            $this->pdo->beginTransaction();

            // 1. Delete existing links
            $stmt = $this->pdo->prepare("DELETE FROM inbox_templates WHERE inbox_id = :inbox_id");
            $stmt->execute([':inbox_id' => $inboxId]);

            // 2. Insert new links
            if (!empty($templateIds)) {
                $placeholders = [];
                $params = [];
                foreach ($templateIds as $index => $templateId) {
                    $placeholders[] = "(:inbox_id_{$index}, :template_id_{$index})";
                    $params[":inbox_id_{$index}"] = $inboxId;
                    $params[":template_id_{$index}"] = (int)$templateId;
                }

                $sql = "INSERT INTO inbox_templates (inbox_id, template_id) VALUES " . implode(', ', $placeholders);
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
            }

            $this->pdo->commit();
            $this->logger->info("Successfully saved " . count($templateIds) . " templates for inbox {$inboxId}.");
            return true;
        } catch (\PDOException $e) {
            $this->pdo->rollBack();
            $this->logger->error("Error saving templates for inbox {$inboxId}: " . $e->getMessage());
            return false;
        }
    }
}
?>