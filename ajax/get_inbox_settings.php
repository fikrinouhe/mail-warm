<?php

session_start();

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Logger.php';

require_once __DIR__ . '/../src/InboxManager.php';

header('Content-Type: application/json');

$logger = new Logger('ajax');

$response = ['success' => false, 'message' => 'An unknown error occurred.'];

if (!isset($_SESSION['user_id'])) {
    $response['message'] = 'You must be logged in to perform this action.';
    echo json_encode($response);
    exit;
}

$inboxId = $_GET['id'] ?? null;
$userId = $_SESSION['user_id'];

if ($inboxId) {
    try {
        $pdo = getDbConnection();
        $inboxManager = new InboxManager($pdo, $logger);
        $inbox = $inboxManager->getInboxById($inboxId, $userId);

        if ($inbox) {
            $response['success'] = true;
            $response['inbox'] = $inbox;
        } else {
            $response['message'] = 'Inbox not found.';
        }
    } catch (Exception $e) {
        $logger->error('Error getting inbox settings: ' . $e->getMessage());
        $response['message'] = 'Error: ' . $e->getMessage();
    }
} else {
    $response['message'] = 'Inbox ID is missing.';
}

echo json_encode($response);
