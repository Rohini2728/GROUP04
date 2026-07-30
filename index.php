<?php
// users/index.php - Admin: User Management
$page_title = "User Management";
require_once __DIR__ . '/../includes/header.php';
require_role('admin');

$db = getDB();

// Handle status toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
    $uid = intval($_POST['user_id'] ?? 0);
    $new_status = $_POST['new_status'] ?? 'active';
    if ($uid > 0 && $uid != $_SESSION['user_id']) {
        $db->prepare("UPDATE users SET status=? WHERE id=? AND role != 'admin'")->execute([$new_status, $uid]);
        $_SESSION['flash_success'] = "User status updated to " . ucfirst($new_status) . ".";
    }
    header("Location: " . get_base_url() . "/users/index.php");
    exit();
}

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $uid = intval($_POST['user_id'] ?? 0);
    if ($uid > 0 && $uid != $_SESSION['user_id']) {
        try {
            $db->beginTransaction();
            // Cleanup related records that might not have ON DELETE CASCADE
            $db->prepare("DELETE FROM event_registrations WHERE student_id=?")->execute([$uid]);
            $db->prepare("DELETE FROM event_saves WHERE student_id=?")->execute([$uid]);
            $db->prepare("DELETE FROM notifications WHERE user_id=?")->execute([$uid]);
            // Delete user
            $db->prepare("DELETE FROM users WHERE id=? AND role != 'admin'")->execute([$uid]);
            $db->commit();
            $_SESSION['flash_success'] = "User account deleted successfully.";
        } catch (Exception $e) {
            $db->rollBack();
            $_SESSION['flash_error'] = "Failed to delete user: " . $e->getMessage();
        }
    }
    header("Location: " . get_base_url() . "/users/index.php");
    exit();
}

// Handle profile picture upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_picture'])) {
    $uid = intval($_POST['user_id'] ?? 0);
    if ($uid > 0 && isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../assets/uploads/profiles/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $ext = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (in_array($ext, $allowed)) {
            $filename = 'profile_' . $uid . '_' . time() . '.' . $ext;
            $dest = $uploadDir . $filename;
            if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $dest)) {
                $db->prepare("UPDATE users SET profile_picture=? WHERE id=?")->execute(['assets/uploads/profiles/' . $filename, $uid]);
                $_SESSION['flash_success'] = "Profile picture updated successfully.";
            } else {
                $_SESSION['flash_error'] = "Failed to move uploaded file.";
            }
        } else {
            $_SESSION['flash_error'] = "Invalid image format.";
        }
    }
    header("Location: " . get_base_url() . "/users/index.php");
    exit();
}

// Filters
$filter_role   = $_GET['role']   ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_search = trim($_GET['q'] ?? '');

$where = ["u.role != 'admin'"];
$params = [];

if ($filter_role) { $where[] = "u.role = ?"; $params[] = $filter_role; }
if ($filter_status) { $where[] = "u.status = ?"; $params[] = $filter_status; }
if ($filter_search) {
    $where[] = "(u.name LIKE ? OR u.email LIKE ?)";
    $params[] = "%$filter_search%";
    $params[] = "%$filter_search%";
}

$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

