<?php
// logout.php - Sign Out Handler
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_check.php';

if (is_logged_in()) {
    log_activity($_SESSION['user_id'], 'LOGOUT', 'User logged out.');
}

$_SESSION = array();

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

session_destroy();
session_start();
$_SESSION['flash_success'] = "You have been successfully logged out.";
header("Location: Login.php");
exit();
