<?php
require_once 'db.php';
require_once 'currency_helper.php';
require_once 'otp_helper.php';

$error = '';
$info = '';
$stage = $_GET['stage'] ?? 'request';
$resetUserId = (int)($_SESSION['reset_user_id'] ?? 0);

// Stage 1: Request 6-Digit Recovery Code via Email or Mobile Phone
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_reset'])) {
    $contact = trim($_POST['contact'] ?? '');
    if ($contact === '') {
        $error = "Please enter your registered Email Address or Mobile Phone Number.";
    } else {
        $normalized = normalizeUgandaPhone($contact);
        $stmt = $pdo->prepare("SELECT user_id, full_name, email, phone FROM users WHERE email = ? OR phone = ? OR phone = ? LIMIT 1");
        $stmt->execute([strtolower($contact), $contact, $normalized]);
        $user = $stmt->fetch();

        if (!$user) {
            $error = "No account found matching that Email Address or Mobile Phone Number.";
        } else {
            $code = (string)random_int(100000, 999999);
            $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
            $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires = ? WHERE user_id = ?")->execute([$code, $expires, $user['user_id']]);

            $isEmail = filter_var($contact, FILTER_VALIDATE_EMAIL) !== false;
            $channel = $isEmail ? 'email' : 'phone';
            $dest = $isEmail ? $user['email'] : $user['phone'];
            $res = sendVerificationCode($channel, $dest, $code, 'Password Recovery');

            $_SESSION['reset_user_id'] = (int)$user['user_id'];
            $resetUserId = (int)$user['user_id'];
            $info = $res['notice'];
            $stage = 'reset';
        }
    }
}

// Stage 2: Verify Code & Save New Password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_reset'])) {
    $uid     = (int)($_POST['user_id'] ?? $resetUserId);
    $code    = trim($_POST['otp_code'] ?? '');
    $newPass = $_POST['new_password'] ?? '';
    $conf    = $_POST['confirm_password'] ?? '';

    $stmt = $pdo->prepare("SELECT user_id, otp_code, otp_expires FROM users WHERE user_id = ?");
    $stmt->execute([$uid]);
    $u = $stmt->fetch();

    if (!$u) {
        $error = "Recovery session expired. Please request a new code.";
        $stage = 'request';
    } elseif ($u['otp_code'] !== $code || strtotime($u['otp_expires']) < time()) {
        $error = "Invalid or expired 6-digit recovery code.";
        $stage = 'reset';
        $resetUserId = $uid;
    } elseif (strlen($newPass) < 6) {
        $error = "New password must be at least 6 characters.";
        $stage = 'reset';
        $resetUserId = $uid;
    } elseif ($newPass !== $conf) {
        $error = "New passwords do not match.";
        $stage = 'reset';
        $resetUserId = $uid;
    } else {
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE users SET password_hash = ?, otp_code = NULL, otp_expires = NULL, is_verified = 1 WHERE user_id = ?")->execute([$hash, $uid]);
        unset($_SESSION['reset_user_id']);
        header("Location: login.php?reset=1");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Pearl Trails Tours &amp; Travel Uganda Ltd</title>
    <link rel="stylesheet" href="style.css?v=20261220">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:480px;">
    <div class="card" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:24px;">
        <h2 style="margin-top:0;">🔑 Password Recovery</h2>
        <p style="color:var(--text-muted);">Receive a 6-digit recovery code via your registered <strong>Email Address</strong> or <strong>Mobile Phone Number</strong>.</p>

        <?php if ($error): ?>
            <div style="background:rgba(255,77,77,0.15); border-left:4px solid #ff4d4d; color:#ff8080; padding:10px; border-radius:6px; margin-bottom:14px;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($info): ?>
            <div style="background:rgba(0,245,155,0.12); border-left:4px solid #00f59b; color:#00f59b; padding:10px; border-radius:6px; margin-bottom:14px;">
                <?= htmlspecialchars($info) ?>
            </div>
        <?php endif; ?>

        <?php if ($stage === 'reset' && $resetUserId > 0): ?>
            <form method="POST">
                <input type="hidden" name="user_id" value="<?= $resetUserId ?>">
                <label>6-Digit Recovery Code *</label>
                <input type="text" name="otp_code" maxlength="6" pattern="[0-9]{6}" placeholder="Enter 6-digit code" required style="font-size:18px; letter-spacing:3px; text-align:center;">

                <label>New Password *</label>
                <input type="password" name="new_password" placeholder="Minimum 6 characters" required>

                <label>Confirm New Password *</label>
                <input type="password" name="confirm_password" placeholder="Re-enter new password" required>

                <button type="submit" name="complete_reset" class="btn" style="width:100%; margin-top:12px;">✅ Reset Password</button>
            </form>
        <?php else: ?>
            <form method="POST">
                <label>Registered Email Address or Mobile Phone Number *</label>
                <input type="text" name="contact" placeholder="e.g., name@gmail.com or 0772845910" required>
                <button type="submit" name="request_reset" class="btn" style="width:100%; margin-top:12px;">📩 Send 6-Digit Recovery Code</button>
            </form>
        <?php endif; ?>

        <p style="margin-top:16px; text-align:center; font-size:14px;">
            Remembered your password? <a href="login.php" style="color:#00f59b;">Back to Login</a>
        </p>
    </div>
</div>

<?php include 'footer.php'; ?>
</body>
</html>
