<?php
/**
 * TG 3.0 by AshishVegan - Application Configuration
 * Developed by Ashish Vegan
 */

// Strictly Set TimeZone to Asia/Kolkata
date_default_timezone_set('Asia/Kolkata');

// Test Mode: Set true to allow easy login bypass for testing without Google OAuth setup
$test_mode = true;

// App Directory & Database Path
define('APP_DIR', __DIR__);
define('DB_PATH', APP_DIR . '/tg_database.sqlite');
define('UPLOADS_DIR', APP_DIR . '/uploads');
define('BACKUPS_DIR', APP_DIR . '/backups');

// Ensure directories exist
if (!file_exists(UPLOADS_DIR)) {
    @mkdir(UPLOADS_DIR, 0777, true);
}
if (!file_exists(BACKUPS_DIR)) {
    @mkdir(BACKUPS_DIR, 0777, true);
}

// Session Configuration (Keep session active with long lifetime)
ini_set('session.gc_maxlifetime', 30 * 24 * 60 * 60); // 30 days
session_set_cookie_params(30 * 24 * 60 * 60);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Require Database Connection
require_once __DIR__ . '/db.php';

/**
 * Generate a random secure token (PHP 5.6 & PHP 7/8 compatible)
 */
function generate_token($length = 32) {
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes($length));
    }
    if (function_exists('openssl_random_pseudo_bytes')) {
        return bin2hex(openssl_random_pseudo_bytes($length));
    }
    return md5(uniqid(mt_rand(), true) . microtime());
}

/**
 * Get dynamic application setting from DB
 */
function get_setting($key, $default = '') {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT value FROM settings WHERE key = ?");
        $stmt->execute([$key]);
        $res = $stmt->fetchColumn();
        return $res !== false ? $res : $default;
    } catch (Exception $e) {
        return $default;
    }
}

/**
 * Update or insert application setting in DB
 */
function set_setting($key, $value) {
    global $pdo;
    $stmt = $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)");
    return $stmt->execute([$key, $value]);
}

/**
 * Check if a student email is authorized by Admin Whitelist
 */
function is_email_whitelisted($email) {
    $email = strtolower(trim($email));
    $adminEmail = strtolower(trim(get_setting('admin_email', 'ashishlabade@sbjit.edu.in')));
    if ($email === $adminEmail) {
        return true;
    }
    
    $enableWhitelist = get_setting('enable_whitelist', '1');
    if ($enableWhitelist === '0' || $enableWhitelist === 'false') {
        return true;
    }

    $rawList = get_setting('student_whitelist_emails', '');
    if (empty(trim($rawList))) {
        return true; // If no list is set, allow all
    }

    // Split by newlines, commas, or semicolons
    $allowedEmails = preg_split('/[\r\n,;]+/', strtolower($rawList));
    $allowedEmails = array_map('trim', array_filter($allowedEmails));

    return in_array($email, $allowedEmails, true);
}

/**
 * Format Date strictly to DD-MM-YYYY
 */
function format_date($dateStr) {
    if (empty($dateStr) || $dateStr === '0000-00-00') return '-';
    $time = strtotime($dateStr);
    return $time ? date('d-m-Y', $time) : $dateStr;
}

/**
 * Format Time strictly to HH:MM AM/PM
 */
function format_time($timeStr) {
    if (empty($timeStr)) return '-';
    $time = strtotime($timeStr);
    return $time ? date('h:i A', $time) : $timeStr;
}

/**
 * Format Datetime strictly to DD-MM-YYYY HH:MM AM/PM
 */
function format_datetime($dtStr) {
    if (empty($dtStr)) return '-';
    $time = strtotime($dtStr);
    return $time ? date('d-m-Y h:i A', $time) : $dtStr;
}

/**
 * Sanitize string input
 */
function sanitize($input) {
    return htmlspecialchars(trim((string)$input), ENT_QUOTES, 'UTF-8');
}

/**
 * Output JSON Response
 */
function json_response($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/**
 * Check if user is logged in (including Remember Me token validation)
 */
function is_logged_in() {
    global $pdo;
    if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
        return true;
    }
    // Check remember_me cookie
    if (isset($_COOKIE['tg_remember']) && !empty($_COOKIE['tg_remember'])) {
        $token = $_COOKIE['tg_remember'];
        $stmt = $pdo->prepare("SELECT * FROM users WHERE remember_token = ?");
        $stmt->execute([$token]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_email'] = $user['email'];
            return true;
        }
    }
    return false;
}

/**
 * Get logged in user details
 */
function current_user() {
    global $pdo;
    if (!is_logged_in()) return null;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Check if logged in user is Admin
 */
function is_admin() {
    $user = current_user();
    if (!$user) return false;
    $admin_email = get_setting('admin_email', 'ashishlabade@sbjit.edu.in');
    return ($user['role'] === 'admin' || strtolower($user['email']) === strtolower($admin_email));
}

/**
 * Require Login middleware
 */
function require_login() {
    if (!is_logged_in()) {
        header("Location: /login");
        exit;
    }
}

/**
 * Require Admin middleware
 */
function require_admin() {
    require_login();
    if (!is_admin()) {
        header("Location: /dashboard");
        exit;
    }
}
