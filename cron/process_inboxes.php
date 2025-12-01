<?php

// Subtask 1: Initialization and Pre-computation

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Logger.php';

// Set the timezone to Casablanca
date_default_timezone_set('Africa/Casablanca');

$logger = new Logger('planner');
$logger->info('Planner script started in Africa/Casablanca timezone.');

try {
    $pdo = getDbConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Fetch All Active Inboxes
    $stmt = $pdo->query("SELECT * FROM inboxes WHERE is_active = 1");
    $activeInboxes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($activeInboxes)) {
        $logger->info('No active inboxes found. Exiting.');
        exit;
    }

    // Fetch All Template Mappings
    $stmt = $pdo->query("SELECT inbox_id, template_id FROM inbox_templates");
    $templateRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $templateMappings = [];
    foreach ($templateRows as $row) {
        $templateMappings[$row['inbox_id']][] = $row['template_id'];
    }

    $logger->info('Successfully fetched ' . count($activeInboxes) . ' active inboxes and template mappings for ' . count($templateMappings) . ' inboxes.');

    // Create or update daily stats for each active inbox
    $logger->info('Updating daily warmup stats for all active inboxes.');
    $statsStmt = $pdo->prepare("
        INSERT INTO daily_warmup_stats (inbox_id, log_date, scheduled_sends, sent_count, received_count, reply_count)
        VALUES (:inbox_id, CURDATE(), :scheduled_sends, 0, 0, 0)
        ON DUPLICATE KEY UPDATE
            scheduled_sends = VALUES(scheduled_sends),
            sent_count = 0,
            received_count = 0,
            reply_count = 0;
    ");

    foreach ($activeInboxes as $inbox) {
        $sendGoal = 0;
        if ($inbox['plan_type'] === 'flat') {
            $sendGoal = (int)$inbox['max_emails_per_day'];
        } elseif ($inbox['plan_type'] === 'progressive') {
            $sendGoal = (int)$inbox['current_emails_to_send'];
        }

        try {
            $statsStmt->execute([
                ':inbox_id' => $inbox['id'],
                ':scheduled_sends' => $sendGoal
            ]);
        } catch (PDOException $e) {
            $logger->error("Failed to update daily_warmup_stats for inbox {$inbox['id']}: " . $e->getMessage());
        }
    }
    $logger->info('Finished updating daily warmup stats.');

} catch (PDOException $e) {
    $logger->error('Database error during initialization: ' . $e->getMessage());
    die('Database error during initialization: ' . $e->getMessage());
}

// Subtask 2: Plan the 'send' Jobs
$logger->info('Starting to plan "send" jobs.');
$sendJobsData = [];
$allInboxIds = array_column($activeInboxes, 'id');

