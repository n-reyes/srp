<?php
/**
 * SRP — Database connection
 * Edit credentials here for your XAMPP/WAMP environment.
 */

define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'srp_db');
define('DB_PORT', 3306);

define('APP_NAME', 'Supplies Requisition Portal');
define('APP_BASE_URL', '/srp'); // adjust if installed in a different folder
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('UPLOAD_URL', APP_BASE_URL . '/uploads/');
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5MB per image

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die('Database connection failed: ' . htmlspecialchars($e->getMessage()));
}
