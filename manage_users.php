<?php
ob_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require 'db.php';
require_once 'user_profile_helper.php';
require_once 'rbac_helper.php';
ensureRbacAndMailSchema($pdo);
ensureUserProfileColumns($pdo);
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['director', 'admin'], true)) {
    header("Location: login.php");
    exit;
}

$message = $_SESSION['flash_manage_users'] ?? '';
unset($_SESSION['flash_manage_users']);

// 1. Update User Role (Promote / Demote) & Account Status (Active / Suspended / Flagged)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $targetId   = (int)$_POST['user_id'];
    $newRole    = $_POST['role'] ?? 'tourist';
    $newStatus  = $_POST['account_status'] ?? 'Active';
    $flagReason = trim($_POST['flag_reason'] ?? '');

    if ($targetId === (int)$_SESSION['user_id']) {
        $_SESSION['flash_manage_users'] = "Error: You cannot demote or suspend your own active administrator account.";
    } else {
        $stmt = $pdo->prepare("UPDATE users SET role = ?, account_status = ?, flag_reason = ? WHERE user_id = ?");
        $stmt->execute([$newRole, $newStatus, $flagReason !== '' ? $flagReason : null, $targetId]);
        $_SESSION['flash_manage_users'] = "User #$targetId updated (Role: $newRole | Status: $newStatus).";
    }

    $redirectQuery = !empty($_GET['search_user']) ? '?search_user=' . urlencode($_GET['search_user']) : '';
    header("Location: manage_users.php" . $redirectQuery);
    exit;
}

// 2. Delete User Account
if (isset($_GET['delete_user'])) {
    $targetId = (int)$_GET['delete_user'];
    if ($targetId === (int)$_SESSION['user_id']) {
        $_SESSION['flash_manage_users'] = "Error: You cannot delete your own logged-in account.";
    } else {
        $del = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
        $del->execute([$targetId]);
        $_SESSION['flash_manage_users'] = "User account #$targetId has been permanently deleted.";
    }

    header("Location: manage_users.php");
    exit;
}

