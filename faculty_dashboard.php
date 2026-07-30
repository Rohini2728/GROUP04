<?php
// includes/dashboards/faculty_dashboard.php - Premium Faculty Dashboard
$faculty_id = $_SESSION['user_id'];
$db = getDB();

// Set page title for faculty
$GLOBALS['page_title'] = 'Faculty Dashboard';

// Faculty full profile
$fStmt = $db->prepare("
    SELECT u.*, d.dept_name, d.dept_code,
           fp.employee_id, fp.designation, fp.qualification, fp.specialization, fp.zprn
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN faculty_profiles fp ON fp.user_id = u.id
    WHERE u.id = ?
");
$fStmt->execute([$faculty_id]);
$faculty = $fStmt->fetch();
$dept_id = $faculty['department_id'] ?? null;

// ---- STATS ----
$deptWhere = $dept_id ? "AND (a.department_id = :dept OR a.department_id IS NULL)" : "";
$statsStmt = $db->prepare("
    SELECT
        COUNT(*) as total,
        SUM(CASE WHEN a.status = 'Pending'  THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN a.status = 'Verified' THEN 1 ELSE 0 END) as verified,
        SUM(CASE WHEN a.status = 'Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN a.status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        COALESCE(SUM(CASE WHEN a.status IN ('Verified','Approved') THEN a.points_awarded ELSE 0 END),0) as total_points,
        COUNT(DISTINCT a.student_id) as unique_students
    FROM achievements a WHERE 1=1 $deptWhere
");
$dept_id ? $statsStmt->execute([':dept' => $dept_id]) : $statsStmt->execute([]);
$stats = $statsStmt->fetch();

// ---- CHART: Category breakdown ----
$catStmt = $db->prepare("
    SELECT category, COUNT(*) as cnt
    FROM achievements a
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) $deptWhere
    GROUP BY category ORDER BY cnt DESC
");
$dept_id ? $catStmt->execute([':dept' => $dept_id]) : $catStmt->execute([]);
$catData   = $catStmt->fetchAll();
$catLabels = array_column($catData, 'category');
$catCounts = array_column($catData, 'cnt');

// ---- CHART: Monthly trend (6 months) ----
$monthStmt = $db->prepare("
    SELECT DATE_FORMAT(created_at,'%b %Y') as mo, COUNT(*) as cnt
    FROM achievements a
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) $deptWhere
    GROUP BY DATE_FORMAT(created_at,'%Y-%m')
    ORDER BY MIN(created_at)
");
$dept_id ? $monthStmt->execute([':dept' => $dept_id]) : $monthStmt->execute([]);
$monthData   = $monthStmt->fetchAll();
$monthLabels = array_column($monthData, 'mo');
$monthCounts = array_column($monthData, 'cnt');

// ---- CHART: Status donut ----
$statusChart = [
    'Pending'  => (int)$stats['pending'],
    'Verified' => (int)$stats['verified'],
    'Approved' => (int)$stats['approved'],
    'Rejected' => (int)$stats['rejected'],
];

// ---- Pending verifications queue ----
$pendStmt = $db->prepare("
    SELECT a.id, a.title, a.category, a.event_level, a.created_at, a.certificate_file,
           u.name as sname, sp.roll_number, sp.class_name, sp.semester
    FROM achievements a
    JOIN users u ON a.student_id = u.id
    LEFT JOIN student_profiles sp ON sp.user_id = u.id
    WHERE a.status = 'Pending' $deptWhere
    ORDER BY a.created_at ASC
    LIMIT 8
");
$dept_id ? $pendStmt->execute([':dept' => $dept_id]) : $pendStmt->execute([]);
$pendingList = $pendStmt->fetchAll();

// ---- Upcoming events ----
$evtWhere = $dept_id ? "AND (e.department_id = :dept OR e.department_id IS NULL)" : "";
$evtStmt = $db->prepare("
    SELECT e.*, d.dept_name,
           (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id) as reg_count
    FROM events e
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE e.event_date >= CURDATE() $evtWhere
    ORDER BY e.event_date ASC LIMIT 6
");
$dept_id ? $evtStmt->execute([':dept' => $dept_id]) : $evtStmt->execute([]);
$upcomingEvents = $evtStmt->fetchAll();

// ---- Notifications ----
$notifStmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 6");
$notifStmt->execute([$faculty_id]);
$notifications = $notifStmt->fetchAll();
$notifCount = count($notifications);

// ---- My achievements & docs count ----
$myAchCount = $db->prepare("SELECT COUNT(*) FROM faculty_achievements WHERE faculty_id=?");
$myAchCount->execute([$faculty_id]);
$myAchCount = $myAchCount->fetchColumn();

$myDocCount = $db->prepare("SELECT COUNT(*) FROM faculty_documents WHERE faculty_id=?");
$myDocCount->execute([$faculty_id]);
$myDocCount = $myDocCount->fetchColumn();

// ---- Top students in dept (by points) ----
$topStmt = $db->prepare("
    SELECT u.name, sp.roll_number, sp.class_name,
           COUNT(a.id) as ach_count,
           COALESCE(SUM(a.points_awarded),0) as pts
    FROM achievements a
    JOIN users u ON a.student_id = u.id
    LEFT JOIN student_profiles sp ON sp.user_id = u.id
    WHERE a.status IN ('Verified','Approved') $deptWhere
    GROUP BY u.id ORDER BY pts DESC LIMIT 5
");
$dept_id ? $topStmt->execute([':dept' => $dept_id]) : $topStmt->execute([]);
$topStudents = $topStmt->fetchAll();

// ---- Recently verified by ME ----
$myVerifiedStmt = $db->prepare("
    SELECT a.title, a.category, a.status, a.verified_at, u.name as sname
    FROM achievements a
    JOIN users u ON a.student_id = u.id
    WHERE a.verified_by = ?
    ORDER BY a.verified_at DESC LIMIT 5
");
$myVerifiedStmt->execute([$faculty_id]);
$myVerified = $myVerifiedStmt->fetchAll();

$greeting = match(true) {
    (int)date('H') < 12 => 'Good Morning',
    (int)date('H') < 17 => 'Good Afternoon',
    default => 'Good Evening',
};
?>

<!--- =================== PREMIUM FACULTY DASHBOARD STYLES =================== --->
<style>
/* ---- Keyframes ---- */
@keyframes fadeUp   { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }
@keyframes slideIn  { from{opacity:0;transform:translateX(-20px)} to{opacity:1;transform:translateX(0)} }
@keyframes pulse    { 0%,100%{transform:scale(1)} 50%{transform:scale(1.05)} }
@keyframes shimmer  { 0%{background-position:-200% 0} 100%{background-position:200% 0} }
@keyframes countUp  { from{opacity:0} to{opacity:1} }

/* ---- Welcome Hero ---- */
.fac-hero {
    background: linear-gradient(135deg, #1e1b4b 0%, #312e81 30%, #4338ca 60%, #2563eb 100%);
    border-radius: 20px;
    padding: 2rem 2.5rem;
    margin-bottom: 1.75rem;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.5rem;
    flex-wrap: wrap;
    position: relative;
    overflow: hidden;
    animation: fadeUp .5s ease;
}
.fac-hero::before {
    content: '';
    position: absolute;
    top: -60px; right: -60px;
    width: 250px; height: 250px;
    background: rgba(255,255,255,.05);
    border-radius: 50%;
}
.fac-hero::after {
    content: '';
    position: absolute;
    bottom: -80px; left: 30%;
    width: 200px; height: 200px;
    background: rgba(255,255,255,.04);
    border-radius: 50%;
}
.hero-avatar {
    width: 72px; height: 72px;
    border-radius: 50%;
    background: rgba(255,255,255,.2);
    border: 3px solid rgba(255,255,255,.35);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.8rem; font-weight: 800; color: #fff;
    flex-shrink: 0; position: relative; z-index: 1;
    overflow: hidden;
}
.hero-avatar img { width:100%; height:100%; object-fit:cover; border-radius:50%; }
.hero-left { display:flex; align-items:center; gap:1.25rem; position:relative; z-index:1; }
.hero-text h2 { margin:0; font-size:1.5rem; font-weight:800; }
.hero-text p  { margin:.3rem 0 0; opacity:.8; font-size:.88rem; }
.hero-badge {
    display: inline-flex; align-items: center; gap: .35rem;
    background: rgba(255,255,255,.15); border-radius: 20px;
    padding: .2rem .75rem; font-size: .72rem; font-weight: 600;
    margin-top: .5rem; border: 1px solid rgba(255,255,255,.2);
}
.hero-actions { display:flex; gap:.65rem; flex-wrap:wrap; position:relative; z-index:1; }
.hero-btn {
    padding: .5rem 1.1rem; border-radius: 10px;
    font-size: .82rem; font-weight: 700; text-decoration: none;
    transition: all .2s; border: none; cursor: pointer;
    display: flex; align-items: center; gap: .35rem;
}
.hero-btn.primary { background: #fff; color: #4338ca; }
.hero-btn.primary:hover { background: #e0e7ff; transform: translateY(-2px); }
.hero-btn.ghost { background: rgba(255,255,255,.15); color: #fff; border: 1.5px solid rgba(255,255,255,.3); }
.hero-btn.ghost:hover { background: rgba(255,255,255,.25); transform: translateY(-2px); }
.hero-stats { display:flex; gap:2.5rem; position:relative; z-index:1; }
.hero-stat { text-align:center; }
.hero-stat strong { display:block; font-size:1.65rem; font-weight:900; }
.hero-stat span { font-size:.72rem; opacity:.75; white-space:nowrap; }

/* ---- Stat Cards ---- */
.stats-row { display:grid; grid-template-columns:repeat(auto-fit, minmax(175px,1fr)); gap:1rem; margin-bottom:1.5rem; }
.stat-c {
    background: var(--card-bg);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 1.25rem 1.4rem;
    display: flex; align-items: center; gap: 1rem;
    transition: all .25s;
    position: relative; overflow: hidden;
    text-decoration: none; color: inherit;
    animation: fadeUp .4s ease both;
    cursor: pointer;
}
.stat-c:nth-child(1){animation-delay:.05s}
.stat-c:nth-child(2){animation-delay:.1s}
.stat-c:nth-child(3){animation-delay:.15s}
.stat-c:nth-child(4){animation-delay:.2s}
.stat-c:nth-child(5){animation-delay:.25s}
.stat-c:nth-child(6){animation-delay:.3s}
.stat-c::after {
    content:''; position:absolute; top:0; left:0; right:0; height:3px;
    border-radius:16px 16px 0 0;
}
.stat-c.c-orange::after { background:linear-gradient(90deg,#f59e0b,#f97316); }
.stat-c.c-blue::after   { background:linear-gradient(90deg,#3b82f6,#6366f1); }
.stat-c.c-green::after  { background:linear-gradient(90deg,#10b981,#059669); }
.stat-c.c-red::after    { background:linear-gradient(90deg,#ef4444,#dc2626); }
.stat-c.c-violet::after { background:linear-gradient(90deg,#8b5cf6,#6d28d9); }
.stat-c.c-teal::after   { background:linear-gradient(90deg,#14b8a6,#0d9488); }
.stat-c:hover { transform:translateY(-4px); box-shadow:0 10px 30px rgba(0,0,0,.1); }
.stat-ico {
    width:50px; height:50px; border-radius:13px;
    display:flex; align-items:center; justify-content:center;
    font-size:1.35rem; flex-shrink:0;
}
.stat-ico.c-orange { background:rgba(245,158,11,.12); color:#f59e0b; }
.stat-ico.c-blue   { background:rgba(59,130,246,.12);  color:#3b82f6; }
.stat-ico.c-green  { background:rgba(16,185,129,.12);  color:#10b981; }
.stat-ico.c-red    { background:rgba(239,68,68,.12);   color:#ef4444; }
.stat-ico.c-violet { background:rgba(139,92,246,.12);  color:#8b5cf6; }
.stat-ico.c-teal   { background:rgba(20,184,166,.12);  color:#14b8a6; }
.stat-num { font-size:1.9rem; font-weight:900; line-height:1; margin:0; }
.stat-lbl { font-size:.74rem; color:var(--text-muted); margin:.2rem 0 0; }
.stat-delta { font-size:.7rem; font-weight:700; display:flex; align-items:center; gap:.2rem; }

/* ---- Dashboard Grid ---- */
.dash-grid-3-1 { display:grid; grid-template-columns:3fr 1.15fr; gap:1.25rem; margin-bottom:1.25rem; }
.dash-grid-2   { display:grid; grid-template-columns:1fr 1fr; gap:1.25rem; margin-bottom:1.25rem; }
.dash-grid-3   { display:grid; grid-template-columns:1fr 1fr 1fr; gap:1.25rem; margin-bottom:1.25rem; }
@media(max-width:1100px){ .dash-grid-3-1,.dash-grid-3{ grid-template-columns:1fr; } }
@media(max-width:768px) { .dash-grid-2,.stats-row{ grid-template-columns:1fr 1fr; } }
@media(max-width:480px) { .dash-grid-2,.stats-row{ grid-template-columns:1fr; } }

/* ---- Cards ---- */
.fac-card {
    background: var(--card-bg);
    border: 1px solid var(--border);
    border-radius: 16px;
    overflow: hidden;
    animation: fadeUp .5s ease both;
}
.fac-card-header {
    padding: 1.1rem 1.4rem;
    border-bottom: 1px solid var(--border);
    display: flex; align-items: center; justify-content: space-between;
}
.fac-card-title { font-size:.95rem; font-weight:700; display:flex; align-items:center; gap:.5rem; }
.fac-card-body  { padding:1.25rem 1.4rem; }

/* ---- Pending Queue ---- */
.pend-item {
    display: flex; align-items: flex-start; gap:.9rem;
    padding: .8rem 0; border-bottom: 1px solid var(--border);
    transition: background .15s;
}
.pend-item:last-child { border-bottom: none; padding-bottom: 0; }
.pend-cert-icon {
    width: 42px; height: 42px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.15rem; flex-shrink: 0;
    background: linear-gradient(135deg, #6366f1, #8b5cf6); color: #fff;
    cursor: pointer; transition: transform .15s;
}
.pend-cert-icon:hover { transform: scale(1.1); }
.pend-cert-icon.img { background: linear-gradient(135deg,#10b981,#059669); }
.pend-info { flex: 1; min-width: 0; }
.pend-name { font-size:.85rem; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.pend-sub  { font-size:.74rem; color:var(--text-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.pend-meta { display:flex; gap:.4rem; margin-top:.3rem; flex-wrap:wrap; }
.tag { padding:.15rem .55rem; border-radius:20px; font-size:.68rem; font-weight:700; }
.tag.blue   { background:#eff6ff; color:#1d4ed8; }
.tag.violet { background:#ede9fe; color:#6d28d9; }
.tag.orange { background:#fff7ed; color:#c2410c; }
.pend-actions { display:flex; gap:.35rem; flex-shrink:0; }
.pend-btn {
    width:30px; height:30px; border-radius:8px; border:none;
    display:flex; align-items:center; justify-content:center;
    cursor:pointer; font-size:.75rem; transition:all .15s;
}
.pend-btn.view   { background:#e0e7ff; color:#4f46e5; }
.pend-btn.ok     { background:#dcfce7; color:#166534; }
.pend-btn.reject { background:#fee2e2; color:#991b1b; }
.pend-btn:hover  { transform:scale(1.12); }

/* ---- Notifications ---- */
.notif-item {
    display:flex; gap:.75rem; padding:.7rem 0;
    border-bottom:1px solid var(--border); align-items:flex-start;
}
.notif-item:last-child { border-bottom:none; padding-bottom:0; }
.notif-dot {
    width:9px; height:9px; border-radius:50%;
    background:#6366f1; flex-shrink:0; margin-top:5px;
    animation: pulse 2s infinite;
}
.notif-title { font-size:.82rem; font-weight:700; line-height:1.3; }
.notif-msg   { font-size:.74rem; color:var(--text-muted); margin-top:.15rem; line-height:1.4; }
.notif-time  { font-size:.68rem; color:var(--text-muted); margin-top:.2rem; }

/* ---- Events ---- */
.evt-card-item {
    display:flex; gap:.85rem; padding:.75rem 0;
    border-bottom:1px solid var(--border); align-items:flex-start;
}
.evt-card-item:last-child { border-bottom:none; }
.evt-date-box {
    background: linear-gradient(135deg, #4f46e5, #7c3aed);
    color: #fff; border-radius: 10px;
    padding: .35rem .65rem; text-align:center; min-width:48px; flex-shrink:0;
}
.evt-day { font-size:1.3rem; font-weight:900; line-height:1; }
.evt-mon { font-size:.62rem; text-transform:uppercase; opacity:.85; }
.evt-info { flex:1; min-width:0; }
.evt-title { font-size:.83rem; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.evt-sub   { font-size:.72rem; color:var(--text-muted); margin-top:.15rem; }
.evt-status-badge {
    padding:.15rem .55rem; border-radius:20px; font-size:.67rem; font-weight:700;
    background:#eff6ff; color:#1d4ed8; white-space:nowrap;
}
.evt-reg { font-size:.68rem; color:var(--text-muted); margin-top:.15rem; }

/* ---- Quick Actions ---- */
.qa-grid { display:grid; grid-template-columns:1fr 1fr; gap:.65rem; }
.qa-btn {
    display:flex; flex-direction:column; align-items:center; gap:.4rem;
    padding:.9rem .5rem; background:var(--card-bg);
    border:1.5px solid var(--border); border-radius:13px;
    text-decoration:none; color:var(--text-primary);
    transition:all .2s; font-size:.74rem; font-weight:700; text-align:center;
}
.qa-btn:hover { transform:translateY(-3px); border-color:#6366f1; color:#4f46e5; box-shadow:0 6px 20px rgba(99,102,241,.12); }
.qa-btn i { font-size:1.3rem; }

/* ---- Top Students ---- */
.top-stu-item {
    display:flex; align-items:center; gap:.75rem;
    padding:.65rem 0; border-bottom:1px solid var(--border);
}
.top-stu-item:last-child { border-bottom:none; }
.rank-num {
    width:26px; height:26px; border-radius:8px;
    display:flex; align-items:center; justify-content:center;
    font-weight:900; font-size:.78rem; flex-shrink:0;
}
.rank-1 { background:linear-gradient(135deg,#f59e0b,#fbbf24); color:#fff; }
.rank-2 { background:linear-gradient(135deg,#94a3b8,#cbd5e1); color:#fff; }
.rank-3 { background:linear-gradient(135deg,#d97706,#b45309); color:#fff; }
.rank-n { background:var(--sidebar-bg); color:var(--text-secondary); }
.stu-name { font-size:.83rem; font-weight:700; }
.stu-sub  { font-size:.72rem; color:var(--text-muted); }
.stu-pts  { margin-left:auto; font-weight:900; font-size:.88rem; color:#4f46e5; }
.pts-bar-bg { background:var(--border); border-radius:4px; height:4px; width:60px; margin-left:.5rem; }
.pts-bar    { height:4px; border-radius:4px; background:linear-gradient(90deg,#6366f1,#8b5cf6); }

/* ---- My Activity ---- */
.my-act-item {
    display:flex; align-items:center; gap:.75rem;
    padding:.6rem 0; border-bottom:1px solid var(--border);
}
.my-act-item:last-child { border-bottom:none; }
.act-icon { width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:.85rem;flex-shrink:0; }
.act-icon.v { background:#dcfce7;color:#166534; }
.act-icon.r { background:#fee2e2;color:#991b1b; }
.act-title { font-size:.8rem;font-weight:600; }
.act-sub   { font-size:.72rem;color:var(--text-muted); }

/* ---- Verify Modal ---- */
.fac-modal { display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.55);z-index:9999;align-items:center;justify-content:center;padding:1rem;backdrop-filter:blur(4px); }
.fac-modal.open { display:flex; }
.fac-modal-box { background:var(--card-bg);border-radius:20px;width:100%;max-width:680px;max-height:92vh;overflow-y:auto;box-shadow:0 25px 80px rgba(0,0,0,.3);animation:fadeUp .25s ease; }
.fac-modal-hdr { padding:1.35rem 1.6rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between; }
.fac-modal-body { padding:1.5rem 1.6rem; }
.info-2col { display:grid;grid-template-columns:1fr 1fr;gap:.85rem;margin:1rem 0; }
.info-cell label { font-size:.68rem;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:.04em;display:block;margin-bottom:.15rem; }
.info-cell span  { font-size:.85rem;font-weight:600; }
.cert-frame { width:100%;height:320px;border:1px solid var(--border);border-radius:12px;margin:1rem 0; }
</style>

<!-- =================== WELCOME HERO =================== -->
<div class="fac-hero">
    <div class="hero-left">
        <div class="hero-avatar">
            <?php if (!empty($faculty['profile_pic']) && $faculty['profile_pic'] !== 'default_avatar.png'): ?>
                <img src="<?= $base_url ?>/uploads/avatars/<?= urlencode($faculty['profile_pic']) ?>" alt="avatar">
            <?php else: ?>
                <?= strtoupper(substr($faculty['name'] ?? 'F', 0, 1)) ?>
            <?php endif; ?>
        </div>
        <div class="hero-text">
            <h2><?= $greeting ?>, <?= htmlspecialchars(explode(' ', $faculty['name'] ?? 'Faculty')[0]) ?>! 👋</h2>
            <p><?= htmlspecialchars($faculty['designation'] ?? 'Faculty') ?> &mdash; <?= htmlspecialchars($faculty['dept_name'] ?? 'Department') ?></p>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.5rem;">
                <span class="hero-badge"><i class="fa-solid fa-id-badge"></i><?= htmlspecialchars($faculty['employee_id'] ?? 'N/A') ?></span>
                <?php if (!empty($faculty['zprn'])): ?>
                <span class="hero-badge"><i class="fa-solid fa-fingerprint"></i><?= htmlspecialchars($faculty['zprn']) ?></span>
                <?php endif; ?>
                <span class="hero-badge"><i class="fa-solid fa-calendar"></i><?= date('d F Y') ?></span>
            </div>
        </div>
    </div>
    <div class="hero-stats">
        <div class="hero-stat">
            <strong><?= number_format($stats['total']) ?></strong>
            <span>Total<br>Submissions</span>
        </div>
        <div class="hero-stat">
            <strong><?= number_format($stats['unique_students']) ?></strong>
            <span>Active<br>Students</span>
        </div>
        <div class="hero-stat">
            <strong><?= number_format($stats['total_points']) ?></strong>
            <span>Points<br>Awarded</span>
        </div>
    </div>
    <div class="hero-actions">
        <a href="<?= $base_url ?>/faculty/verify.php" class="hero-btn primary">
            <i class="fa-solid fa-clipboard-check"></i> Verify Now
            <?php if ($stats['pending'] > 0): ?>
            <span style="background:#ef4444;color:#fff;border-radius:20px;padding:0 .45rem;font-size:.7rem;margin-left:.2rem;"><?= $stats['pending'] ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= $base_url ?>/faculty/events.php?action=add" class="hero-btn ghost">
            <i class="fa-solid fa-calendar-plus"></i> Add Event
        </a>
    </div>
</div>

<!-- =================== STAT CARDS =================== -->
<div class="stats-row">
    <a href="<?= $base_url ?>/faculty/verify.php?status=Pending" class="stat-c c-orange">
        <div class="stat-ico c-orange"><i class="fa-solid fa-clock-rotate-left"></i></div>
        <div>
            <div class="stat-num" data-count="<?= $stats['pending'] ?>"><?= $stats['pending'] ?></div>
            <div class="stat-lbl">Pending Verification</div>
            <?php if ($stats['pending'] > 0): ?>
            <div class="stat-delta" style="color:#f59e0b;margin-top:.2rem;"><i class="fa-solid fa-triangle-exclamation"></i> Needs Attention</div>
            <?php endif; ?>
        </div>
    </a>
    <a href="<?= $base_url ?>/faculty/verify.php?status=Verified" class="stat-c c-blue">
        <div class="stat-ico c-blue"><i class="fa-solid fa-user-check"></i></div>
        <div>
            <div class="stat-num"><?= $stats['verified'] ?></div>
            <div class="stat-lbl">Verified by Me</div>
        </div>
    </a>
    <a href="<?= $base_url ?>/faculty/verify.php?status=Approved" class="stat-c c-green">
        <div class="stat-ico c-green"><i class="fa-solid fa-circle-check"></i></div>
        <div>
            <div class="stat-num"><?= $stats['approved'] ?></div>
            <div class="stat-lbl">Admin Approved</div>
        </div>
    </a>
    <a href="<?= $base_url ?>/faculty/verify.php?status=Rejected" class="stat-c c-red">
        <div class="stat-ico c-red"><i class="fa-solid fa-circle-xmark"></i></div>
        <div>
            <div class="stat-num"><?= $stats['rejected'] ?></div>
            <div class="stat-lbl">Rejected</div>
        </div>
    </a>
    <a href="<?= $base_url ?>/faculty/achievements.php" class="stat-c c-violet">
        <div class="stat-ico c-violet"><i class="fa-solid fa-trophy"></i></div>
        <div>
            <div class="stat-num"><?= $myAchCount ?></div>
            <div class="stat-lbl">My Achievements</div>
        </div>
    </a>
    <a href="<?= $base_url ?>/faculty/documents.php" class="stat-c c-teal">
        <div class="stat-ico c-teal"><i class="fa-solid fa-folder-open"></i></div>
        <div>
            <div class="stat-num"><?= $myDocCount ?></div>
            <div class="stat-lbl">My Documents</div>
        </div>
    </a>
</div>

<!-- =================== ROW 2: Pending Queue + Sidebar =================== -->
<div class="dash-grid-3-1">

    <!-- Pending Queue -->
    <div class="fac-card" style="animation-delay:.1s;">
        <div class="fac-card-header">
            <div class="fac-card-title">
                <span style="width:10px;height:10px;background:#f59e0b;border-radius:50%;display:inline-block;animation:pulse 1.8s infinite;"></span>
                Pending Verification Queue
            </div>
            <div style="display:flex;align-items:center;gap:.65rem;">
                <?php if ($stats['pending'] > 0): ?>
                <span style="background:#fff7ed;color:#c2410c;border-radius:20px;padding:.2rem .75rem;font-size:.73rem;font-weight:700;"><?= $stats['pending'] ?> pending</span>
                <?php endif; ?>
                <a href="<?= $base_url ?>/faculty/verify.php" class="btn btn-sm btn-primary" style="font-size:.78rem;">View All <i class="fa-solid fa-arrow-right ms-1"></i></a>
            </div>
        </div>
        <div class="fac-card-body" style="padding:.5rem 1.4rem;">
            <?php if (empty($pendingList)): ?>
            <div style="padding:2.5rem;text-align:center;color:var(--text-muted);">
                <i class="fa-solid fa-circle-check" style="font-size:3rem;color:#10b981;display:block;margin-bottom:.75rem;"></i>
                <p style="font-weight:600;margin:0;">All caught up! No pending verifications.</p>
                <p style="font-size:.8rem;margin:.35rem 0 0;">Great work keeping up with student submissions!</p>
            </div>
            <?php else: ?>
            <?php foreach ($pendingList as $p):
                $ext = strtolower(pathinfo($p['certificate_file'] ?? '', PATHINFO_EXTENSION));
                $isImg = in_array($ext, ['jpg','jpeg','png','webp']);
            ?>
            <div class="pend-item">
                <div class="pend-cert-icon <?= $isImg ? 'img' : '' ?>"
                     onclick="openQuickVerify(<?= htmlspecialchars(json_encode($p), ENT_QUOTES) ?>)"
                     title="Preview &amp; Verify">
                    <i class="fa-solid <?= $isImg ? 'fa-image' : 'fa-file-pdf' ?>"></i>
                </div>
                <div class="pend-info">
                    <div class="pend-name"><?= htmlspecialchars($p['sname']) ?></div>
                    <div class="pend-sub" title="<?= htmlspecialchars($p['title']) ?>"><?= htmlspecialchars(substr($p['title'],0,50)) ?><?= strlen($p['title'])>50?'…':'' ?></div>
                    <div class="pend-meta">
                        <span class="tag blue"><?= htmlspecialchars($p['event_level']) ?></span>
                        <span class="tag violet"><?= htmlspecialchars($p['category']) ?></span>
                        <?php if ($p['roll_number']): ?><span class="tag orange"><?= htmlspecialchars($p['roll_number']) ?></span><?php endif; ?>
                    </div>
                </div>
                <div style="display:flex;flex-direction:column;gap:.35rem;align-items:flex-end;flex-shrink:0;">
                    <div style="font-size:.68rem;color:var(--text-muted);"><?= date('d M', strtotime($p['created_at'])) ?></div>
                    <div class="pend-actions">
                        <button class="pend-btn view" onclick="openQuickVerify(<?= htmlspecialchars(json_encode($p), ENT_QUOTES) ?>)" title="Review"><i class="fa-solid fa-eye"></i></button>
                        <button class="pend-btn ok"   onclick="quickAction(<?= $p['id'] ?>,'Verified')" title="Quick Verify"><i class="fa-solid fa-check"></i></button>
                        <button class="pend-btn reject" onclick="quickAction(<?= $p['id'] ?>,'Rejected')" title="Reject"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if ($stats['pending'] > count($pendingList)): ?>
            <div style="padding:.75rem 0;text-align:center;border-top:1px solid var(--border);margin-top:.5rem;">
                <a href="<?= $base_url ?>/faculty/verify.php?status=Pending" style="font-size:.8rem;color:#6366f1;font-weight:700;">
                    +<?= $stats['pending'] - count($pendingList) ?> more pending &rarr;
                </a>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Sidebar -->
    <div style="display:flex;flex-direction:column;gap:1.25rem;">

        <!-- Quick Actions -->
        <div class="fac-card" style="animation-delay:.15s;">
            <div class="fac-card-header">
                <div class="fac-card-title"><i class="fa-solid fa-bolt" style="color:#f59e0b;"></i> Quick Actions</div>
            </div>
            <div class="fac-card-body">
                <div class="qa-grid">
                    <a href="<?= $base_url ?>/faculty/verify.php" class="qa-btn"><i class="fa-solid fa-clipboard-check" style="color:#6366f1;"></i>Verify</a>
                    <a href="<?= $base_url ?>/faculty/events.php?action=add" class="qa-btn"><i class="fa-solid fa-calendar-plus" style="color:#10b981;"></i>Add Event</a>
                    <a href="<?= $base_url ?>/faculty/achievements.php?action=add" class="qa-btn"><i class="fa-solid fa-trophy" style="color:#f59e0b;"></i>My Achv.</a>
                    <a href="<?= $base_url ?>/faculty/documents.php" class="qa-btn"><i class="fa-solid fa-file-arrow-up" style="color:#ef4444;"></i>Upload Doc</a>
                    <a href="<?= $base_url ?>/faculty/rankings.php" class="qa-btn"><i class="fa-solid fa-ranking-star" style="color:#8b5cf6;"></i>Rankings</a>
                    <a href="<?= $base_url ?>/faculty/profile.php" class="qa-btn"><i class="fa-solid fa-user-pen" style="color:#14b8a6;"></i>Profile</a>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- =================== ROW 3: Charts =================== -->
<div class="dash-grid-2">
    <div class="fac-card" style="animation-delay:.2s;">
        <div class="fac-card-header">
            <div class="fac-card-title"><i class="fa-solid fa-chart-bar" style="color:#6366f1;"></i> Achievements by Category</div>
            <span style="font-size:.73rem;color:var(--text-muted);">Last 6 months</span>
        </div>
        <div class="fac-card-body">
            <canvas id="catChart" height="200"></canvas>
        </div>
    </div>
    <div class="fac-card" style="animation-delay:.25s;">
        <div class="fac-card-header">
            <div class="fac-card-title"><i class="fa-solid fa-chart-pie" style="color:#10b981;"></i> Status Overview</div>
        </div>
        <div class="fac-card-body" style="display:flex;align-items:center;justify-content:center;gap:2rem;flex-wrap:wrap;">
            <canvas id="statusChart" style="max-width:180px;max-height:180px;"></canvas>
            <div>
                <?php $statusColors=['Pending'=>['#fff7ed','#c2410c'],'Verified'=>['#eff6ff','#1d4ed8'],'Approved'=>['#f0fdf4','#166534'],'Rejected'=>['#fff1f2','#9f1239']]; ?>
                <?php foreach($statusChart as $label=>$val): ?>
                <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.5rem;">
                    <span style="width:12px;height:12px;border-radius:3px;background:<?= $statusColors[$label][1] ?>;display:inline-block;"></span>
                    <span style="font-size:.78rem;"><?= $label ?></span>
                    <strong style="margin-left:auto;font-size:.78rem;color:<?= $statusColors[$label][1] ?>;"><?= $val ?></strong>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- =================== ROW 4: Monthly Trend + Top Students + My Activity =================== -->
<div class="dash-grid-3" style="grid-template-columns:1.6fr 1fr 1fr;">
    <div class="fac-card" style="animation-delay:.3s;">
        <div class="fac-card-header">
            <div class="fac-card-title"><i class="fa-solid fa-chart-line" style="color:#3b82f6;"></i> Monthly Submission Trend</div>
        </div>
        <div class="fac-card-body"><canvas id="trendChart" height="180"></canvas></div>
    </div>

    <div class="fac-card" style="animation-delay:.35s;">
        <div class="fac-card-header">
            <div class="fac-card-title"><i class="fa-solid fa-ranking-star" style="color:#f59e0b;"></i> Top Students</div>
            <a href="<?= $base_url ?>/faculty/rankings.php" style="font-size:.73rem;color:#6366f1;font-weight:700;text-decoration:none;">Full &rarr;</a>
        </div>
        <div class="fac-card-body" style="padding:.5rem 1.4rem;">
            <?php if (empty($topStudents)): ?>
                <p style="text-align:center;color:var(--text-muted);padding:1rem;font-size:.82rem;">No data yet</p>
            <?php else: ?>
            <?php $maxPts = max(array_column($topStudents,'pts') ?: [1]); ?>
            <?php foreach ($topStudents as $i => $s): $rank = $i+1; ?>
            <div class="top-stu-item">
                <div class="rank-num rank-<?= $rank <= 3 ? $rank : 'n' ?>"><?= $rank ?></div>
                <div>
                    <div class="stu-name"><?= htmlspecialchars(substr($s['name'],0,18)) ?></div>
                    <div class="stu-sub"><?= htmlspecialchars($s['roll_number'] ?? '') ?> &bull; <?= $s['ach_count'] ?> achv.</div>
                </div>
                <div style="margin-left:auto;text-align:right;">
                    <div class="stu-pts"><?= number_format($s['pts']) ?></div>
                    <div class="pts-bar-bg"><div class="pts-bar" style="width:<?= $maxPts>0?min(100,round($s['pts']/$maxPts*100)):0 ?>%;"></div></div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="fac-card" style="animation-delay:.4s;">
        <div class="fac-card-header">
            <div class="fac-card-title"><i class="fa-solid fa-history" style="color:#8b5cf6;"></i> My Verifications</div>
            <a href="<?= $base_url ?>/faculty/verify.php" style="font-size:.73rem;color:#6366f1;font-weight:700;text-decoration:none;">All &rarr;</a>
        </div>
        <div class="fac-card-body" style="padding:.5rem 1.4rem;">
            <?php if (empty($myVerified)): ?>
                <p style="text-align:center;color:var(--text-muted);padding:1rem;font-size:.82rem;">No verifications yet</p>
            <?php else: ?>
            <?php foreach ($myVerified as $v): ?>
            <div class="my-act-item">
                <div class="act-icon <?= $v['status']==='Verified'?'v':'r' ?>">
                    <i class="fa-solid <?= $v['status']==='Verified'?'fa-check':'fa-xmark' ?>"></i>
                </div>
                <div style="min-width:0;">
                    <div class="act-title" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars(substr($v['title'],0,22)) ?>...</div>
                    <div class="act-sub"><?= htmlspecialchars($v['sname']) ?> &bull; <?= date('d M', strtotime($v['verified_at'])) ?></div>
                </div>
                <span style="margin-left:auto;font-size:.68rem;font-weight:700;padding:.15rem .5rem;border-radius:20px;background:<?= $v['status']==='Verified'?'#dcfce7':'#fee2e2' ?>;color:<?= $v['status']==='Verified'?'#166534':'#991b1b' ?>;white-space:nowrap;"><?= $v['status'] ?></span>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- =================== ROW 5: Upcoming Events =================== -->
<?php if (!empty($upcomingEvents)): ?>
<div class="fac-card" style="animation-delay:.45s;">
    <div class="fac-card-header">
        <div class="fac-card-title"><i class="fa-solid fa-calendar-days" style="color:#14b8a6;"></i> Upcoming Events</div>
        <a href="<?= $base_url ?>/faculty/events.php" class="btn btn-sm btn-primary" style="font-size:.78rem;">Manage Events</a>
    </div>
    <div class="fac-card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:1rem;">
            <?php foreach ($upcomingEvents as $ev): ?>
            <div style="border:1px solid var(--border);border-radius:13px;padding:1.1rem;transition:all .2s;background:var(--card-bg);" onmouseover="this.style.boxShadow='0 6px 20px rgba(0,0,0,.08)';this.style.transform='translateY(-2px)'" onmouseout="this.style.boxShadow='';this.style.transform=''">
                <div class="evt-card-item" style="border:none;padding:0;">
                    <div class="evt-date-box">
                        <div class="evt-day"><?= date('d', strtotime($ev['event_date'])) ?></div>
                        <div class="evt-mon"><?= date('M', strtotime($ev['event_date'])) ?></div>
                    </div>
                    <div class="evt-info">
                        <div class="evt-title"><?= htmlspecialchars($ev['title']) ?></div>
                        <div class="evt-sub"><i class="fa-solid fa-location-dot me-1"></i><?= htmlspecialchars($ev['venue'] ?? 'TBD') ?></div>
                        <div style="display:flex;gap:.4rem;margin-top:.4rem;flex-wrap:wrap;">
                            <span class="evt-status-badge"><?= $ev['category'] ?></span>
                            <?php if ($ev['points_reward'] > 0): ?>
                            <span style="background:#fdf4ff;color:#7c3aed;padding:.15rem .5rem;border-radius:20px;font-size:.67rem;font-weight:700;"><?= $ev['points_reward'] ?> pts</span>
                            <?php endif; ?>
                        </div>
                        <div class="evt-reg"><i class="fa-solid fa-users me-1"></i><?= $ev['reg_count'] ?> registered</div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php else: ?>
<div class="fac-card" style="animation-delay:.45s;">
    <div class="fac-card-header">
        <div class="fac-card-title"><i class="fa-solid fa-calendar-days" style="color:#14b8a6;"></i> Upcoming Events</div>
        <a href="<?= $base_url ?>/faculty/events.php?action=add" class="btn btn-sm btn-primary" style="font-size:.78rem;"><i class="fa-solid fa-plus me-1"></i> Create Event</a>
    </div>
    <div class="fac-card-body" style="text-align:center;padding:2.5rem;color:var(--text-muted);">
        <i class="fa-solid fa-calendar-xmark" style="font-size:2.5rem;display:block;margin-bottom:.75rem;color:#14b8a6;"></i>
        <p style="font-weight:600;">No upcoming events scheduled.</p>
        <a href="<?= $base_url ?>/faculty/events.php?action=add" class="btn btn-primary" style="margin-top:.5rem;"><i class="fa-solid fa-plus me-1"></i> Create First Event</a>
    </div>
</div>
<?php endif; ?>

<!-- =================== QUICK VERIFY MODAL =================== -->
<div class="fac-modal" id="qvModal">
    <div class="fac-modal-box">
        <div class="fac-modal-hdr">
            <h3 style="margin:0;font-size:1.05rem;display:flex;align-items:center;gap:.5rem;">
                <i class="fa-solid fa-clipboard-check" style="color:#6366f1;"></i>
                <span id="qv-title">Review Achievement</span>
            </h3>
            <button onclick="closeQV()" style="background:none;border:none;cursor:pointer;font-size:1.3rem;color:var(--text-muted);width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;" title="Close"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="fac-modal-body">
            <div class="info-2col">
                <div class="info-cell"><label>Student Name</label><span id="qv-student">—</span></div>
                <div class="info-cell"><label>Roll No.</label><span id="qv-roll">—</span></div>
                <div class="info-cell"><label>Category</label><span id="qv-cat">—</span></div>
                <div class="info-cell"><label>Event Level</label><span id="qv-level">—</span></div>
                <div class="info-cell"><label>Class / Semester</label><span id="qv-class">—</span></div>
                <div class="info-cell"><label>Submitted</label><span id="qv-date">—</span></div>
            </div>
            <div id="qv-cert-area"></div>
            <div style="margin-top:1.1rem;padding-top:1.1rem;border-top:1px solid var(--border);">
                <label style="font-weight:700;font-size:.85rem;display:block;margin-bottom:.45rem;">
                    <i class="fa-solid fa-comment-dots me-1" style="color:#6366f1;"></i>
                    Remarks <span style="color:var(--text-muted);font-weight:400;">(required for rejection)</span>
                </label>
                <textarea id="qv-remarks" class="form-control" rows="3" placeholder="Enter feedback or remarks for the student..."></textarea>
                <div style="display:flex;gap:.75rem;margin-top:1rem;justify-content:flex-end;">
                    <button onclick="closeQV()" class="btn btn-secondary">Cancel</button>
                    <button onclick="submitVerify('Rejected')" class="btn" style="background:#ef4444;color:#fff;"><i class="fa-solid fa-xmark me-1"></i>Reject</button>
                    <button onclick="submitVerify('Verified')" class="btn btn-primary"><i class="fa-solid fa-check me-1"></i>Verify</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- =================== SCRIPTS =================== -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
let currentAchId = null;

// -- Charts --
document.addEventListener('DOMContentLoaded', function () {
    // Category Bar Chart
    const catCtx = document.getElementById('catChart');
    if (catCtx) new Chart(catCtx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($catLabels ?: ['No Data']) ?>,
            datasets: [{
                label: 'Achievements',
                data: <?= json_encode($catCounts ?: [0]) ?>,
                backgroundColor: ['rgba(99,102,241,.75)','rgba(16,185,129,.75)','rgba(245,158,11,.75)','rgba(239,68,68,.75)','rgba(139,92,246,.75)','rgba(20,184,166,.75)','rgba(59,130,246,.75)'],
                borderRadius: 7, borderSkipped: false,
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 }, grid: { color: 'rgba(0,0,0,.04)' } }, x: { grid: { display: false } } }
        }
    });

    // Status Donut Chart
    const statusCtx = document.getElementById('statusChart');
    if (statusCtx) new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: ['Pending','Verified','Approved','Rejected'],
            datasets: [{
                data: [<?= $stats['pending'] ?>, <?= $stats['verified'] ?>, <?= $stats['approved'] ?>, <?= $stats['rejected'] ?>],
                backgroundColor: ['#f59e0b','#3b82f6','#10b981','#ef4444'],
                borderWidth: 3,
                borderColor: 'var(--card-bg)',
                hoverOffset: 6
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            cutout: '68%'
        }
    });

    // Monthly Trend Line Chart
    const trendCtx = document.getElementById('trendChart');
    if (trendCtx) new Chart(trendCtx, {
        type: 'line',
        data: {
            labels: <?= json_encode($monthLabels ?: ['No Data']) ?>,
            datasets: [{
                label: 'Submissions',
                data: <?= json_encode($monthCounts ?: [0]) ?>,
                borderColor: '#6366f1',
                backgroundColor: 'rgba(99,102,241,.08)',
                tension: 0.45, fill: true,
                pointBackgroundColor: '#6366f1',
                pointRadius: 5, pointHoverRadius: 7,
                borderWidth: 2.5,
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { stepSize: 1 }, grid: { color: 'rgba(0,0,0,.04)' } },
                x: { grid: { display: false } }
            }
        }
    });
});

// -- Modal --
function openQuickVerify(ach) {
    currentAchId = ach.id;
    document.getElementById('qv-title').textContent   = ach.title || 'Achievement';
    document.getElementById('qv-student').textContent = ach.sname || '—';
    document.getElementById('qv-roll').textContent    = ach.roll_number || 'N/A';
    document.getElementById('qv-cat').textContent     = ach.category;
    document.getElementById('qv-level').textContent   = ach.event_level;
    document.getElementById('qv-class').textContent   = (ach.class_name || '—') + ' / Sem ' + (ach.semester || '—');
    document.getElementById('qv-date').textContent    = ach.created_at ? ach.created_at.substring(0,10) : '—';
    document.getElementById('qv-remarks').value       = '';

    const certArea = document.getElementById('qv-cert-area');
    const certFile = ach.certificate_file || '';
    const ext = certFile.split('.').pop().toLowerCase();
    const url = window.baseUrl + '/uploads/certificates/' + certFile;

    if (!certFile) {
        certArea.innerHTML = '<div style="padding:1.5rem;text-align:center;border:1px dashed var(--border);border-radius:10px;color:var(--text-muted);margin-top:1rem;"><i class="fa-solid fa-file-circle-xmark" style="font-size:2rem;"></i><p style="margin:.5rem 0 0;font-size:.82rem;">No certificate uploaded</p></div>';
    } else if (ext === 'pdf') {
        certArea.innerHTML = `<iframe src="${url}" class="cert-frame" title="Certificate"></iframe>`;
    } else if (['jpg','jpeg','png','webp'].includes(ext)) {
        certArea.innerHTML = `<img src="${url}" style="width:100%;border-radius:12px;margin-top:1rem;max-height:280px;object-fit:contain;border:1px solid var(--border);" alt="Certificate">`;
    } else {
        certArea.innerHTML = `<div style="padding:1.5rem;text-align:center;margin-top:1rem;"><a href="${url}" target="_blank" class="btn btn-primary"><i class="fa-solid fa-download me-1"></i>Download Certificate</a></div>`;
    }

    document.getElementById('qvModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}

function closeQV() {
    document.getElementById('qvModal').classList.remove('open');
    document.body.style.overflow = '';
}

document.getElementById('qvModal').addEventListener('click', function(e) {
    if (e.target === this) closeQV();
});

function submitVerify(action) {
    const remarks = document.getElementById('qv-remarks').value.trim();
    if (action === 'Rejected' && !remarks) {
        Swal.fire({ icon: 'warning', title: 'Remarks Required', text: 'Please provide a reason for rejection.', confirmButtonColor: '#6366f1' });
        return;
    }
    Swal.fire({
        title: action === 'Verified' ? '✅ Verify Achievement?' : '❌ Reject Achievement?',
        text: action === 'Verified' ? 'Student will be notified of verification.' : 'Student will be notified with your remarks.',
        icon: action === 'Verified' ? 'question' : 'warning',
        showCancelButton: true,
        confirmButtonColor: action === 'Verified' ? '#10b981' : '#ef4444',
        confirmButtonText: action === 'Verified' ? 'Yes, Verify!' : 'Yes, Reject'
    }).then(r => {
        if (!r.isConfirmed) return;
        doVerify(currentAchId, action, remarks);
    });
}

function quickAction(id, action) {
    if (action === 'Rejected') {
        // Force open modal for rejection (needs remarks)
        const item = document.querySelector(`button[onclick*="quickAction(${id}"]`);
        Swal.fire({ icon:'info', title:'Open full review to reject', text:'Rejection requires remarks. Click the eye icon to open the review panel.', confirmButtonColor:'#6366f1' });
        return;
    }
    Swal.fire({
        title: 'Quick Verify?',
        text: 'Mark this achievement as Verified?',
        icon: 'question', showCancelButton: true,
        confirmButtonColor: '#10b981', confirmButtonText: 'Verify!'
    }).then(r => { if (r.isConfirmed) doVerify(id, 'Verified', ''); });
}

function doVerify(id, action, remarks) {
    fetch(window.baseUrl + '/faculty/verify_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `id=${id}&action=${action}&remarks=${encodeURIComponent(remarks)}`
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            Swal.fire({ icon:'success', title:'Done!', text: data.message, timer:1800, showConfirmButton:false, timerProgressBar:true })
            .then(() => { closeQV(); location.reload(); });
        } else {
            Swal.fire('Error', data.message || 'Something went wrong.', 'error');
        }
    })
    .catch(() => Swal.fire('Error', 'Network error. Please try again.', 'error'));
}
</script>
