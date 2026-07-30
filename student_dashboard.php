<?php
// includes/dashboards/student_dashboard.php - Premium Student Dashboard
$student_id = $_SESSION['user_id'];
$db = getDB();

$GLOBALS['page_title'] = 'Student Dashboard';

// 1. Fetch Student Profile
$stmt = $db->prepare("
    SELECT u.*, sp.roll_number, sp.class_name, sp.division, sp.semester, d.dept_name, d.dept_code
    FROM users u
    LEFT JOIN student_profiles sp ON sp.user_id = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE u.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch();
$dept_id = $student['department_id'] ?? null;

// 2. Fetch Achievement Counts & Total Points
$stmt = $db->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'Verified' THEN 1 ELSE 0 END) as verified,
    SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved,
    SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
    COALESCE(SUM(CASE WHEN status IN ('Verified','Approved') THEN points_awarded ELSE 0 END), 0) as total_points
    FROM achievements WHERE student_id = ?");
$stmt->execute([$student_id]);
$stats = $stmt->fetch();
$my_points = (int)$stats['total_points'];

// 3. Calculate Rank (Department Level)
$rank = 1;
if ($dept_id) {
    $rankStmt = $db->prepare("
        SELECT COUNT(*) + 1 as rank 
        FROM (
            SELECT student_id, COALESCE(SUM(CASE WHEN a.status IN ('Verified','Approved') THEN points_awarded ELSE 0 END), 0) as pts 
            FROM achievements a 
            JOIN users u ON a.student_id = u.id
            WHERE u.department_id = ? 
            GROUP BY student_id
            HAVING pts > ?
        ) as higher_scores
    ");
    $rankStmt->execute([$dept_id, $my_points]);
    $rank = $rankStmt->fetchColumn() ?: 1;
}

// 3.5 Calculate Overall Rank
$overallRankStmt = $db->prepare("
    SELECT COUNT(*) + 1 as rank 
    FROM (
        SELECT student_id, COALESCE(SUM(CASE WHEN a.status IN ('Verified','Approved') THEN points_awarded ELSE 0 END), 0) as pts 
        FROM achievements a 
        GROUP BY student_id
        HAVING pts > ?
    ) as higher_scores
");
$overallRankStmt->execute([$my_points]);
$overall_rank = $overallRankStmt->fetchColumn() ?: 1;

// 4. Chart Data: Category Breakdown
$catStmt = $db->prepare("SELECT category, COUNT(*) as cnt FROM achievements WHERE student_id=? GROUP BY category ORDER BY cnt DESC");
$catStmt->execute([$student_id]);
$catData = $catStmt->fetchAll();
$catLabels = array_column($catData, 'category');
$catCounts = array_column($catData, 'cnt');

// 5. Chart Data: Points History (last 6 months)
$monthStmt = $db->prepare("
    SELECT DATE_FORMAT(created_at,'%b %Y') as mo, COALESCE(SUM(points_awarded),0) as pts
    FROM achievements 
    WHERE student_id=? AND status IN ('Verified','Approved') AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at,'%Y-%m')
    ORDER BY MIN(created_at)
");
$monthStmt->execute([$student_id]);
$monthData = $monthStmt->fetchAll();
$monthLabels = array_column($monthData, 'mo');
$monthPts = array_column($monthData, 'pts');

// 6. Recent Submissions (with approver/verifier names)
$recentStmt = $db->prepare("
    SELECT a.*, 
           u_v.name as verified_by_name,
           u_a.name as approved_by_name
    FROM achievements a
    LEFT JOIN users u_v ON a.verified_by = u_v.id
    LEFT JOIN users u_a ON a.approved_by = u_a.id
    WHERE a.student_id = ?
    ORDER BY a.created_at DESC LIMIT 6
");
$recentStmt->execute([$student_id]);
$recent = $recentStmt->fetchAll();

// 7. Upcoming Events
$evtWhere = $dept_id ? "AND (e.department_id = ? OR e.department_id IS NULL)" : "";
$evtStmt = $db->prepare("
    SELECT e.*, 
           (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND student_id = ?) as is_registered
    FROM events e
    WHERE e.event_date >= CURDATE() $evtWhere
    ORDER BY e.event_date ASC LIMIT 5
");
$evtParams = [$student_id];
if ($dept_id) { $evtParams[] = $dept_id; }
$evtStmt->execute($evtParams);
$upcomingEvents = $evtStmt->fetchAll();

// 8. Unread Notifications
$notifStmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 5");
$notifStmt->execute([$student_id]);
$notifications = $notifStmt->fetchAll();
$notifCount = count($notifications);

$greeting = match(true) {
    (int)date('H') < 12 => 'Good Morning',
    (int)date('H') < 17 => 'Good Afternoon',
    default => 'Good Evening',
};
?>

<!--- PREMIUM STUDENT DASHBOARD STYLES --->
<style>
@keyframes fadeUp { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }
@keyframes pulseBadge { 0%,100%{transform:scale(1)} 50%{transform:scale(1.05)} }

.stu-hero {
    background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 50%, #4338ca 100%);
    border-radius: 20px; padding: 2.5rem; margin-bottom: 1.75rem; color: #fff;
    display: flex; align-items: center; justify-content: space-between; gap: 2rem;
    flex-wrap: wrap; position: relative; overflow: hidden; animation: fadeUp .5s ease;
}
.stu-hero::before {
    content:''; position:absolute; top:-100px; right:-50px;
    width:300px; height:300px; background:radial-gradient(circle, rgba(99,102,241,0.2) 0%, rgba(0,0,0,0) 70%); border-radius:50%;
}
.hero-avatar {
    width: 80px; height: 80px; border-radius: 50%; background: rgba(255,255,255,.1);
    border: 3px solid rgba(255,255,255,.2); display: flex; align-items: center; justify-content: center;
    font-size: 2rem; font-weight: 800; color: #fff; flex-shrink: 0; position: relative; z-index: 1; overflow:hidden;
}
.hero-avatar img { width:100%; height:100%; object-fit:cover; }
.hero-left { display:flex; align-items:center; gap:1.5rem; position:relative; z-index:1; }
.hero-text h2 { margin:0; font-size:1.8rem; font-weight:800; letter-spacing:-0.5px; }
.hero-text p  { margin:.3rem 0 0; opacity:.85; font-size:.9rem; }
.hero-badge {
    display: inline-flex; align-items: center; gap: .4rem; background: rgba(255,255,255,.1);
    border-radius: 20px; padding: .25rem .8rem; font-size: .75rem; font-weight: 600;
    margin-top: .75rem; border: 1px solid rgba(255,255,255,.15);
}
.hero-stats { display:flex; gap:3rem; position:relative; z-index:1; }
.hero-stat { text-align:center; }
.hero-stat strong { display:block; font-size:2rem; font-weight:900; line-height:1; color:#fcd34d; }
.hero-stat span { font-size:.8rem; opacity:.8; text-transform:uppercase; letter-spacing:1px; margin-top:.4rem; display:block; }
.hero-actions { display:flex; gap:.75rem; flex-wrap:wrap; position:relative; z-index:1; margin-top:1rem; }
.hero-btn {
    padding: .6rem 1.25rem; border-radius: 12px; font-size: .85rem; font-weight: 700;
    text-decoration: none; transition: all .2s; border: none; cursor: pointer;
    display: inline-flex; align-items: center; gap: .5rem;
}
.hero-btn.primary { background: #fff; color: #4338ca; }
.hero-btn.primary:hover { background: #e0e7ff; transform: translateY(-2px); }

/* ---- Stat Cards ---- */
.stats-row { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px,1fr)); gap:1.25rem; margin-bottom:1.5rem; }
.stat-c {
    background: var(--card-bg); border: 1px solid var(--border); border-radius: 16px;
    padding: 1.5rem; display: flex; align-items: center; gap: 1.25rem;
    transition: all .25s; position: relative; overflow: hidden; text-decoration: none; color: inherit;
    animation: fadeUp .4s ease both;
}
.stat-c:nth-child(1){animation-delay:.05s} .stat-c:nth-child(2){animation-delay:.1s}
.stat-c:nth-child(3){animation-delay:.15s} .stat-c:nth-child(4){animation-delay:.2s}
.stat-c::before { content:''; position:absolute; left:0; top:0; bottom:0; width:4px; }
.stat-c.c-indigo::before { background:linear-gradient(180deg,#6366f1,#4338ca); }
.stat-c.c-orange::before { background:linear-gradient(180deg,#f59e0b,#ea580c); }
.stat-c.c-green::before  { background:linear-gradient(180deg,#10b981,#059669); }
.stat-c.c-rose::before   { background:linear-gradient(180deg,#f43f5e,#e11d48); }
.stat-c:hover { transform:translateY(-4px); box-shadow:0 12px 30px rgba(0,0,0,.08); }
.stat-ico {
    width:54px; height:54px; border-radius:14px; display:flex; align-items:center; justify-content:center;
    font-size:1.5rem; flex-shrink:0;
}
.stat-ico.c-indigo { background:rgba(99,102,241,.12); color:#6366f1; }
.stat-ico.c-orange { background:rgba(245,158,11,.12); color:#f59e0b; }
.stat-ico.c-green  { background:rgba(16,185,129,.12); color:#10b981; }
.stat-ico.c-rose   { background:rgba(244,63,94,.12);  color:#f43f5e; }
.stat-num { font-size:2rem; font-weight:900; line-height:1; margin:0; }
.stat-lbl { font-size:.78rem; color:var(--text-muted); margin:.3rem 0 0; font-weight:600; text-transform:uppercase; letter-spacing:0.5px; }

/* ---- Layout Grid ---- */
.dash-grid-2-1 { display:grid; grid-template-columns:2.5fr 1fr; gap:1.5rem; margin-bottom:1.5rem; }
.dash-grid-2   { display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; margin-bottom:1.5rem; }
@media(max-width:1024px){ .dash-grid-2-1, .dash-grid-2 { grid-template-columns:1fr; } }

/* ---- Cards ---- */
.stu-card {
    background: var(--card-bg); border: 1px solid var(--border); border-radius: 18px;
    overflow: hidden; animation: fadeUp .5s ease both;
}
.stu-card-hdr {
    padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border);
    display: flex; align-items: center; justify-content: space-between;
}
.stu-card-title { font-size:1.05rem; font-weight:800; display:flex; align-items:center; gap:.6rem; }
.stu-card-body { padding:1.5rem; }

/* ---- Recent Achievements ---- */
.ach-item {
    display:flex; align-items:center; gap:1rem; padding:.85rem 0; border-bottom:1px solid var(--border);
}
.ach-item:last-child { border-bottom:none; padding-bottom:0; }
.ach-icon {
    width:46px; height:46px; border-radius:12px; display:flex; align-items:center; justify-content:center;
    font-size:1.25rem; color:#fff; flex-shrink:0; background:linear-gradient(135deg,#6366f1,#8b5cf6);
}
.ach-info { flex:1; min-width:0; }
.ach-title { font-size:.9rem; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.ach-sub { font-size:.75rem; color:var(--text-muted); margin-top:.2rem; }
.ach-status { padding:.2rem .65rem; border-radius:20px; font-size:.72rem; font-weight:700; white-space:nowrap; }
.ach-status.Pending  { background:#fff7ed; color:#c2410c; }
.ach-status.Verified { background:#eff6ff; color:#1d4ed8; }
.ach-status.Approved { background:#f0fdf4; color:#166534; }
.ach-status.Rejected { background:#fff1f2; color:#9f1239; }

/* ---- Events Widget ---- */
.evt-widget-item {
    display:flex; gap:.85rem; padding:.85rem 0; border-bottom:1px solid var(--border); align-items:center;
}
.evt-widget-item:last-child { border-bottom:none; }
.evt-cal {
    background:linear-gradient(135deg,#10b981,#059669); color:#fff; border-radius:12px;
    padding:.4rem .6rem; text-align:center; min-width:54px; flex-shrink:0;
}
.evt-cal .d { font-size:1.4rem; font-weight:900; line-height:1; }
.evt-cal .m { font-size:.65rem; text-transform:uppercase; letter-spacing:1px; opacity:.9; }
.evt-details { flex:1; min-width:0; }
.evt-title { font-size:.85rem; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.evt-meta { font-size:.72rem; color:var(--text-muted); margin-top:.2rem; }

/* ---- Notifications ---- */
.notif-item { display:flex; gap:.75rem; padding:.75rem 0; border-bottom:1px solid var(--border); align-items:flex-start; }
.notif-item:last-child { border-bottom:none; padding-bottom:0; }
.notif-dot { width:10px; height:10px; border-radius:50%; background:#f59e0b; flex-shrink:0; margin-top:5px; animation:pulseBadge 2s infinite; }
</style>

<!-- WELCOME HERO -->
<div class="stu-hero">
    <div class="hero-left">
        <div class="hero-avatar">
            <?php if (!empty($student['profile_pic']) && $student['profile_pic'] !== 'default_avatar.png'): ?>
                <img src="<?= $base_url ?>/uploads/avatars/<?= urlencode($student['profile_pic']) ?>" alt="avatar">
            <?php else: ?>
                <?= strtoupper(substr($student['name'] ?? 'S', 0, 1)) ?>
            <?php endif; ?>
        </div>
        <div class="hero-text">
            <h2><?= $greeting ?>, <?= htmlspecialchars(explode(' ', $student['name'] ?? 'Student')[0]) ?>! ✨</h2>
            <p><?= htmlspecialchars($student['class_name'] ?? 'Class') ?> - Div <?= htmlspecialchars($student['division'] ?? '-') ?> &bull; <?= htmlspecialchars($student['dept_name'] ?? 'Department') ?></p>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.75rem;">
                <span class="hero-badge"><i class="fa-solid fa-id-card"></i> <?= htmlspecialchars($student['roll_number'] ?? 'N/A') ?></span>
                <span class="hero-badge" style="background:rgba(16,185,129,.2);border-color:rgba(16,185,129,.3);color:#6ee7b7;"><i class="fa-solid fa-ranking-star"></i> Dept Rank: #<?= $rank ?></span>
                <span class="hero-badge" style="background:rgba(245,158,11,.2);border-color:rgba(245,158,11,.3);color:#fcd34d;"><i class="fa-solid fa-trophy"></i> Overall Rank: #<?= $overall_rank ?></span>
            </div>
            <div class="hero-actions">
                <a href="<?= $base_url ?>/achievements/add.php" class="hero-btn primary"><i class="fa-solid fa-circle-plus"></i> Submit Achievement</a>
                <a href="<?= $base_url ?>/student/events.php" class="hero-btn" style="background:rgba(255,255,255,.15);color:#fff;border:1px solid rgba(255,255,255,.2);"><i class="fa-solid fa-calendar-check"></i> Events</a>
            </div>
        </div>
    </div>
    <div class="hero-stats">
        <div class="hero-stat">
            <strong><?= number_format($stats['total_points']) ?></strong>
            <span><i class="fa-solid fa-star" style="color:#fcd34d;"></i> Points Earned</span>
        </div>
        <div class="hero-stat">
            <strong><?= number_format($stats['approved']) ?></strong>
            <span><i class="fa-solid fa-award" style="color:#a78bfa;"></i> Approved Achv.</span>
        </div>
    </div>
</div>

<!-- STAT CARDS -->
<div class="stats-row">
    <a href="<?= $base_url ?>/achievements/index.php" class="stat-c c-indigo">
        <div class="stat-ico c-indigo"><i class="fa-solid fa-trophy"></i></div>
        <div>
            <div class="stat-num"><?= $stats['total'] ?></div>
            <div class="stat-lbl">Total Submissions</div>
        </div>
    </a>
    <a href="<?= $base_url ?>/achievements/index.php?status=Pending" class="stat-c c-orange">
        <div class="stat-ico c-orange"><i class="fa-solid fa-clock-rotate-left"></i></div>
        <div>
            <div class="stat-num"><?= $stats['pending'] ?></div>
            <div class="stat-lbl">Pending Review</div>
        </div>
    </a>
    <a href="<?= $base_url ?>/achievements/index.php?status=Verified" class="stat-c c-green">
        <div class="stat-ico c-green"><i class="fa-solid fa-user-check"></i></div>
        <div>
            <div class="stat-num"><?= $stats['verified'] ?></div>
            <div class="stat-lbl">Verified by Faculty</div>
        </div>
    </a>
    <a href="<?= $base_url ?>/student/documents.php" class="stat-c c-rose">
        <div class="stat-ico c-rose"><i class="fa-solid fa-folder-open"></i></div>
        <?php
        $docCount = $db->prepare("SELECT COUNT(*) FROM student_documents WHERE student_id=?");
        $docCount->execute([$student_id]);
        $docCount = $docCount->fetchColumn();
        ?>
        <div>
            <div class="stat-num"><?= $docCount ?></div>
            <div class="stat-lbl">My Documents</div>
        </div>
    </a>
</div>

<!-- GRID: Recent Achievements & Upcoming Events -->
<div class="dash-grid-2-1">
    
    <!-- Recent Achievements -->
    <div class="stu-card" style="animation-delay:.15s;">
        <div class="stu-card-hdr">
            <div class="stu-card-title"><i class="fa-solid fa-clock-rotate-left" style="color:#6366f1;"></i> Recent Achievements</div>
            <a href="<?= $base_url ?>/achievements/index.php" class="btn btn-sm btn-secondary" style="font-size:.78rem;">View All</a>
        </div>
        <div class="stu-card-body" style="padding:.5rem 1.5rem;">
            <?php if (empty($recent)): ?>
            <div style="padding:3rem 1rem; text-align:center; color:var(--text-muted);">
                <i class="fa-solid fa-award" style="font-size:3rem; color:#cbd5e1; margin-bottom:1rem; display:block;"></i>
                <h5 style="color:var(--text-primary); font-weight:700;">No achievements yet</h5>
                <p style="font-size:.85rem; margin-bottom:1rem;">Submit your first achievement to earn points and climb the leaderboard.</p>
                <a href="<?= $base_url ?>/achievements/add.php" class="btn btn-primary"><i class="fa-solid fa-plus me-1"></i> Submit Achievement</a>
            </div>
            <?php else: ?>
            <?php foreach($recent as $ach): ?>
            <div class="ach-item">
                <div class="ach-icon"><i class="fa-solid <?= $ach['status']==='Approved' ? 'fa-star' : 'fa-medal' ?>"></i></div>
                <div class="ach-info">
                    <div class="ach-title"><?= htmlspecialchars($ach['title']) ?></div>
                    <div class="ach-sub"><?= htmlspecialchars($ach['category']) ?> &bull; <?= date('d M Y', strtotime($ach['achievement_date'])) ?></div>
                    <?php if ($ach['status'] === 'Approved' && !empty($ach['approved_by_name'])): ?>
                        <div style="font-size:.7rem; color:#059669; margin-top:.15rem;"><i class="fa-solid fa-circle-check me-1"></i>Approved by <strong><?= htmlspecialchars($ach['approved_by_name']) ?></strong></div>
                    <?php elseif ($ach['status'] === 'Verified' && !empty($ach['verified_by_name'])): ?>
                        <div style="font-size:.7rem; color:#1d4ed8; margin-top:.15rem;"><i class="fa-solid fa-check me-1"></i>Verified by <strong><?= htmlspecialchars($ach['verified_by_name']) ?></strong></div>
                    <?php endif; ?>
                </div>
                <div style="display:flex; flex-direction:column; align-items:flex-end; gap:.4rem;">
                    <span class="ach-status <?= $ach['status'] ?>"><?= $ach['status'] ?></span>
                    <?php if ($ach['points_awarded'] > 0): ?>
                    <span style="font-size:.75rem; font-weight:800; color:#4338ca;">+<?= $ach['points_awarded'] ?> pts</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Sidebar (Events & Notifs) -->
    <div style="display:flex; flex-direction:column; gap:1.5rem;">
        
        <!-- Upcoming Events -->
        <div class="stu-card" style="animation-delay:.2s;">
            <div class="stu-card-hdr">
                <div class="stu-card-title"><i class="fa-solid fa-calendar-days" style="color:#10b981;"></i> Upcoming Events</div>
                <a href="<?= $base_url ?>/student/events.php" style="font-size:.75rem; font-weight:700; color:#10b981; text-decoration:none;">More &rarr;</a>
            </div>
            <div class="stu-card-body" style="padding:.5rem 1.5rem;">
                <?php if (empty($upcomingEvents)): ?>
                    <p style="text-align:center; color:var(--text-muted); padding:1.5rem 0; font-size:.82rem;">No upcoming events.</p>
                <?php else: ?>
                <?php foreach($upcomingEvents as $ev): ?>
                <div class="evt-widget-item">
                    <div class="evt-cal">
                        <div class="d"><?= date('d', strtotime($ev['event_date'])) ?></div>
                        <div class="m"><?= date('M', strtotime($ev['event_date'])) ?></div>
                    </div>
                    <div class="evt-details">
                        <div class="evt-title"><?= htmlspecialchars($ev['title']) ?></div>
                        <div class="evt-meta"><i class="fa-solid fa-location-dot me-1"></i><?= htmlspecialchars($ev['venue'] ?? 'TBD') ?></div>
                        <?php if ($ev['is_registered']): ?>
                        <span style="display:inline-block; margin-top:.3rem; background:#dcfce7; color:#166534; padding:.15rem .5rem; border-radius:20px; font-size:.65rem; font-weight:700;"><i class="fa-solid fa-check me-1"></i>Registered</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<!-- GRID: Charts -->
<div class="dash-grid-2">
    <div class="stu-card" style="animation-delay:.3s;">
        <div class="stu-card-hdr">
            <div class="stu-card-title"><i class="fa-solid fa-chart-line" style="color:#6366f1;"></i> Points History</div>
            <span style="font-size:.75rem; color:var(--text-muted);">Last 6 Months</span>
        </div>
        <div class="stu-card-body">
            <canvas id="pointsChart" height="220"></canvas>
        </div>
    </div>
    
    <div class="stu-card" style="animation-delay:.35s;">
        <div class="stu-card-hdr">
            <div class="stu-card-title"><i class="fa-solid fa-chart-pie" style="color:#f43f5e;"></i> Achievement Categories</div>
        </div>
        <div class="stu-card-body">
            <canvas id="categoryChart" height="220"></canvas>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Points Line Chart
    const ptsCtx = document.getElementById('pointsChart');
    if (ptsCtx) {
        new Chart(ptsCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($monthLabels ?: ['No Data']) ?>,
                datasets: [{
                    label: 'Points Earned',
                    data: <?= json_encode($monthPts ?: [0]) ?>,
                    borderColor: '#6366f1',
                    backgroundColor: 'rgba(99,102,241,0.1)',
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: '#6366f1',
                    pointRadius: 5,
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 10 }, grid: { color: 'rgba(0,0,0,.04)' } }, x: { grid: { display: false } } }
            }
        });
    }

    // Category Doughnut Chart
    const catCtx = document.getElementById('categoryChart');
    if (catCtx) {
        new Chart(catCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($catLabels ?: ['No Data']) ?>,
                datasets: [{
                    data: <?= json_encode($catCounts ?: [1]) ?>,
                    backgroundColor: ['#6366f1','#10b981','#f59e0b','#f43f5e','#8b5cf6','#14b8a6','#3b82f6'],
                    borderWidth: 2, borderColor: 'var(--card-bg)'
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'right', labels: { font: { size: 11 } } } },
                cutout: '70%'
            }
        });
    }
});
</script>
