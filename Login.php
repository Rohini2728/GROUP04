<?php
// Login.php - Authentication Login Page
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_check.php';

// Redirect if already logged in
if (is_logged_in()) {
    header("Location: dashboard.php");
    exit();
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['email'] ?? '');
    $password   = trim($_POST['password'] ?? '');

    if (empty($identifier) || empty($password)) {
        $error = "Please enter your login ID and password.";
    } else {
        try {
            $db   = getDB();
            $user = null;

            // --- ZPRN Login (student or faculty): if input has no '@', treat as ZPRN ---
            if (strpos($identifier, '@') === false) {
                // First check student profiles
                $stmt = $db->prepare("
                    SELECT u.* FROM users u
                    INNER JOIN student_profiles sp ON sp.user_id = u.id
                    WHERE sp.zprn = ? AND u.role = 'student' AND u.status = 'active'
                    LIMIT 1
                ");
                $stmt->execute([$identifier]);
                $candidate = $stmt->fetch();

                if ($candidate) {
                    if (verify_user_password($password, $candidate['password'], 'student')) {
                        $user = $candidate;
                    }
                }

                if (!$user) {
                    // Check faculty profiles
                    $stmt = $db->prepare("
                        SELECT u.* FROM users u
                        INNER JOIN faculty_profiles fp ON fp.user_id = u.id
                        WHERE fp.zprn = ? AND u.role = 'faculty' AND u.status = 'active'
                        LIMIT 1
                    ");
                    $stmt->execute([$identifier]);
                    $candidate = $stmt->fetch();
                    if ($candidate) {
                        if (verify_user_password($password, $candidate['password'], 'faculty')) {
                            $user = $candidate;
                        }
                    }
                }
            } else {
                // --- Standard email + password login (admin / faculty / student) ---
                $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND status = 'active'");
                $stmt->execute([$identifier]);
                $candidate = $stmt->fetch();

                if ($candidate && verify_user_password($password, $candidate['password'], $candidate['role'])) {
                    $user = $candidate;
                }
            }

            if ($user) {
                // Set session variables
                $_SESSION['user_id']       = $user['id'];
                $_SESSION['user_name']     = $user['name'];
                $_SESSION['user_email']    = $user['email'];
                $_SESSION['user_role']     = $user['role'];
                $_SESSION['department_id'] = $user['department_id'];

                log_activity($user['id'], 'LOGIN', 'User logged in successfully.');

                header("Location: dashboard.php");
                exit();
            } else {
                $error = "Incorrect password or account inactive.";
            }
        } catch (Exception $e) {
            $error = "System error during authentication. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-header">
            <div class="logo-badge">
                <i class="fa-solid fa-graduation-cap"></i>
            </div>
            <h2>Achievement Management System (AMS)</h2>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger" style="margin-bottom:1.25rem;">
                <i class="fa-solid fa-triangle-exclamation me-2"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['flash_success'])): ?>
            <div class="alert alert-success" style="margin-bottom:1.25rem;">
                <i class="fa-solid fa-circle-check me-2"></i> <?= htmlspecialchars($_SESSION['flash_success']) ?>
            </div>
            <?php unset($_SESSION['flash_success']); ?>
        <?php endif; ?>

        <form action="Login.php" method="POST" id="loginForm">
            <div class="form-group">
                <label class="form-label" for="email">Email or ZPRN</label>
                <div style="position:relative;">
                    <i class="fa-solid fa-id-card" style="position:absolute; left:12px; top:50%; transform:translateY(-50%); color:var(--text-muted);"></i>
                    <input type="text" id="email" name="email" class="form-control" style="padding-left:36px;"
                        placeholder="Email Address or ZPRN"
                        required
                        value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>
            </div>

            <div class="form-group">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.4rem;">
                    <label class="form-label" for="password" style="margin:0;">Password</label>
                </div>
                <div style="position:relative;">
                    <i class="fa-solid fa-lock" style="position:absolute; left:12px; top:50%; transform:translateY(-50%); color:var(--text-muted);"></i>
                    <input type="password" id="password" name="password" class="form-control" style="padding-left:36px;" placeholder="••••••••" required>
                </div>
                <div style="text-align:right; margin-top:0.4rem;">
                    <a href="forgot_password.php" style="font-size:0.78rem; font-weight:600;">Forgot Password?</a>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%; padding:0.75rem; font-size:0.95rem; margin-top:0.5rem;">
                <i class="fa-solid fa-right-to-bracket me-2"></i> Sign In to Dashboard
            </button>
        </form>

    </div>
</body>
</html>