$stmt = $db->prepare("
    SELECT u.*, d.dept_code, d.dept_name,
        COALESCE(fp.employee_id, sp.roll_number) as identifier,
        COALESCE(fp.zprn, sp.zprn) as zprn,
        fp.designation,
        sp.class_name, sp.semester
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN faculty_profiles fp ON u.id = fp.user_id AND u.role = 'faculty'
    LEFT JOIN student_profiles sp ON u.id = sp.user_id AND u.role = 'student'
    $where_sql
    ORDER BY u.role ASC, u.name ASC
");
$stmt->execute($params);
$users = $stmt->fetchAll();

// Stats
$total_faculty  = $db->query("SELECT COUNT(*) FROM users WHERE role='faculty'")->fetchColumn();
$total_students = $db->query("SELECT COUNT(*) FROM users WHERE role='student'")->fetchColumn();
$total_active   = $db->query("SELECT COUNT(*) FROM users WHERE status='active' AND role!='admin'")->fetchColumn();
$total_inactive = $db->query("SELECT COUNT(*) FROM users WHERE status='inactive' AND role!='admin'")->fetchColumn();
?>

<style>
.ub-stats { display:grid; grid-template-columns:repeat(4,1fr); gap:1rem; margin-bottom:1.5rem; }
.ub-stat { background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:1rem 1.25rem; display:flex; align-items:center; gap:0.85rem; }
.ub-stat-icon { width:42px; height:42px; border-radius:10px; display:grid; place-items:center; font-size:1.15rem; flex-shrink:0; }
.ub-stat-info h4 { margin:0; font-size:1.4rem; font-weight:800; }
.ub-stat-info p  { margin:0; font-size:0.75rem; color:var(--text-muted); }

.role-badge-faculty { background:rgba(16,185,129,.12); color:#059669; padding:3px 10px; border-radius:20px; font-size:0.74rem; font-weight:700; }
.role-badge-student { background:rgba(99,102,241,.12); color:#4f46e5; padding:3px 10px; border-radius:20px; font-size:0.74rem; font-weight:700; }

.status-dot-active   { display:inline-block; width:7px; height:7px; border-radius:50%; background:#22c55e; margin-right:4px; }
.status-dot-inactive { display:inline-block; width:7px; height:7px; border-radius:50%; background:#94a3b8; margin-right:4px; }

.filter-bar { display:flex; gap:0.75rem; flex-wrap:wrap; align-items:center; }
.filter-bar select, .filter-bar input { height:36px; font-size:0.83rem; padding:0 0.75rem; border-radius:8px; border:1px solid var(--border); background:var(--surface); color:var(--text-primary); }
.filter-bar input { min-width:220px; padding-left:32px; }
.search-wrap { position:relative; }
.search-wrap i { position:absolute; left:10px; top:50%; transform:translateY(-50%); color:var(--text-muted); font-size:0.8rem; }

.action-btns { display:flex; gap:0.35rem; justify-content:flex-end; }
.btn-icon { width:30px; height:30px; border-radius:7px; border:none; display:grid; place-items:center; cursor:pointer; font-size:0.8rem; transition:all .15s; }

.avatar-circle { width:36px; height:36px; border-radius:50%; display:grid; place-items:center; font-weight:700; font-size:0.9rem; flex-shrink:0; }
</style>

<!-- Stats Bar -->
<div class="ub-stats">
    <div class="ub-stat">
        <div class="ub-stat-icon" style="background:rgba(99,102,241,.12); color:#6366f1;"><i class="fa-solid fa-users"></i></div>
        <div class="ub-stat-info"><h4><?= $total_faculty + $total_students ?></h4><p>Total Users</p></div>
    </div>
    <div class="ub-stat">
        <div class="ub-stat-icon" style="background:rgba(16,185,129,.12); color:#10b981;"><i class="fa-solid fa-chalkboard-user"></i></div>
        <div class="ub-stat-info"><h4><?= $total_faculty ?></h4><p>Faculty Members</p></div>
    </div>
    <div class="ub-stat">
        <div class="ub-stat-icon" style="background:rgba(79,70,229,.12); color:#4f46e5;"><i class="fa-solid fa-user-graduate"></i></div>
        <div class="ub-stat-info"><h4><?= $total_students ?></h4><p>Students</p></div>
    </div>
    <div class="ub-stat">
        <div class="ub-stat-icon" style="background:rgba(239,68,68,.12); color:#ef4444;"><i class="fa-solid fa-user-slash"></i></div>
        <div class="ub-stat-info"><h4><?= $total_inactive ?></h4><p>Inactive Accounts</p></div>
    </div>
</div>

<!-- Main Table Card -->
<div class="card">
    <div class="card-header" style="flex-wrap:wrap; gap:0.75rem;">
        <div class="card-title">
            <i class="fa-solid fa-users-gear" style="color:var(--primary);"></i> All User Accounts
        </div>
        <a href="<?= $base_url ?>/users/create.php" class="btn btn-primary btn-sm" style="white-space:nowrap;">
            <i class="fa-solid fa-user-plus me-1"></i> Add New User
        </a>
    </div>

    <!-- Filters -->
    <div style="padding:1rem 1.25rem; border-bottom:1px solid var(--border);">
        <form method="GET" class="filter-bar">
            <div class="search-wrap">
                <i class="fa-solid fa-search"></i>
                <input type="text" name="q" placeholder="Search name or email…" value="<?= sanitize($filter_search) ?>">
            </div>
            <select name="role">
                <option value="">All Roles</option>
                <option value="faculty" <?= $filter_role === 'faculty' ? 'selected' : '' ?>>Faculty</option>
                <option value="student" <?= $filter_role === 'student' ? 'selected' : '' ?>>Student</option>
            </select>
            <select name="status">
                <option value="">All Status</option>
                <option value="active"   <?= $filter_status === 'active'   ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $filter_status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter me-1"></i> Filter</button>
            <?php if ($filter_role || $filter_status || $filter_search): ?>
                <a href="<?= $base_url ?>/users/index.php" class="btn btn-secondary btn-sm"><i class="fa-solid fa-xmark me-1"></i> Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-body" style="padding:0;">
        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Role</th>
                        <th>Department</th>
                        <th>Identifier</th>
                        <th>ZPRN</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr><td colspan="8" style="text-align:center; padding:2.5rem; color:var(--text-muted);">
                            <i class="fa-solid fa-users-slash" style="font-size:1.5rem; margin-bottom:0.5rem; display:block;"></i>
                            No users found matching your filters.
                        </td></tr>
                    <?php else: ?>
                        <?php foreach ($users as $u): ?>
                        <?php $colors = ['#6366f1','#10b981','#f59e0b','#ec4899','#06b6d4','#8b5cf6']; $ci = abs(crc32($u['name'])) % count($colors); ?>
                        <tr>
                            <td>
                                <a href="<?= $base_url ?>/users/view.php?id=<?= $u['id'] ?>" style="display:flex; align-items:center; gap:0.65rem; text-decoration:none; color:inherit;">
                                    <div class="avatar-circle" style="background:<?= $colors[$ci] ?>22; color:<?= $colors[$ci] ?>;">
                                        <?php if (!empty($u['profile_picture']) && file_exists(__DIR__ . '/../' . $u['profile_picture'])): ?>
                                            <img src="<?= $base_url . '/' . htmlspecialchars($u['profile_picture']) ?>" alt="Profile" style="width:100%; height:100%; border-radius:50%; object-fit:cover;">
                                        <?php else: ?>
                                            <?= strtoupper(substr($u['name'],0,1)) ?>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div style="font-weight:600; font-size:0.88rem; color:var(--primary);"><?= sanitize($u['name']) ?></div>
                                        <div style="font-size:0.75rem; color:var(--text-muted);"><?= sanitize($u['email']) ?></div>
                                    </div>
                                </a>
                            </td>
                            <td>
                                <?php if ($u['role'] === 'faculty'): ?>
                                    <span class="role-badge-faculty"><i class="fa-solid fa-chalkboard-user me-1"></i>Faculty</span>
                                    <?php if ($u['designation']): ?><div style="font-size:0.73rem; color:var(--text-muted); margin-top:3px;"><?= sanitize($u['designation']) ?></div><?php endif; ?>
                                <?php else: ?>
                                    <span class="role-badge-student"><i class="fa-solid fa-graduation-cap me-1"></i>Student</span>
                                    <?php if ($u['class_name']): ?><div style="font-size:0.73rem; color:var(--text-muted); margin-top:3px;"><?= sanitize($u['class_name']) ?> · Sem <?= (int)$u['semester'] ?></div><?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($u['dept_code']): ?>
                                    <span style="font-weight:600;"><?= sanitize($u['dept_code']) ?></span>
                                    <div style="font-size:0.73rem; color:var(--text-muted);"><?= sanitize($u['dept_name']) ?></div>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);">—</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:0.83rem; font-family:monospace;"><?= sanitize($u['identifier'] ?? '—') ?></td>
                            <td style="font-size:0.83rem; font-family:monospace;"><?= sanitize($u['zprn'] ?? '—') ?></td>
                            <td>
                                <span class="status-dot-<?= $u['status'] ?>"></span>
                                <span style="font-size:0.82rem; font-weight:600;"><?= ucfirst($u['status']) ?></span>
                            </td>
                            <td style="font-size:0.79rem; color:var(--text-muted);"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                            <td>
                                <div class="action-btns">
                                    <!-- Toggle Status -->
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('<?= $u['status']=='active' ? 'Deactivate' : 'Activate' ?> this user?');">
                                        <input type="hidden" name="toggle_status" value="1">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <input type="hidden" name="new_status" value="<?= $u['status']=='active' ? 'inactive' : 'active' ?>">
                                        <button type="submit" class="btn-icon" title="<?= $u['status']=='active' ? 'Deactivate' : 'Activate' ?>" style="background:<?= $u['status']=='active' ? 'rgba(245,158,11,.15)' : 'rgba(34,197,94,.15)' ?>; color:<?= $u['status']=='active' ? '#d97706' : '#16a34a' ?>;">
                                            <i class="fa-solid fa-<?= $u['status']=='active' ? 'ban' : 'check' ?>"></i>
                                        </button>
                                    </form>
                                    <!-- Upload Picture -->
                                    <button type="button" class="btn-icon" title="Upload Picture" onclick="openUploadModal(<?= $u['id'] ?>, '<?= htmlspecialchars(addslashes($u['name'])) ?>')" style="background:rgba(59,130,246,.12); color:#3b82f6;">
                                        <i class="fa-solid fa-camera"></i>
                                    </button>
                                    <!-- Delete -->
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Permanently delete this user? This cannot be undone.');">
                                        <input type="hidden" name="delete_user" value="1">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button type="submit" class="btn-icon" title="Delete User" style="background:rgba(239,68,68,.12); color:#ef4444;">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div style="padding:0.75rem 1.25rem; border-top:1px solid var(--border); font-size:0.78rem; color:var(--text-muted);">
        Showing <strong><?= count($users) ?></strong> user(s)
        <?php if ($filter_role || $filter_status || $filter_search): ?> — filtered results<?php endif; ?>
    </div>
</div>

<!-- Upload Picture Modal -->
<div id="uploadPicModal" class="modal-backdrop">
    <div class="modal-content" style="max-width:400px;">
        <div class="card" style="margin-bottom:0;">
            <div class="card-header" style="display:flex; justify-content:space-between;">
                <div class="card-title"><i class="fa-solid fa-camera me-1"></i> Upload Picture</div>
                <button type="button" onclick="closeModal('uploadPicModal')" style="background:none; border:none; cursor:pointer; color:var(--text-muted);"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="card-body">
                <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:1rem;">Upload profile picture for: <strong id="uploadTargetName" style="color:var(--text-primary);"></strong></p>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="upload_picture" value="1">
                    <input type="hidden" name="user_id" id="uploadUserId">
                    <div class="form-group">
                        <input type="file" name="profile_picture" accept="image/jpeg, image/png, image/webp" class="form-control" required style="padding:0.4rem;">
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;"><i class="fa-solid fa-upload me-1"></i> Upload Picture</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function openUploadModal(id, name) {
    document.getElementById('uploadUserId').value = id;
    document.getElementById('uploadTargetName').textContent = name;
    openModal('uploadPicModal');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
