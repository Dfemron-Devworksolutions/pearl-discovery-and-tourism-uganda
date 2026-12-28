<?php
require_once 'db.php';

// Capture originating protected page & section from GET, POST, or HTTP_REFERER
$incomingRedirect = $_POST['redirect'] ?? $_GET['redirect'] ?? '';
if ($incomingRedirect !== '') {
    $rawRedir = trim((string)$incomingRedirect);
    if (!preg_match('#^(https?:)?//#i', $rawRedir) && !str_contains($rawRedir, "\n") && !str_contains($rawRedir, "\r")) {
        $_SESSION['login_redirect_url'] = ltrim($rawRedir, '/');
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_SESSION['login_redirect_url']) && !empty($_SERVER['HTTP_REFERER'])) {
    $refPath  = basename((string)parse_url($_SERVER['HTTP_REFERER'], PHP_URL_PATH));
    $refQuery = (string)parse_url($_SERVER['HTTP_REFERER'], PHP_URL_QUERY);
    $refFrag  = (string)parse_url($_SERVER['HTTP_REFERER'], PHP_URL_FRAGMENT);
    if ($refPath !== '' && !in_array($refPath, ['login.php', 'register.php', 'forgot_password.php', 'logout.php'], true) && str_ends_with($refPath, '.php')) {
        $_SESSION['login_redirect_url'] = $refPath
            . ($refQuery !== '' ? '?' . $refQuery : '')
            . ($refFrag !== '' ? '#' . $refFrag : '');
    }
}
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
        $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(TRIM(LEADING '@' FROM COALESCE(username, ''))) = ? OR LOWER(TRIM(email)) = LOWER(?) OR phone = ? OR phone = ? LIMIT 1");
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
                $destUrl = $_SESSION['login_redirect_url'] ?? (($user['role'] === 'admin') ? 'admin_dashboard.php' : 'index.php');
unset($_SESSION['login_redirect_url']);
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
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Pearl Discovery  &amp; Tourism Uganda </title>
    <link rel="stylesheet" href="style.css?v=20261220">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:460px;">
    <style>
.login-close-x { position:absolute; top:16px; right:16px; background:#dc2626; border:1.5px solid #fca5a5; color:#ffffff; width:34px; height:34px; padding:0; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; font-size:15px; font-weight:800; line-height:1; cursor:pointer; transition:all 0.18s ease; z-index:5; }
.login-close-x:hover { background:#ef4444; border-color:#ffffff; box-shadow:0 0 14px rgba(239,68,68,0.75); transform:scale(1.08); }
.login-close-x:active { transform:scale(0.95); }
</style>
    <div class="card" style="position:relative; background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:24px;">
        <button type="button" class="login-close-x" onclick="var c=this.closest('.card');if(c){c.style.transition='opacity 0.08s ease,transform 0.08s ease';c.style.opacity='0';c.style.transform='scale(0.97)';}if(document.referrer&&document.referrer.indexOf(window.location.host)!==-1&&window.history.length>1){window.history.back();}else{window.location.replace('index.php');}" title="Close Login Form">X</button>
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
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($_SESSION['login_redirect_url'] ?? $_GET['redirect'] ?? '') ?>">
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
            New to Pearl Discovery and Tourism Uganda? <a href="register.php<?= !empty($_SESSION['login_redirect_url']) ? '?redirect=' . urlencode($_SESSION['login_redirect_url']) : '' ?>" style="color:#00f59b; font-weight:bold;">Create an Account</a>
        </p>
    </div>
</div>

<?php include 'footer.php'; ?>

<script>
document.addEventListener("DOMContentLoaded", function () {
  var inp = document.querySelector("input[name='login_identifier'], input[name='username'], input[name='email']");
  if (!inp) return;
  var latestUser = "";
  try { latestUser = localStorage.getItem("pt_latest_login_username") || ""; } catch (e) {}
  if (!latestUser) { var m = document.cookie.match(/(?:^|; )pt_latest_login_username=([^;]+)/); if (m) latestUser = decodeURIComponent(m[1]); }
  if (latestUser && (!inp.value || inp.getAttribute("data-prefilled") !== "1")) {
    inp.value = latestUser;
    inp.setAttribute("data-prefilled", "1");
  }
  var frm = inp.closest("form");
  if (frm) { frm.addEventListener("submit", function () { try { if (inp.value.trim()) localStorage.setItem("pt_latest_login_username", inp.value.trim()); } catch (e) {} }); }
});
</script>
</body>
</html>