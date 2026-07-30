<?php
// faculty/achievements_action.php - Faculty Achievements CRUD Handler
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'faculty') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit;
}

$faculty_id = $_SESSION['user_id'];
$db = getDB();
$action = trim($_POST['action'] ?? '');

$uploadDir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'faculty_achievements' . DIRECTORY_SEPARATOR;
if (!file_exists($uploadDir)) @mkdir($uploadDir, 0777, true);

if ($action === 'create' || $action === 'edit') {
    $title     = trim($_POST['title'] ?? '');
    $category  = trim($_POST['category'] ?? '');
    $event_name= trim($_POST['event_name'] ?? '');
    $organizer = trim($_POST['organizer'] ?? '');
    $level     = trim($_POST['event_level'] ?? 'College');
    $date      = trim($_POST['achievement_date'] ?? '');
    $desc      = trim($_POST['description'] ?? '') ?: null;

    if (!$title || !$category || !$event_name || !$organizer || !$date) {
        $_SESSION['flash_error'] = 'All required fields must be filled.';
        header('Location: achievements.php'); exit;
    }

    // Handle file upload
    $doc_file = null;
    if (!empty($_FILES['document_file']['name'])) {
        $origName = $_FILES['document_file']['name'];
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowed = ['pdf','jpg','jpeg','png','docx'];
        if (!in_array($ext, $allowed)) {
            $_SESSION['flash_error'] = 'Invalid file type. Allowed: PDF, JPG, PNG, DOCX';
            header('Location: achievements.php'); exit;
        }
        if ($_FILES['document_file']['size'] > 5 * 1024 * 1024) {
            $_SESSION['flash_error'] = 'File size exceeds 5MB limit.';
            header('Location: achievements.php'); exit;
        }
        $doc_file = 'fach_' . $faculty_id . '_' . time() . '.' . $ext;
        move_uploaded_file($_FILES['document_file']['tmp_name'], $uploadDir . $doc_file);
    }

    if ($action === 'create') {
        $stmt = $db->prepare("INSERT INTO faculty_achievements (faculty_id,title,category,event_name,organizer,event_level,achievement_date,description,document_file) VALUES (?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$faculty_id,$title,$category,$event_name,$organizer,$level,$date,$desc,$doc_file]);
        log_activity($faculty_id, 'ADD_FACULTY_ACHIEVEMENT', "Added: $title");
        $_SESSION['flash_success'] = "Achievement \"$title\" added successfully!";
    } else {
        $ach_id = (int)($_POST['ach_id'] ?? 0);
        // If no new file, keep existing
        if (!$doc_file) {
            $existing = $db->prepare("SELECT document_file FROM faculty_achievements WHERE id=? AND faculty_id=?");
            $existing->execute([$ach_id, $faculty_id]);
            $row = $existing->fetch();
            $doc_file = $row['document_file'] ?? null;
        }
        $stmt = $db->prepare("UPDATE faculty_achievements SET title=?,category=?,event_name=?,organizer=?,event_level=?,achievement_date=?,description=?,document_file=? WHERE id=? AND faculty_id=?");
        $stmt->execute([$title,$category,$event_name,$organizer,$level,$date,$desc,$doc_file,$ach_id,$faculty_id]);
        log_activity($faculty_id, 'EDIT_FACULTY_ACHIEVEMENT', "Updated: $title (ID:$ach_id)");
        $_SESSION['flash_success'] = "Achievement updated!";
    }
    header('Location: achievements.php'); exit;
}

if ($action === 'delete') {
    header('Content-Type: application/json');
    $ach_id = (int)($_POST['ach_id'] ?? 0);
    $stmt = $db->prepare("SELECT * FROM faculty_achievements WHERE id=? AND faculty_id=?");
    $stmt->execute([$ach_id, $faculty_id]);
    $row = $stmt->fetch();
    if (!$row) { echo json_encode(['success'=>false,'message'=>'Not found']); exit; }
    // Delete file
    if ($row['document_file'] && file_exists($uploadDir . $row['document_file'])) {
        @unlink($uploadDir . $row['document_file']);
    }
    $db->prepare("DELETE FROM faculty_achievements WHERE id=? AND faculty_id=?")->execute([$ach_id,$faculty_id]);
    log_activity($faculty_id, 'DELETE_FACULTY_ACHIEVEMENT', "Deleted: {$row['title']} (ID:$ach_id)");
    echo json_encode(['success'=>true,'message'=>'Achievement deleted.']);
    exit;
}

header('Content-Type: application/json');
echo json_encode(['success'=>false,'message'=>'Unknown action']);
