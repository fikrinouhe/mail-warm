<?php
// --- DATABASE AND APP CONFIGURATION ---

/******************************************************************
 * LOCAL DEVELOPMENT SETTINGS (for your MacBook)
 ******************************************************************/
define('DB_HOST', '158.179.209.82');   // Your server's public IP
define('DB_PORT', 33061);              // The external port you opened
define('DB_NAME', 'mailwarmdb');
define('DB_USER', 'devuser');
define('DB_PASS', 'nouhefikriF9');      // <-- TODO: Make sure this is your devuser password!

define('BASE_URL', '/mail-warm/');
// --- Security Key ---
define('ENCRYPTION_KEY', 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2'); // TODO: Generate a new random key from https://randomkeygen.com/ and paste it here.

// --- Cloudflare AI Credentials ---
define('CLOUDFLARE_ACCOUNT_ID', 'b4565f77122f0899c5d93220e8890dcf');
define('CLOUDFLARE_API_TOKEN', 'F5Y6H_EjR5RXN3q96uNBwKf58wrXW3qzGhSecpaH');

// --- PDO Database Connection Function ---
function getDbConnection() {
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    try {
        return new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (\PDOException $e) {
        throw new \PDOException($e->getMessage(), (int)$e->getCode());
    }
}
?>