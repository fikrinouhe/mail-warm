<?php

// Unified Job Worker

date_default_timezone_set('UTC');

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Logger.php';
require_once __DIR__ . '/../src/InboxManager.php'; // For decrypting passwords

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Webklex\PHPIMAP\ClientManager;

$logger = new Logger('worker');
$logger->info('Worker process started.');

$pdo = null;
$job = null;

try {
    $pdo = getDbConnection();
    // No longer need to set session timezone, as we are working in UTC.

    $pdo->beginTransaction();

    // Find and lock the next due job. Comparing UTC column with UTC_TIMESTAMP.
    $findStmt = $pdo->prepare(
        "SELECT id FROM job_queue 
         WHERE status = 'pending' AND process_after <= UTC_TIMESTAMP()
         ORDER BY process_after ASC, id ASC 
         LIMIT 1 
         FOR UPDATE"
    );
    $findStmt->execute();
    $jobIdToClaim = $findStmt->fetchColumn();

    if ($jobIdToClaim) {
        // Claim the specific job by its ID.
        $claimId = uniqid('worker_', true);
        $logger->info("Worker instance {$claimId} attempting to claim job #{$jobIdToClaim}");
        $updateStmt = $pdo->prepare(
            "UPDATE job_queue 
             SET status = 'processing', claim_id = :claimId, attempts = attempts + 1 
             WHERE id = :job_id"
        );
        $updateStmt->execute([':job_id' => $jobIdToClaim, ':claimId' => $claimId]);

        // Fetch the job we just claimed.
        $selectStmt = $pdo->prepare("SELECT * FROM job_queue WHERE id = :job_id");
        $selectStmt->execute([':job_id' => $jobIdToClaim]);
        $job = $selectStmt->fetch();
        
        $logger->info("Successfully claimed job #{$job['id']} of type '{$job['job_type']}'.");
    }

    $pdo->commit();

    if (!$job) {
        $logger->info('No pending jobs found. Exiting.');
        exit(0);
    }

} catch (Exception $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $logger->error('Database error during job claim: ' . $e->getMessage());
    exit(1);
}


// Subtask 2: The Main try...catch and switch Block
try {
    $payload = json_decode($job['payload'], true);

    switch ($job['job_type']) {
        case 'send':
            handleSendJob($pdo, $logger, $job, $payload);
            break;
        case 'process_inbox':
            handleProcessInboxJob($pdo, $logger, $job, $payload);
            break;
        case 'reply':
            handleReplyJob($pdo, $logger, $job, $payload);
            break;
        default:
            throw new Exception("Unknown job type: {$job['job_type']}");
    }

    // If no exception was thrown, mark as complete
    $updateStatusStmt = $pdo->prepare("UPDATE job_queue SET status = 'complete' WHERE id = :job_id");
    $updateStatusStmt->execute([':job_id' => $job['id']]);
    $logger->info("Job #{$job['id']} completed successfully.");

} catch (Exception $e) {
    $logger->error("Error processing job #{$job['id']}: " . $e->getMessage());
    // Mark job as failed
    $updateStatusStmt = $pdo->prepare("UPDATE job_queue SET status = 'failed' WHERE id = :job_id");
    $updateStatusStmt->execute([':job_id' => $job['id']]);
}

function generateWarmupId($length = 10) {
    return substr(str_shuffle(str_repeat($x='0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', ceil($length/strlen($x)) )),1,$length);
}

