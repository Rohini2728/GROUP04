<?php
// faculty/rankings.php - Department Student Rankings
$page_title = "Student Rankings";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_login();
require_role('faculty');

$faculty_id = $_SESSION['user_id'];
$db = getDB();
$base_url = get_base_url();

// Backfill points_awarded for approved achievements with 0 or NULL points
try {
    $backfill = $db->query("SELECT id, category, event_level FROM achievements WHERE status='Approved' AND (points_awarded IS NULL OR points_awarded = 0)");
    $toFix = $backfill->fetchAll();
    if (!empty($toFix)) {
        $fixStmt = $db->prepare("UPDATE achievements SET points_awarded = ? WHERE id = ?");
        foreach ($toFix as $fix) {
            $pts = calculateAchievementPoints($fix['category'], $fix['event_level']);
            $fixStmt->execute([$pts, $fix['id']]);
        }
    }
} catch (Exception $e) { /* silent */ }

$fStmt = $db->prepare("SELECT department_id FROM users WHERE id=?");
$fStmt->execute([$faculty_id]);
$dept_id = $fStmt->fetchColumn();

$filter_class = trim($_GET['class'] ?? '');
$filter_sem   = (int)($_GET['semester'] ?? 0);

// Build student rankings
$where = ['u.role = "student"', 'u.status = "active"'];
$params = [];
if ($dept_id) { $where[] = 'u.department_id = ?'; $params[] = $dept_id; }
if ($filter_class) { $where[] = 'sp.class_name=?'; $params[] = $filter_class; }
if ($filter_sem)   { $where[] = 'sp.semester=?'; $params[] = $filter_sem; }

