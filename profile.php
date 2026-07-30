<?php
// faculty/profile.php - Faculty Profile Management
$page_title = "My Profile";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_login();
require_role('faculty');

$faculty_id = $_SESSION['user_id'];
$db = getDB();
$base_url = get_base_url();

$flash_success = $_SESSION['flash_success'] ?? null;
$flash_error   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// Fetch full profile
$stmt = $db->prepare("SELECT u.*, d.dept_name, d.dept_code, fp.employee_id, fp.designation, fp.qualification, fp.specialization, fp.zprn FROM users u LEFT JOIN departments d ON u.department_id=d.id LEFT JOIN faculty_profiles fp ON fp.user_id=u.id WHERE u.id=?");
$stmt->execute([$faculty_id]);
$profile = $stmt->fetch();

$depts = $db->query("SELECT * FROM departments WHERE status='active' ORDER BY dept_name")->fetchAll();

// Stats
$achCount = $db->prepare("SELECT COUNT(*) FROM achievements a JOIN users u ON a.student_id=u.id WHERE u.department_id=?");
$achCount->execute([$profile['department_id'] ?? 0]);
$deptAchCount = $achCount->fetchColumn();

$myAch = $db->prepare("SELECT COUNT(*) FROM faculty_achievements WHERE faculty_id=?");
$myAch->execute([$faculty_id]);
$myAchCount = $myAch->fetchColumn();

$myDocs = $db->prepare("SELECT COUNT(*) FROM faculty_documents WHERE faculty_id=?");
$myDocs->execute([$faculty_id]);
$myDocCount = $myDocs->fetchColumn();

include __DIR__ . '/../includes/header.php';
?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">

