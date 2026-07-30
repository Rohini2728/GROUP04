<?php
// includes/auth_check.php - Authentication, Role Checks, and Helper Functions

require_once __DIR__ . '/../config/db.php';

/**
 * Check if current user is logged in
 */
function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Enforce authentication
 */
function require_login() {
    if (!is_logged_in()) {
        $_SESSION['flash_error'] = "Please log in to access this page.";
        $currentDir = dirname($_SERVER['SCRIPT_NAME']);
        // Redirect to Login.php relative to web root or current path
        header("Location: " . get_base_url() . "/Login.php");
        exit();
    }
}

/**
 * Enforce role restriction
 * @param array|string $allowed_roles
 */
function require_role($allowed_roles) {
    require_login();
    if (is_string($allowed_roles)) {
        $allowed_roles = [$allowed_roles];
    }
    
    $user_role = $_SESSION['user_role'] ?? '';
    if (!in_array($user_role, $allowed_roles)) {
        $_SESSION['flash_error'] = "Unauthorized access level.";
        header("Location: " . get_base_url() . "/dashboard.php");
        exit();
    }
}

/**
 * Get current logged in user details
 */
function get_current_user_data() {
    if (!is_logged_in()) return null;
    $db = getDB();
    $stmt = $db->prepare("
        SELECT u.*, d.dept_name, d.dept_code 
        FROM users u 
        LEFT JOIN departments d ON u.department_id = d.id 
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch();
}

/**
 * Dynamic Base URL detection for clean redirects
 */
function get_base_url() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    
    // Find project root path relative to document root
    $docRoot = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '');
    $baseDir = str_replace('\\', '/', BASE_PATH);
    $path = str_replace($docRoot, '', $baseDir);
    
    return rtrim($protocol . '://' . $host . $path, '/');
}

/**
 * XSS Helper
 */
function sanitize($data) {
    return htmlspecialchars(trim($data ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Create user notification helper
 */
function notify_user($user_id, $title, $message, $link = null) {
    try {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO notifications (user_id, title, message, link) VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $title, $message, $link]);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Log activity helper
 */
function log_activity($user_id, $action, $details = null) {
    try {
        $db = getDB();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $action, $details, $ip]);
    } catch (Exception $e) {
        // Silent catch for logs
    }
}

/**
 * Password verification helper supporting standard password_hash
 */
function verify_user_password($input_password, $hashed_password, $role = 'student') {
    if (empty($input_password) || empty($hashed_password)) {
        return false;
    }
    if (password_verify($input_password, $hashed_password)) {
        return true;
    }
    // Legacy comparison only if stored DB password is an unhashed plaintext string
    if (!str_starts_with($hashed_password, '$2y$') && !str_starts_with($hashed_password, '$2a$')) {
        return $input_password === $hashed_password;
    }
    return false;
}