$wc = implode(' AND ', $where);
$stmt = $db->prepare("SELECT u.id, u.name, u.email, sp.roll_number, sp.class_name, sp.semester, sp.cgpa,
    COUNT(a.id) as total_achievements,
    SUM(CASE WHEN a.status = 'Approved' THEN 1 ELSE 0 END) as approved_count,
    COALESCE(SUM(CASE WHEN a.status = 'Approved' THEN a.points_awarded ELSE 0 END), 0) as total_points
    FROM users u
    LEFT JOIN student_profiles sp ON sp.user_id = u.id
    LEFT JOIN achievements a ON a.student_id = u.id
    WHERE $wc
    GROUP BY u.id
    ORDER BY total_points DESC, approved_count DESC, u.name ASC");
$stmt->execute($params);
$students = $stmt->fetchAll();

// Chart data
$top10 = array_slice($students, 0, 10);
$chartLabels = array_column($top10, 'name');
$chartPoints = array_column($top10, 'total_points');

// Classes for filter
$classStmt = $db->prepare("SELECT DISTINCT sp.class_name FROM student_profiles sp JOIN users u ON sp.user_id=u.id WHERE u.department_id=? AND sp.class_name IS NOT NULL");
$classStmt->execute([$dept_id ?? 0]);
$classes = $classStmt->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">

<style>
.rank-badge{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:.85rem;flex-shrink:0;}
.rank-badge.gold{background:linear-gradient(135deg,#f59e0b,#fbbf24);color:#fff;box-shadow:0 2px 8px rgba(245,158,11,.4);}
.rank-badge.silver{background:linear-gradient(135deg,#94a3b8,#cbd5e1);color:#fff;}
.rank-badge.bronze{background:linear-gradient(135deg,#d97706,#b45309);color:#fff;}
.rank-badge.normal{background:var(--sidebar-bg);color:var(--text-secondary);}
.pts-bar-wrap{background:var(--border);border-radius:4px;height:6px;min-width:80px;}
.pts-bar{height:6px;border-radius:4px;background:linear-gradient(90deg,#6366f1,#8b5cf6);transition:width .5s;}
</style>

<div class="page-header" style="margin-bottom:1.5rem;">
    <div>
        <h1 class="page-title">Student Rankings & Points</h1>
        <p style="color:var(--text-muted);margin:0;font-size:.88rem;">Department leaderboard based on verified achievement points</p>
    </div>
</div>

<!-- Filter Bar -->
<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-body" style="padding:.85rem 1.25rem;">
        <form method="GET" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;">
            <?php if (!empty($classes)): ?>
            <select name="class" class="form-control" style="max-width:160px;">
                <option value="">All Classes</option>
                <?php foreach($classes as $cl): ?>
                <option value="<?= htmlspecialchars($cl) ?>" <?= $filter_class===$cl?'selected':'' ?>><?= htmlspecialchars($cl) ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <select name="semester" class="form-control" style="max-width:160px;">
                <option value="0">All Semesters</option>
                <?php for($s=1;$s<=8;$s++): ?>
                <option value="<?= $s ?>" <?= $filter_sem===$s?'selected':'' ?>>Semester <?= $s ?></option>
                <?php endfor; ?>
            </select>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter me-1"></i>Filter</button>
            <a href="rankings.php" class="btn btn-secondary"><i class="fa-solid fa-rotate me-1"></i>Reset</a>
        </form>
    </div>
</div>

<!-- Top 10 Chart -->
<?php if (!empty($top10)): ?>
<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-chart-bar" style="color:#6366f1;"></i> Top 10 — Points Leaderboard</div>
    </div>
    <div class="card-body" style="padding:1rem;">
        <canvas id="rankChart" height="120"></canvas>
    </div>
</div>
<?php endif; ?>

<!-- Rankings Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-ranking-star" style="color:#f59e0b;"></i> Department Rankings (<?= count($students) ?> students)</div>
        <a href="reports.php" class="btn btn-sm btn-secondary"><i class="fa-solid fa-file-export me-1"></i> Export</a>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($students)): ?>
            <div style="padding:3rem;text-align:center;color:var(--text-muted);">No students found.</div>
        <?php else: ?>
        <?php $maxPts = max(array_column($students,'total_points') ?: [1]); ?>
        <div class="table-responsive">
            <table id="rankTable" class="table table-hover" style="width:100%;margin:0;">
                <thead style="background:var(--sidebar-bg);">
                    <tr>
                        <th style="padding:.85rem 1rem;">Rank</th>
                        <th>Student</th>
                        <th>Roll No.</th>
                        <th>Class / Sem</th>
                        <th>Achievements</th>
                        <th>Points</th>
                        <th>CGPA</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($students as $i => $s): ?>
                <?php $rank = $i + 1; ?>
                <tr>
                    <td style="padding:.75rem 1rem;">
                        <div class="rank-badge <?= $rank===1?'gold':($rank===2?'silver':($rank===3?'bronze':'normal')) ?>">
                            <?= $rank <= 3 ? ($rank===1?'🥇':($rank===2?'🥈':'🥉')) : $rank ?>
                        </div>
                    </td>
                    <td>
                        <strong><?= htmlspecialchars($s['name']) ?></strong><br>
                        <small style="color:var(--text-muted);"><?= htmlspecialchars($s['email']) ?></small>
                    </td>
                    <td><code><?= htmlspecialchars($s['roll_number'] ?? 'N/A') ?></code></td>
                    <td><?= htmlspecialchars($s['class_name'] ?? '—') ?> / Sem <?= $s['semester'] ?></td>
                    <td>
                        <span style="font-weight:700;"><?= $s['approved_count'] ?></span>
                        <small style="color:var(--text-muted);">/ <?= $s['total_achievements'] ?> total</small>
                    </td>
                    <td>
                        <div style="display:flex;align-items:center;gap:.6rem;">
                            <span style="font-weight:800;color:#4f46e5;min-width:40px;"><?= number_format($s['total_points']) ?></span>
                            <div class="pts-bar-wrap" style="flex:1;">
                                <div class="pts-bar" style="width:<?= $maxPts>0?min(100,round($s['total_points']/$maxPts*100)):0 ?>%;"></div>
                            </div>
                        </div>
                    </td>
                    <td><span style="font-weight:700;<?= $s['cgpa']>=9?'color:#10b981':($s['cgpa']>=7.5?'color:#3b82f6':'') ?>"><?= number_format($s['cgpa'],2) ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('rankTable')) new DataTable('#rankTable', { pageLength:25, ordering:false });
    const ctx = document.getElementById('rankChart');
    if (ctx) {
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode(array_map(function($n){ return strlen($n)>15?substr($n,0,15).'…':$n; }, $chartLabels)) ?>,
                datasets: [{
                    label: 'Points',
                    data: <?= json_encode($chartPoints) ?>,
                    backgroundColor: ['rgba(245,158,11,.85)','rgba(203,213,225,.85)','rgba(180,83,9,.85)','rgba(99,102,241,.7)','rgba(99,102,241,.6)','rgba(99,102,241,.5)','rgba(99,102,241,.45)','rgba(99,102,241,.4)','rgba(99,102,241,.35)','rgba(99,102,241,.3)'],
                    borderRadius: 6,
                }]
            },
            options: { responsive:true, plugins:{ legend:{display:false} }, scales:{ y:{ beginAtZero:true } } }
        });
    }
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