function handleSendJob(PDO $pdo, Logger $logger, array $job, array $payload) {
    $logger->info("Handling 'send' job #{$job['id']}");

    $inboxManager = new InboxManager($pdo, $logger);

    $senderInbox = $inboxManager->getInboxById($job['inbox_id'], 0);
    $recipientInbox = $inboxManager->getInboxById($payload['recipient_inbox_id'], 0);

    $templateStmt = $pdo->prepare("SELECT * FROM templates WHERE id = :id");
    $templateStmt->execute([':id' => $payload['template_id']]);
    $template = $templateStmt->fetch();

    if (!$senderInbox || !$recipientInbox || !$template) {
        throw new Exception("Could not retrieve sender, recipient, or template data.");
    }

    $warmup_id = generateWarmupId();
    $body = $template['body'] . "\n\nI really appreciate your intention of my ID:" . $warmup_id;

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $senderInbox['smtp_host'];
    $mail->SMTPAuth = true;
    $mail->Username = $senderInbox['smtp_username'];
    $mail->Password = $senderInbox['smtp_password'];
    $mail->SMTPSecure = $senderInbox['smtp_security'] === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = $senderInbox['smtp_port'];
    $mail->setFrom($senderInbox['email_address'], $senderInbox['from_name']);
    $mail->addAddress($recipientInbox['email_address']);
    $mail->Subject = $template['subject'];
    $mail->Body = $body;

    try {
        $mail->send();
        $messageId = $mail->getLastMessageID();
    } catch (Exception $e) {
        $logger->error("PHPMailer send failed for job #{$job['id']}: {$mail->ErrorInfo}");
        throw $e; // Re-throw to be caught by the main try-catch block
    }

    $logSendStmt = $pdo->prepare("INSERT INTO emails_log (job_id, sender_inbox_id, recipient_inbox_id, template_id, message_id, warmup_id, status) VALUES (:job_id, :sender, :recipient, :template, :msg_id, :warmup_id, 'sent')");
    $logSendStmt->execute([
        ':job_id' => $job['id'],
        ':sender' => $job['inbox_id'],
        ':recipient' => $payload['recipient_inbox_id'],
        ':template' => $payload['template_id'],
        ':msg_id' => $messageId,
        ':warmup_id' => $warmup_id
    ]);

    $statsUpdateStmt = $pdo->prepare("UPDATE daily_warmup_stats SET sent_count = sent_count + 1 WHERE inbox_id = :sender_inbox_id AND log_date = CURDATE()");
    $statsUpdateStmt->execute([':sender_inbox_id' => $job['inbox_id']]);

    $logger->info("Successfully sent email for job #{$job['id']} from {$senderInbox['email_address']} to {$recipientInbox['email_address']}.");
}

