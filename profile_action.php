<?php
// faculty/profile_action.php - Profile Update & Password Change Handler
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) session_start();
require_login();
require_role('faculty');

$faculty_id = $_SESSION['user_id'];
$db = getDB();
$action = trim($_POST['action'] ?? '');

// ----- UPDATE PROFILE -----
if ($action === 'update_profile') {
    $name        = trim($_POST['name'] ?? '');
    $phone       = trim($_POST['phone'] ?? '') ?: null;
    $dept_id     = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
    $designation = trim($_POST['designation'] ?? '');
    $qual        = trim($_POST['qualification'] ?? '') ?: null;
    $spec        = trim($_POST['specialization'] ?? '') ?: null;

    if (empty($name) || empty($designation)) {
        $_SESSION['flash_error'] = 'Name and designation are required.';
        header('Location: profile.php'); exit;
    }

    $db->prepare("UPDATE users SET name=?, phone=?, department_id=? WHERE id=?")->execute([$name,$phone,$dept_id,$faculty_id]);
    $db->prepare("UPDATE faculty_profiles SET designation=?, qualification=?, specialization=? WHERE user_id=?")->execute([$designation,$qual,$spec,$faculty_id]);

    $_SESSION['user_name'] = $name;
    if ($dept_id) $_SESSION['department_id'] = $dept_id;

    log_activity($faculty_id, 'UPDATE_PROFILE', 'Faculty updated their profile.');
    $_SESSION['flash_success'] = 'Profile updated successfully!';
    header('Location: profile.php'); exit;
}

// ----- CHANGE PASSWORD -----
if ($action === 'change_password') {
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (empty($current) || empty($new) || empty($confirm)) {
        $_SESSION['flash_error'] = 'All password fields are required.';
        header('Location: profile.php#password'); exit;
    }
    if (strlen($new) < 6) {
        $_SESSION['flash_error'] = 'New password must be at least 6 characters.';
        header('Location: profile.php#password'); exit;
    }
    if ($new !== $confirm) {
        $_SESSION['flash_error'] = 'New passwords do not match.';
        header('Location: profile.php#password'); exit;
    }

    $stmt = $db->prepare("SELECT password FROM users WHERE id=?");
    $stmt->execute([$faculty_id]);
    $row = $stmt->fetch();

    if (!verify_user_password($current, $row['password'], 'faculty')) {
        $_SESSION['flash_error'] = 'Current password is incorrect.';
        header('Location: profile.php'); exit;
    }

    $hashed = password_hash($new, PASSWORD_BCRYPT);
    $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hashed, $faculty_id]);
    log_activity($faculty_id, 'CHANGE_PASSWORD', 'Faculty changed their password.');
    $_SESSION['flash_success'] = 'Password changed successfully! Please use your new password next login.';
    header('Location: profile.php'); exit;
}

// ----- UPLOAD AVATAR -----
if ($action === 'upload_avatar') {
    $avatarDir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars' . DIRECTORY_SEPARATOR;
    if (!file_exists($avatarDir)) @mkdir($avatarDir, 0777, true);

    if (empty($_FILES['avatar']['name'])) {
        $_SESSION['flash_error'] = 'No file selected.';
        header('Location: profile.php'); exit;
    }

    $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp'])) {
        $_SESSION['flash_error'] = 'Only JPG, PNG, WEBP images allowed.';
        header('Location: profile.php'); exit;
    }
    if ($_FILES['avatar']['size'] > 2 * 1024 * 1024) {
        $_SESSION['flash_error'] = 'Avatar must be under 2MB.';
        header('Location: profile.php'); exit;
    }

    $fileName = 'avatar_' . $faculty_id . '_' . time() . '.' . $ext;
    move_uploaded_file($_FILES['avatar']['tmp_name'], $avatarDir . $fileName);
    $db->prepare("UPDATE users SET profile_pic=? WHERE id=?")->execute([$fileName, $faculty_id]);
    log_activity($faculty_id, 'UPLOAD_AVATAR', "Avatar updated: $fileName");
    $_SESSION['flash_success'] = 'Profile photo updated!';
    header('Location: profile.php'); exit;
}

$_SESSION['flash_error'] = 'Unknown action.';
header('Location: profile.php');