// 3. Search Filter for Admin User Directory
$searchUser = trim($_GET['search_user'] ?? '');
if ($searchUser !== '') {
    $stmt = $pdo->prepare("
        SELECT * FROM users 
        WHERE full_name LIKE ? OR username LIKE ? OR email LIKE ? OR phone LIKE ? OR id_number LIKE ? OR nationality LIKE ?
        ORDER BY user_id ASC
    ");
    $like = "%$searchUser%";
    $stmt->execute([$like, $like, $like, $like, $like, $like]);
    $users = $stmt->fetchAll();
} else {
    $users = $pdo->query("SELECT * FROM users ORDER BY user_id ASC")->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Pearl Discovery and Tourism Uganda</title>
    <link rel="stylesheet" href="style.css?v=20261220">
    <style>
        .status-Active { color: var(--accent-neon); font-weight: bold; }
        .status-Flagged { color: var(--warn-neon); font-weight: bold; }
        .status-Suspended { color: var(--danger-neon); font-weight: bold; }
        .detail-label { color: var(--text-muted); font-size: 12px; display: block; margin-top: 3px; }
        .table-wrap { overflow-x: auto; }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width: 1320px;">
    <h2>System Administrator: Client Profiles, Roles &amp; Rights</h2>

    <?php if ($message !== ''): ?>
        <div class="alert <?= strpos($message, 'Error') === 0 ? 'error' : '' ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <form method="GET" style="display:flex; gap:10px; margin:16px 0;">
        <input type="text" name="search_user" placeholder="Search by name, email, phone, NIN/Passport, or nationality..." value="<?= htmlspecialchars($searchUser) ?>" style="margin:0;">
        <button type="submit">Search Users</button>
        <?php if ($searchUser !== ''): ?>
            <a href="manage_users.php" class="btn btn-edit">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <tr>
                <th>ID &amp; Personal Info</th>
                <th>Nationality &amp; ID (NIN / Passport)</th>
                <th>Contacts (Email, Mobile &amp; Office)</th>
                <th>Designation &amp; Role</th>
                <th>Account Status</th>
                <th>Promote / Demote, Flag &amp; Suspend</th>
                <th>Delete</th>
            </tr>
            <?php foreach ($users as $u): ?>
            <?php
                $accStatus = $u['account_status'] ?? 'Active';
                $mobileDisplay = $u['mobile_contact'] ?? ($u['phone'] ?? 'N/A');
            ?>
            <tr>
                <td>
                    <div style="display:flex; align-items:center; gap:10px;">
                        <?= renderUserAvatarHtml($u['profile_photo'] ?? null, $u['full_name'] ?? 'User', 42) ?>
                        <div>
                            <strong>#<?= (int)$u['user_id'] ?> &mdash; <?= htmlspecialchars($u['full_name'] ?? '') ?></strong>
                            <div style="color:var(--accent-neon); font-size:12.5px; font-weight:700;">@<?= htmlspecialchars($u['username'] ?? 'user' . $u['user_id']) ?></div>
                        </div>
                    </div>
                    <span class="detail-label">DOB: <?= htmlspecialchars($u['dob'] ?? 'Not Provided') ?></span>
                    <span class="detail-label">
                        Gender: <?= htmlspecialchars($u['gender'] ?? 'N/A') ?>
                        <?= !empty($u['marital_status']) ? ' | ' . htmlspecialchars($u['marital_status']) : '' ?>
                    </span>
                </td>

                <td>
                    <strong><?= htmlspecialchars($u['nationality'] ?? 'N/A') ?></strong>
                    <span class="detail-label">ID: <?= htmlspecialchars($u['id_number'] ?? 'Not Provided') ?></span>
                </td>

                <td>
                    <span>Email: <?= htmlspecialchars($u['email'] ?? 'Phone-Only Account') ?></span>
                    <span class="detail-label">Mobile: <?= htmlspecialchars($mobileDisplay) ?></span>
                    <?php if (!empty($u['office_line'])): ?>
                        <span class="detail-label">Office: <?= htmlspecialchars($u['office_line']) ?></span>
                    <?php endif; ?>
                </td>

                <td>
                    <strong><?= htmlspecialchars($u['designation'] ?? 'Tourist / Client') ?></strong>
                    <span class="detail-label" style="color:var(--accent-neon);">Role: <?= strtoupper(htmlspecialchars($u['role'] ?? 'tourist')) ?></span>
                </td>

                <td>
                    <span class="status-<?= htmlspecialchars($accStatus) ?>"><?= htmlspecialchars($accStatus) ?></span>
                    <?php if (!empty($u['flag_reason'])): ?>
                        <span class="detail-label" style="color:var(--warn-neon);">Reason: <?= htmlspecialchars($u['flag_reason']) ?></span>
                    <?php endif; ?>
                </td>

                <td>
                    <?php if ((int)$u['user_id'] === (int)$_SESSION['user_id']): ?>
                        <em>Current Admin Session</em>
                    <?php else: ?>
                        <form method="POST" style="display:flex; flex-direction:column; gap:5px; margin:0; min-width:190px;">
                            <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                            <select name="role" style="margin:0; padding:6px;" title="Promote or Demote">
                                <option value="tourist" <?= ($u['role'] ?? '') === 'tourist' ? 'selected' : '' ?>>Tourist (Standard)</option>
                                <option value="admin" <?= ($u['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin (Promoted)</option>
                            </select>
                            <select name="account_status" style="margin:0; padding:6px;" title="Account Status">
                                <option value="Active" <?= $accStatus === 'Active' ? 'selected' : '' ?>>Active</option>
                                <option value="Flagged" <?= $accStatus === 'Flagged' ? 'selected' : '' ?>>Flag Off (Warning)</option>
                                <option value="Suspended" <?= $accStatus === 'Suspended' ? 'selected' : '' ?>>Suspend Account</option>
                            </select>
                            <input type="text" name="flag_reason" placeholder="Reason for flag/suspension..." value="<?= htmlspecialchars($u['flag_reason'] ?? '') ?>" style="margin:0; padding:6px;">
                            <button type="submit" name="update_user" style="padding:6px 10px;">Apply Changes</button>
                        </form>
                    <?php endif; ?>
                </td>

                <td>
                    <?php if ((int)$u['user_id'] !== (int)$_SESSION['user_id']): ?>
                        <a href="?delete_user=<?= (int)$u['user_id'] ?>" class="btn btn-danger" style="padding:6px 10px;" onclick="return confirm('Permanently delete user <?= htmlspecialchars($u['full_name'] ?? '') ?> and all their bookings?')">Delete</a>
                    <?php else: ?> - <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>
</body>
</html>