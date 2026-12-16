<?php
require_once 'db.php';
require_once 'currency_helper.php';
require_once 'otp_helper.php';
require_once 'user_profile_helper.php';

ensureUserProfileColumns($pdo);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $error = "Please enter your Username, Email, or Mobile Phone Number and Password.";
    } else {
        $cleanUser       = strtolower(ltrim($identifier, '@'));
        $normalizedPhone = normalizeUgandaPhone($identifier);
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ? OR phone = ? OR phone = ? LIMIT 1");
        $stmt->execute([$cleanUser, strtolower($identifier), $identifier, $normalizedPhone]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if (($user['account_status'] ?? 'Active') !== 'Active') {
                $error = "Your account is currently suspended. Contact Pearl Discovery and Tours support.";
            } else {
                $_SESSION['user_id']       = $user['user_id'];
                $_SESSION['full_name']     = $user['full_name'];
                $_SESSION['username']      = $user['username'] ?? $cleanUser;
                $_SESSION['profile_photo'] = $user['profile_photo'] ?? null;
                $_SESSION['role']          = $user['role'];
                $destUrl = <?php
require_once 'db.php';
require_once 'currency_helper.php';
require_once 'otp_helper.php';
require_once 'user_profile_helper.php';

ensureUserProfileColumns($pdo);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $error = "Please enter your Username, Email, or Mobile Phone Number and Password.";
    } else {
        $cleanUser       = strtolower(ltrim($identifier, '@'));
        $normalizedPhone = normalizeUgandaPhone($identifier);
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ? OR phone = ? OR phone = ? LIMIT 1");
        $stmt->execute([$cleanUser, strtolower($identifier), $identifier, $normalizedPhone]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if (($user['account_status'] ?? 'Active') !== 'Active') {
                $error = "Your account is currently suspended. Contact Pearl Discovery and Tours support.";
            } else {
                $_SESSION['user_id']       = $user['user_id'];
                $_SESSION['full_name']     = $user['full_name'];
                $_SESSION['username']      = $user['username'] ?? $cleanUser;
                $_SESSION['profile_photo'] = $user['profile_photo'] ?? null;
                $_SESSION['role']          = $user['role'];
                header("Location: " . ($user['role'] === 'admin' ? 'admin_dashboard.php' : 'index.php'));
                exit;
            }
        } else {
            $error = "Invalid Username/Email/Phone or Password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Pearl Discovery  &amp; Tourism Uganda </title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:460px;">
    <div class="card" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:24px;">
        <h2 style="margin-top:0;">🔐 Member &amp; Tourist Login</h2>
        <p style="color:var(--text-muted);">Sign in using your registered <strong>Username</strong>, <strong>Email Address</strong>, or <strong>Mobile Phone Number</strong>.</p>

        <?php if (!empty($_GET['reset'])): ?>
            <div style="background:rgba(0,245,155,0.12); border-left:4px solid #00f59b; color:#00f59b; padding:10px; border-radius:6px; margin-bottom:14px;">
                ✅ Password updated successfully! You can now log in.
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div style="background:rgba(255,77,77,0.15); border-left:4px solid #ff4d4d; color:#ff8080; padding:10px; border-radius:6px; margin-bottom:14px;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <label>Username, Email Address, or Mobile Phone *</label>
            <input type="text" name="identifier" placeholder="e.g., drake_dennis, name@gmail.com, or 0785884677" required>

            <label>Password *</label>
            <input type="password" name="password" placeholder="Enter your password" required>

            <div style="text-align:right; margin:6px 0 14px;">
                <a href="forgot_password.php" style="color:#ffb703; font-weight:600; font-size:13.5px; text-decoration:none;">🔑 Forgot Password? Reset via Email or SMS</a>
            </div>

            <button type="submit" class="btn" style="width:100%;">Sign In</button>
        </form>

        <p style="margin-top:16px; text-align:center; font-size:14px;">
            New to Pearl Discovery and Tourism Uganda? <a href="register.php" style="color:#00f59b; font-weight:bold;">Create an Account</a>
        </p>
    </div>
</div>

<?php include 'footer.php'; ?>
</body>
</html>SESSION['login_redirect_url'] ?? (($user['role'] === 'admin') ? 'admin_dashboard.php' : 'index.php');
unset(<?php
require_once 'db.php';
require_once 'currency_helper.php';
require_once 'otp_helper.php';
require_once 'user_profile_helper.php';

ensureUserProfileColumns($pdo);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $error = "Please enter your Username, Email, or Mobile Phone Number and Password.";
    } else {
        $cleanUser       = strtolower(ltrim($identifier, '@'));
        $normalizedPhone = normalizeUgandaPhone($identifier);
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ? OR phone = ? OR phone = ? LIMIT 1");
        $stmt->execute([$cleanUser, strtolower($identifier), $identifier, $normalizedPhone]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if (($user['account_status'] ?? 'Active') !== 'Active') {
                $error = "Your account is currently suspended. Contact Pearl Discovery and Tours support.";
            } else {
                $_SESSION['user_id']       = $user['user_id'];
                $_SESSION['full_name']     = $user['full_name'];
                $_SESSION['username']      = $user['username'] ?? $cleanUser;
                $_SESSION['profile_photo'] = $user['profile_photo'] ?? null;
                $_SESSION['role']          = $user['role'];
                header("Location: " . ($user['role'] === 'admin' ? 'admin_dashboard.php' : 'index.php'));
                exit;
            }
        } else {
            $error = "Invalid Username/Email/Phone or Password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Pearl Discovery  &amp; Tourism Uganda </title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:460px;">
    <div class="card" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:24px;">
        <h2 style="margin-top:0;">🔐 Member &amp; Tourist Login</h2>
        <p style="color:var(--text-muted);">Sign in using your registered <strong>Username</strong>, <strong>Email Address</strong>, or <strong>Mobile Phone Number</strong>.</p>

        <?php if (!empty($_GET['reset'])): ?>
            <div style="background:rgba(0,245,155,0.12); border-left:4px solid #00f59b; color:#00f59b; padding:10px; border-radius:6px; margin-bottom:14px;">
                ✅ Password updated successfully! You can now log in.
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div style="background:rgba(255,77,77,0.15); border-left:4px solid #ff4d4d; color:#ff8080; padding:10px; border-radius:6px; margin-bottom:14px;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <label>Username, Email Address, or Mobile Phone *</label>
            <input type="text" name="identifier" placeholder="e.g., drake_dennis, name@gmail.com, or 0785884677" required>

            <label>Password *</label>
            <input type="password" name="password" placeholder="Enter your password" required>

            <div style="text-align:right; margin:6px 0 14px;">
                <a href="forgot_password.php" style="color:#ffb703; font-weight:600; font-size:13.5px; text-decoration:none;">🔑 Forgot Password? Reset via Email or SMS</a>
            </div>

            <button type="submit" class="btn" style="width:100%;">Sign In</button>
        </form>

        <p style="margin-top:16px; text-align:center; font-size:14px;">
            New to Pearl Discovery and Tourism Uganda? <a href="register.php" style="color:#00f59b; font-weight:bold;">Create an Account</a>
        </p>
    </div>
</div>

<?php include 'footer.php'; ?>
</body>
</html>SESSION['login_redirect_url']);
header("Location: " . $destUrl);
exit;
            }
        } else {
            $error = "Invalid Username/Email/Phone or Password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Pearl Discovery  &amp; Tourism Uganda </title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:460px;">
    <div class="card" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:24px;">
        <h2 style="margin-top:0;">🔐 Member &amp; Tourist Login</h2>
        <p style="color:var(--text-muted);">Sign in using your registered <strong>Username</strong>, <strong>Email Address</strong>, or <strong>Mobile Phone Number</strong>.</p>

        <?php if (!empty($_GET['reset'])): ?>
            <div style="background:rgba(0,245,155,0.12); border-left:4px solid #00f59b; color:#00f59b; padding:10px; border-radius:6px; margin-bottom:14px;">
                ✅ Password updated successfully! You can now log in.
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div style="background:rgba(255,77,77,0.15); border-left:4px solid #ff4d4d; color:#ff8080; padding:10px; border-radius:6px; margin-bottom:14px;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <label>Username, Email Address, or Mobile Phone *</label>
            <input type="text" name="identifier" placeholder="e.g., drake_dennis, name@gmail.com, or 0785884677" required>

            <label>Password *</label>
            <input type="password" name="password" placeholder="Enter your password" required>

            <div style="text-align:right; margin:6px 0 14px;">
                <a href="forgot_password.php" style="color:#ffb703; font-weight:600; font-size:13.5px; text-decoration:none;">🔑 Forgot Password? Reset via Email or SMS</a>
            </div>

            <button type="submit" class="btn" style="width:100%;">Sign In</button>
        </form>

        <p style="margin-top:16px; text-align:center; font-size:14px;">
            New to Pearl Discovery and Tourism Uganda? <a href="register.php" style="color:#00f59b; font-weight:bold;">Create an Account</a>
        </p>
    </div>
</div>

<?php include 'footer.php'; ?>
</body>
</html>