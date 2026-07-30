<?php
// users/view.php - Admin: View User Profile
$page_title = 'View User Profile';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/header.php';
require_role('admin');

$db = getDB();
$uid = intval($_GET['id'] ?? 0);

if (!$uid) {
    $_SESSION['flash_error'] = "Invalid user ID.";
    header("Location: " . get_base_url() . "/users/index.php");
    exit;
}

$stmt = $db->prepare("
    SELECT u.id, u.name, u.email, u.phone, u.role, u.department_id, u.status, u.created_at, u.profile_picture,
           d.dept_name, d.dept_code
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE u.id = ?
");
$stmt->execute([$uid]);
$user = $stmt->fetch();

if (!$user) {
    $_SESSION['flash_error'] = "User not found.";
    header("Location: " . get_base_url() . "/users/index.php");
    exit;
}

$role = $user['role'];
$profile = [];
$achv_stats = [];
$achievements = [];

if ($role === 'student') {
    $s = $db->prepare("SELECT * FROM student_profiles WHERE user_id = ?");
    $s->execute([$uid]);
    $profile = $s->fetch();

    $s2 = $db->prepare("SELECT
        COUNT(*) as total,
        SUM(CASE WHEN status='Pending'  THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status='Verified' THEN 1 ELSE 0 END) as verified,
        SUM(CASE WHEN status='Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status='Rejected' THEN 1 ELSE 0 END) as rejected,
        COALESCE(SUM(CASE WHEN status='Approved' THEN points_awarded ELSE 0 END),0) as total_points
        FROM achievements WHERE student_id = ?");
    $s2->execute([$uid]);
    $achv_stats = $s2->fetch();

    $s3 = $db->prepare("SELECT a.*, u_v.name as verified_by_name, u_a.name as approved_by_name
        FROM achievements a
        LEFT JOIN users u_v ON a.verified_by = u_v.id
        LEFT JOIN users u_a ON a.approved_by = u_a.id
        WHERE a.student_id = ?
        ORDER BY a.created_at DESC LIMIT 10");
    $s3->execute([$uid]);
    $achievements = $s3->fetchAll();

} elseif ($role === 'faculty') {
    $s = $db->prepare("SELECT * FROM faculty_profiles WHERE user_id = ?");
    $s->execute([$uid]);
    $profile = $s->fetch();

    $vc = $db->prepare("SELECT COUNT(*) FROM achievements WHERE verified_by = ?");
    $vc->execute([$uid]);
    $achv_stats['verified_by_me'] = (int)$vc->fetchColumn();

    $s3 = $db->prepare("SELECT a.*, u_s.name as student_name
        FROM achievements a
        LEFT JOIN users u_s ON a.student_id = u_s.id
        WHERE a.verified_by = ?
        ORDER BY a.verified_at DESC LIMIT 10");
    $s3->execute([$uid]);
    $achievements = $s3->fetchAll();
}

$gradients = [
    'student' => 'linear-gradient(135deg,#4f46e5 0%,#7c3aed 100%)',
    'faculty' => 'linear-gradient(135deg,#0f766e 0%,#10b981 100%)',
    'admin'   => 'linear-gradient(135deg,#1e1b4b 0%,#4f46e5 100%)',
];
$gradient = $gradients[$role] ?? $gradients['admin'];
$accents  = ['student'=>'#4f46e5','faculty'=>'#10b981','admin'=>'#4f46e5'];
$accent   = $accents[$role] ?? '#4f46e5';

$status_colors = [
    'Pending'  => ['bg'=>'#fff7ed','text'=>'#c2410c'],
    'Verified' => ['bg'=>'#eff6ff','text'=>'#1d4ed8'],
    'Approved' => ['bg'=>'#f0fdf4','text'=>'#166534'],
    'Rejected' => ['bg'=>'#fff1f2','text'=>'#9f1239'],
];
?>

<style>
.uv-detail-row { display:flex; flex-direction:column; gap:0.3rem; }
.uv-label { font-size:0.73rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; letter-spacing:.05em; }
.uv-value { background:var(--surface); border:1px solid var(--border); border-radius:8px; padding:0.6rem 1rem; font-size:0.9rem; font-weight:600; color:var(--text-primary); min-height:2.4rem; }
.uv-grid  { display:grid; grid-template-columns:repeat(auto-fit, minmax(190px,1fr)); gap:1.1rem; }
.ach-row  { display:flex; align-items:flex-start; gap:0.75rem; padding:0.85rem 0; border-bottom:1px solid var(--border); }
.ach-row:last-child { border-bottom:none; }
.ach-icon { width:40px; height:40px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1rem; color:#fff; flex-shrink:0; background:linear-gradient(135deg,#6366f1,#8b5cf6); }
</style>

<div class="page-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem;">
    <div>
        <h1 class="page-title">User Profile</h1>
        <p class="page-subtitle">Viewing profile for <strong><?= htmlspecialchars($user['name']) ?></strong></p>
    </div>
    <a href="<?= $base_url ?>/users/index.php" class="btn btn-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Users
    </a>
</div>

<div style="display:flex; gap:1.5rem; align-items:flex-start; flex-wrap:wrap;">

    <!-- LEFT: Avatar Card -->
    <div class="card" style="width:250px; flex-shrink:0; margin-bottom:0; overflow:hidden;">
        <div style="background:<?= $gradient ?>; padding:2.2rem 1.5rem 3.5rem; text-align:center; position:relative;">
            <div style="width:82px; height:82px; border-radius:50%; background:rgba(255,255,255,.18); border:3px solid rgba(255,255,255,.45); display:flex; align-items:center; justify-content:center; margin:0 auto 0.85rem; font-size:2.2rem; color:#fff; font-weight:800; overflow:hidden;">
                <?php if (!empty($user['profile_picture']) && file_exists(__DIR__ . '/../' . $user['profile_picture'])): ?>
                    <img src="<?= $base_url . '/' . htmlspecialchars($user['profile_picture']) ?>" style="width:100%; height:100%; object-fit:cover;">
                <?php else: ?>
                    <?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?>
                <?php endif; ?>
            </div>
            <h4 style="color:#fff; font-weight:800; margin:0 0 0.2rem; font-size:1.05rem; word-break:break-word;"><?= htmlspecialchars($user['name']) ?></h4>
            <div style="color:rgba(255,255,255,.8); font-size:0.78rem; margin-bottom:0.6rem;"><?= htmlspecialchars($user['dept_name'] ?? 'N/A') ?></div>
            <span style="background:rgba(255,255,255,.2); color:#fff; border-radius:999px; padding:0.2rem 0.85rem; font-size:0.73rem; font-weight:700; border:1px solid rgba(255,255,255,.3);">
                <?= strtoupper($role) ?>
            </span>
            <?php if ($role === 'student'): ?>
            <div style="position:absolute; bottom:-1.2rem; left:50%; transform:translateX(-50%); background:linear-gradient(135deg,#f59e0b,#d97706); color:#fff; border-radius:999px; padding:0.3rem 1.1rem; font-size:0.78rem; font-weight:800; box-shadow:0 4px 14px rgba(245,158,11,.35); white-space:nowrap;">
                ⭐ <?= (int)($achv_stats['total_points'] ?? 0) ?> pts
            </div>
            <?php elseif ($role === 'faculty'): ?>
            <div style="position:absolute; bottom:-1.2rem; left:50%; transform:translateX(-50%); background:linear-gradient(135deg,#4f46e5,#7c3aed); color:#fff; border-radius:999px; padding:0.3rem 1.1rem; font-size:0.78rem; font-weight:800; box-shadow:0 4px 14px rgba(79,70,229,.35); white-space:nowrap;">
                ✅ <?= $achv_stats['verified_by_me'] ?? 0 ?> verified
            </div>
            <?php endif; ?>
        </div>
        <div style="padding:2rem 1.25rem 1.5rem;">
            <div style="display:flex; flex-direction:column; gap:0.7rem; font-size:0.85rem;">
                <div style="display:flex; align-items:center; gap:0.6rem; padding-bottom:0.7rem; border-bottom:1px solid var(--border);">
                    <i class="fa-solid fa-envelope" style="color:<?= $accent ?>; width:16px;"></i>
                    <span style="color:var(--text-muted);">Email</span>
                    <span style="font-weight:600; font-size:0.77rem; word-break:break-all; margin-left:auto; text-align:right;"><?= htmlspecialchars($user['email'] ?? '—') ?></span>
                </div>
                <div style="display:flex; align-items:center; gap:0.6rem; padding-bottom:0.7rem; border-bottom:1px solid var(--border);">
                    <i class="fa-solid fa-phone" style="color:<?= $accent ?>; width:16px;"></i>
                    <span style="color:var(--text-muted);">Phone</span>
                    <span style="font-weight:600; margin-left:auto;"><?= htmlspecialchars($user['phone'] ?? '—') ?></span>
                </div>
                <div style="display:flex; align-items:center; gap:0.6rem; padding-bottom:0.7rem; border-bottom:1px solid var(--border);">
                    <i class="fa-solid fa-calendar" style="color:<?= $accent ?>; width:16px;"></i>
                    <span style="color:var(--text-muted);">Joined</span>
                    <span style="font-weight:600; margin-left:auto;"><?= date('d M Y', strtotime($user['created_at'])) ?></span>
                </div>
                <div style="display:flex; align-items:center; gap:0.6rem;">
                    <i class="fa-solid fa-circle-dot" style="color:<?= $accent ?>; width:16px;"></i>
                    <span style="color:var(--text-muted);">Status</span>
                    <span style="margin-left:auto; background:<?= $user['status']==='active' ? '#d1fae5' : '#fee2e2' ?>; color:<?= $user['status']==='active' ? '#065f46' : '#991b1b' ?>; border-radius:999px; padding:0.15rem 0.6rem; font-size:0.73rem; font-weight:700;"><?= ucfirst($user['status']) ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- RIGHT: Details -->
    <div style="flex:1; min-width:0; display:flex; flex-direction:column; gap:1.25rem;">

        <?php if ($role === 'student' && !empty($profile)): ?>
        <!-- Stats Row -->
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(120px,1fr)); gap:1rem;">
            <?php
            $stats_items = [
                ['label'=>'Total','val'=>$achv_stats['total']??0,'color'=>'#6366f1'],
                ['label'=>'Approved','val'=>$achv_stats['approved']??0,'color'=>'#10b981'],
                ['label'=>'Pending','val'=>$achv_stats['pending']??0,'color'=>'#f59e0b'],
                ['label'=>'Rejected','val'=>$achv_stats['rejected']??0,'color'=>'#ef4444'],
            ];
            foreach($stats_items as $si): ?>
            <div class="card" style="margin-bottom:0; text-align:center; padding:1.1rem 0.5rem;">
                <div style="font-size:1.8rem; font-weight:900; color:<?= $si['color'] ?>;"><?= $si['val'] ?></div>
                <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase;"><?= $si['label'] ?></div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Academic Info -->
        <div class="card" style="margin-bottom:0;">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-user-graduate" style="color:<?= $accent ?>"></i> Academic Details</div></div>
            <div class="card-body">
                <div class="uv-grid">
                    <div class="uv-detail-row"><div class="uv-label">ZPRN</div><div class="uv-value"><?= htmlspecialchars($profile['zprn'] ?? '—') ?></div></div>
                    <div class="uv-detail-row"><div class="uv-label">Roll Number</div><div class="uv-value"><?= htmlspecialchars($profile['roll_number'] ?? '—') ?></div></div>
                    <div class="uv-detail-row"><div class="uv-label">Class</div><div class="uv-value"><?= htmlspecialchars(($profile['class_name']??'—').' - '.($profile['division']??'—')) ?></div></div>
                    <div class="uv-detail-row"><div class="uv-label">Semester</div><div class="uv-value"><?= htmlspecialchars($profile['semester'] ?? '—') ?></div></div>
                    <div class="uv-detail-row"><div class="uv-label">Batch Year</div><div class="uv-value"><?= htmlspecialchars($profile['batch_year'] ?? '—') ?></div></div>
                </div>
            </div>
        </div>

        <!-- Recent Achievements -->
        <?php if (!empty($achievements)): ?>
        <div class="card" style="margin-bottom:0;">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-trophy" style="color:#f59e0b"></i> Recent Achievements</div></div>
            <div class="card-body" style="padding:0.75rem 1.5rem;">
                <?php foreach($achievements as $a): $sc=$status_colors[$a['status']]??$status_colors['Pending']; ?>
                <div class="ach-row">
                    <div class="ach-icon"><i class="fa-solid fa-medal"></i></div>
                    <div style="flex:1; min-width:0;">
                        <div style="font-weight:700; font-size:0.88rem;"><?= htmlspecialchars($a['title']) ?></div>
                        <div style="font-size:0.75rem; color:var(--text-muted); margin-top:0.15rem;"><?= htmlspecialchars($a['category']) ?> · <?= htmlspecialchars($a['event_level']) ?> · <?= date('d M Y', strtotime($a['achievement_date'])) ?></div>
                        <?php if ($a['status'] === 'Approved' && !empty($a['approved_by_name'])): ?>
                        <div style="font-size:0.72rem; color:#059669; margin-top:0.2rem;"><i class="fa-solid fa-circle-check"></i> Approved by <strong><?= htmlspecialchars($a['approved_by_name']) ?></strong></div>
                        <?php elseif ($a['status'] === 'Verified' && !empty($a['verified_by_name'])): ?>
                        <div style="font-size:0.72rem; color:#1d4ed8; margin-top:0.2rem;"><i class="fa-solid fa-check"></i> Verified by <strong><?= htmlspecialchars($a['verified_by_name']) ?></strong></div>
                        <?php endif; ?>
                    </div>
                    <span style="background:<?= $sc['bg'] ?>; color:<?= $sc['text'] ?>; border-radius:20px; padding:0.2rem 0.65rem; font-size:0.72rem; font-weight:700; white-space:nowrap;"><?= $a['status'] ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php elseif ($role === 'faculty' && !empty($profile)): ?>
        <!-- Faculty Professional Info -->
        <div class="card" style="margin-bottom:0;">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-chalkboard-user" style="color:<?= $accent ?>"></i> Professional Details</div></div>
            <div class="card-body">
                <div class="uv-grid">
                    <div class="uv-detail-row"><div class="uv-label">ZPRN</div><div class="uv-value"><?= htmlspecialchars($profile['zprn'] ?? '—') ?></div></div>
                    <div class="uv-detail-row"><div class="uv-label">Employee ID</div><div class="uv-value"><?= htmlspecialchars($profile['employee_id'] ?? '—') ?></div></div>
                    <div class="uv-detail-row"><div class="uv-label">Designation</div><div class="uv-value"><?= htmlspecialchars($profile['designation'] ?? '—') ?></div></div>
                    <div class="uv-detail-row"><div class="uv-label">Qualification</div><div class="uv-value"><?= htmlspecialchars($profile['qualification'] ?? '—') ?></div></div>
                    <div class="uv-detail-row"><div class="uv-label">Specialization</div><div class="uv-value"><?= htmlspecialchars($profile['specialization'] ?? '—') ?></div></div>
                </div>
            </div>
        </div>

        <?php if (!empty($achievements)): ?>
        <div class="card" style="margin-bottom:0;">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-clipboard-check" style="color:<?= $accent ?>"></i> Recently Verified Achievements</div></div>
            <div class="card-body" style="padding:0.75rem 1.5rem;">
                <?php foreach($achievements as $a): $sc=$status_colors[$a['status']]??$status_colors['Pending']; ?>
                <div class="ach-row">
                    <div class="ach-icon" style="background:linear-gradient(135deg,#10b981,#059669);"><i class="fa-solid fa-check-double"></i></div>
                    <div style="flex:1; min-width:0;">
                        <div style="font-weight:700; font-size:0.88rem;"><?= htmlspecialchars($a['title']) ?></div>
                        <div style="font-size:0.75rem; color:var(--text-muted); margin-top:0.15rem;">By <?= htmlspecialchars($a['student_name'] ?? '—') ?> · <?= date('d M Y', strtotime($a['achievement_date'])) ?></div>
                    </div>
                    <span style="background:<?= $sc['bg'] ?>; color:<?= $sc['text'] ?>; border-radius:20px; padding:0.2rem 0.65rem; font-size:0.72rem; font-weight:700; white-space:nowrap;"><?= $a['status'] ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>

    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
