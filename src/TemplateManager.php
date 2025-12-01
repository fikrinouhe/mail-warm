<?php

class TemplateManager
{
    private $pdo;
    private $logger;

    public function __construct(PDO $pdo, Logger $logger)
    {
        $this->pdo = $pdo;
        $this->logger = $logger;
    }

    public function saveTemplate(array $data, int $userId): array
    {
        $id = (int)($data['id'] ?? 0);
        $name = trim($data['name'] ?? '');
        $subject = trim($data['subject'] ?? '');
        $content = trim($data['content'] ?? '');

        if (empty($name) || empty($subject) || empty($content)) {
            return ['success' => false, 'message' => 'Template name, subject, and body are required.'];
        }

        try {
            if ($id > 0) {
                // Update existing template
                $stmt = $this->pdo->prepare("UPDATE templates SET name = ?, subject = ?, body = ? WHERE id = ? AND user_id = ?");
                $stmt->execute([$name, $subject, $content, $id, $userId]);
                
                if ($stmt->rowCount() > 0) {
                    $this->logger->info("Template '{$name}' (ID: {$id}) updated successfully for user {$userId}.");
                    return ['success' => true, 'message' => 'Template updated successfully!'];
                } else {
                    // Check if the template exists at all (to distinguish between 'no change' and 'not found')
                    $checkStmt = $this->pdo->prepare("SELECT id FROM templates WHERE id = ? AND user_id = ?");
                    $checkStmt->execute([$id, $userId]);
                    
                    if ($checkStmt->fetch()) {
                        // Template found, but no rows affected (data was identical)
                        return ['success' => true, 'message' => 'Template saved (no changes detected).'];
                    } else {
                        // Template not found or access denied
                        $this->logger->error("Attempted update on non-existent or unauthorized template ID: {$id} by user {$userId}.");
                        return ['success' => false, 'message' => 'Error: Template not found or unauthorized.'];
                    }
                }
            } else {
                // Insert new template
                $stmt = $this->pdo->prepare("INSERT INTO templates (user_id, name, subject, body, created_at) VALUES (?, ?, ?, ?, NOW())");
                $stmt->execute([$userId, $name, $subject, $content]);
                
                $this->logger->info("Template '{$name}' saved successfully for user {$userId}.");
                return ['success' => true, 'message' => 'Template saved successfully!'];
            }
        } catch (PDOException $e) {
            $this->logger->error("Error saving template: " . $e->getMessage());
            return ['success' => false, 'message' => 'Database error: Could not save template.'];
        }
    }

    public function getAllTemplates(int $userId): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT id, name, subject, body FROM templates WHERE user_id = ? ORDER BY created_at DESC");
            $stmt->execute([$userId]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->logger->error("Error fetching templates: " . $e->getMessage());
            return [];
        }
    }

    public function getTemplateById(int $templateId, int $userId): ?array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT id, name, subject, body FROM templates WHERE id = ? AND user_id = ?");
            $stmt->execute([$templateId, $userId]);
            $template = $stmt->fetch();
            return $template ?: null;
        } catch (PDOException $e) {
            $this->logger->error("Error fetching template by ID: " . $e->getMessage());
            return null;
        }
    }

    public function deleteTemplate(int $id, int $userId): bool
    {
        $this->logger->info("Attempting to delete template {$id} for user {$userId}");
        $stmt = $this->pdo->prepare("DELETE FROM templates WHERE id = :id AND user_id = :user_id");
        $stmt->execute([':id' => $id, ':user_id' => $userId]);
        
        $deleted = $stmt->rowCount() > 0;
        $this->logger->info("Template deletion for template {$id} and user {$userId} was " . ($deleted ? 'successful' : 'unsuccessful (0 rows affected)'));
        return $deleted;
    }
}