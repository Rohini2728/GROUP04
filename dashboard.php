<?php
// dashboard.php - Smart Role-Based Dashboard Dispatcher
$page_title = "Overview Dashboard";
require_once __DIR__ . '/includes/header.php';

$role = $_SESSION['user_role'] ?? 'student';

if ($role === 'admin') {
    include __DIR__ . '/includes/dashboards/admin_dashboard.php';
} elseif ($role === 'faculty') {
    include __DIR__ . '/includes/dashboards/faculty_dashboard.php';
} else {
    include __DIR__ . '/includes/dashboards/student_dashboard.php';
}

require_once __DIR__ . '/includes/footer.php';
?>
