<?php
// faculty/verify_action.php - AJAX Achievement Verification Handler
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'faculty') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$id      = (int)($_POST['id'] ?? 0);
$action  = trim($_POST['action'] ?? '');
$remarks = trim($_POST['remarks'] ?? '');
$faculty_id = $_SESSION['user_id'];

if (!$id || !in_array($action, ['Verified', 'Rejected'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit;
}

try {
    $db = getDB();

    // Fetch achievement
    $stmt = $db->prepare("SELECT * FROM achievements WHERE id=?");
    $stmt->execute([$id]);
    $ach = $stmt->fetch();

    if (!$ach) {
        echo json_encode(['success' => false, 'message' => 'Achievement not found']);
        exit;
    }

    if ($ach['status'] !== 'Pending') {
        echo json_encode(['success' => false, 'message' => 'Achievement is no longer pending']);
        exit;
    }

    if ($action === 'Rejected' && empty($remarks)) {
        echo json_encode(['success' => false, 'message' => 'Remarks required for rejection']);
        exit;
    }

    // Update
    $upd = $db->prepare("UPDATE achievements SET status=?, verified_by=?, verified_at=NOW(), remarks=? WHERE id=?");
    $upd->execute([$action, $faculty_id, $remarks, $id]);

    // Auto-calculate and award points on Verified
    if ($action === 'Verified') {
        $pts = calculateAchievementPoints($ach['category'], $ach['event_level']);
        $db->prepare("UPDATE achievements SET points_awarded=? WHERE id=?")->execute([$pts, $id]);
    }

    // Notify student
    $notifTitle = $action === 'Verified'
        ? '✅ Achievement Verified!'
        : '❌ Achievement Rejected';
    $notifMsg = $action === 'Verified'
        ? "Your achievement \"{$ach['title']}\" has been verified by your faculty. Awaiting admin approval."
        : "Your achievement \"{$ach['title']}\" was rejected. Remarks: " . ($remarks ?: 'No remarks provided.');

    notify_user($ach['student_id'], $notifTitle, $notifMsg, "achievements/view.php?id={$id}");
    log_activity($faculty_id, $action === 'Verified' ? 'VERIFY_ACHIEVEMENT' : 'REJECT_ACHIEVEMENT',
        "Faculty {$action} achievement ID:{$id} — {$ach['title']}");

    echo json_encode([
        'success'  => true,
        'message'  => "Achievement successfully {$action}.",
        'status'   => $action
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
