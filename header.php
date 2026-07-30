<?php
// includes/header.php - Global Header Component
require_once __DIR__ . '/auth_check.php';
require_login();

$current_user = get_current_user_data();
$base_url = get_base_url();
$page_title = $page_title ?? 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> - <?= APP_NAME ?></title>
    
    <!-- Google Fonts & FontAwesome Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js for analytics visualizer -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="<?= $base_url ?>/assets/css/style.css">
    <script>window.baseUrl = '<?= $base_url ?>';</script>
</head>
<body>
<div class="app-wrapper">
    <!-- Sidebar Component -->
    <?php include __DIR__ . '/sidebar.php'; ?>
    
    <!-- Main Content Wrapper -->
    <div class="main-content">
        <!-- Top Navbar Component -->
        <?php include __DIR__ . '/navbar.php'; ?>
        
        <!-- Main Page Body Container -->
        <div class="page-body">
            
            <!-- Flash Message Alerts -->
            <?php if (isset($_SESSION['flash_success'])): ?>
                <div class="alert alert-success alert-dismissible">
                    <div><i class="fa-solid fa-circle-check me-2"></i> <?= strip_tags($_SESSION['flash_success'], '<strong><em><b><br>') ?></div>
                    <button type="button" class="btn-close" onclick="this.parentElement.remove()" style="background:none; border:none; color:inherit; cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <?php unset($_SESSION['flash_success']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['flash_error'])): ?>
                <div class="alert alert-danger alert-dismissible">
                    <div><i class="fa-solid fa-circle-exclamation me-2"></i> <?= sanitize($_SESSION['flash_error']) ?></div>
                    <button type="button" class="btn-close" onclick="this.parentElement.remove()" style="background:none; border:none; color:inherit; cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <?php unset($_SESSION['flash_error']); ?>
            <?php endif; ?>