<style>
.profile-hero{background:linear-gradient(135deg,#4f46e5 0%,#7c3aed 50%,#2563eb 100%);border-radius:16px;padding:2rem;margin-bottom:1.75rem;color:#fff;display:flex;align-items:center;gap:2rem;flex-wrap:wrap;}
.profile-avatar-wrap{position:relative;width:100px;height:100px;flex-shrink:0;}
.profile-avatar{width:100px;height:100px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:2.5rem;font-weight:800;color:#fff;border:3px solid rgba(255,255,255,.4);overflow:hidden;}
.profile-avatar img{width:100%;height:100%;object-fit:cover;border-radius:50%;}
.profile-avatar-edit{position:absolute;bottom:2px;right:2px;width:30px;height:30px;background:#fff;border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;border:2px solid #e5e7eb;}
.profile-avatar-edit i{font-size:.85rem;color:#6366f1;}
.profile-info h2{margin:0;font-size:1.6rem;font-weight:800;}
.profile-info p{margin:.25rem 0 0;opacity:.85;}
.profile-stat{text-align:center;}
.profile-stat strong{display:block;font-size:1.5rem;font-weight:800;}
.profile-stat span{font-size:.75rem;opacity:.8;}
.profile-stats-row{display:flex;gap:2rem;margin-left:auto;}
.form-section{background:var(--card-bg);border:1px solid var(--border);border-radius:14px;padding:1.5rem;margin-bottom:1.25rem;}
.form-section-title{font-size:.95rem;font-weight:700;color:var(--text-primary);margin-bottom:1.25rem;padding-bottom:.75rem;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:.5rem;}
.tab-nav{display:flex;gap:.5rem;margin-bottom:1.5rem;border-bottom:2px solid var(--border);padding-bottom:0;}
.tab-btn{padding:.6rem 1.25rem;border:none;background:none;cursor:pointer;font-weight:600;font-size:.88rem;color:var(--text-muted);border-bottom:2px solid transparent;margin-bottom:-2px;transition:all .15s;}
.tab-btn.active{color:#6366f1;border-bottom-color:#6366f1;}
.tab-pane{display:none;}.tab-pane.active{display:block;}
.pwd-strength{height:4px;border-radius:4px;background:#e5e7eb;margin-top:.4rem;transition:all .3s;}
</style>

<?php if ($flash_success): ?>
<div class="alert alert-success"><i class="fa-solid fa-circle-check me-2"></i><?= strip_tags($flash_success,'<strong>') ?></div>
<?php endif; ?>
<?php if ($flash_error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-exclamation-circle me-2"></i><?= htmlspecialchars($flash_error) ?></div>
<?php endif; ?>

<!-- Profile Hero -->
<div class="profile-hero">
    <div class="profile-avatar-wrap">
        <div class="profile-avatar">
            <?php if (!empty($profile['profile_pic']) && $profile['profile_pic'] !== 'default_avatar.png' && file_exists(BASE_PATH.'/uploads/avatars/'.$profile['profile_pic'])): ?>
            <img src="<?= $base_url ?>/uploads/avatars/<?= urlencode($profile['profile_pic']) ?>" alt="Avatar">
            <?php else: ?>
            <?= strtoupper(substr($profile['name']??'F',0,1)) ?>
            <?php endif; ?>
        </div>
        <label class="profile-avatar-edit" for="avatarInput" title="Change photo"><i class="fa-solid fa-camera"></i></label>
        <form id="avatarForm" method="POST" action="profile_action.php" enctype="multipart/form-data" style="display:none;">
            <input type="hidden" name="action" value="upload_avatar">
            <input type="file" id="avatarInput" name="avatar" accept="image/*" onchange="document.getElementById('avatarForm').submit()">
        </form>
    </div>
    <div class="profile-info">
        <h2><?= htmlspecialchars($profile['name'] ?? 'Faculty') ?></h2>
        <p><?= htmlspecialchars($profile['designation'] ?? 'Faculty') ?> &bull; <?= htmlspecialchars($profile['dept_name'] ?? 'Department') ?></p>
        <p style="font-size:.82rem;opacity:.75;">
            <i class="fa-solid fa-id-badge me-1"></i><?= htmlspecialchars($profile['employee_id'] ?? 'N/A') ?>
            &nbsp;&bull;&nbsp;
            <i class="fa-solid fa-envelope me-1"></i><?= htmlspecialchars($profile['email'] ?? '') ?>
        </p>
    </div>
    <div class="profile-stats-row">
        <div class="profile-stat"><strong><?= $deptAchCount ?></strong><span>Dept. Achievements</span></div>
        <div class="profile-stat"><strong><?= $myAchCount ?></strong><span>My Achievements</span></div>
        <div class="profile-stat"><strong><?= $myDocCount ?></strong><span>Documents</span></div>
    </div>
</div>

<!-- Tabs -->
<div class="tab-nav">
    <button class="tab-btn active" onclick="switchTab('profile')"><i class="fa-solid fa-user me-1"></i>Edit Profile</button>
    <button class="tab-btn" onclick="switchTab('password')"><i class="fa-solid fa-lock me-1"></i>Change Password</button>
    <button class="tab-btn" onclick="switchTab('activity')"><i class="fa-solid fa-clock-rotate-left me-1"></i>Activity Log</button>
</div>

<!-- Profile Tab -->
<div class="tab-pane active" id="tab-profile">
    <form method="POST" action="profile_action.php">
        <input type="hidden" name="action" value="update_profile">
        <div class="form-section">
            <div class="form-section-title"><i class="fa-solid fa-circle-user" style="color:#6366f1;"></i> Personal Information</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                <div>
                    <label class="form-label fw-semibold">Full Name <span class="required">*</span></label>
                    <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($profile['name'] ?? '') ?>">
                </div>
                <div>
                    <label class="form-label fw-semibold">Email Address</label>
                    <input type="email" class="form-control" value="<?= htmlspecialchars($profile['email'] ?? '') ?>" readonly style="background:var(--sidebar-bg);cursor:not-allowed;" title="Email cannot be changed">
                </div>
                <div>
                    <label class="form-label fw-semibold">Phone</label>
                    <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($profile['phone'] ?? '') ?>" placeholder="+91 9999999999">
                </div>
                <div>
                    <label class="form-label fw-semibold">Department</label>
                    <select name="department_id" class="form-control">
                        <?php foreach($depts as $d): ?>
                        <option value="<?= $d['id'] ?>" <?= $profile['department_id']==$d['id']?'selected':'' ?>><?= htmlspecialchars($d['dept_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-title"><i class="fa-solid fa-chalkboard-user" style="color:#10b981;"></i> Professional Details</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                <div>
                    <label class="form-label fw-semibold">Employee ID</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($profile['employee_id'] ?? '') ?>" readonly style="background:var(--sidebar-bg);cursor:not-allowed;" title="Contact admin to change">
                </div>
                <div>
                    <label class="form-label fw-semibold">ZPRN</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($profile['zprn'] ?? '') ?>" readonly style="background:var(--sidebar-bg);cursor:not-allowed;" title="Contact admin to change">
                </div>
                <div>
                    <label class="form-label fw-semibold">Designation <span class="required">*</span></label>
                    <select name="designation" class="form-control" required>
                        <?php foreach(['Assistant Professor','Associate Professor','Professor','Professor & HOD','Dean','Lecturer','Visiting Faculty'] as $des): ?>
                        <option value="<?= $des ?>" <?= ($profile['designation']??'')===$des?'selected':'' ?>><?= $des ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label fw-semibold">Highest Qualification</label>
                    <input type="text" name="qualification" class="form-control" value="<?= htmlspecialchars($profile['qualification'] ?? '') ?>" placeholder="e.g. Ph.D. in Computer Science">
                </div>
                <div style="grid-column:1/-1;">
                    <label class="form-label fw-semibold">Specialization / Research Area</label>
                    <input type="text" name="specialization" class="form-control" value="<?= htmlspecialchars($profile['specialization'] ?? '') ?>" placeholder="e.g. Artificial Intelligence & Machine Learning">
                </div>
            </div>
        </div>

        <div style="display:flex;justify-content:flex-end;margin-top:1rem;">
            <button type="submit" class="btn btn-primary" style="min-width:180px;"><i class="fa-solid fa-save me-1"></i> Save Profile</button>
        </div>
    </form>
</div>

<!-- Password Tab -->
<div class="tab-pane" id="tab-password">
    <div class="form-section">
        <div class="form-section-title"><i class="fa-solid fa-lock" style="color:#6366f1;"></i> Change Password</div>
        <form method="POST" action="profile_action.php" id="pwdForm">
            <input type="hidden" name="action" value="change_password">
            <div style="max-width:480px;display:flex;flex-direction:column;gap:1rem;">
                <div>
                    <label class="form-label fw-semibold">Current Password <span class="required">*</span></label>
                    <input type="password" name="current_password" class="form-control" required placeholder="Enter current password">
                </div>
                <div>
                    <label class="form-label fw-semibold">New Password <span class="required">*</span></label>
                    <input type="password" name="new_password" id="newPwd" class="form-control" required minlength="6" placeholder="Min. 6 characters" oninput="checkPwdStrength(this.value)">
                    <div class="pwd-strength" id="pwdBar"></div>
                    <small id="pwdHint" style="color:var(--text-muted);font-size:.73rem;"></small>
                </div>
                <div>
                    <label class="form-label fw-semibold">Confirm New Password <span class="required">*</span></label>
                    <input type="password" name="confirm_password" id="confPwd" class="form-control" required placeholder="Repeat new password">
                    <small id="confMatch" style="font-size:.73rem;"></small>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary" style="min-width:180px;"><i class="fa-solid fa-key me-1"></i> Update Password</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Activity Tab -->
<div class="tab-pane" id="tab-activity">
    <div class="form-section">
        <div class="form-section-title"><i class="fa-solid fa-clock-rotate-left" style="color:#6366f1;"></i> Recent Activity</div>
        <?php
        $actStmt = $db->prepare("SELECT * FROM activity_logs WHERE user_id=? ORDER BY created_at DESC LIMIT 20");
        $actStmt->execute([$faculty_id]);
        $actLogs = $actStmt->fetchAll();
        ?>
        <?php if (empty($actLogs)): ?>
            <p style="color:var(--text-muted);text-align:center;padding:2rem;">No activity recorded yet.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm" style="width:100%;">
                <thead><tr><th>Action</th><th>Details</th><th>IP</th><th>Time</th></tr></thead>
                <tbody>
                <?php foreach($actLogs as $log): ?>
                <tr>
                    <td><span class="badge" style="background:#e0e7ff;color:#3730a3;"><?= htmlspecialchars($log['action']) ?></span></td>
                    <td style="font-size:.8rem;"><?= htmlspecialchars(substr($log['details']??'',0,60)) ?></td>
                    <td style="font-size:.78rem;color:var(--text-muted);"><?= htmlspecialchars($log['ip_address']??'') ?></td>
                    <td style="font-size:.78rem;"><?= date('d M Y H:i', strtotime($log['created_at'])) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function switchTab(tab) {
    document.querySelectorAll('.tab-btn').forEach((b,i) => b.classList.toggle('active', ['profile','password','activity'][i]===tab));
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    document.getElementById('tab-'+tab).classList.add('active');
}

function checkPwdStrength(val) {
    const bar = document.getElementById('pwdBar');
    const hint = document.getElementById('pwdHint');
    let score = 0;
    if (val.length >= 6) score++;
    if (val.length >= 10) score++;
    if (/[A-Z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;
    const colors = ['#ef4444','#f59e0b','#f59e0b','#10b981','#059669'];
    const labels = ['Too short','Weak','Fair','Strong','Very Strong'];
    bar.style.width = (score*20)+'%';
    bar.style.background = colors[Math.max(0,score-1)];
    hint.textContent = val.length ? labels[Math.max(0,score-1)] : '';
    hint.style.color = colors[Math.max(0,score-1)];
}

document.getElementById('confPwd')?.addEventListener('input', function() {
    const match = document.getElementById('newPwd').value === this.value;
    const el = document.getElementById('confMatch');
    el.textContent = this.value ? (match ? '✅ Passwords match' : '❌ Passwords do not match') : '';
    el.style.color = match ? '#10b981' : '#ef4444';
});

document.getElementById('pwdForm')?.addEventListener('submit', function(e) {
    const n = document.getElementById('newPwd').value;
    const c = document.getElementById('confPwd').value;
    if (n !== c) { e.preventDefault(); Swal.fire('Mismatch','New passwords do not match.','warning'); }
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
