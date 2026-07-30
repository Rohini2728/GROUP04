<?php
// includes/dashboards/admin_dashboard.php - Admin Dashboard Component
$db = getDB();

// 1. Total System Statistics
$total_students     = $db->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
$total_faculty      = $db->query("SELECT COUNT(*) FROM users WHERE role = 'faculty'")->fetchColumn();
$total_depts        = $db->query("SELECT COUNT(*) FROM departments WHERE status = 'active'")->fetchColumn();
$total_achievements = $db->query("SELECT COUNT(*) FROM achievements")->fetchColumn();
$total_pending      = $db->query("SELECT COUNT(*) FROM achievements WHERE status = 'Pending'")->fetchColumn();
$total_verified     = $db->query("SELECT COUNT(*) FROM achievements WHERE status = 'Verified'")->fetchColumn();
$total_approved     = $db->query("SELECT COUNT(*) FROM achievements WHERE status = 'Approved'")->fetchColumn();

// 2a. Pending Verification Queue
$stmt = $db->query("SELECT a.*, u.name as student_name, d.dept_code, sp.roll_number 
    FROM achievements a 
    JOIN users u ON a.student_id = u.id 
    LEFT JOIN departments d ON a.department_id = d.id 
    LEFT JOIN student_profiles sp ON u.id = sp.user_id 
    WHERE a.status = 'Pending' 
    ORDER BY a.created_at DESC");
$pending_verification = $stmt->fetchAll();

// 2b. Final Admin Approval Queue
$stmt = $db->query("SELECT a.*, u.name as student_name, d.dept_code, sp.roll_number,
    fac.name as verified_by_name
    FROM achievements a 
    JOIN users u ON a.student_id = u.id 
    LEFT JOIN departments d ON a.department_id = d.id 
    LEFT JOIN student_profiles sp ON u.id = sp.user_id 
    LEFT JOIN users fac ON a.verified_by = fac.id
    WHERE a.status = 'Verified' 
    ORDER BY a.updated_at ASC");
$pending_approval = $stmt->fetchAll();

// 3. Category Breakdown for Chart
$stmt = $db->query("SELECT category, COUNT(*) as cnt FROM achievements GROUP BY category");
$chart_data = $stmt->fetchAll();
$categories = [];
$cat_counts = [];
foreach ($chart_data as $c) {
    $categories[] = $c['category'];
    $cat_counts[]  = (int)$c['cnt'];
}
?>

<!-- Stat Cards Grid — All clickable -->
<div class="stats-grid">
    <a href="<?= $base_url ?>/students/index.php" class="stat-card" style="text-decoration:none; cursor:pointer; transition:transform .15s,box-shadow .15s;" onmouseover="this.style.transform='translateY(-4px)';this.style.boxShadow='0 8px 30px rgba(79,70,229,.18)';" onmouseout="this.style.transform='';this.style.boxShadow='';">
        <div class="stat-icon primary"><i class="fa-solid fa-user-graduate"></i></div>
        <div class="stat-info">
            <h3><?= (int)$total_students ?></h3>
            <p>Total Students</p>
        </div>
    </a>
    <a href="<?= $base_url ?>/faculty/index.php" class="stat-card" style="text-decoration:none; cursor:pointer; transition:transform .15s,box-shadow .15s;" onmouseover="this.style.transform='translateY(-4px)';this.style.boxShadow='0 8px 30px rgba(16,185,129,.18)';" onmouseout="this.style.transform='';this.style.boxShadow='';">
        <div class="stat-icon info"><i class="fa-solid fa-chalkboard-user"></i></div>
        <div class="stat-info">
            <h3><?= (int)$total_faculty ?></h3>
            <p>Faculty Members</p>
        </div>
    </a>
    <a href="<?= $base_url ?>/departments/index.php" class="stat-card" style="text-decoration:none; cursor:pointer; transition:transform .15s,box-shadow .15s;" onmouseover="this.style.transform='translateY(-4px)';this.style.boxShadow='0 8px 30px rgba(16,185,129,.18)';" onmouseout="this.style.transform='';this.style.boxShadow='';">
        <div class="stat-icon success"><i class="fa-solid fa-building-columns"></i></div>
        <div class="stat-info">
            <h3><?= (int)$total_depts ?></h3>
            <p>Active Departments</p>
        </div>
    </a>
    <a href="<?= $base_url ?>/achievements/index.php" class="stat-card" style="text-decoration:none; cursor:pointer; transition:transform .15s,box-shadow .15s;" onmouseover="this.style.transform='translateY(-4px)';this.style.boxShadow='0 8px 30px rgba(239,68,68,.18)';" onmouseout="this.style.transform='';this.style.boxShadow='';">
        <div class="stat-icon danger"><i class="fa-solid fa-award"></i></div>
        <div class="stat-info">
            <h3><?= (int)$total_achievements ?></h3>
            <p>Total Achievements</p>
        </div>
    </a>
</div>

<!-- Secondary Achievement Status Cards -->
<div class="stats-grid" style="margin-top:0; margin-bottom:1.5rem;">
    <a href="<?= $base_url ?>/achievements/index.php?status=Pending" class="stat-card" style="text-decoration:none; cursor:pointer; border-left:4px solid #f59e0b; transition:transform .15s;" onmouseover="this.style.transform='translateY(-4px)';" onmouseout="this.style.transform='';">
        <div class="stat-icon warning"><i class="fa-solid fa-hourglass-half"></i></div>
        <div class="stat-info">
            <h3><?= (int)$total_pending ?></h3>
            <p>Pending Verification</p>
        </div>
    </a>
    <a href="<?= $base_url ?>/achievements/index.php?status=Verified" class="stat-card" style="text-decoration:none; cursor:pointer; border-left:4px solid #3b82f6; transition:transform .15s;" onmouseover="this.style.transform='translateY(-4px)';" onmouseout="this.style.transform='';">
        <div class="stat-icon info"><i class="fa-solid fa-check-double"></i></div>
        <div class="stat-info">
            <h3><?= (int)$total_verified ?></h3>
            <p>Faculty Verified</p>
        </div>
    </a>
    <a href="<?= $base_url ?>/achievements/index.php?status=Approved" class="stat-card" style="text-decoration:none; cursor:pointer; border-left:4px solid #10b981; transition:transform .15s;" onmouseover="this.style.transform='translateY(-4px)';" onmouseout="this.style.transform='';">
        <div class="stat-icon success"><i class="fa-solid fa-circle-check"></i></div>
        <div class="stat-info">
            <h3><?= (int)$total_approved ?></h3>
            <p>Admin Approved</p>
        </div>
    </a>
    <a href="<?= $base_url ?>/achievements/index.php?status=Rejected" class="stat-card" style="text-decoration:none; cursor:pointer; border-left:4px solid #ef4444; transition:transform .15s;" onmouseover="this.style.transform='translateY(-4px)';" onmouseout="this.style.transform='';">
        <div class="stat-icon danger"><i class="fa-solid fa-circle-xmark"></i></div>
        <div class="stat-info">
            <h3><?= (int)$db->query("SELECT COUNT(*) FROM achievements WHERE status='Rejected'")->fetchColumn() ?></h3>
            <p>Rejected</p>
        </div>
    </a>
</div>

<?php
// Fetch 5 most recently added non-admin users
$recent_users = $db->query("
    SELECT u.id, u.name, u.email, u.role, u.status, u.created_at, d.dept_code,
        COALESCE(fp.designation, sp.class_name) as extra_info,
        COALESCE(fp.employee_id, sp.roll_number) as identifier
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN faculty_profiles fp ON u.id = fp.user_id AND u.role='faculty'
    LEFT JOIN student_profiles sp ON u.id = sp.user_id  AND u.role='student'
    WHERE u.role != 'admin'
    ORDER BY u.created_at DESC
    LIMIT 5
")->fetchAll();
?>

<!-- Quick Actions + Recent Users (2-column layout) -->
<div style="display:grid; grid-template-columns:1fr 1.6fr; gap:1.25rem; margin-bottom:1.5rem;">

    <!-- Quick Actions Card -->
    <div class="card" style="margin-bottom:0;">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-bolt" style="color:#f59e0b;"></i> Quick Actions</div>
        </div>
        <div class="card-body" style="display:flex; flex-direction:column; gap:0.65rem;">
            <a href="<?= $base_url ?>/users/create.php" class="btn btn-primary" style="text-align:center; padding:0.7rem;">
                <i class="fa-solid fa-user-plus me-2"></i> Add New User (Faculty / Student)
            </a>
            <a href="<?= $base_url ?>/users/index.php" class="btn btn-secondary" style="text-align:center; padding:0.7rem;">
                <i class="fa-solid fa-users-gear me-2"></i> Manage All Users
            </a>
            <a href="<?= $base_url ?>/users/create.php?role=faculty" class="btn btn-secondary" style="text-align:center; padding:0.7rem; background:rgba(16,185,129,.1); color:#059669; border:1px solid rgba(16,185,129,.25);">
                <i class="fa-solid fa-chalkboard-user me-2"></i> Add Faculty Account
            </a>
            <a href="<?= $base_url ?>/users/create.php?role=student" class="btn btn-secondary" style="text-align:center; padding:0.7rem; background:rgba(99,102,241,.1); color:#4f46e5; border:1px solid rgba(99,102,241,.25);">
                <i class="fa-solid fa-user-graduate me-2"></i> Add Student Account
            </a>
        </div>
    </div>

    <!-- Recently Added Users Card -->
    <div class="card" style="margin-bottom:0;">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-user-clock" style="color:var(--primary);"></i> Recently Added Users</div>
            <a href="<?= $base_url ?>/users/index.php" class="btn btn-sm btn-secondary">View All</a>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($recent_users)): ?>
                <div style="padding:1.5rem; text-align:center; color:var(--text-muted); font-size:0.85rem;">No users added yet.</div>
            <?php else: ?>
            <table class="custom-table" style="margin:0;">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Role</th>
                        <th>Identifier</th>
                        <th>Status</th>
                        <th>Added</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_users as $ru):
                        $palette = ['#6366f1','#10b981','#f59e0b','#ec4899','#06b6d4'];
                        $ci = abs(crc32($ru['name'])) % count($palette);
                    ?>
                    <tr>
                        <td>
                            <div style="display:flex; align-items:center; gap:0.55rem;">
                                <div style="width:32px; height:32px; border-radius:50%; background:<?= $palette[$ci] ?>22; color:<?= $palette[$ci] ?>; display:grid; place-items:center; font-weight:700; font-size:0.85rem; flex-shrink:0;">
                                    <?= strtoupper(substr($ru['name'],0,1)) ?>
                                </div>
                                <div>
                                    <div style="font-weight:600; font-size:0.83rem;"><?= htmlspecialchars($ru['name']) ?></div>
                                    <div style="font-size:0.72rem; color:var(--text-muted);"><?= htmlspecialchars($ru['dept_code'] ?? '—') ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php if ($ru['role'] === 'faculty'): ?>
                                <span style="background:rgba(16,185,129,.12); color:#059669; padding:2px 8px; border-radius:20px; font-size:0.72rem; font-weight:700;">Faculty</span>
                            <?php else: ?>
                                <span style="background:rgba(99,102,241,.12); color:#4f46e5; padding:2px 8px; border-radius:20px; font-size:0.72rem; font-weight:700;">Student</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size:0.78rem; font-family:monospace; color:var(--text-secondary);"><?= htmlspecialchars($ru['identifier'] ?? '—') ?></td>
                        <td>
                            <span style="display:inline-block; width:7px; height:7px; border-radius:50%; background:<?= $ru['status']==='active' ? '#22c55e' : '#94a3b8' ?>; margin-right:4px;"></span>
                            <span style="font-size:0.78rem;"><?= ucfirst($ru['status']) ?></span>
                        </td>
                        <td style="font-size:0.75rem; color:var(--text-muted);"><?= date('d M Y', strtotime($ru['created_at'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Pending Faculty Verification Queue -->
<div style="margin-bottom: 1.5rem;">
    <div class="card" style="margin-bottom:0;">
        <div class="card-header">
            <div class="card-title">
                <i class="fa-solid fa-hourglass-half" style="color:#f59e0b;"></i> Pending Faculty Verification
            </div>
            <a href="<?= $base_url ?>/achievements/index.php?status=Pending" class="badge badge-pending" style="text-decoration:none;"><?= count($pending_verification) ?> Items</a>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($pending_verification)): ?>
                <div style="padding:2rem; text-align:center; color:var(--text-muted);">
                    <i class="fa-solid fa-circle-check" style="font-size:2rem; color:var(--success); margin-bottom:0.5rem;"></i>
                    <p>No achievements pending faculty verification.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="custom-table">
                        <thead>
                            <tr>
                                <th>Student & Dept</th>
                                <th>Achievement</th>
                                <th>Est. Points</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_verification as $item): 
                                $est_points = calculateAchievementPoints($item['category'], $item['event_level']);
                            ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($item['student_name']) ?></strong>
                                        <div style="font-size:0.78rem; color:var(--text-muted);"><?= htmlspecialchars($item['dept_code'] ?? 'N/A') ?> &bull; <?= htmlspecialchars($item['roll_number'] ?? '') ?></div>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($item['title']) ?></strong>
                                        <div style="font-size:0.78rem; color:var(--text-muted);"><?= htmlspecialchars($item['category']) ?> · <?= htmlspecialchars($item['event_level']) ?></div>
                                    </td>
                                    <td>
                                        <span style="background:#fef3c7; color:#92400e; border-radius:999px; padding:0.2rem 0.6rem; font-size:0.78rem; font-weight:700;">
                                            ⭐ <?= $est_points ?> pts
                                        </span>
                                    </td>
                                    <td>
                                        <a href="<?= $base_url ?>/achievements/view.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-warning" style="color:#fff;">
                                            <i class="fa-solid fa-eye me-1"></i> Review
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Category Analytics Chart -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <i class="fa-solid fa-chart-pie" style="color:var(--info);"></i> Achievement Category Analytics
        </div>
    </div>
    <div class="card-body" style="display:flex; align-items:center; gap:2rem; flex-wrap:wrap;">
        <canvas id="categoryChart" style="max-height:220px; max-width:300px;"></canvas>
        <div style="flex:1; min-width:200px;">
            <table style="width:100%; border-collapse:collapse; font-size:0.875rem;">
                <thead>
                    <tr style="border-bottom:2px solid var(--border-color);">
                        <th style="text-align:left; padding:0.4rem 0; color:var(--text-muted); font-weight:600;">Category</th>
                        <th style="text-align:right; padding:0.4rem 0; color:var(--text-muted); font-weight:600;">Count</th>
                        <th style="text-align:right; padding:0.4rem 0; color:var(--text-muted); font-weight:600;">Base Pts</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $catColors = ['#4f46e5','#10b981','#f59e0b','#3b82f6','#ec4899','#8b5cf6','#6b7280'];
                    $catIdx = 0;
                    foreach ($chart_data as $cd):
                        $basePts = getCategoryPoints()[$cd['category']] ?? 10;
                    ?>
                    <tr style="border-bottom:1px solid var(--border-color);">
                        <td style="padding:0.45rem 0;">
                            <span style="display:inline-block; width:10px; height:10px; border-radius:2px; background:<?= $catColors[$catIdx % count($catColors)] ?>; margin-right:6px;"></span>
                            <?= htmlspecialchars($cd['category']) ?>
                        </td>
                        <td style="text-align:right; padding:0.45rem 0; font-weight:600;"><?= $cd['cnt'] ?></td>
                        <td style="text-align:right; padding:0.45rem 0; color:#7c3aed; font-weight:700;"><?= $basePts ?></td>
                    </tr>
                    <?php $catIdx++; endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('categoryChart').getContext('2d');
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($categories) ?>,
            datasets: [{
                data: <?= json_encode($cat_counts) ?>,
                backgroundColor: ['#4f46e5', '#10b981', '#f59e0b', '#3b82f6', '#ec4899', '#8b5cf6', '#6b7280'],
                borderWidth: 2,
                borderColor: '#fff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            cutout: '65%'
        }
    });
});
</script>
