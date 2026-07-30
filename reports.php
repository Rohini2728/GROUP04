<?php
// faculty/reports.php - Department Achievement Reports
$page_title = "Reports & Analytics";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_login();
require_role('faculty');

$faculty_id = $_SESSION['user_id'];
$db = getDB();
$base_url = get_base_url();

$fStmt = $db->prepare("SELECT u.*, d.dept_name, d.dept_code FROM users u LEFT JOIN departments d ON u.department_id=d.id WHERE u.id=?");
$fStmt->execute([$faculty_id]);
$faculty = $fStmt->fetch();
$dept_id = $faculty['department_id'] ?? null;

// Date range filter
$from = $_GET['from'] ?? date('Y-01-01');
$to   = $_GET['to']   ?? date('Y-12-31');

$deptCond = $dept_id ? 'AND (a.department_id=? OR a.department_id IS NULL)' : '';
$baseParams = $dept_id ? [$from, $to, $dept_id] : [$from, $to];

// Summary stats
$sumStmt = $db->prepare("SELECT
    COUNT(*) as total,
    SUM(CASE WHEN status='Pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status='Verified' THEN 1 ELSE 0 END) as verified,
    SUM(CASE WHEN status='Approved' THEN 1 ELSE 0 END) as approved,
    SUM(CASE WHEN status='Rejected' THEN 1 ELSE 0 END) as rejected,
    COALESCE(SUM(points_awarded),0) as total_points,
    COUNT(DISTINCT student_id) as unique_students
    FROM achievements a WHERE DATE(a.created_at) BETWEEN ? AND ? $deptCond");
$sumStmt->execute($baseParams);
$summary = $sumStmt->fetch();

// Category breakdown
$catStmt = $db->prepare("SELECT category, COUNT(*) as c, COALESCE(SUM(points_awarded),0) as pts FROM achievements a WHERE DATE(a.created_at) BETWEEN ? AND ? $deptCond GROUP BY category ORDER BY c DESC");
$catStmt->execute($baseParams);
$catBreakdown = $catStmt->fetchAll();

// Monthly trend
$mthStmt = $db->prepare("SELECT DATE_FORMAT(a.created_at,'%Y-%m') as ym, DATE_FORMAT(a.created_at,'%b %Y') as label, COUNT(*) as c FROM achievements a WHERE DATE(a.created_at) BETWEEN ? AND ? $deptCond GROUP BY ym ORDER BY ym");
$mthStmt->execute($baseParams);
$monthly = $mthStmt->fetchAll();

// Level breakdown
$lvlStmt = $db->prepare("SELECT event_level, COUNT(*) as c FROM achievements a WHERE DATE(a.created_at) BETWEEN ? AND ? $deptCond GROUP BY event_level ORDER BY c DESC");
$lvlStmt->execute($baseParams);
$levels = $lvlStmt->fetchAll();

// Top students
$topStmt = $db->prepare("SELECT u.name, sp.roll_number, COUNT(a.id) as ach_count, COALESCE(SUM(a.points_awarded),0) as pts FROM achievements a JOIN users u ON a.student_id=u.id LEFT JOIN student_profiles sp ON sp.user_id=u.id WHERE DATE(a.created_at) BETWEEN ? AND ? AND a.status IN ('Verified','Approved') $deptCond GROUP BY u.id ORDER BY pts DESC LIMIT 10");
$topStmt->execute($baseParams);
$topStudents = $topStmt->fetchAll();

// All achievements for export
$allStmt = $db->prepare("SELECT a.*, u.name as sname, sp.roll_number, d.dept_name FROM achievements a JOIN users u ON a.student_id=u.id LEFT JOIN student_profiles sp ON sp.user_id=u.id LEFT JOIN departments d ON a.department_id=d.id WHERE DATE(a.created_at) BETWEEN ? AND ? $deptCond ORDER BY a.created_at DESC");
$allStmt->execute($baseParams);
$allAchievements = $allStmt->fetchAll();

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment;filename="achievements_report_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['#','Student','Roll No.','Title','Category','Event','Level','Date','Status','Points']);
    foreach ($allAchievements as $i => $a) {
        fputcsv($out, [$i+1,$a['sname'],$a['roll_number']??'N/A',$a['title'],$a['category'],$a['event_name'],$a['event_level'],$a['achievement_date'],$a['status'],$a['points_awarded']]);
    }
    fclose($out); exit;
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">

<div class="page-header" style="margin-bottom:1.5rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem;">
    <div>
        <h1 class="page-title">Reports &amp; Analytics</h1>
        <p style="color:var(--text-muted);margin:0;font-size:.88rem;"><?= htmlspecialchars($faculty['dept_name'] ?? 'Department') ?> — Achievement Analysis</p>
    </div>
    <div style="display:flex;gap:.6rem;">
        <a href="?from=<?= $from ?>&to=<?= $to ?>&export=csv" class="btn btn-secondary"><i class="fa-solid fa-file-csv me-1"></i> Export CSV</a>
        <button onclick="window.print()" class="btn btn-primary"><i class="fa-solid fa-print me-1"></i> Print Report</button>
    </div>
</div>

<!-- Date Filter -->
<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-body" style="padding:.85rem 1.25rem;">
        <form method="GET" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;">
            <div style="display:flex;align-items:center;gap:.5rem;">
                <label style="font-size:.85rem;font-weight:600;white-space:nowrap;">From:</label>
                <input type="date" name="from" class="form-control" value="<?= $from ?>" style="max-width:160px;">
            </div>
            <div style="display:flex;align-items:center;gap:.5rem;">
                <label style="font-size:.85rem;font-weight:600;white-space:nowrap;">To:</label>
                <input type="date" name="to" class="form-control" value="<?= $to ?>" style="max-width:160px;">
            </div>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass me-1"></i>Generate Report</button>
            <a href="reports.php" class="btn btn-secondary">This Year</a>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem;margin-bottom:1.25rem;">
    <?php $summaryCards = [
        ['label'=>'Total Submissions','val'=>$summary['total'],'color'=>'#6366f1','icon'=>'fa-list-check'],
        ['label'=>'Unique Students','val'=>$summary['unique_students'],'color'=>'#10b981','icon'=>'fa-users'],
        ['label'=>'Verified','val'=>$summary['verified'],'color'=>'#3b82f6','icon'=>'fa-user-check'],
        ['label'=>'Admin Approved','val'=>$summary['approved'],'color'=>'#059669','icon'=>'fa-circle-check'],
        ['label'=>'Rejected','val'=>$summary['rejected'],'color'=>'#ef4444','icon'=>'fa-xmark'],
        ['label'=>'Total Points','val'=>number_format($summary['total_points']),'color'=>'#f59e0b','icon'=>'fa-star'],
    ]; ?>
    <?php foreach($summaryCards as $sc): ?>
    <div style="background:var(--card-bg);border:1px solid var(--border);border-radius:12px;padding:1rem 1.25rem;text-align:center;">
        <i class="fa-solid <?= $sc['icon'] ?>" style="font-size:1.6rem;color:<?= $sc['color'] ?>;margin-bottom:.4rem;display:block;"></i>
        <div style="font-size:1.5rem;font-weight:800;color:<?= $sc['color'] ?>;"><?= $sc['val'] ?></div>
        <div style="font-size:.73rem;color:var(--text-muted);"><?= $sc['label'] ?></div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Charts Row -->
<div style="display:grid;grid-template-columns:2fr 1fr;gap:1.25rem;margin-bottom:1.25rem;">
    <div class="card">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-chart-line" style="color:#6366f1;"></i> Monthly Trend</div></div>
        <div class="card-body" style="padding:1rem;"><canvas id="monthChart" height="180"></canvas></div>
    </div>
    <div class="card">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-chart-pie" style="color:#f59e0b;"></i> By Level</div></div>
        <div class="card-body" style="padding:1rem;"><canvas id="levelChart" height="180"></canvas></div>
    </div>
</div>

<!-- Category & Top Students -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.25rem;">
    <div class="card">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-tags" style="color:#10b981;"></i> Category Breakdown</div></div>
        <div class="card-body" style="padding:0;">
            <table class="table table-sm" style="margin:0;">
                <thead><tr><th style="padding:.6rem 1rem;">Category</th><th>Count</th><th>Points</th></tr></thead>
                <tbody>
                <?php foreach($catBreakdown as $c): ?>
                <tr>
                    <td style="padding:.55rem 1rem;"><?= htmlspecialchars($c['category']) ?></td>
                    <td><strong><?= $c['c'] ?></strong></td>
                    <td style="color:#6366f1;font-weight:700;"><?= number_format($c['pts']) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-ranking-star" style="color:#f59e0b;"></i> Top Students</div></div>
        <div class="card-body" style="padding:0;">
            <table class="table table-sm" style="margin:0;">
                <thead><tr><th style="padding:.6rem 1rem;">#</th><th>Student</th><th>Points</th></tr></thead>
                <tbody>
                <?php foreach($topStudents as $i=>$s): ?>
                <tr>
                    <td style="padding:.55rem 1rem;font-weight:700;"><?= $i+1 ?></td>
                    <td><strong><?= htmlspecialchars($s['name']) ?></strong><br><code style="font-size:.72rem;"><?= $s['roll_number']??'N/A' ?></code></td>
                    <td style="color:#6366f1;font-weight:800;"><?= number_format($s['pts']) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Full Table (print-friendly) -->
<div class="card" id="printSection">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-table" style="color:#6366f1;"></i> Full Achievement List</div>
        <span style="font-size:.78rem;color:var(--text-muted);"><?= date('d M Y', strtotime($from)) ?> — <?= date('d M Y', strtotime($to)) ?></span>
    </div>
    <div class="card-body" style="padding:0;">
        <div class="table-responsive">
            <table id="reportTable" class="table table-hover table-sm" style="width:100%;margin:0;">
                <thead style="background:var(--sidebar-bg);">
                    <tr><th style="padding:.7rem 1rem;">#</th><th>Student</th><th>Achievement</th><th>Category</th><th>Level</th><th>Date</th><th>Status</th><th>Points</th></tr>
                </thead>
                <tbody>
                <?php foreach($allAchievements as $i=>$a): ?>
                <tr>
                    <td style="padding:.6rem 1rem;"><?= $i+1 ?></td>
                    <td><?= htmlspecialchars($a['sname']) ?><br><code style="font-size:.7rem;"><?= $a['roll_number']??'N/A' ?></code></td>
                    <td><?= htmlspecialchars(substr($a['title'],0,40)) ?>...</td>
                    <td style="font-size:.78rem;"><?= $a['category'] ?></td>
                    <td style="font-size:.78rem;"><?= $a['event_level'] ?></td>
                    <td style="font-size:.78rem;"><?= date('d M Y',strtotime($a['achievement_date'])) ?></td>
                    <td><span style="padding:.2rem .6rem;border-radius:12px;font-size:.7rem;font-weight:700;background:<?= $a['status']==='Approved'?'#dcfce7':($a['status']==='Verified'?'#dbeafe':($a['status']==='Rejected'?'#fee2e2':'#fff7ed')) ?>;color:<?= $a['status']==='Approved'?'#166534':($a['status']==='Verified'?'#1e40af':($a['status']==='Rejected'?'#9f1239':'#c2410c')) ?>"><?= $a['status'] ?></span></td>
                    <td style="font-weight:700;color:#6366f1;"><?= $a['points_awarded'] ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('reportTable')) new DataTable('#reportTable', { pageLength:20, order:[[5,'desc']] });
    // Monthly chart
    new Chart(document.getElementById('monthChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode(array_column($monthly,'label')) ?>,
            datasets: [{ label:'Submissions', data:<?= json_encode(array_column($monthly,'c')) ?>, borderColor:'#6366f1', backgroundColor:'rgba(99,102,241,.08)', tension:0.4, fill:true, pointRadius:4, pointBackgroundColor:'#6366f1' }]
        },
        options: { responsive:true, plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true,ticks:{stepSize:1}}} }
    });
    // Level pie
    new Chart(document.getElementById('levelChart'), {
        type: 'doughnut',
        data: {
            labels: <?= json_encode(array_column($levels,'event_level')) ?>,
            datasets: [{ data:<?= json_encode(array_column($levels,'c')) ?>, backgroundColor:['rgba(139,92,246,.8)','rgba(59,130,246,.8)','rgba(16,185,129,.8)','rgba(245,158,11,.8)'], borderWidth:0 }]
        },
        options: { responsive:true, plugins:{legend:{position:'bottom',labels:{font:{size:11}}}} }
    });
});
</script>
<style>@media print { .sidebar,.main-content .navbar,button,.page-header form,.card-header a { display:none!important; } .main-content { margin:0!important; } }</style>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
