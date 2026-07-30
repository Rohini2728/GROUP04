<?php
// student/events_action.php - Handle event registrations
require_once '../config/db.php';
require_once '../includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) session_start();
require_login();
require_role('student');

$student_id = $_SESSION['user_id'];
$db = getDB();
$action = $_GET['action'] ?? '';
$event_id = (int)($_GET['id'] ?? 0);

if (!$event_id) {
    $_SESSION['flash_error'] = 'Invalid event.';
    header('Location: events.php'); exit;
}

if ($action === 'register') {
    // Check if event exists and is upcoming
    $stmt = $db->prepare("SELECT title, event_date, max_participants, (SELECT COUNT(*) FROM event_registrations WHERE event_id = ?) as current_regs FROM events WHERE id = ?");
    $stmt->execute([$event_id, $event_id]);
    $event = $stmt->fetch();

    if (!$event) {
        $_SESSION['flash_error'] = 'Event not found.';
    } elseif (strtotime($event['event_date']) < strtotime('today')) {
        $_SESSION['flash_error'] = 'Cannot register for past events.';
    } elseif ($event['max_participants'] && $event['current_regs'] >= $event['max_participants']) {
        $_SESSION['flash_error'] = 'Event is fully booked.';
    } else {
        try {
            $regStmt = $db->prepare("INSERT INTO event_registrations (event_id, student_id) VALUES (?, ?)");
            $regStmt->execute([$event_id, $student_id]);
            log_activity($student_id, 'EVENT_REG', "Registered for event: " . $event['title']);
            $_SESSION['flash_success'] = 'Successfully registered for ' . $event['title'] . '!';
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) { // Integrity constraint violation (duplicate)
                $_SESSION['flash_error'] = 'You are already registered for this event.';
            } else {
                $_SESSION['flash_error'] = 'A database error occurred.';
            }
        }
    }
} elseif ($action === 'cancel') {
    $stmt = $db->prepare("DELETE FROM event_registrations WHERE event_id = ? AND student_id = ?");
    $stmt->execute([$event_id, $student_id]);
    if ($stmt->rowCount() > 0) {
        log_activity($student_id, 'EVENT_CANCEL', "Cancelled registration for event ID: " . $event_id);
        $_SESSION['flash_success'] = 'Registration cancelled successfully.';
    } else {
        $_SESSION['flash_error'] = 'Registration not found.';
    }
} else {
    $_SESSION['flash_error'] = 'Unknown action.';
}

header('Location: events.php');
exit;
