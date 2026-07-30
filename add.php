<?php
// achievements/add.php - Add New Student Achievement
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

// Only students can submit
require_role('student');

$db = getDB();
$error = '';
$user_id = $_SESSION['user_id'];

// Retrieve student user & department data directly from database
$uStmt = $db->prepare("SELECT u.department_id, d.dept_name, d.dept_code FROM users u LEFT JOIN departments d ON u.department_id = d.id WHERE u.id = ?");
$uStmt->execute([$user_id]);
$uRow = $uStmt->fetch();
$student_dept_id = $uRow['department_id'] ?? $_SESSION['department_id'] ?? null;

// Fetch active departments list for selector fallback
$departments = $db->query("SELECT id, dept_code, dept_name FROM departments WHERE status = 'active'")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $event_name = trim($_POST['event_name'] ?? '');
    $organizer = trim($_POST['organizer'] ?? '');
    $event_level = trim($_POST['event_level'] ?? '');
    $achievement_date = trim($_POST['achievement_date'] ?? '');
    $description = trim($_POST['description'] ?? '');
    
    // Department selection (use assigned student dept if exists, otherwise selected dept from form)
    $form_dept_id = (int)($_POST['department_id'] ?? 0);
    $final_dept_id = !empty($student_dept_id) ? (int)$student_dept_id : ($form_dept_id > 0 ? $form_dept_id : 1);

    // Form Validation
    if (empty($title) || empty($category) || empty($event_name) || empty($organizer) || empty($event_level) || empty($achievement_date)) {
        $error = "Please fill in all required fields marked with *.";
    } elseif (!isset($_FILES['certificate_file']) || $_FILES['certificate_file']['error'] !== UPLOAD_ERR_OK) {
        $error = "Please select and upload a valid certificate document.";
    } else {
        $file = $_FILES['certificate_file'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowedExts = ['pdf', 'jpg', 'jpeg', 'png'];
        $maxSize = 5 * 1024 * 1024; // 5MB

        if (!in_array($ext, $allowedExts)) {
            $error = "Invalid file type. Only PDF, JPG, JPEG, and PNG files are allowed.";
        } elseif ($file['size'] > $maxSize) {
            $error = "File size exceeds the 5MB maximum limit.";
        } else {
            // Generate unique secure filename
            $newFileName = 'cert_' . $user_id . '_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
            $destination = UPLOAD_DIR . $newFileName;

            if (move_uploaded_file($file['tmp_name'], $destination)) {
                try {
                    // Update user's department_id if missing
                    if (empty($student_dept_id) && $final_dept_id > 0) {
                        $upUser = $db->prepare("UPDATE users SET department_id = ? WHERE id = ?");
                        $upUser->execute([$final_dept_id, $user_id]);
                        $_SESSION['department_id'] = $final_dept_id;
                    }

                    $stmt = $db->prepare("INSERT INTO achievements 
                        (student_id, department_id, title, category, event_name, organizer, event_level, achievement_date, description, certificate_file, status) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')");
                    
                    $stmt->execute([
                        $user_id,
                        $final_dept_id,
                        $title,
                        $category,
                        $event_name,
                        $organizer,
                        $event_level,
                        $achievement_date,
                        $description,
                        $newFileName
                    ]);

                    $achId = $db->lastInsertId();
                    log_activity($user_id, 'ADD_ACHIEVEMENT', "Submitted achievement ID #{$achId}: {$title}");

                    // 1. Notify Department Faculty Members
                    $facStmt = $db->prepare("SELECT id FROM users WHERE role = 'faculty' AND (department_id = ? OR department_id IS NULL OR department_id = 0) AND status = 'active'");
                    $facStmt->execute([$final_dept_id]);
                    $facultyList = $facStmt->fetchAll();

                    foreach ($facultyList as $fac) {
                        notify_user($fac['id'], "New Achievement Pending Review", "Student " . $_SESSION['user_name'] . " submitted '{$title}'.", "achievements/view.php?id=" . $achId);
                    }

                    // 2. Notify Admins
                    $admins = $db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();
                    foreach ($admins as $adm) {
                        notify_user($adm['id'], "New Student Achievement Submitted", "Student " . $_SESSION['user_name'] . " submitted '{$title}' for approval.", "achievements/view.php?id=" . $achId);
                    }

                    // 3. Notify Student (Confirmation)
                    notify_user($user_id, "Achievement Submitted Successfully", "Your achievement '{$title}' is currently pending faculty verification.", "achievements/view.php?id=" . $achId);

                    $_SESSION['flash_success'] = "Achievement submitted successfully! Notifications sent to department faculty for verification.";
                    header("Location: index.php");
                    exit();
                } catch (Exception $e) {
                    $error = "Database error: " . $e->getMessage();
                }
            } else {
                $error = "Failed to save uploaded certificate file. Please check folder permissions.";
            }
        }
    }
}

// Render HTML layout
$page_title = "Submit Achievement";
require_once __DIR__ . '/../includes/header.php';
?>

<div style="max-width:800px; margin:0 auto;">
    <div class="card">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-circle-plus" style="color:var(--primary);"></i> Submit New Achievement Record
            </div>
        </div>
        <div class="card-body">
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form action="add.php" method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label class="form-label" for="title">Achievement Title *</label>
                    <input type="text" id="title" name="title" class="form-control" placeholder="e.g. Winner - National Hackathon 2026" required value="<?= htmlspecialchars($_POST['title'] ?? '') ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="category">Category *</label>
                        <select id="category" name="category" class="form-select" required>
                            <option value="">-- Select Category --</option>
                            <option value="Academic">Academic</option>
                            <option value="Technical">Technical</option>
                            <option value="Sports">Sports</option>
                            <option value="Cultural">Cultural</option>
                            <option value="Research/Publication">Research/Publication</option>
                            <option value="Community Service">Community Service</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="event_level">Event Level *</label>
                        <select id="event_level" name="event_level" class="form-select" required>
                            <option value="">-- Select Level --</option>
                            <option value="College">College Level</option>
                            <option value="District/State">District / State Level</option>
                            <option value="National">National Level</option>
                            <option value="International">International Level</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="event_name">Event Name *</label>
                        <input type="text" id="event_name" name="event_name" class="form-control" placeholder="e.g. Smart India Hackathon" required value="<?= htmlspecialchars($_POST['event_name'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="organizer">Organizer / Institution *</label>
                        <input type="text" id="organizer" name="organizer" class="form-control" placeholder="e.g. IIT Bombay / IEEE" required value="<?= htmlspecialchars($_POST['organizer'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="department_id">Academic Department *</label>
                        <select id="department_id" name="department_id" class="form-select" required>
                            <option value="">-- Select Department --</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?= $dept['id'] ?>" <?= ($student_dept_id == $dept['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($dept['dept_code']) ?> - <?= htmlspecialchars($dept['dept_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="achievement_date">Achievement Date *</label>
                        <input type="date" id="achievement_date" name="achievement_date" class="form-control" required value="<?= htmlspecialchars($_POST['achievement_date'] ?? date('Y-m-d')) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="certificate_file">Upload Certificate (PDF / PNG / JPG, Max 5MB) *</label>
                    <input type="file" id="certificate_file" name="certificate_file" class="form-control" accept=".pdf,.png,.jpg,.jpeg" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="description">Detailed Description / Contributions</label>
                    <textarea id="description" name="description" class="form-control" rows="4" placeholder="Briefly describe your role, project details, award details..."><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                </div>

                <div style="display:flex; justify-content:flex-end; gap:0.75rem; margin-top:1.5rem;">
                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-paper-plane me-1"></i> Submit Achievement
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