function handleProcessInboxJob(PDO $pdo, Logger $logger, array $job, array $payload) {
    $logger->info("Handling 'process_inbox' job #{$job['id']}");
    $inboxManager = new InboxManager($pdo, $logger);
    $currentInbox = $inboxManager->getInboxById($job['inbox_id'], 0);

    if (!$currentInbox) {
        throw new Exception("Could not retrieve inbox data for process_inbox job.");
    }

    $cm = new ClientManager();
    $client = $cm->make([
        'host'          => $currentInbox['imap_host'],
        'port'          => $currentInbox['imap_port'],
        'encryption'    => $currentInbox['imap_security'],
        'validate_cert' => false,
        'username'      => $currentInbox['imap_username'],
        'password'      => $currentInbox['imap_password'],
        'protocol'      => 'imap'
    ]);

    $client->connect();
    $logger->info("IMAP connection successful for {$currentInbox['email_address']}.");

    $logger->info("Fetching all folders to identify INBOX and Spam/Junk.");
    $allFolders = $client->getFolders(false);

    $inboxFolder = null;
    $spamFolders = [];

    foreach ($allFolders as $folder) {
        $logger->info("Inspecting folder: '{$folder->name}'");
        // Check for INBOX by name (case-insensitive)
        if (strcasecmp($folder->name, 'INBOX') === 0) {
            $inboxFolder = $folder;
            continue;
        }

        // Check for Spam/Junk attributes or names
        if (isset($folder->flags) && (in_array('\Junk', $folder->flags) || in_array('\Spam', $folder->flags))) {
            $spamFolders[] = $folder;
        } elseif (preg_match('/spam|junk/i', $folder->name)) {
            $spamFolders[] = $folder;
        }
    }

    // Create the final list of folders to process: spam folders first, then INBOX.
    $foldersToProcess = $spamFolders;
    if ($inboxFolder) {
        $foldersToProcess[] = $inboxFolder;
    }

    if (empty($foldersToProcess)) {
        $logger->warning("Could not find INBOX or any Spam/Junk folders to process.");
    }

    foreach ($foldersToProcess as $folder) {
        if (!$folder) continue;

        $logger->info("Searching folder '{$folder->name}' for all UNSEEN messages for job #{$job['id']}");
        $messages = $folder->messages()->unseen()->get();
        $logger->info("Found " . count($messages) . " unseen messages in folder '{$folder->name}' for job #{$job['id']}");

        foreach ($messages as $message) {
            $logger->info("Processing message with UID {$message->getUid()} for job #{$job['id']}");
            $body = $message->getTextBody();
            $logger->info("--- Start Body of UID {$message->getUid()} ---\n{$body}\n--- End Body of UID {$message->getUid()} ---");

            // Manually check for the text before attempting to extract the ID
            if (strpos($body, 'I really appreciate your intention of my ID:') === false) {
                $logger->warning("Message UID {$message->getUid()} does not contain the required ID text. Skipping.");
                continue;
            }
            $logger->info("Message UID {$message->getUid()} contains the required text. Proceeding to process.");

            preg_match('/ID:([a-zA-Z0-9]{10})/', $body, $matches);

            if (!isset($matches[1])) {
                $logger->warning("Could not find warmup_id in message UID {$message->getUid()}. Skipping.");
                continue;
            }
            $warmup_id = $matches[1];
            $logger->info("Extracted warmup_id: {$warmup_id} from message UID {$message->getUid()}");

            $logger->info("Searching for warmup_id {$warmup_id} in emails_log table.");
            $logStmt = $pdo->prepare("SELECT * FROM emails_log WHERE warmup_id = :warmup_id AND status = 'sent'");
            $logStmt->execute([':warmup_id' => $warmup_id]);
            $emailLog = $logStmt->fetch();

            if (!$emailLog) {
                $logger->info("No matching entry in emails_log for warmup_id {$warmup_id}. Skipping message.");
                continue;
            }
            $logger->info("Found matching entry in emails_log for warmup_id {$warmup_id}. Log ID: {$emailLog['id']}");

            if ($folder->name !== 'INBOX') {
                $logger->info("Message found in '{$folder->name}', moving to INBOX.");
                // Capture the new message object after moving, as its UID will change.
                $message = $message->move('INBOX');
                if (!$message) {
                    $logger->error("Failed to move message UID {$message->getUid()} to INBOX. Skipping further processing for this message.");
                    continue; // Skip to the next message
                }
            }

            // Attempt to mark the message as read and flagged in separate calls for compatibility.
            try {
                $logger->info("Attempting to set flag: \\Seen for UID {$message->getUid()}");
                $message->setFlag('Seen');
                $logger->info("Successfully set flag: \\Seen");

                $logger->info("Attempting to set flag: \\Flagged for UID {$message->getUid()}");
                $message->setFlag('Flagged');
                $logger->info("Successfully set flag: \\Flagged");
            } catch (\Throwable $t) {
                $logger->error("Could not set flags. Error Class: " . get_class($t) . ", Code: " . $t->getCode() . ", Message: " . $t->getMessage());
            }

            $logger->info("Updating received_count for inbox {$job['inbox_id']}");
            $statsUpdateStmt = $pdo->prepare("INSERT INTO daily_warmup_stats (inbox_id, log_date, received_count) VALUES (:inbox_id, CURDATE(), 1) ON DUPLICATE KEY UPDATE received_count = received_count + 1");
            $statsUpdateStmt->execute([':inbox_id' => $job['inbox_id']]);
            $logger->info("received_count updated successfully for inbox {$job['inbox_id']}.");

            // Dual-Constraint Check
            $sender_inbox_id = $emailLog['sender_inbox_id'];
            $logger->info("Checking daily stats for original sender inbox_id: {$sender_inbox_id}");
            $statsCheckStmt = $pdo->prepare("SELECT ds.scheduled_sends, ds.reply_count, i.reply_rate_percentage FROM daily_warmup_stats ds JOIN inboxes i ON ds.inbox_id = i.id WHERE ds.inbox_id = :sender_inbox_id AND ds.log_date = CURDATE()");
            $statsCheckStmt->execute([':sender_inbox_id' => $sender_inbox_id]);
            $senderStats = $statsCheckStmt->fetch();

            if (!$senderStats) {
                $logger->warning("Could not find daily_warmup_stats for sender inbox_id: {$sender_inbox_id}. Cannot create reply. Skipping message.");
                continue;
            }
            $logger->info("Found daily_warmup_stats for sender inbox_id: {$sender_inbox_id}. Data: " . json_encode($senderStats));

            $target_replies = floor($senderStats['scheduled_sends'] * ($senderStats['reply_rate_percentage'] / 100));
            $logger->info("Reply quota check for sender {$sender_inbox_id}: current replies = {$senderStats['reply_count']}, target replies = {$target_replies}");

            if ($senderStats['reply_count'] >= $target_replies) {
                $logger->info("Sender {$sender_inbox_id} reply quota is full. Skipping reply.");
                continue;
            }

            $deleteJobStmt = $pdo->prepare("DELETE FROM job_queue WHERE job_type = 'send' AND status = 'pending' AND inbox_id = :current_inbox_id AND process_after > UTC_TIMESTAMP() ORDER BY process_after DESC LIMIT 1");
            $deleteJobStmt->execute([':current_inbox_id' => $job['inbox_id']]);

            if ($deleteJobStmt->rowCount() === 0) {
                $logger->info("Could not find a 'send' job to swap for a 'reply'. Skipping reply.");
                continue;
            }

            // Fetch original sender's email address for the reply
            $senderEmailStmt = $pdo->prepare("SELECT email_address FROM inboxes WHERE id = :id");
            $senderEmailStmt->execute([':id' => $sender_inbox_id]);
            $original_sender_email = $senderEmailStmt->fetchColumn();

            if(!$original_sender_email) continue;

            // Create Reply Job
            $replyPayload = json_encode([
                'log_id_to_update' => $emailLog['id'],
                'new_sender_inbox_id' => $job['inbox_id'],
                'new_recipient_email' => $original_sender_email,
                'reply_subject' => 'Re: ' . $message->getSubject(),
                'original_message_id' => (string) $message->getMessageId(),
                'reply_body_context' => $body
            ]);

            // Calculate a random time between now and the next midnight UTC for the reply
            $now = new DateTime('now', new DateTimeZone('UTC'));
            $tomorrow = new DateTime('tomorrow', new DateTimeZone('UTC'));
            $midnightTomorrow = $tomorrow->setTime(0, 0, 0);
            $randomTimestamp = mt_rand($now->getTimestamp(), $midnightTomorrow->getTimestamp());
            $processAfter = (new DateTime('@' . $randomTimestamp))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $logger->info("Scheduling reply job to be processed at {$processAfter} UTC for warmup_id {$warmup_id}.");

            $createReplyJobStmt = $pdo->prepare("INSERT INTO job_queue (inbox_id, job_type, payload, process_after, priority) VALUES (:inbox_id, 'reply', :payload, :process_after, 2)");
            $createReplyJobStmt->execute([
                ':inbox_id' => $job['inbox_id'],
                ':payload' => $replyPayload,
                ':process_after' => $processAfter
            ]);

            $replyCountUpdateStmt = $pdo->prepare("UPDATE daily_warmup_stats SET reply_count = reply_count + 1 WHERE inbox_id = :sender_inbox_id AND log_date = CURDATE()");
            $replyCountUpdateStmt->execute([':sender_inbox_id' => $sender_inbox_id]);

            $logUpdateStmt = $pdo->prepare("UPDATE emails_log SET status = 'processed' WHERE id = :log_id");
            $logUpdateStmt->execute([':log_id' => $emailLog['id']]);

            $logger->info("Successfully processed email and created reply job for warmup_id {$warmup_id}.");
        }
    }
}

