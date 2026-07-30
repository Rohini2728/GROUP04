<?php
// reset_password.php - Step 3: Set New Password after OTP Verification
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_check.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? $_SESSION['otp_verified_token'] ?? '');
$email = trim($_GET['email'] ?? $_POST['email'] ?? '');
$error = '';
$user  = null;

if (empty($token)) {
    $error = "Invalid or missing OTP verification token. Please request a new OTP.";
} else {
    $db = getDB();
    $stmt = $db->prepare("SELECT id, name, email, reset_token_expiry FROM users WHERE reset_token = ? AND status = 'active'");
    $stmt->execute([$token]);
    $user = $stmt->fetch();

    if (!$user || strtotime($user['reset_token_expiry']) < time()) {
        $error = "The OTP session has expired (valid for 10 minutes only) or is invalid. Please request a new OTP.";
        $user = null; // Unset user so the form isn't shown
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    $password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirm_password) {
        $error = "New password and confirmation do not match.";
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $update = $db->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_token_expiry = NULL WHERE id = ?");
        $update->execute([$hashed, $user['id']]);

        log_activity($user['id'], 'PASSWORD_RESET', 'User successfully reset password via OTP verification.');
        
        unset($_SESSION['reset_email']);
        unset($_SESSION['otp_preview']);
        unset($_SESSION['otp_verified_user_id']);
        unset($_SESSION['otp_verified_token']);

        $_SESSION['flash_success'] = "Password reset successfully! Please log in with your new password.";
        header("Location: Login.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set New Password - <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-header">
            <div class="logo-badge" style="background:linear-gradient(135deg, #10b981, #3b82f6);">
                <i class="fa-solid fa-lock"></i>
            </div>
            <h2>Set New Password</h2>
            <p><?= $user ? 'Account: ' . htmlspecialchars($user['name']) : 'Password Reset Verification' ?></p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger" style="margin-bottom:1.25rem;">
                <i class="fa-solid fa-triangle-exclamation me-2"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($user): ?>
            <div class="alert alert-success" style="margin-bottom:1.25rem;">
                <i class="fa-solid fa-circle-check me-2"></i> <strong>OTP Verified Successfully!</strong> Please enter your new password below.
            </div>

            <form action="reset_password.php" method="POST">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                
                <div class="form-group">
                    <label class="form-label" for="new_password">New Password</label>
                    <input type="password" id="new_password" name="new_password" class="form-control" placeholder="••••••••" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="••••••••" required>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%; padding:0.75rem; font-size:0.95rem;">
                    <i class="fa-solid fa-check-circle me-2"></i> Update Password & Sign In
                </button>
            </form>
        <?php else: ?>
            <div style="text-align:center; margin-top:1rem;">
                <a href="forgot_password.php" class="btn btn-secondary" style="width:100%;">
                    Request New Reset Token
                </a>
            </div>
        <?php endif; ?>

        <div style="text-align:center; margin-top:1.5rem; font-size:0.85rem;">
            <a href="Login.php"><i class="fa-solid fa-arrow-left me-1"></i> Back to Login Page</a>
        </div>
    </div>
</body>
</html>
