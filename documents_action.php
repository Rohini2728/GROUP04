<?php
// student/documents_action.php - Handle document uploads and deletions
require_once '../config/db.php';
require_once '../includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) session_start();
require_login();
require_role('student');

$student_id = $_SESSION['user_id'];
$db = getDB();
$action = $_REQUEST['action'] ?? '';

// Directory setup
$upload_dir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'student_docs' . DIRECTORY_SEPARATOR;
if (!file_exists($upload_dir)) {
    @mkdir($upload_dir, 0777, true);
}

if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $category = $_POST['cat'] ?? 'Other';
    $desc = trim($_POST['desc'] ?? '');

    if (empty($title) || empty($_FILES['document']['name'])) {
        $_SESSION['flash_error'] = 'Title and file are required.';
        header('Location: documents.php'); exit;
    }

    $file = $_FILES['document'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf','jpg','jpeg','png','doc','docx'];

    if (!in_array($ext, $allowed)) {
        $_SESSION['flash_error'] = 'Invalid file type. Only PDF, JPG, PNG, DOC/X allowed.';
        header('Location: documents.php'); exit;
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        $_SESSION['flash_error'] = 'File exceeds 5MB limit.';
        header('Location: documents.php'); exit;
    }

    $fileName = 'stu_' . $student_id . '_' . time() . '_' . substr(md5(rand()),0,6) . '.' . $ext;
    
    if (move_uploaded_file($file['tmp_name'], $upload_dir . $fileName)) {
        $stmt = $db->prepare("INSERT INTO student_documents (student_id, title, description, file_name, file_path, file_type, file_size, category) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $student_id, $title, $desc, $fileName, 'uploads/student_docs/' . $fileName, 
            $file['type'], $file['size'], $category
        ]);
        
        log_activity($student_id, 'UPLOAD_DOC', "Student uploaded document: $title");
        $_SESSION['flash_success'] = 'Document uploaded successfully!';
    } else {
        $_SESSION['flash_error'] = 'Failed to save file on server.';
    }
    header('Location: documents.php'); exit;
}

if ($action === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    
    // Verify ownership
    $stmt = $db->prepare("SELECT file_name, title FROM student_documents WHERE id = ? AND student_id = ?");
    $stmt->execute([$id, $student_id]);
    $doc = $stmt->fetch();
    
    if ($doc) {
        $filePath = $upload_dir . $doc['file_name'];
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        $db->prepare("DELETE FROM student_documents WHERE id = ?")->execute([$id]);
        log_activity($student_id, 'DELETE_DOC', "Student deleted document: " . $doc['title']);
        $_SESSION['flash_success'] = 'Document deleted.';
    } else {
        $_SESSION['flash_error'] = 'Document not found or access denied.';
    }
    header('Location: documents.php'); exit;
}

header('Location: documents.php');
exit;