function handleReplyJob(PDO $pdo, Logger $logger, array $job, array $payload) {
    $logger->info("Handling 'reply' job #{$job['id']}");

    $inboxManager = new InboxManager($pdo, $logger);

    // 1. Prepare: Unpack payload and get sender/recipient details
    $senderInbox = $inboxManager->getInboxById($payload['new_sender_inbox_id'], 0);
    if (!$senderInbox) {
        throw new Exception("Could not find sender inbox for reply job.");
    }
    $logger->info("Sender inbox {$senderInbox['email_address']} loaded for job #{$job['id']}.");

    // Fetch recipient details to get their name
    $recipientInboxStmt = $pdo->prepare("SELECT id, from_name FROM inboxes WHERE email_address = :email");
    $recipientInboxStmt->execute([':email' => $payload['new_recipient_email']]);
    $recipientInbox = $recipientInboxStmt->fetch();
    $recipientInboxId = $recipientInbox['id'] ?? null;

    // Set names for the prompt, with fallbacks
    $senderName = $senderInbox['from_name'] ?? 'me';
    $recipientName = $recipientInbox['from_name'] ?? 'there';
    $logger->info("Replying from '{$senderName}' to '{$recipientName}'.");

    // Clean the context to remove the tracking ID line, which can confuse the AI
    $cleaned_context = trim(preg_replace('/I really appreciate your intention of my ID:[a-zA-Z0-9]{10}/s', '', $payload['reply_body_context']));

    // 2. Generate Content with Cloudflare AI
    $accountId = CLOUDFLARE_ACCOUNT_ID;
    $token = CLOUDFLARE_API_TOKEN;
    $prompt = "You are \"{$senderName}\", a professional assistant. Your task is to write a short, professional reply to an email from \"{$recipientName}\". The reply must be addressed directly to \"{$recipientName}\". Do not use any other name, even if other names appear in the email body. Your reply must be ready to send, without any extra commentary or subject lines.\n\nHere is the email from \"{$recipientName}\":\n\n---\n{$cleaned_context}\n---\n\nNow, write the reply to \"{$recipientName}\".";
    
    $logger->info("Sending prompt to Cloudflare AI for job #{$job['id']}: {$prompt}");

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/run/@cf/meta/llama-3.1-8b-instruct-fast");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['prompt' => $prompt]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer {$token}",
        "Content-Type: application/json"
    ]);
    $apiResult = curl_exec($ch);
    if (curl_errno($ch)) {
        $curlError = curl_error($ch);
        curl_close($ch);
        throw new Exception('Curl error: ' . $curlError);
    }
    curl_close($ch);

    $logger->info("Received raw API response from Cloudflare for job #{$job['id']}: {$apiResult}");

    $response = json_decode($apiResult, true);
    $ai_generated_text = $response['result']['response'] ?? 'Thank you for your email. I will get back to you shortly.';
    
    $logger->info("Extracted AI-generated text for job #{$job['id']}: {$ai_generated_text}");

    // 3. Construct Full Email
    $quotedBody = "> " . str_replace("\n", "\n> ", $payload['reply_body_context']);
    $replyHeader = sprintf("\n\nOn %s wrote:\n", date('D, M j, Y \a\t g:i A'));
    $finalEmailBody = $ai_generated_text . $replyHeader . $quotedBody;

    $logger->info("Constructed final email body for job #{$job['id']}:\n{$finalEmailBody}");

    // 4. Send Email with PHPMailer
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $senderInbox['smtp_host'];
    $mail->SMTPAuth = true;
    $mail->Username = $senderInbox['smtp_username'];
    $mail->Password = $senderInbox['smtp_password'];
    $mail->SMTPSecure = $senderInbox['smtp_security'] === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = $senderInbox['smtp_port'];
    $mail->setFrom($senderInbox['email_address'], $senderInbox['from_name']);
    $mail->addAddress($payload['new_recipient_email']);
    $mail->Subject = $payload['reply_subject'];
    $mail->Body = $finalEmailBody; // Use the correct variable
    $mail->addCustomHeader('In-Reply-To', (string) $payload['original_message_id']);
    $mail->addCustomHeader('References', (string) $payload['original_message_id']);

    $mail->send();
    $logger->info("Email sent successfully via PHPMailer for job #{$job['id']}.");

    // 5. Update All Stats & Logs
    // a. Update emails_log
    $logUpdateStmt = $pdo->prepare("UPDATE emails_log SET status = 'replied' WHERE id = :log_id");
    $logUpdateStmt->execute([':log_id' => $payload['log_id_to_update']]);
    $logger->info("Updated emails_log status to 'replied' for log ID {$payload['log_id_to_update']}.");

    // b. Update sent_count for the replier
    $sentCountUpdateStmt = $pdo->prepare("UPDATE daily_warmup_stats SET sent_count = sent_count + 1 WHERE inbox_id = :inbox_id AND log_date = CURDATE()");
    $sentCountUpdateStmt->execute([':inbox_id' => $payload['new_sender_inbox_id']]);
    $logger->info("Incremented sent_count for replier inbox ID {$payload['new_sender_inbox_id']}.");

    // c. Update reply_count for the original sender (using the ID fetched earlier)
    if ($recipientInboxId) {
        $replyCountUpdateStmt = $pdo->prepare("UPDATE daily_warmup_stats SET reply_count = reply_count + 1 WHERE inbox_id = :inbox_id AND log_date = CURDATE()");
        $replyCountUpdateStmt->execute([':inbox_id' => $recipientInboxId]);
        $logger->info("Incremented reply_count for original sender inbox ID {$recipientInboxId}.");
    } else {
        $logger->warning("Could not find original sender's inbox ID for email {$payload['new_recipient_email']} to update their reply_count.");
    }

    $logger->info("Successfully sent reply for job #{$job['id']}.");
}
?>
