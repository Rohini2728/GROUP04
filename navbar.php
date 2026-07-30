<?php
// includes/navbar.php - Top Navigation Bar Component
?>
<style>
/* CSS Dropdown styles for Top Navbar Avatar */
.profile-dropdown {
    position: relative;
    display: inline-block;
}

.profile-dropdown-menu {
    display: none;
    position: absolute;
    right: 0;
    top: calc(100% + 8px);
    background-color: #ffffff;
    min-width: 175px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
    border: 1px solid var(--border-color);
    border-radius: var(--radius);
    z-index: 200;
    overflow: hidden;
    animation: dropdownFadeIn 0.15s ease-out;
}

.profile-dropdown-menu::before {
    content: '';
    position: absolute;
    top: -6px;
    right: 14px;
    width: 10px;
    height: 10px;
    background: #fff;
    transform: rotate(45deg);
    border-left: 1px solid var(--border-color);
    border-top: 1px solid var(--border-color);
}

.profile-dropdown-menu a {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.75rem 1rem;
    color: var(--text-main);
    text-decoration: none;
    font-size: 0.85rem;
    font-weight: 600;
    transition: var(--transition);
}

.profile-dropdown-menu a:hover {
    background-color: var(--primary-light);
    color: var(--primary);
}

.profile-dropdown-menu a.dropdown-logout:hover {
    background-color: #fee2e2;
    color: var(--danger);
}

.profile-dropdown:hover .profile-dropdown-menu,
.profile-dropdown.active .profile-dropdown-menu {
    display: block;
}

@keyframes dropdownFadeIn {
    from { opacity: 0; transform: translateY(8px); }
    to { opacity: 1; transform: translateY(0); }
}
</style>

<header class="navbar">
    <div style="display:flex; align-items:center; gap:1rem;">
        <button class="nav-toggle" id="navToggle" title="Toggle Navigation">
            <i class="fa-solid fa-bars"></i>
        </button>
        <div class="page-title">
            <h1><?= htmlspecialchars($page_title ?? 'Dashboard') ?></h1>
        </div>
    </div>
    
    <div class="nav-actions">
        <!-- Notification Dropdown Shortcut -->
        <a href="<?= $base_url ?>/notifications/index.php" class="nav-icon-btn" title="Notifications">
            <i class="fa-regular fa-bell"></i>
            <span class="notification-badge" id="navNotificationBadge" style="display:none;">0</span>
        </a>
        
        <!-- User Profile Quick Actions -->
        <div style="display:flex; align-items:center; gap:0.5rem; border-left:1px solid var(--border-color); padding-left:1rem;">
            
            <div class="profile-dropdown">
                <!-- Clickable/Hoverable Avatar Block -->
                <div style="display:flex; align-items:center; gap:0.5rem; cursor:pointer; padding:0.25rem 0.5rem; border-radius:30px; transition: background .15s;" onmouseover="this.style.background='var(--light-bg)';" onmouseout="this.style.background='';">
                    <div class="avatar" style="width:34px; height:34px; font-size:0.8rem; margin:0;">
                        <?= strtoupper(substr($current_user['name'] ?? 'U', 0, 1)) ?>
                    </div>
                    <div style="display:none; @media(min-width:768px){display:block;}">
                        <span style="font-size:0.82rem; font-weight:700; color:var(--dark); display:block; line-height:1.2;">
                            <?= htmlspecialchars($current_user['name'] ?? 'User') ?>
                        </span>
                        <span style="font-size:0.7rem; color:var(--text-muted); text-transform:uppercase; font-weight:600; display:block; line-height:1;">
                            <?= htmlspecialchars($current_user['role'] ?? '') ?>
                        </span>
                    </div>
                    <i class="fa-solid fa-chevron-down" style="font-size:0.7rem; color:var(--text-muted); margin-left:2px;"></i>
                </div>

                <!-- Dropdown Menu Options -->
                <div class="profile-dropdown-menu">
                    <a href="<?= $base_url ?>/profile/index.php">
                        <i class="fa-solid fa-user" style="color:var(--primary);"></i> My Profile
                    </a>
                    <a href="<?= $base_url ?>/change_password.php" style="border-bottom: 1px solid var(--border-color);">
                        <i class="fa-solid fa-key" style="color:var(--primary);"></i> Change Password
                    </a>
                    <a href="<?= $base_url ?>/logout.php" class="dropdown-logout">
                        <i class="fa-solid fa-right-from-bracket" style="color:var(--danger);"></i> Sign Out
                    </a>
                </div>
            </div>

        </div>
    </div>
</header>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const profileDropdown = document.querySelector('.profile-dropdown');
    if (profileDropdown) {
        profileDropdown.addEventListener('click', function (e) {
            // Only toggle if the click is on the avatar block, not on menu links
            if (e.target.closest('.profile-dropdown-menu')) {
                return;
            }
            e.stopPropagation();
            this.classList.toggle('active');
        });
    }
    
    document.addEventListener('click', function () {
        if (profileDropdown) {
            profileDropdown.classList.remove('active');
        }
    });
});
</script>