foreach ($activeInboxes as $inbox) {
    $sendGoal = 0;
    if ($inbox['plan_type'] === 'flat') {
        $sendGoal = (int)$inbox['max_emails_per_day'];
    } elseif ($inbox['plan_type'] === 'progressive') {
        $sendGoal = (int)$inbox['current_emails_to_send'];
    }

    if ($sendGoal === 0) {
        continue;
    }

    $recipientIds = array_filter($allInboxIds, function($id) use ($inbox) {
        return $id !== $inbox['id'];
    });
    
    if (empty($recipientIds)) {
        $logger->warning('Inbox ' . $inbox['id'] . ' has no other inboxes to send to. Skipping.');
        continue;
    }

    $selectedRecipients = [];
    if (!empty($recipientIds)) {
        for ($i = 0; $i < $sendGoal; $i++) {
            $selectedRecipients[] = $recipientIds[array_rand($recipientIds)];
        }
    }

    foreach ($selectedRecipients as $recipientId) {
        $templateId = null;
        if (!empty($templateMappings[$inbox['id']])) {
            $templateId = $templateMappings[$inbox['id']][array_rand($templateMappings[$inbox['id']])];
        } else {
            $logger->warning('Inbox ' . $inbox['id'] . ' has no templates assigned. A send job will be created without a template.');
        }

        $payload = json_encode(['recipient_inbox_id' => $recipientId, 'template_id' => $templateId]);
        
        // Schedule for the same day in the script's timezone
        $tz = new DateTimeZone('Africa/Casablanca');
        $now = new DateTime('now', $tz);
        $endOfDay = new DateTime('tomorrow', $tz);
        $endOfDay->setTime(0, 0, 0); // Set to midnight to get the boundary

        // Ensure there's a positive window to schedule in
        $secondsRemaining = $endOfDay->getTimestamp() - $now->getTimestamp();

        if ($secondsRemaining > 60) { // Only schedule if more than a minute is left today
            $randomOffset = rand(60, $secondsRemaining);
            $processTimestamp = $now->getTimestamp() + $randomOffset;
            
            $processAfter = new DateTime('@' . $processTimestamp);
            $processAfter->setTimezone(new DateTimeZone('UTC')); // Convert to UTC
            $processAfter = $processAfter->format('Y-m-d H:i:s');
        } else {
            // If less than a minute is left, schedule for the next minute to avoid issues
            $processAfter = (new DateTime('+1 minute', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        }

        $sendJobsData[] = [
            'inbox_id' => $inbox['id'],
            'job_type' => 'send',
            'payload' => $payload,
            'process_after' => $processAfter
        ];
    }

    if ($inbox['plan_type'] === 'progressive') {
        $newSendCount = min(
            $inbox['current_emails_to_send'] + $inbox['increase_per_day'],
            $inbox['max_emails_per_day']
        );

        try {
            $updateStmt = $pdo->prepare("UPDATE inboxes SET current_emails_to_send = ? WHERE id = ?");
            $updateStmt->execute([$newSendCount, $inbox['id']]);
        } catch (PDOException $e) {
            $logger->error('Failed to update progressive plan for inbox ' . $inbox['id'] . ': ' . $e->getMessage());
        }
    } else { // Handles 'flat' plan
        try {
            $updateStmt = $pdo->prepare("UPDATE inboxes SET current_emails_to_send = ? WHERE id = ?");
            $updateStmt->execute([$inbox['max_emails_per_day'], $inbox['id']]);
        } catch (PDOException $e) {
            $logger->error('Failed to update flat plan for inbox ' . $inbox['id'] . ': ' . $e->getMessage());
        }
    }
}

$logger->info('Finished planning ' . count($sendJobsData) . ' "send" jobs.');

// Subtask 3: Chunk and Batch Insert 'send' Jobs
if (!empty($sendJobsData)) {
    $logger->info('Starting to insert ' . count($sendJobsData) . ' "send" jobs into the queue.');
    if(!defined('CHUNK_SIZE')){
        define('CHUNK_SIZE', 1000);
    }
    $jobChunks = array_chunk($sendJobsData, CHUNK_SIZE);

    foreach ($jobChunks as $chunk) {
        $placeholders = [];
        $values = [];
        foreach ($chunk as $job) {
            $placeholders[] = '(?,?,?,?)';
            array_push($values, $job['inbox_id'], $job['job_type'], $job['payload'], $job['process_after']);
        }

        $sql = "INSERT INTO job_queue (inbox_id, job_type, payload, process_after) VALUES " . implode(',', $placeholders);

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($values);
            $logger->info('Successfully inserted a chunk of ' . count($chunk) . ' "send" jobs.');
        } catch (PDOException $e) {
            $logger->error('Failed to insert a chunk of "send" jobs: ' . $e->getMessage());
        }
    }
    $logger->info('Finished inserting all "send" jobs.');
} else {
    $logger->info('No "send" jobs to insert.');
}

// Subtask 4: Plan the 'process_inbox' Jobs
$logger->info('Starting to plan "process_inbox" jobs.');
$checkJobsData = [];
const CHECK_HOURS = [6, 12, 18, 0]; // 6 AM, 12 PM, 6 PM, and 00:00 of the next day

foreach ($activeInboxes as $inbox) {
    foreach (CHECK_HOURS as $hour) {
        $payload = json_encode([]); // Empty JSON payload

        // Get base timestamp for today at that specific hour in Casablanca timezone
        $baseTimestamp = strtotime("today " . sprintf('%02d', $hour) . ":00");
        
        // Add jitter (30-minute window = 1800 seconds)
        $jitter = rand(0, 1800);
        $localProcessTime = new DateTime(date('Y-m-d H:i:s', $baseTimestamp + $jitter), new DateTimeZone('Africa/Casablanca'));
        $localProcessTime->setTimezone(new DateTimeZone('UTC')); // Convert to UTC
        $processAfter = $localProcessTime->format('Y-m-d H:i:s');

        $checkJobsData[] = [
            'inbox_id' => $inbox['id'],
            'job_type' => 'process_inbox',
            'payload' => $payload,
            'process_after' => $processAfter
        ];
    }
}

$logger->info('Finished planning ' . count($checkJobsData) . ' "process_inbox" jobs.');

// Subtask 5: Chunk and Batch Insert 'process_inbox' Jobs
if (!empty($checkJobsData)) {
    $logger->info('Starting to insert ' . count($checkJobsData) . ' "process_inbox" jobs into the queue.');
    $jobChunks = array_chunk($checkJobsData, CHUNK_SIZE);

    foreach ($jobChunks as $chunk) {
        $placeholders = [];
        $values = [];
        foreach ($chunk as $job) {
            $placeholders[] = '(?,?,?,?)';
            array_push($values, $job['inbox_id'], $job['job_type'], $job['payload'], $job['process_after']);
        }

        $sql = "INSERT INTO job_queue (inbox_id, job_type, payload, process_after) VALUES " . implode(',', $placeholders);

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($values);
            $logger->info('Successfully inserted a chunk of ' . count($chunk) . ' "process_inbox" jobs.');
        } catch (PDOException $e) {
            $logger->error('Failed to insert a chunk of "process_inbox" jobs: ' . $e->getMessage());
        }
    }
    $logger->info('Finished inserting all "process_inbox" jobs.');
} else {
    $logger->info('No "process_inbox" jobs to insert.');
}

$logger->info('Planner Complete.');