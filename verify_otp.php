<?php
// verify_otp.php - Step 2: Verify 6-Digit OTP Sent via Email / SMTP
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_check.php';

$email = trim($_GET['email'] ?? $_POST['email'] ?? $_SESSION['reset_email'] ?? '');
$error = '';
$message = '';
$user = null;

if (empty($email)) {
    header("Location: forgot_password.php");
    exit();
}

$db = getDB();
$stmt = $db->prepare("SELECT id, name, email, reset_token, reset_token_expiry FROM users WHERE email = ? AND status = 'active'");
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || empty($user['reset_token'])) {
    $_SESSION['flash_error'] = "No active password reset request found for this email. Please request a new OTP.";
    header("Location: forgot_password.php");
    exit();
}

// Handle OTP submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp'])) {
    $entered_otp = trim($_POST['otp']);

    if (empty($entered_otp)) {
        $error = "Please enter the 6-digit OTP sent to your email.";
    } elseif (strtotime($user['reset_token_expiry']) < time()) {
        $error = "This OTP has expired (valid for 10 minutes only). Please click resend below to request a new OTP.";
    } elseif ($entered_otp !== $user['reset_token']) {
        $error = "Incorrect OTP. Please check the 6-digit code and try again.";
    } else {
        // Valid OTP! Grant access to reset password
        $_SESSION['otp_verified_user_id'] = $user['id'];
        $_SESSION['otp_verified_token']   = $user['reset_token'];
        
        header("Location: reset_password.php?email=" . urlencode($email) . "&token=" . urlencode($user['reset_token']));
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify OTP - <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .otp-input-wrap {
            display: flex;
            gap: 8px;
            justify-content: center;
            margin: 1rem 0 1.5rem;
        }
        .otp-digit {
            width: 45px;
            height: 52px;
            text-align: center;
            font-size: 1.5rem;
            font-weight: 800;
            border-radius: 10px;
            border: 2px solid var(--border-color);
            background: var(--bg-secondary);
            color: var(--primary);
            transition: all 0.2s;
        }
        .otp-digit:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79,70,229,0.15);
            outline: none;
            background: #fff;
        }
    </style>
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-header">
            <div class="logo-badge" style="background:linear-gradient(135deg, #6366f1, #a855f7);">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h2>Enter 6-Digit OTP</h2>
            <p>Sent to <strong><?= htmlspecialchars($email) ?></strong></p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger" style="margin-bottom:1.25rem;">
                <i class="fa-solid fa-triangle-exclamation me-2"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:10px; padding:0.9rem 1.1rem; margin-bottom:1.25rem; font-size:0.83rem; color:#1e40af; text-align:center;">
            <i class="fa-solid fa-paper-plane me-1" style="color:#3b82f6;"></i>
            An email with your <strong>6-digit OTP code</strong> has been sent to <strong><?= htmlspecialchars($email) ?></strong>.<br>
            <span style="font-size:0.75rem; color:#3b82f6; display:inline-block; margin-top:3px;">Please check your mobile Gmail App / Email Inbox.</span>
        </div>

        <form action="verify_otp.php" method="POST" id="otpForm">
            <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">
            <input type="hidden" name="otp" id="fullOtpInput">

            <div class="otp-input-wrap">
                <input type="text" maxlength="1" class="otp-digit" pattern="[0-9]" inputmode="numeric" autofocus required>
                <input type="text" maxlength="1" class="otp-digit" pattern="[0-9]" inputmode="numeric" required>
                <input type="text" maxlength="1" class="otp-digit" pattern="[0-9]" inputmode="numeric" required>
                <input type="text" maxlength="1" class="otp-digit" pattern="[0-9]" inputmode="numeric" required>
                <input type="text" maxlength="1" class="otp-digit" pattern="[0-9]" inputmode="numeric" required>
                <input type="text" maxlength="1" class="otp-digit" pattern="[0-9]" inputmode="numeric" required>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%; padding:0.75rem; font-size:0.95rem;">
                <i class="fa-solid fa-circle-check me-2"></i> Verify OTP & Proceed
            </button>
        </form>

        <div style="text-align:center; margin-top:1.5rem; font-size:0.85rem;">
            <a href="forgot_password.php"><i class="fa-solid fa-rotate-right me-1"></i> Resend OTP / Change Email</a>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const digits = document.querySelectorAll('.otp-digit');
        const fullInput = document.getElementById('fullOtpInput');
        const form = document.getElementById('otpForm');

        digits.forEach((digit, index) => {
            digit.addEventListener('input', function(e) {
                if (this.value.length === 1 && index < digits.length - 1) {
                    digits[index + 1].focus();
                }
                combineOtp();
            });

            digit.addEventListener('keydown', function(e) {
                if (e.key === 'Backspace' && !this.value && index > 0) {
                    digits[index - 1].focus();
                }
            });

            digit.addEventListener('paste', function(e) {
                e.preventDefault();
                const pasteData = (e.clipboardData || window.clipboardData).getData('text').trim();
                if (/^\d{6}$/.test(pasteData)) {
                    pasteData.split('').forEach((char, i) => {
                        if (digits[i]) digits[i].value = char;
                    });
                    digits[digits.length - 1].focus();
                    combineOtp();
                }
            });
        });

        function combineOtp() {
            let val = '';
            digits.forEach(d => val += d.value);
            fullInput.value = val;
        }

        form.addEventListener('submit', function() {
            combineOtp();
        });
    });
    </script>
</body>
</html>
