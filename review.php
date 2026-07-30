<?php
// achievements/review.php - Process Verification, Approval, or Rejection
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_login();
$role = $_SESSION['user_role'];
$user_id = $_SESSION['user_id'];

if ($role === 'student') {
    $_SESSION['flash_error'] = "Unauthorized access level.";
    header("Location: index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $achievement_id = (int)($_POST['achievement_id'] ?? 0);
    $action = trim($_POST['action'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');

    if ($achievement_id <= 0 || !in_array($action, ['verify', 'approve', 'reject'])) {
        $_SESSION['flash_error'] = "Invalid action parameters.";
        header("Location: index.php");
        exit();
    }

    $db = getDB();
    $stmt = $db->prepare("SELECT a.*, u.name as student_name FROM achievements a JOIN users u ON a.student_id = u.id WHERE a.id = ?");
    $stmt->execute([$achievement_id]);
    $item = $stmt->fetch();

    if (!$item) {
        $_SESSION['flash_error'] = "Achievement record not found.";
        header("Location: index.php");
        exit();
    }

    if ($action === 'verify') {
        // Faculty verification stage
        if ($role !== 'faculty' && $role !== 'admin') {
            $_SESSION['flash_error'] = "Only faculty or admin can verify achievements.";
            header("Location: view.php?id=" . $achievement_id);
            exit();
        }

        $update = $db->prepare("UPDATE achievements SET status = 'Verified', verified_by = ?, verified_at = NOW(), remarks = ? WHERE id = ?");
        $update->execute([$user_id, $remarks, $achievement_id]);

        log_activity($user_id, 'VERIFY_ACHIEVEMENT', "Verified achievement ID #{$achievement_id}");

        // Notify Student
        notify_user($item['student_id'], "Achievement Verified!", "Your achievement '{$item['title']}' has been verified by Faculty and is pending final Admin approval.", "achievements/view.php?id=" . $achievement_id);

        // Notify Admins
        $admins = $db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();
        foreach ($admins as $adm) {
            notify_user($adm['id'], "Achievement Verified by Faculty", "Achievement '{$item['title']}' was verified by faculty.", "achievements/view.php?id=" . $achievement_id);
        }

        $_SESSION['flash_success'] = "Achievement successfully verified and forwarded for final admin approval.";

    } elseif ($action === 'approve') {
        // Admin approval stage
        if ($role !== 'admin') {
            $_SESSION['flash_error'] = "Only administrators can grant final approval.";
            header("Location: view.php?id=" . $achievement_id);
            exit();
        }

        // Calculate and award points based on category + event level
        $points = calculateAchievementPoints($item['category'], $item['event_level']);

        $update = $db->prepare("UPDATE achievements SET status = 'Approved', approved_by = ?, approved_at = NOW(), remarks = ?, points_awarded = ? WHERE id = ?");
        $update->execute([$user_id, $remarks, $points, $achievement_id]);

        log_activity($user_id, 'APPROVE_ACHIEVEMENT', "Approved achievement ID #{$achievement_id} – Awarded {$points} points ({$item['category']} / {$item['event_level']})");

        // Notify Student with points info
        notify_user($item['student_id'], "Achievement Approved! +{$points} Points Earned 🎉", "Congratulations! Your achievement '{$item['title']}' has been approved. You earned {$points} points for this {$item['category']} ({$item['event_level']}) achievement!", "achievements/view.php?id=" . $achievement_id);

        $_SESSION['flash_success'] = "Achievement approved! {$points} points awarded to the student.";

    } elseif ($action === 'reject') {
        // Rejection by Faculty or Admin
        if ($role === 'faculty') {
            $update = $db->prepare("UPDATE achievements SET status = 'Rejected', verified_by = ?, verified_at = NOW(), remarks = ? WHERE id = ?");
            $update->execute([$user_id, $remarks, $achievement_id]);
        } else {
            $update = $db->prepare("UPDATE achievements SET status = 'Rejected', approved_by = ?, approved_at = NOW(), remarks = ? WHERE id = ?");
            $update->execute([$user_id, $remarks, $achievement_id]);
        }

        log_activity($user_id, 'REJECT_ACHIEVEMENT', "Rejected achievement ID #{$achievement_id}");

        // Notify Student
        $rejectMsg = !empty($remarks) ? " Remarks: " . $remarks : "";
        notify_user($item['student_id'], "Achievement Status: Rejected", "Your achievement submission '{$item['title']}' was rejected.{$rejectMsg}", "achievements/view.php?id=" . $achievement_id);

        $_SESSION['flash_success'] = "Achievement record status updated to Rejected.";
    }

    header("Location: view.php?id=" . $achievement_id);
    exit();
}
