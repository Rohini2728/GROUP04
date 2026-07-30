<?php
// includes/sidebar.php - Navigation Sidebar Component
$role = $_SESSION['user_role'] ?? 'student';
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="brand-icon">
            <i class="fa-solid fa-graduation-cap"></i>
        </div>
        <div class="brand-text">
            <h2>AMS Portal</h2>
            <span>Achievement System</span>
        </div>
    </div>
    
    <div class="sidebar-menu">
        <div class="menu-category">Main Menu</div>
        
        <a href="<?= $base_url ?>/dashboard.php" class="menu-item <?= ($current_page == 'dashboard.php') ? 'active' : '' ?>">
            <i class="fa-solid fa-chart-pie"></i>
            <span>Dashboard</span>
        </a>

        <a href="<?= $base_url ?>/achievements/index.php" class="menu-item <?= ($current_dir == 'achievements') ? 'active' : '' ?>">
            <i class="fa-solid fa-award"></i>
            <span>Achievements</span>
        </a>

        <a href="<?= $base_url ?>/events/index.php" class="menu-item <?= ($current_dir == 'events') ? 'active' : '' ?>" <?= (strtolower($role) === 'student') ? 'style="display:none;"' : '' ?>>
            <i class="fa-solid fa-calendar-days"></i>
            <span>Event Calendar</span>
        </a>

        <a href="<?= $base_url ?>/grievances/index.php" class="menu-item <?= ($current_dir == 'grievances') ? 'active' : '' ?>">
            <i class="fa-solid fa-circle-question"></i>
            <span>Grievances</span>
        </a>

        <a href="<?= $base_url ?>/feedback/index.php" class="menu-item <?= ($current_dir == 'feedback') ? 'active' : '' ?>">
            <i class="fa-solid fa-comment-dots"></i>
            <span>Event Feedback</span>
        </a>

        <?php if (strtolower($role) === 'student'): ?>
            <div class="menu-category">Student Panel</div>
            
            <a href="<?= $base_url ?>/student/events.php" class="menu-item <?= ($current_dir == 'student' && $current_page == 'events.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-calendar-check"></i>
                <span>My Events</span>
            </a>
            
            <a href="<?= $base_url ?>/student/documents.php" class="menu-item <?= ($current_dir == 'student' && $current_page == 'documents.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-folder-open"></i>
                <span>My Documents</span>
            </a>

            <a href="<?= $base_url ?>/achievements/add.php" class="menu-item <?= ($current_page == 'add.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-circle-plus"></i>
                <span>Add Achievement</span>
            </a>
        <?php endif; ?>

        <?php if (strtolower($role) === 'faculty'): ?>
            <div class="menu-category">Faculty Panel</div>

            <a href="<?= $base_url ?>/faculty/verify.php" class="menu-item <?= ($current_dir == 'faculty' && $current_page == 'verify.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-clipboard-check"></i>
                <span>Verify Achievements</span>
                <?php
                // Pending count badge
                try {
                    $db_s = getDB();
                    $fDept = $db_s->prepare("SELECT department_id FROM users WHERE id=?");
                    $fDept->execute([$_SESSION['user_id']]);
                    $fDeptId = $fDept->fetchColumn();
                    $pCount = $db_s->prepare("SELECT COUNT(*) FROM achievements a WHERE a.status='Pending'" . ($fDeptId ? " AND (a.department_id=? OR a.department_id IS NULL)" : ""));
                    $pCount->execute($fDeptId ? [$fDeptId] : []);
                    $pendingBadge = $pCount->fetchColumn();
                    if ($pendingBadge > 0) echo "<span style='margin-left:auto;background:#ef4444;color:#fff;border-radius:20px;padding:.15rem .5rem;font-size:.7rem;font-weight:700;'>$pendingBadge</span>";
                } catch(Exception $e) {}
                ?>
            </a>

            <a href="<?= $base_url ?>/faculty/events.php" class="menu-item <?= ($current_dir == 'faculty' && $current_page == 'events.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-calendar-days"></i>
                <span>Manage Events</span>
            </a>

            <a href="<?= $base_url ?>/faculty/achievements.php" class="menu-item <?= ($current_dir == 'faculty' && $current_page == 'achievements.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-trophy"></i>
                <span>My Achievements</span>
            </a>

            <a href="<?= $base_url ?>/faculty/documents.php" class="menu-item <?= ($current_dir == 'faculty' && $current_page == 'documents.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-folder-open"></i>
                <span>Documents</span>
            </a>

            <div class="menu-category">Analytics</div>

            <a href="<?= $base_url ?>/faculty/rankings.php" class="menu-item <?= ($current_dir == 'faculty' && $current_page == 'rankings.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-ranking-star"></i>
                <span>Student Rankings</span>
            </a>

            <a href="<?= $base_url ?>/faculty/reports.php" class="menu-item <?= ($current_dir == 'faculty' && $current_page == 'reports.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-chart-line"></i>
                <span>Reports & Analytics</span>
            </a>

        <?php endif; ?>

        <?php if (strtolower($role) === 'admin'): ?>
            <div class="menu-category">Management</div>

            <a href="<?= $base_url ?>/students/index.php" class="menu-item <?= ($current_dir == 'students') ? 'active' : '' ?>">
                <i class="fa-solid fa-user-graduate"></i>
                <span>Students</span>
            </a>

            <a href="<?= $base_url ?>/faculty/index.php" class="menu-item <?= ($current_dir == 'faculty' && $current_page == 'index.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-chalkboard-user"></i>
                <span>Faculty</span>
            </a>

            <a href="<?= $base_url ?>/events/index.php?open_add=1" class="menu-item <?= ($current_page == 'index.php' && isset($_GET['open_add'])) ? 'active' : '' ?>">
                <i class="fa-solid fa-calendar-plus"></i>
                <span>Add Event</span>
            </a>
        <?php endif; ?>

        <?php if (strtolower($role) === 'admin'): ?>
            <a href="<?= $base_url ?>/departments/index.php" class="menu-item <?= ($current_dir == 'departments') ? 'active' : '' ?>">
                <i class="fa-solid fa-building-columns"></i>
                <span>Departments</span>
            </a>

            <a href="<?= $base_url ?>/users/index.php" class="menu-item <?= ($current_dir == 'users' && $current_page != 'create.php') ? 'active' : '' ?>">
                <i class="fa-solid fa-users-gear"></i>
                <span>User Accounts</span>
            </a>

            <a href="<?= $base_url ?>/users/create.php" class="menu-item <?= ($current_page == 'create.php' && $current_dir == 'users') ? 'active' : '' ?>">
                <i class="fa-solid fa-user-plus"></i>
                <span>Add User</span>
            </a>
        <?php endif; ?>

        <div class="menu-category">Reports & Account</div>
        
        <a href="<?= $base_url ?>/rankings/index.php" class="menu-item <?= ($current_dir == 'rankings') ? 'active' : '' ?>">
            <i class="fa-solid fa-ranking-star"></i>
            <span>Rankings</span>
        </a>

        <?php if (strtolower($role) !== 'faculty'): ?>
        <a href="<?= $base_url ?>/reports/index.php" class="menu-item <?= ($current_dir == 'reports') ? 'active' : '' ?>">
            <i class="fa-solid fa-chart-line"></i>
            <span>Reports &amp; Analytics</span>
        </a>
        <?php endif; ?>

        <a href="<?= $base_url ?>/notifications/index.php" class="menu-item <?= ($current_dir == 'notifications') ? 'active' : '' ?>">
            <i class="fa-solid fa-bell"></i>
            <span>Notifications</span>
        </a>

        <?php if (strtolower($role) === 'faculty'): ?>
        <a href="<?= $base_url ?>/faculty/profile.php" class="menu-item <?= ($current_dir == 'faculty' && $current_page == 'profile.php') ? 'active' : '' ?>">
            <i class="fa-solid fa-user-pen"></i>
            <span>My Profile</span>
        </a>
        <?php else: ?>
        <a href="<?= $base_url ?>/profile/index.php" class="menu-item <?= ($current_dir == 'profile') ? 'active' : '' ?>">
            <i class="fa-solid fa-user-pen"></i>
            <span>My Profile</span>
        </a>
        <?php endif; ?>
    </div>

    <div class="sidebar-user">
        <div class="user-info">
            <div class="avatar">
                <?= strtoupper(substr($current_user['name'] ?? 'U', 0, 1)) ?>
            </div>
            <div class="user-details">
                <strong><?= htmlspecialchars($current_user['name'] ?? 'User') ?></strong>
                <span><?= htmlspecialchars($current_user['dept_code'] ?? $role) ?></span>
            </div>
        </div>
        <a href="<?= $base_url ?>/logout.php" style="color:#94a3b8; font-size:1.1rem;" title="Sign Out">
            <i class="fa-solid fa-power-off"></i>
        </a>
    </div>
</aside>
