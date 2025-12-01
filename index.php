<?php
ob_start(); // Start output buffering to catch stray output

date_default_timezone_set('Africa/Casablanca');

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// --- FILE PATHS ARE NOW SIMPLIFIED ---
require_once 'config/database.php';
require_once 'src/Logger.php';
require_once 'src/InboxManager.php';
require_once 'src/TemplateManager.php';
require_once 'src/User.php';
require_once 'src/UserController.php';
require_once 'vendor/autoload.php';

$logger = new Logger('app');

ini_set('session.cookie_lifetime', 0);

session_start();
$logger->info('Application started.');

require_once 'src/InboxManager.php';try {
    $pdo = getDbConnection();
    $logger->info('Database connection successful.');
    $inboxManager = new InboxManager($pdo, $logger);
} catch (PDOException $e) {
    $logger->error("Database connection failed: " . $e->getMessage());
    die("Database connection failed. Check your config/database.php file. Error: " . $e->getMessage());
}

    $user = new User($pdo, $logger);$userController = new UserController($user);
$templateManager = new TemplateManager($pdo, $logger);

// Basic Routing
$url = $_GET['page'] ?? 'inboxes';
if (empty($url)) {
    $url = 'inboxes';
}
$url = rtrim($url, '/');
$url = filter_var($url, FILTER_SANITIZE_URL);
$url = explode('/', $url);

 

$page = $url[0];

$id = $url[1] ?? null;



$logger->info("Routing request to page: {$page}, ID: {" . ($id ?? 'null') . "}");



// Handle AJAX actions first to prevent HTML output

