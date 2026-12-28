<?php
require_once 'db.php';
require_once 'currency_helper.php';
require_once 'user_profile_helper.php';

if (empty($_SESSION['pt_profile_schema_ok'])) {
    ensureUserProfileColumns($pdo);
    $_SESSION['pt_profile_schema_ok'] = 1;
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$uid = (int)$_SESSION['user_id'];
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile'])) {
    $fullName    = trim($_POST['full_name'] ?? '');
    $rawUsername = trim($_POST['username'] ?? '');
    $username    = strtolower($rawUsername);

    if ($fullName === '' || $username === '') {
        $err = "Full Name and Username are required.";
    } elseif (!preg_match('/^[a-z0-9_.@]{3,60}$/', $username)) {
        $err = "Username must be 3–30 characters using only letters, numbers, or underscores.";
    } else {
        $chk = $pdo->prepare("SELECT user_id FROM users WHERE username = ? AND user_id != ?");
        $chk->execute([$username, $uid]);
        if ($chk->fetch()) {
            $err = "Username @$username is already taken by another account.";
        } else {
            $curStmt = $pdo->prepare("SELECT profile_photo FROM users WHERE user_id = ?");
            $curStmt->execute([$uid]);
            $curPhoto = $curStmt->fetchColumn();

            $uploadErr = null;
            $newPhoto = uploadUserAvatar($_FILES['profile_photo'] ?? [], $uid, $uploadErr);
            if ($uploadErr) {
                $err = $uploadErr;
            } else {
                $finalPhoto = $newPhoto ?: $curPhoto;
                if ($newPhoto && !empty($curPhoto) && file_exists(__DIR__ . '/' . $curPhoto)) {
                    @unlink(__DIR__ . '/' . $curPhoto);
                }

                $upd = $pdo->prepare("UPDATE users SET full_name = ?, username = ?, profile_photo = ? WHERE user_id = ?");
                $upd->execute([$fullName, $username, $finalPhoto, $uid]);

                $_SESSION['full_name']     = $fullName;
                $_SESSION['username']      = $username;
                @setcookie('pt_latest_login_username', $username, time() + 31536000, '/');
                $_SESSION['profile_photo'] = $finalPhoto;
                $msg = "Account profile photo and username updated!";
            }
        }
    }
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->execute([$uid]);
$me = $stmt->fetch();
?>
<?php if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); } ?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account Profile - Pearl Trails Uganda</title>
    <link rel="stylesheet" href="style.css?v=20261220">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:560px;">
    <div class="card" style="position:relative; background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:24px;">
<button type="button" onclick="closeProfileWindow()" title="Close &amp; Return to Previous Window" aria-label="Close" style="position:absolute; top:16px; right:16px; width:38px; height:38px; border-radius:50%; background:#0b1310; border:1.5px solid #ff4d6d; color:#ff4d6d; font-size:20px; font-weight:800; line-height:1; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; padding:0; margin:0; transition:all 0.2s ease;" onmouseover="this.style.background='#ff4d6d'; this.style.color='#0b1310';" onmouseout="this.style.background='#0b1310'; this.style.color='#ff4d6d';">&times;</button>
        <div style="display:flex; align-items:center; gap:16px; margin-bottom:18px; padding-bottom:16px; border-bottom:1px solid var(--border-color);">
            <?= renderUserAvatarHtml($me['profile_photo'] ?? null, $me['full_name'] ?? 'User', 72) ?>
            <div>
                <h2 style="margin:0; font-size:20px;"><?= htmlspecialchars($me['full_name'] ?? '') ?></h2>
                <div style="color:var(--accent-neon); font-weight:700; font-size:15px;">@<?= htmlspecialchars($me['username'] ?? '') ?></div>
                <small style="color:#ffb703; text-transform:uppercase;"><?= htmlspecialchars($me['role'] ?? 'tourist') ?> Account</small>
            </div>
        </div>

        <?php if ($msg): ?>
            <div class="alert">✅ <?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div class="alert error"><?= htmlspecialchars($err) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <label>Full Name *</label>
            <input type="text" name="full_name" required value="<?= htmlspecialchars($me['full_name'] ?? '') ?>">

            <label>Username * (@handle)</label>
            <input type="text" name="username" required value="<?= htmlspecialchars($me['username'] ?? '') ?>">

            <label>Upload / Change Profile Photo (JPG, PNG, WEBP)</label>
            <input type="file" name="profile_photo" accept=".jpg,.jpeg,.png,.webp">

            <button type="submit" name="save_profile" class="btn" style="width:100%; margin-top:14px;">💾 Save Photo &amp; Username</button>
        </form>
    </div>
</div>

<?php include 'footer.php'; ?>
<script>
function closeProfileWindow() {
    const card = document.querySelector('.card');
    if (card) {
        card.style.opacity = '0.65';
        card.style.transform = 'scale(0.99)';
        card.style.transition = 'opacity 0.12s ease, transform 0.12s ease';
    }
    let target = '';
    try {
        target = sessionStorage.getItem('pt_last_non_profile_url') || '';
    } catch (e) {}
    if (!target && document.referrer && document.referrer.indexOf(window.location.host) !== -1 && document.referrer.indexOf('profile.php') === -1) {
        target = document.referrer;
    }
    if (!target) {
        target = '<?= (($_SESSION['role'] ?? '') === 'admin') ? 'admin_dashboard.php' : 'index.php' ?>';
    }
    window.location.replace(target);
}
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeProfileWindow();
});
</script>
</body>
</html>
