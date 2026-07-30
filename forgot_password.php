<?php
// forgot_password.php - Password Recovery Request via 6-Digit OTP Email
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/mailer.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    
    if (empty($identifier)) {
        $error = "Please enter your Username (PRN) or Gmail address.";
    } else {
        $db = getDB();
        $user = null;

        if (strpos($identifier, '@') === false) {
            // Check student profiles
            $stmt = $db->prepare("
                SELECT u.id, u.name, u.email FROM users u
                INNER JOIN student_profiles sp ON sp.user_id = u.id
                WHERE sp.zprn = ? AND u.status = 'active'
                LIMIT 1
            ");
            $stmt->execute([$identifier]);
            $user = $stmt->fetch();

            if (!$user) {
                // Check faculty profiles
                $stmt = $db->prepare("
                    SELECT u.id, u.name, u.email FROM users u
                    INNER JOIN faculty_profiles fp ON fp.user_id = u.id
                    WHERE fp.zprn = ? AND u.status = 'active'
                    LIMIT 1
                ");
                $stmt->execute([$identifier]);
                $user = $stmt->fetch();
            }
        } else {
            // Check email directly
            $stmt = $db->prepare("SELECT id, name, email FROM users WHERE email = ? AND status = 'active'");
            $stmt->execute([$identifier]);
            $user = $stmt->fetch();
        }
        
        if ($user) {
            // Generate 6-Digit Numeric OTP (expires in exactly 10 minutes)
            $otp = sprintf("%06d", random_int(100000, 999999));
            $expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));
            
            $update = $db->prepare("UPDATE users SET reset_token = ?, reset_token_expiry = ? WHERE id = ?");
            $update->execute([$otp, $expiry, $user['id']]);
            
            // Send OTP Email via SMTP Mailer
            $mailRes = send_otp_email($user['email'], $user['name'], $otp);
            
            $_SESSION['reset_email'] = $user['email'];
            
            header("Location: verify_otp.php?email=" . urlencode($user['email']));
            exit();
        } else {
            // Security: Same experience if email not found
            $error = "Invalid Username or Gmail Account. No active user found.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-header">
            <div class="logo-badge" style="background:linear-gradient(135deg, #f59e0b, #ec4899);">
                <i class="fa-solid fa-key"></i>
            </div>
            <h2>Password Recovery</h2>
            <p>Enter your Username (PRN) or registered Gmail to receive a 6-digit OTP code</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger" style="margin-bottom:1.25rem;">
                <i class="fa-solid fa-triangle-exclamation me-2"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($message)): ?>
            <div class="alert alert-success" style="margin-bottom:1.25rem;">
                <i class="fa-solid fa-circle-check me-2"></i> <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <form action="forgot_password.php" method="POST">
            <div class="form-group">
                <label class="form-label" for="identifier">Username (PRN) or Gmail Address</label>
                <div style="position:relative;">
                    <i class="fa-solid fa-user" style="position:absolute; left:12px; top:50%; transform:translateY(-50%); color:var(--text-muted);"></i>
                    <input type="text" id="identifier" name="identifier" class="form-control" style="padding-left:36px;" placeholder="Username or name@gmail.com" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%; padding:0.75rem; font-size:0.95rem; margin-top:0.5rem;">
                <i class="fa-solid fa-paper-plane me-2"></i> Send OTP to Email
            </button>
        </form>

        <div style="text-align:center; margin-top:1.5rem; font-size:0.85rem;">
            <a href="Login.php"><i class="fa-solid fa-arrow-left me-1"></i> Back to Login Page</a>
        </div>
    </div>
</body>
</html>