if ($page === 'account-settings' && isset($_POST['action']) && $_POST['action'] === 'update_email_ajax') {

    $logger->info('AJAX email update request.');

    $userController->updateEmailAjax();

    exit;

}
// Handle other POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($page === 'signup') {
        $logger->info('Processing signup request.');
        $userController->signup();
    } elseif ($page === 'login') {
        $logger->info('Processing login request.');
        $userController->login();
    } elseif ($page === 'add-inbox') {
        $logger->info('Processing add-inbox request.');
        if (!isset($_SESSION['user_id'])) {
            $logger->error('User not logged in for add-inbox request.');
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'User not logged in.']);
                exit;
            } else {
                header('Location: ' . BASE_URL . 'login');
                exit;
            }
        }

        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        $response = ['success' => false, 'message' => 'An unknown error occurred.'];

        $userId = $_SESSION['user_id'];
        $isValid = true;
        $validationMessage = '';

        if (isset($_POST['submit_gmail'])) {
            $_POST['provider'] = 'gmail';
            $fullName = trim($_POST['full_name_gmail'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = trim($_POST['password'] ?? '');

            if (empty($fullName) || empty($email) || empty($password)) {
                $isValid = false;
                $validationMessage = 'Please fill in all required fields for Gmail (From Name, Email, Password).';
                $logger->error('Gmail validation failed: ' . $validationMessage);
            }
        } elseif (isset($_POST['submit_custom'])) {
            $_POST['provider'] = 'custom';
            $fullName = trim($_POST['from_name_custom'] ?? ''); // Changed to from_name_custom
            $fromEmail = trim($_POST['from_email_custom'] ?? ''); // Changed to from_email_custom
            $smtpHost = trim($_POST['smtp_host_custom'] ?? '');
            $smtpPort = trim($_POST['smtp_port_custom'] ?? '');
            $smtpPassword = trim($_POST['smtp_password_custom'] ?? '');
            $imapHost = trim($_POST['imap_host_custom'] ?? '');
            $imapPort = trim($_POST['imap_port_custom'] ?? '');
            $imapPassword = trim($_POST['imap_password_custom'] ?? '');

            if (empty($fullName) || empty($fromEmail) || empty($smtpHost) || empty($smtpPort) || empty($smtpPassword) || empty($imapHost) || empty($imapPort) || empty($imapPassword)) {
                $isValid = false;
                $validationMessage = 'Please fill in all required fields for Custom SMTP.';
                $logger->error('Custom SMTP validation failed: ' . $validationMessage);
            }
        }

        if ($isValid) {
            $logger->info('Validation passed. Testing connection for user ' . $userId);
            $connectionTestResult = $inboxManager->testConnection($_POST);
            $connectionSuccessful = $connectionTestResult['success'];
            $connectionMessage = $connectionTestResult['message'];

            if ($connectionSuccessful) {
                $logger->info('Connection test successful for user ' . $userId);
                $inboxManager->addInbox($_POST, $userId);
                $response = ['success' => true, 'message' => 'Inbox added successfully!'];
                $logger->info('Inbox added successfully for user ' . $userId);
            } else {
                $response = ['success' => false, 'message' => 'Connection test failed: ' . $connectionMessage];
                $logger->error('Connection test failed for user ' . $userId . ': ' . $connectionMessage);
            }
        } else {
            $response = ['success' => false, 'message' => $validationMessage];
        }

        if ($isAjax) {
            ob_clean(); // Discard any stray output
            header('Content-Type: application/json');
            echo json_encode($response);
            exit;
        }
    } elseif ($page === 'account-settings') {
        $logger->info('Processing account settings update.');
        $userController->accountSettings();
    } elseif ($page === 'update-email-ajax') {
        $logger->info('Processing AJAX email update.');
        $userController->updateEmailAjax();
    } elseif ($page === 'change-password-ajax') {
        $logger->info('Processing AJAX password change.');
        $userController->changePasswordAjax();
    } elseif ($page === 'save-settings') {
        if (!isset($_SESSION['user_id']) || !isset($_POST['inbox_id'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid request or not logged in.']);
            exit;
        }
        
        $inboxId = (int)$_POST['inbox_id'];
        $userId = $_SESSION['user_id'];
        $logger->info("Processing AJAX inbox settings update for inbox {$inboxId} by user {$userId}.");

        $response = ['success' => false, 'message' => 'Failed to update inbox settings.'];
        $result = false;

        // --- Connection Test Logic ---
        $connectionType = $_POST['connection_type'] ?? 'gmail';
        $dataForTest = $_POST;
        $dataForTest['provider'] = $connectionType;

        // Map fields for testing based on connection type (to match add-inbox form names expected by testConnection)
        if ($connectionType === 'gmail') {
            $dataForTest['from_email_gmail'] = $_POST['email_address_gmail'] ?? '';
            $dataForTest['password_gmail'] = $_POST['gmail_password'] ?? '';
            $dataForTest['from_name_gmail'] = $_POST['gmail_from_name'] ?? '';
        } else { // Custom
            $dataForTest['from_email_custom'] = $_POST['email_address'] ?? '';
            $dataForTest['smtp_password_custom'] = $_POST['custom_smtp_password'] ?? '';
            $dataForTest['imap_password_custom'] = $_POST['custom_imap_password'] ?? '';
            $dataForTest['from_name_custom'] = $_POST['custom_from_name'] ?? '';
            
            // Map generic custom fields to expected names
            $dataForTest['smtp_username_custom'] = $_POST['smtp_username'] ?? '';
            $dataForTest['imap_username_custom'] = $_POST['imap_username'] ?? '';
            $dataForTest['smtp_host_custom'] = $_POST['smtp_host'] ?? '';
            $dataForTest['smtp_port_custom'] = $_POST['smtp_port'] ?? '';
            $dataForTest['smtp_security_custom'] = $_POST['smtp_security'] ?? '';
            $dataForTest['imap_host_custom'] = $_POST['imap_host'] ?? '';
            $dataForTest['imap_port_custom'] = $_POST['imap_port'] ?? '';
            $dataForTest['imap_security_custom'] = $_POST['imap_security'] ?? '';
        }

        // --- Normalize POST data for updateInboxSettings ---
        if ($connectionType === 'gmail') {
            $_POST['from_name'] = $_POST['gmail_from_name'] ?? '';
            // gmail_password is already named correctly for the backend
        } else {
            $_POST['from_name'] = $_POST['custom_from_name'] ?? '';
            $_POST['smtp_password'] = $_POST['custom_smtp_password'] ?? '';
            $_POST['imap_password'] = $_POST['custom_imap_password'] ?? '';
        }

        // Normalize plan settings
        $planType = $_POST['plan_type'] ?? 'progressive';
        if ($planType === 'progressive') {
            $_POST['max_emails_per_day'] = $_POST['progressive_max_emails'] ?? null;
            $_POST['reply_rate_percentage'] = $_POST['progressive_reply_rate'] ?? null;
        } else { // flat
            $_POST['max_emails_per_day'] = $_POST['flat_max_emails'] ?? null;
            $_POST['reply_rate_percentage'] = $_POST['flat_reply_rate'] ?? null;
        }
        // --- End Normalization ---

        $logger->info('Running connection test before saving settings.');
        $connectionTestResult = $inboxManager->testConnection($dataForTest);

        if ($connectionTestResult['success']) {
            $logger->info('Connection test successful. Saving settings.');
            $result = $inboxManager->updateInboxSettings($inboxId, $userId, $_POST);
            if ($result) {
                $response = ['success' => true, 'message' => 'Inbox settings updated successfully!'];
            }
        } else {
            $response = ['success' => false, 'message' => 'Connection test failed: ' . $connectionTestResult['message']];
        }
        // --- End Connection Test Logic ---

        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    } elseif ($page === 'delete-inbox' && isset($id)) {
        if (!isset($_SESSION['user_id'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'User not logged in.']);
            exit;
        }
        $inboxId = (int)$id;
        $userId = $_SESSION['user_id'];
        $logger->info("Processing AJAX delete-inbox request for inbox {$inboxId} by user {$userId}.");

        $result = $inboxManager->deleteInbox($inboxId, $userId);

        header('Content-Type: application/json');
        if ($result) {
            echo json_encode(['success' => true, 'message' => 'Inbox deleted successfully!']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to delete inbox.']);
        }
        exit;
    } elseif ($page === 'delete-template' && isset($id)) {
        if (!isset($_SESSION['user_id'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'User not logged in.']);
            exit;
        }
        $templateId = (int)$id;
        $userId = $_SESSION['user_id'];
        $logger->info("Processing AJAX delete-template request for template {$templateId} by user {$userId}.");

        $result = $templateManager->deleteTemplate($templateId, $userId);

        header('Content-Type: application/json');
        if ($result) {
            echo json_encode(['success' => true, 'message' => 'Template deleted successfully!']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to delete template.']);
        }
        exit;
    } elseif ($page === 'toggle-inbox-status') {
        if (!isset($_SESSION['user_id'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'User not logged in.']);
            exit;
        }
        $inboxId = (int)($_POST['inbox_id'] ?? 0);
        $userId = $_SESSION['user_id'];
        $logger->info("Processing AJAX toggle-inbox-status request for inbox {$inboxId} by user {$userId}.");

        $result = $inboxManager->toggleInboxStatus($inboxId, $userId);

        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    } elseif ($page === 'save-template') {
        if (!isset($_SESSION['user_id'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'User not logged in.']);
            exit;
        }
        $userId = $_SESSION['user_id'];
        $logger->info("Processing AJAX save-template request for user {$userId}.");

        $response = $templateManager->saveTemplate($_POST, $userId);

        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }
}

// Handle GET actions
if ($page === 'logout') {
    $logger->info('User logged out.');
    $userController->logout();
    exit;
}
// Redirect if not logged in and not on login/signup page
if (!isset($_SESSION['user_id']) && $page !== 'login' && $page !== 'signup') {
    header('Location: ' . BASE_URL . 'login');
    exit;
}

// Fetch logged in user data if available
$loggedInUser = null;
if (isset($_SESSION['user_id'])) {
    $loggedInUser = $user->findById($_SESSION['user_id']);
}

// --- HTML OUTPUT STARTS HERE ---
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Warmup Inbox</title>
    <!-- FontAwesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= time() ?>">
</head>
<body class="light-mode">
    <div class="app-container <?= ($page === 'login' || $page === 'signup') ? 'centered-layout' : '' ?>">
        <?php if ($page !== 'login' && $page !== 'signup'): ?>
        <aside class="sidebar">
            <div class="sidebar-top">
                <div class="sidebar-header">
                    <img src="<?= BASE_URL ?>assets/images/logo.png" alt="Mail Warm Logo" class="sidebar-logo">
                </div>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="<?= BASE_URL ?>add-inbox" class="btn btn-primary add-inbox-btn">+ Add inbox</a>
                    <nav class="main-nav">
                        <a href="<?= BASE_URL ?>inboxes" class="nav-item <?= $page === 'inboxes' ? 'active' : '' ?>"><i class="fas fa-inbox nav-icon"></i>Inboxes</a>
                        <a href="<?= BASE_URL ?>templates" class="nav-item <?= $page === 'templates' ? 'active' : '' ?>"><i class="fas fa-file-alt nav-icon"></i>Templates</a>
                    </nav>
                <?php endif; ?>
            </div>
            <div class="sidebar-bottom">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="<?= BASE_URL ?>account-settings" class="user-profile-link">
                        <div class="user-profile">
                            <div class="user-avatar"><?= htmlspecialchars(strtoupper(substr($loggedInUser['email'], 0, 1))) ?></div>
                            <div class="user-info">
                                <div class="user-name" title="<?= htmlspecialchars($loggedInUser['email']) ?>"><?= htmlspecialchars($loggedInUser['email']) ?></div>
                            </div>
                        </div>
                    </a>
                    <a href="<?= BASE_URL ?>logout" class="logout-link"><i class="fas fa-sign-out-alt nav-icon"></i>Logout</a>
                <?php else: ?>
                    <nav class="main-nav">
                        <a href="<?= BASE_URL ?>login" class="nav-item <?= $page === 'login' ? 'active' : '' ?>"><i class="fas fa-sign-in-alt nav-icon"></i>Login</a>
                        <a href="<?= BASE_URL ?>signup" class="nav-item <?= $page === 'signup' ? 'active' : '' ?>"><i class="fas fa-user-plus nav-icon"></i>Sign Up</a>
                    </nav>
                <?php endif; ?>
            </div>
        </aside>
        <?php endif; ?>
        <?php if ($page === 'login' || $page === 'signup'): ?>
            <div class="sidebar-header">
            </div>
        <?php endif; ?>
        <main class="main-content">
            <div id="notification-container"></div>
            <?php if ($page !== 'login' && $page !== 'signup'): ?>
            <header class="main-header">
                <h1>
                    <?php
                    $pageTitle = "";
                    switch ($page) {
                        case 'add-inbox':
                            $pageTitle = "Add Inbox";
                            break;
                        case 'inboxes':
                            $pageTitle = "Dashboard";
                            break;
                        case 'account-settings':
                            $pageTitle = "Account Settings";
                            break;
                        case 'templates':
                            $pageTitle = "Email Templates";
                            break;
                        default:
                            $pageTitle = "Dashboard"; // Default title
                            break;
                    }
                    echo $pageTitle;
                    ?>
                </h1>
                <div class="utility-icons">
                    <i class="fas fa-sun theme-toggle"></i>
                </div>
            </header>
            <hr>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['message'])):
            ?>
                <div class="alert alert-success"><?= htmlspecialchars($_SESSION['message']); unset($_SESSION['message']); ?></div>
            <?php endif; ?>

            <?php
            // The include path for views is now direct
            $logger->info("Rendering view for page: {$page}");
            if ($page === 'add-inbox') {
                include 'views/add_inbox_form.php';
            } elseif ($page === 'login') {
                include 'views/login_form.php';
            } elseif ($page === 'signup') {
                include 'views/signup_form.php';
            } elseif ($page === 'account-settings') {
                include 'views/account_settings.php';
            } elseif ($page === 'fetch-inboxes-list') {
                // Discard everything buffered so far (which is the main HTML structure up to this point)
                ob_end_clean(); 
                
                if (!isset($_SESSION['user_id'])) {
                    // Return empty or error if not logged in
                    echo ''; // Or a message indicating not logged in
                    exit;
                }
                $inboxes = $inboxManager->getAllInboxes($_SESSION['user_id']);
                if (empty($inboxes)) {
                    include 'views/empty_state.php';
                } else {
                    include 'views/inboxes_list.php';
                }
                exit;
            } elseif ($page === 'fetch-templates-list') {
                ob_end_clean(); 
                
                if (!isset($_SESSION['user_id'])) {
                    echo '';
                    exit;
                }
                
                $templates = $templateManager->getAllTemplates($_SESSION['user_id']);
                include 'views/templates_list.php';
                exit;
            } elseif ($page === 'fetch-template-options') {
                ob_end_clean(); 
                
                if (!isset($_SESSION['user_id'])) {
                    echo '';
                    exit;
                }
                
                $templates = $templateManager->getAllTemplates($_SESSION['user_id']);
                include 'views/template_options.php';
                exit;
            } elseif ($page === 'fetch-template-selection-list' && isset($_GET['inbox_id'])) {
                ob_end_clean(); 
                
                if (!isset($_SESSION['user_id'])) {
                    echo '';
                    exit;
                }
                
                $inboxId = (int)$_GET['inbox_id'];
                $templates = $templateManager->getAllTemplates($_SESSION['user_id']);
                $selectedTemplateIds = $inboxManager->getInboxTemplateIds($inboxId);

                include 'views/template_selection_list.php';
                exit;
            } elseif ($page === 'fetch-template-data' && isset($_GET['id'])) {
                ob_end_clean(); 
                header('Content-Type: application/json');

                if (!isset($_SESSION['user_id'])) {
                    echo json_encode(['success' => false, 'message' => 'User not logged in.']);
                    exit;
                }
                
                $templateId = (int)$_GET['id'];
                $userId = $_SESSION['user_id'];
                $template = $templateManager->getTemplateById($templateId, $userId);

                if ($template) {
                    echo json_encode(['success' => true, 'template' => $template]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Template not found or access denied.']);
                }
                exit;
            } elseif ($page === 'templates') {
                if (!isset($_SESSION['user_id'])) {
                    header('Location: ' . BASE_URL . 'login');
                    exit;
                }
                $templates = $templateManager->getAllTemplates($_SESSION['user_id']);
                include 'views/templates.php';
            } else {
                $logger->info('Rendering inboxes page - start');
                if (!isset($_SESSION['user_id'])) {
                    $logger->info('User not logged in, redirecting to login.');
                    header('Location: ' . BASE_URL . 'login');
                    exit;
                }
                $logger->info('Getting all inboxes for user: ' . $_SESSION['user_id']);
                $inboxes = $inboxManager->getAllInboxes($_SESSION['user_id']);
                $logger->info('Got ' . count($inboxes) . ' inboxes.');
                echo '<div id="inbox-list-container">';
                if (empty($inboxes)) {
                    $logger->info('No inboxes found, including empty state view.');
                    include 'views/empty_state.php';
                    $logger->info('Included empty state view.');
                } else {
                    $logger->info('Inboxes found, including inboxes list view.');
                    include 'views/inboxes_list.php';
                    $logger->info('Included inboxes list view.');
                }
                echo '</div>';
                $logger->info('Rendering inboxes page - end');
            }
            ?>
        </main>

        <!-- Settings Modal -->
        <div id="settings-modal" class="modal">
            <div class="modal-content">
                <span class="close-btn">&times;</span>
                <h2>Inbox Settings</h2>
                <form id="settings-form">
                    <input type="hidden" id="inbox_id" name="inbox_id">
                    <input type="hidden" id="connection_type" name="connection_type">
                    <input type="hidden" id="plan_type" name="plan_type">

                    <div class="tabs">
                        <button type="button" class="tab-link active" onclick="openTab(event, 'tab-connection')">Connection</button>
                        <button type="button" class="tab-link" onclick="openTab(event, 'tab-temp-0')">Identifier</button>
                        <button type="button" class="tab-link" onclick="openTab(event, 'tab-temp-1')">Sending Plan</button>
                        <button type="button" class="tab-link" onclick="openTab(event, 'tab-templates')">Templates</button>
                    </div>

                    <div id="tab-connection" class="tab-content" style="display: block;">
                        <div class="connection-type-selector">
                             <div class="connection-type-card active" data-type="gmail">
                                <img src="<?= BASE_URL ?>assets/images/gmail.png" alt="Gmail Inbox" class="connection-icon">
                                <h4>Gmail Inbox</h4>
                            </div>
                            <div class="connection-type-card" data-type="custom">
                                <img src="<?= BASE_URL ?>assets/images/custom.png" alt="Custom SMTP" class="connection-icon">
                                <h4>Custom SMTP & IMAP</h4>
                            </div>
                        </div>
                        
                        <!-- Gmail Connection Fields -->
                        <div id="gmail-connection-fields">
                            <div class="card">
                                <h3>Inbox Connection</h3>
                                <div class="form-group">
                                    <label for="from_name_gmail_settings">From Name</label>
                                    <input type="text" id="from_name_gmail_settings" name="gmail_from_name" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label for="email_address_gmail">Email Address</label>
                                    <input type="email" id="email_address_gmail" name="email_address_gmail" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label for="gmail_password">App Password</label>
                                    <input type="password" id="gmail_password" name="gmail_password" class="form-control" placeholder="Enter new password or leave blank to keep current">
                                    <small class="form-text text-muted">You must enable 2FA (<a href="https://myaccount.google.com/security/signinoptions/two-step-verification" target="_blank">Enable 2FA</a>) and use an App Password. <a href="https://myaccount.google.com/apppasswords" target="_blank">Get App Password</a></small>
                                </div>
                            </div>
                        </div>

                        <!-- Custom Connection Fields -->
                        <div id="custom-connection-fields" style="display: none;">
                            <div class="card">
                                <h3>Sender Info</h3>
                                <div class="form-group">
                                    <label for="from_name_custom_settings">From Name</label>
                                    <input type="text" id="from_name_custom_settings" name="custom_from_name" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label for="email_address">Email Address</label>
                                    <input type="email" id="email_address" name="email_address" class="form-control">
                                </div>
                            </div>

                            <div class="card">
                                <h3>SMTP Configuration (for sending mail)</h3>
                                <div class="form-group">
                                    <label for="smtp_username">SMTP Username</label>
                                    <input type="text" id="smtp_username" name="smtp_username" class="form-control" placeholder="Optional: Defaults to Email Address">
                                </div>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="smtp_host">SMTP Host</label>
                                        <input type="text" id="smtp_host" name="smtp_host" class="form-control" placeholder="smtp.example.com">
                                    </div>
                                    <div class="form-group">
                                        <label for="smtp_port">SMTP Port</label>
                                        <input type="number" id="smtp_port" name="smtp_port" class="form-control">
                                    </div>
                                    <div class="form-group">
                                        <label for="smtp_security">Security</label>
                                        <select id="smtp_security" name="smtp_security" class="form-control">
                                            <option value="ssl">SSL</option>
                                            <option value="tls">TLS</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="smtp_password">SMTP Password</label>
                                    <input type="password" id="smtp_password" name="custom_smtp_password" class="form-control" placeholder="Enter new password or leave blank to keep current">
                                </div>
                            </div>

                            <div class="card">
                                <h3>IMAP Configuration (for receiving mail)</h3>
                                <div class="form-group">
                                    <label for="imap_username">IMAP Username</label>
                                    <input type="text" id="imap_username" name="imap_username" class="form-control" placeholder="Optional: Defaults to Email Address">
                                </div>
                                <div class="form-group">
                                    <label for="imap_password">IMAP Password</label>
                                    <input type="password" id="imap_password" name="custom_imap_password" class="form-control" placeholder="Enter new password or leave blank to keep current">
                                </div>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="imap_host">IMAP Host</label>
                                        <input type="text" id="imap_host" name="imap_host" class="form-control" placeholder="imap.example.com">
                                    </div>
                                    <div class="form-group">
                                        <label for="imap_port">IMAP Port</label>
                                        <input type="number" id="imap_port" name="imap_port" class="form-control">
                                    </div>
                                    <div class="form-group">
                                        <label for="imap_security">Security</label>
                                        <select id="imap_security" name="imap_security" class="form-control">
                                            <option value="ssl">SSL</option>
                                            <option value="tls">TLS</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="tab-temp-0" class="tab-content">
                        <div class="card">
                            <h3>Network inbox identifier</h3>
                            <p>Your inbox identifier, which you can use to filter warmup messages.</p>
                            <div class="form-group">
                                <label for="inbox_identifier_display">ID:</label>
                                <input type="text" id="inbox_identifier_display" name="inbox_identifier_display" class="form-control" readonly>
                            </div>
                        </div>
                    </div>
                    <div id="tab-temp-1" class="tab-content">
                        <div class="connection-type-selector">
                            <div class="plan-type-card active" data-type="progressive">
                                <svg class="connection-icon" width="60" height="60" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <rect x="3" y="15" width="4" height="5" rx="1" fill="currentColor"/>
                                    <rect x="8" y="11" width="4" height="9" rx="1" fill="currentColor"/>
                                    <rect x="13" y="7" width="4" height="13" rx="1" fill="currentColor"/>
                                    <rect x="18" y="3" width="4" height="17" rx="1" fill="currentColor"/>
                                </svg>
                                <h4>Progressive</h4>
                            </div>
                            <div class="plan-type-card" data-type="flat">
                                <svg class="connection-icon" width="60" height="60" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <rect x="2" y="2" width="3" height="15" rx="1" fill="currentColor"/>
                                    <rect x="6" y="2" width="3" height="15" rx="1" fill="currentColor"/>
                                    <rect x="10" y="2" width="3" height="15" rx="1" fill="currentColor"/>
                                    <rect x="14" y="2" width="3" height="15" rx="1" fill="currentColor"/>
                                    <rect x="18" y="2" width="3" height="15" rx="1" fill="currentColor"/>
                                </svg>
                                <h4>Flat</h4>
                            </div>
                        </div>
                        <div id="progressive-plan-form">
                            <div class="card">
                                <h3>Configure your scheduling for your specific needs.</h3>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="progressive_starting_baseline">Starting baseline</label>
                                        <input type="number" id="progressive_starting_baseline" name="progressive_starting_baseline" class="form-control" value="2">
                                    </div>
                                    <div class="form-group">
                                        <label for="progressive_increase_per_day">Increase per day</label>
                                        <input type="number" id="progressive_increase_per_day" name="progressive_increase_per_day" class="form-control" value="2">
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="progressive_max_emails_per_day">Max emails per day</label>
                                        <input type="number" id="progressive_max_emails_per_day" name="progressive_max_emails" class="form-control" value="75">
                                    </div>
                                    <div class="form-group">
                                        <label for="progressive_reply_rate_percentage">Reply rate percentage</label>
                                        <input type="number" id="progressive_reply_rate_percentage" name="progressive_reply_rate" class="form-control" value="30" min="20" max="40">
                                        <small id="progressive-reply-rate-hint" class="form-text text-white">Value must be between 20% and 40%.</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="flat-plan-form" style="display: none;">
                            <div class="card">
                                <h3>Configure your daily sending limits.</h3>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="flat_max_emails_per_day">Max emails per day</label>
                                        <input type="number" id="flat_max_emails_per_day" name="flat_max_emails" class="form-control" value="75">
                                    </div>
                                    <div class="form-group">
                                        <label for="flat_reply_rate_percentage">Reply rate percentage</label>
                                        <input type="number" id="flat_reply_rate_percentage" name="flat_reply_rate" class="form-control" value="30" min="20" max="40">
                                        <small id="flat-reply-rate-hint" class="form-text text-white">Value must be between 20% and 40%.</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div id="tab-templates" class="tab-content">
                        <div class="card">
                            <h3>Select Templates for Warming</h3>
                            <p class="text-muted">Select one or more templates to be used when sending warm-up emails from this inbox.</p>
                            <div id="template-selection-list">
                                <!-- Template list will be loaded here via AJAX/JS -->
                                <p>Loading templates...</p>
                            </div>
                            <input type="hidden" id="selected_template_ids" name="selected_template_ids">
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" id="save-settings-btn" class="btn btn-primary">Save Settings</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Delete Confirmation Modal -->
        <div id="delete-confirm-modal" class="modal">
            <div class="modal-content">
                <span class="close-btn delete-close-btn">&times;</span>
                <h2>Confirm Deletion</h2>
                <p>Are you sure you want to delete this inbox? This action cannot be undone.</p>
                <div class="form-actions">
                    <button id="confirm-delete-btn" class="btn btn-danger">Delete</button>
                    <button class="btn btn-secondary delete-cancel-btn">Cancel</button>
                </div>
            </div>
        </div>
    </div>
    <script>
        const BASE_URL = '<?= BASE_URL ?>';
    </script>
    <script src="<?= BASE_URL ?>assets/js/script.js"></script>
</body>
</html>
