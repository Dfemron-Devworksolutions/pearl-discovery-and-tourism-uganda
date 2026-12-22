<?php
require_once 'db.php';
require_once 'currency_helper.php';
require_once 'rbac_helper.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
ensureRbacAndMailSchema($pdo);
$uid = (int)$_SESSION['user_id'];
$role = (string)($_SESSION['role'] ?? 'tourist');
$canCompose = true;
$isMailCrudManager = in_array($role, ['director', 'admin', 'operations'], true);

try { $pdo->exec("ALTER TABLE system_mails ADD COLUMN is_pinned TINYINT(1) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
try { $pdo->exec("ALTER TABLE system_mails ADD COLUMN is_favorite TINYINT(1) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
try { $pdo->exec("ALTER TABLE system_mails ADD COLUMN attachment_path VARCHAR(255) NULL"); } catch (Throwable $e) {}
try { $pdo->exec("ALTER TABLE system_mails ADD COLUMN attachment_name VARCHAR(190) NULL"); } catch (Throwable $e) {}

try { $pdo->exec("CREATE TABLE IF NOT EXISTS system_mail_drafts (draft_id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, recipient_type VARCHAR(25) NOT NULL DEFAULT 'department', recipient_value VARCHAR(190) NOT NULL DEFAULT '', subject VARCHAR(255) NOT NULL DEFAULT '', body TEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_draft_user (user_id, updated_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); } catch (Throwable $e) {}

$uStmt = $pdo->prepare("SELECT full_name, email, role, department_name, can_send_mail FROM users WHERE user_id = ?");
$uStmt->execute([$uid]);
$me = $uStmt->fetch(PDO::FETCH_ASSOC) ?: [];
$myName = (string)($me['full_name'] ?? $_SESSION['full_name'] ?? 'User');
$myEmail = (string)($me['email'] ?? '');
$myDept = (string)($me['department_name'] ?? '');
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_system_mail'])) {
    $rawRt    = (string)($_POST['recipient_type'] ?? 'department');
    $recType  = ($rawRt === 'broadcast' && $isMailCrudManager) ? 'broadcast' : ($rawRt === 'user' ? 'user' : 'department');
    $rawVals  = $_POST['recipient_values'] ?? ($_POST['recipient_value'] ?? []);
    if (!is_array($rawVals)) { $rawVals = array_filter(array_map('trim', explode(',', (string)$rawVals))); }
    $targets  = array_values(array_unique(array_filter(array_map('trim', $rawVals))));
    $subj     = trim((string)($_POST['subject'] ?? ''));
    $bodyTxt  = trim((string)($_POST['body'] ?? ''));
    $parentId = !empty($_POST['parent_mail_id']) ? (int)$_POST['parent_mail_id'] : null;
    $attPath = null;
    $attName = null;
    if (!empty($_FILES['mail_attachment']['name']) && ($_FILES['mail_attachment']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $origName = basename((string)$_FILES['mail_attachment']['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'jpg', 'jpeg', 'png', 'webp', 'zip'];
        if (in_array($ext, $allowedExt, true) && (int)$_FILES['mail_attachment']['size'] <= 10 * 1024 * 1024) {
            $dir = __DIR__ . '/uploads/mail_attachments';
            if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
            $safeFile = 'mail_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (@move_uploaded_file($_FILES['mail_attachment']['tmp_name'], $dir . '/' . $safeFile)) {
                $attPath = 'uploads/mail_attachments/' . $safeFile;
                $attName = $origName;
            }
        } else {
            $flash = "Error: Invalid attachment format or file exceeds 10MB limit.";
        }
    }

    $isBroadcast = false;
    foreach ($targets as $t) {
        if (in_array(strtolower($t), ['all', 'all_users', 'broadcast', 'everyone', '*'], true)) { $isBroadcast = true; }
    }
    if (!$isMailCrudManager && ($isBroadcast || count($targets) > 15)) {
        $flash = "Error: Broadcast / Send-to-All is not allowed for users. Choose specific recipients (One-to-One or One-to-Many).";
    } elseif (!empty($targets) && $subj !== '' && $bodyTxt !== '') {
        $ins = $pdo->prepare("INSERT INTO system_mails (parent_mail_id, sender_id, sender_name, sender_role, sender_department, recipient_type, recipient_value, subject, body, attachment_path, attachment_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($targets as $rv) {
            $ins->execute([$parentId, $uid, $myName, $role, $myDept !== '' ? $myDept : ucfirst($role), $recType, $rv, $subj, $bodyTxt, $attPath, $attName]);
        }
        if (!empty($_POST['draft_id'])) { $pdo->prepare("DELETE FROM system_mail_drafts WHERE draft_id = ? AND user_id = ?")->execute([(int)$_POST['draft_id'], $uid]); }
        $flash = count($targets) === 1 ? "Mail sent (One-to-One) to " . htmlspecialchars($targets[0]) . "!" : "Mail sent (One-to-Many) to " . count($targets) . " recipients!";
    } else {
        $flash = "Error: Select at least one recipient, enter a subject, and write your message.";
    }
}
if (isset($_GET['delete_draft']) && (int)$_GET['delete_draft'] > 0) {
    $pdo->prepare("DELETE FROM system_mail_drafts WHERE draft_id = ? AND user_id = ?")->execute([(int)$_GET['delete_draft'], $uid]);
    $flash = "Draft deleted.";
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mail_draft'])) {
    if (!$canCompose) { $flash = "Error: Read-Only Mail status."; }
    else {
        $dId = (int)($_POST['draft_id'] ?? 0); $rt = ($_POST['recipient_type'] ?? 'department') === 'user' ? 'user' : 'department';
        $rv = trim((string)($_POST['recipient_value'] ?? '')); $sj = trim((string)($_POST['subject'] ?? '')); $bd = trim((string)($_POST['body'] ?? ''));
        if ($sj !== '' || $bd !== '') {
            if ($dId > 0) { $pdo->prepare("UPDATE system_mail_drafts SET recipient_type=?, recipient_value=?, subject=?, body=? WHERE draft_id=? AND user_id=?")->execute([$rt, $rv, $sj, $bd, $dId, $uid]); }
            else { $pdo->prepare("INSERT INTO system_mail_drafts (user_id, recipient_type, recipient_value, subject, body) VALUES (?, ?, ?, ?, ?)")->execute([$uid, $rt, $rv, $sj, $bd]); }
            $flash = "Mail saved to Drafts folder!";
        } else { $flash = "Error: Enter a subject or message body before saving a draft."; }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_system_mail_crud'])) {
    if (!$isMailCrudManager) { $flash = "Error: Only Directors, Admins, and Operations can edit mails."; }
    else {
        $eId = (int)($_POST['edit_mail_id'] ?? 0); $eSub = trim((string)($_POST['edit_subject'] ?? '')); $eBod = trim((string)($_POST['edit_body'] ?? ''));
        if ($eId > 0 && $eSub !== '' && $eBod !== '') { $pdo->prepare("UPDATE system_mails SET subject = ?, body = ? WHERE mail_id = ?")->execute([$eSub, $eBod, $eId]); $flash = "Mail #$eId updated successfully."; }
    }
}
if (isset($_GET['mail_crud_action']) && isset($_GET['id'])) {
    $mAct = (string)$_GET['mail_crud_action']; $mId = (int)$_GET['id'];
    if ($mId > 0) {
        if ($mAct === 'mark_read') { $pdo->prepare("UPDATE system_mails SET is_read = 1 WHERE mail_id = ?")->execute([$mId]); }
        elseif (!$isMailCrudManager) { $flash = "Error: Full CRUD actions are restricted to Directors, Admins, and Operations."; }
        elseif ($mAct === 'toggle_read') { $pdo->prepare("UPDATE system_mails SET is_read = 1 - is_read WHERE mail_id = ?")->execute([$mId]); $flash = "Mail #$mId read status toggled."; }
        elseif ($mAct === 'toggle_pin') { $pdo->prepare("UPDATE system_mails SET is_pinned = 1 - is_pinned WHERE mail_id = ?")->execute([$mId]); $flash = "Mail #$mId pin status updated."; }
        elseif ($mAct === 'toggle_fav') { $pdo->prepare("UPDATE system_mails SET is_favorite = 1 - is_favorite WHERE mail_id = ?")->execute([$mId]); $flash = "Mail #$mId favorite status updated."; }
        elseif ($mAct === 'delete') { $pdo->prepare("DELETE FROM system_mails WHERE mail_id = ?")->execute([$mId]); $flash = "Mail #$mId permanently deleted."; }
    }
}
if (in_array($role, ['director', 'admin'], true)) {
    $mails = $pdo->query("SELECT * FROM system_mails ORDER BY is_pinned DESC, mail_id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $mStmt = $pdo->prepare("SELECT * FROM system_mails WHERE sender_id = ? OR recipient_type = 'broadcast' OR (recipient_type = 'user' AND (recipient_value = ? OR recipient_value = ?)) OR (recipient_type = 'department' AND ? != '' AND recipient_value = ?) ORDER BY is_pinned DESC, mail_id DESC LIMIT 200");
    $mStmt->execute([$uid, (string)$uid, $myEmail, $myDept, $myDept]);
    $mails = $mStmt->fetchAll(PDO::FETCH_ASSOC);
}
$repliedParentIds = [];
foreach ($mails as $chkM) { if ((int)($chkM['sender_id'] ?? 0) === $uid && !empty($chkM['parent_mail_id'])) { $repliedParentIds[(int)$chkM['parent_mail_id']] = true; } }
$inboxMails = []; $sentMails = [];
foreach ($mails as $mItem) { $mItem['user_already_replied'] = isset($repliedParentIds[(int)$mItem['mail_id']]); if ((int)($mItem['sender_id'] ?? 0) === $uid) { $sentMails[] = $mItem; } else { $inboxMails[] = $mItem; } }
$unreadInboxCount = count(array_filter($inboxMails, fn($x) => (int)($x['is_read'] ?? 0) === 0));
$draftMails = []; try { $dSt = $pdo->prepare("SELECT * FROM system_mail_drafts WHERE user_id = ? ORDER BY updated_at DESC, draft_id DESC"); $dSt->execute([$uid]); $draftMails = $dSt->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$departments = getSystemDepartments();
?>

<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="UTF-8">
<title>System Mail Center - Pearl Discovery and Tourism Uganda</title>
<link rel="stylesheet" href="style.css?v=20261220">
<style>
.mail-row-item{padding:13px 15px;border-bottom:1px solid #1e332b;border-left:3px solid transparent;transition:background .18s ease,border-left-color .18s ease,transform .15s ease;cursor:pointer}
.mail-row-item:hover{background:rgba(0,245,155,.11)!important;border-left-color:#00f59b!important;transform:translateX(3px)}
.mail-folder-scroll{max-height:460px;overflow-y:auto;padding-right:6px;scrollbar-width:thin;scrollbar-color:#00f59b #0b1310}
.mail-folder-scroll::-webkit-scrollbar{width:8px}
.mail-folder-scroll::-webkit-scrollbar-track{background:#0b1310;border-radius:6px}
.mail-folder-scroll::-webkit-scrollbar-thumb{background:#1e332b;border-radius:6px;border:1px solid #00f59b}
#mailContextMenu{display:none;position:fixed;z-index:26000;background:#13201b;border:1.5px solid #00f59b;border-radius:10px;min-width:220px;box-shadow:0 14px 36px rgba(0,0,0,.92);padding:6px 0}
#mailContextMenu button{width:100%;background:transparent;border:none;color:#f0fdf4;padding:9px 14px;text-align:left;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:8px}
#mailContextMenu button:hover{background:rgba(0,245,155,.16);color:#00f59b}
</style>
<style id="pt-mail-rich-report-css">
.pt-rich-mini-report { background: #f8fafc !important; color: #0f172a !important; border: 1.5px solid #14532d !important; border-radius: 8px !important; padding: 14px !important; white-space: normal !important; overflow-x: auto !important; }
.pt-rich-mini-report table { background: #ffffff !important; color: #0f172a !important; border-collapse: collapse !important; width: 100% !important; }
.pt-rich-mini-report thead tr th { background: #14532d !important; color: #ffffff !important; font-weight: 700 !important; padding: 7px 8px !important; border: 1px solid #14532d !important; }
.pt-rich-mini-report tbody tr td { background: #ffffff !important; color: #0f172a !important; padding: 6px 8px !important; border: 1px solid #cbd5e1 !important; }
.pt-rich-mini-report tbody tr:nth-child(even) td { background: #ecfdf5 !important; color: #0f172a !important; }
</style>
</head>
<body>
<?php include "navbar.php"; ?>
<div class="container" style="max-width:1160px;">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
    <div>
      <h2 style="margin:0;">&#9993; System Mail &amp; Departmental Communications</h2>
      <p style="margin:4px 0 0;color:var(--text-muted);font-size:13.5px;">Double-click or Right-click any message for the Mail Manager Popup &amp; Quick Actions.</p>
    </div>
    <span style="padding:6px 14px;border-radius:20px;font-size:12.5px;font-weight:700;background:rgba(0,245,155,.12);color:var(--accent-neon);">
      <?= $isMailCrudManager ? ("Full mail Rights - [" . ($role === "admin" ? "SYSTEM ADMIN" : strtoupper($role)) . "]") : "User Mail: Compose &amp; Send (1-to-1 / 1-to-Many) &bull; Reply One / Reply Many" ?>
    </span>
  </div>
  <?php if ($flash): ?><div class="alert <?= strpos($flash, "Error") === 0 ? "error" : "" ?>"><?= $flash ?></div><?php endif; ?>
  <?php if ($canCompose): ?>
  <div class="card" style="margin-bottom:20px;border:1px solid var(--accent-neon);">
    <h3 style="margin-top:0;color:var(--accent-neon);">Compose / Reply System Mail</h3>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="parent_mail_id" id="mailParentId" value="">
      <input type="hidden" name="draft_id" id="mailDraftId" value="">
      <div style="margin-bottom:10px;">
        <label style="font-size:12.5px;color:#38bdf8;">&#128269; Quick Search Receiver:</label>
        <div style="display:flex;gap:8px;">
          <input type="text" id="mailReceiverSearchInput" oninput="refreshMailReceiverOptions()" placeholder="Filter departments, directors, admins, staff, or users..." style="flex:1;margin:0;padding:8px 12px;">
          <button type="button" class="btn btn-edit" onclick="refreshMailReceiverOptions()" style="margin:0;padding:8px 16px;">Search</button>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;">
        <div><label>Send To Type *</label><select name="recipient_type" id="mailRecTypeSelect" onchange="refreshMailReceiverOptions()"><option value="department">Company Department</option><option value="user">Specific System User / Staff / Admin</option><?php if ($isMailCrudManager): ?><option value="broadcast">&#128226; Send to All (Broadcast to Everyone)</option><?php endif; ?></select></div>
        <div><label>Select Receiver *</label><select name="recipient_values[]" id="unifiedReceiverSelect" required><?php foreach ($departments as $dName): ?><option value="<?= htmlspecialchars($dName) ?>"><?= htmlspecialchars($dName) ?></option><?php endforeach; ?></select></div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-top:8px;"><div><label>Subject *</label><input type="text" name="subject" id="mailSubjectInput" required placeholder="Enter mail subject..." style="margin:0;"></div><div><label>&#128206; Attach File (Optional &bull; PDF, Doc, Excel, Image, ZIP)</label><input type="file" name="mail_attachment" id="mailAttachmentInput" style="margin:0;padding:7px 10px;background:#0b1310;border:1px solid #1e332b;border-radius:8px;color:#f0fdf4;"></div></div>
      <label>Message Body *</label><textarea name="body" id="mailBodyInput" rows="3" required placeholder="Type your message..."></textarea>
      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:6px;"><button type="submit" name="send_system_mail" class="btn" style="width:172px;height:42px;margin:0;padding:8px 12px;font-size:14px;font-weight:800;display:inline-flex;align-items:center;justify-content:center;text-align:center;box-sizing:border-box;">&#9993; Send Mail</button><button type="submit" name="save_mail_draft" formnovalidate class="btn btn-edit" style="width:172px;height:42px;margin:0;padding:8px 12px;font-size:14px;font-weight:800;background:#ffb703;border-color:#ffb703;color:#0b1310;display:inline-flex;align-items:center;justify-content:center;text-align:center;box-sizing:border-box;">&#128221; Save to Drafts</button></div>
    </form>
  </div>
  <?php endif; ?>
  <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;width:100%;margin-bottom:14px;">
    <button type="button" id="tabInboxFolderBtn" class="btn" onclick="switchMailFolderTab('inbox')" style="width:100%;height:44px;margin:0;font-weight:800;display:flex;align-items:center;justify-content:center;">&#128229; Inbox (<?= count($inboxMails) ?><?= $unreadInboxCount > 0 ? " &bull; " . $unreadInboxCount . " Unread" : "" ?>)</button>
    <button type="button" id="tabSentFolderBtn" class="btn btn-edit" onclick="switchMailFolderTab('sent')" style="width:100%;height:44px;margin:0;font-weight:800;display:flex;align-items:center;justify-content:center;">&#128228; Sent Mail (<?= count($sentMails) ?>)</button>
    <button type="button" id="tabDraftsFolderBtn" class="btn btn-edit" onclick="switchMailFolderTab('drafts')" style="width:100%;height:44px;margin:0;font-weight:800;display:flex;align-items:center;justify-content:center;">&#128221; Drafts (<?= count($draftMails) ?>)</button>
  </div>
  <div id="mailInboxBox" class="card" style="border-left:4px solid var(--accent-neon);">
    <h3 style="margin:0 0 10px;color:var(--accent-neon);">&#128229; Inbox (<?= count($inboxMails) ?>)</h3>
    <?php if (empty($inboxMails)): ?><p style="color:var(--text-muted);margin:0;">Your Inbox is empty.</p><?php else: ?>
    <div class="mail-folder-scroll">
      <?php foreach ($inboxMails as $m): $mJson = htmlspecialchars(json_encode($m, JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, "UTF-8"); ?>
      <div class="mail-row-item" ondblclick='openMailManagerModal(<?= $mJson ?>, "inbox")' oncontextmenu='openMailContextMenu(event, <?= $mJson ?>, "inbox")' style="background:<?= (int)$m["is_read"] === 0 ? "rgba(0,245,155,.07)" : "transparent" ?>;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;"><strong style="color:var(--accent-neon);font-size:15px;"><?= (int)$m["is_pinned"] === 1 ? "&#128204; " : "" ?><?= (int)$m["is_favorite"] === 1 ? "&#11088; " : "" ?><?= (int)$m["is_read"] === 0 ? "&#128309; " : "" ?><?= htmlspecialchars($m["subject"]) ?></strong><small style="color:#94a3b8;"><?= htmlspecialchars($m["created_at"]) ?></small></div>
        <div style="font-size:12px;color:#ffb703;margin:3px 0 6px;">From: <strong><?= htmlspecialchars($m["sender_name"]) ?></strong> (<?= strtoupper(htmlspecialchars($m["sender_role"])) ?>) &rarr; To <?= htmlspecialchars(ucfirst($m["recipient_type"])) ?>: <strong><?= htmlspecialchars($m["recipient_value"]) ?></strong></div>
        <div style="color:#f0fdf4;font-size:14px;line-height:1.5;white-space:pre-wrap;"><?= strpos((string)$m["body"], "pt-rich-mini-report") !== false ? $m["body"] : htmlspecialchars($m["body"]) ?></div><?php if (!empty($m["attachment_path"])): ?><div style="margin-top:6px;"><a href="<?= htmlspecialchars($m["attachment_path"]) ?>" target="_blank" onclick="event.stopPropagation()" style="display:inline-block;background:rgba(56,189,248,0.14);border:1px solid #38bdf8;color:#38bdf8;padding:3px 10px;border-radius:6px;font-size:12px;font-weight:700;text-decoration:none;">&#128206; <?= htmlspecialchars($m["attachment_name"] ?: "View Attachment") ?></a></div><?php endif; ?>
        <div style="display:flex;gap:14px;margin-top:8px;font-size:12px;" onclick="event.stopPropagation()">
          <a href="javascript:void(0)" onclick='openMailManagerModal(<?= $mJson ?>, "inbox")' style="color:#00f59b;font-weight:700;">&#128214; Open Popup</a>
          <a href="javascript:void(0)" onclick='replyToSystemMail(<?= $mJson ?>, "one")' style="color:#38bdf8;font-weight:700;">&#8617; Reply One</a><a href="javascript:void(0)" onclick='replyToSystemMail(<?= $mJson ?>, "many")' style="color:#a78bfa;font-weight:700;">&#8617;&#8617; Reply Many</a>
          <?php if ($isMailCrudManager): ?><a href="mail_center.php?mail_crud_action=delete&id=<?= (int)$m["mail_id"] ?>" onclick="return confirm('Delete mail?')" style="color:#f87171;font-weight:700;">&#128465; Delete</a><?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
<div id="mailSentBox" class="card" style="display:none;border-left:4px solid #ffb703;"><h3 style="margin:0 0 10px;color:#ffb703;">&#128228; Sent Mail (<?= count($sentMails) ?>)</h3><?php if (empty($sentMails)): ?><p style="color:var(--text-muted);margin:0;">No sent mails yet.</p><?php else: ?><div class="mail-folder-scroll"><?php foreach ($sentMails as $sm): $smJson = htmlspecialchars(json_encode($sm, JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, "UTF-8"); ?><div class="mail-row-item" ondblclick='openMailManagerModal(<?= $smJson ?>, "sent")' oncontextmenu='openMailContextMenu(event, <?= $smJson ?>, "sent")' style="border-bottom:1px solid #1e332b;"><div style="display:flex;justify-content:space-between;align-items:center;gap:6px;"><strong style="color:#ffb703;font-size:15px;">&#9993; <?= htmlspecialchars($sm["subject"]) ?></strong><small style="color:#94a3b8;"><?= htmlspecialchars($sm["created_at"]) ?></small></div><div style="font-size:12px;color:#38bdf8;margin:3px 0 6px;">Sent To <?= htmlspecialchars(ucfirst($sm["recipient_type"])) ?>: <strong><?= htmlspecialchars($sm["recipient_value"]) ?></strong></div><div style="color:#f0fdf4;font-size:14px;line-height:1.5;white-space:pre-wrap;"><?= strpos((string)$sm["body"], "pt-rich-mini-report") !== false ? $sm["body"] : htmlspecialchars($sm["body"]) ?></div><?php if (!empty($sm["attachment_path"])): ?><div style="margin-top:6px;"><a href="<?= htmlspecialchars($sm["attachment_path"]) ?>" target="_blank" onclick="event.stopPropagation()" style="display:inline-block;background:rgba(56,189,248,0.14);border:1px solid #38bdf8;color:#38bdf8;padding:3px 10px;border-radius:6px;font-size:12px;font-weight:700;text-decoration:none;">&#128206; <?= htmlspecialchars($sm["attachment_name"] ?: "View Attachment") ?></a></div><?php endif; ?><div style="display:flex;gap:14px;margin-top:8px;font-size:12px;" onclick="event.stopPropagation()"><a href="javascript:void(0)" onclick='openMailManagerModal(<?= $smJson ?>, "sent")' style="color:#00f59b;font-weight:700;">&#128214; Open Popup</a><?php if ($isMailCrudManager): ?><a href="javascript:void(0)" onclick='openMailManagerModal(<?= $smJson ?>, "sent", true)' style="color:#38bdf8;font-weight:700;">&#9998; Edit</a><a href="mail_center.php?mail_crud_action=delete&id=<?= (int)$sm["mail_id"] ?>" onclick="return confirm('Delete sent mail?')" style="color:#f87171;font-weight:700;">&#128465; Delete</a><?php endif; ?></div></div><?php endforeach; ?></div><?php endif; ?></div>
<div id="mailDraftsBox" class="card" style="display:none;border-left:4px solid #38bdf8;"><h3 style="margin:0 0 10px;color:#38bdf8;">&#128221; Drafts (<?= count($draftMails) ?>)</h3><?php if (empty($draftMails)): ?><p style="color:var(--text-muted);margin:0;">No saved drafts yet.</p><?php else: ?><div class="mail-folder-scroll"><?php foreach ($draftMails as $dr): $drJson = htmlspecialchars(json_encode($dr, JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, "UTF-8"); ?><div class="mail-row-item" style="background:rgba(56,189,248,.05);"><div style="display:flex;justify-content:space-between;"><strong style="color:#38bdf8;"><?= htmlspecialchars($dr["subject"] ?: "(No Subject)") ?></strong><small style="color:#94a3b8;"><?= htmlspecialchars($dr["updated_at"]) ?></small></div><div style="color:#f0fdf4;font-size:14px;margin:6px 0;"><?= htmlspecialchars($dr["body"]) ?></div><div style="display:flex;gap:14px;font-size:12px;"><a href="javascript:void(0)" onclick='loadDraftIntoComposer(<?= $drJson ?>)' style="color:#00f59b;font-weight:700;">&#9998; Continue Editing</a><a href="mail_center.php?delete_draft=<?= (int)$dr["draft_id"] ?>" style="color:#f87171;font-weight:700;">&#128465; Delete</a></div></div><?php endforeach; ?></div><?php endif; ?></div></div>
<div id="mailContextMenu"><button type="button" onclick="ctxMailOpenPopup()">&#128214; Open Mail Manager Popup</button><?php if ($canCompose): ?><button type="button" id="ctxMailReplyBtn" onclick="ctxMailReply()">&#8617; Reply</button><?php endif; ?><?php if ($isMailCrudManager): ?><button type="button" onclick="ctxMailEdit()">&#9998; Edit Mail</button><button type="button" onclick="ctxMailPin()">&#128204; Pin / Unpin</button><button type="button" onclick="ctxMailFav()">&#11088; Toggle Favorite</button><button type="button" onclick="ctxMailToggleRead()">&#10003; Toggle Read / Unread</button><button type="button" onclick="ctxMailDelete()" style="color:#ff4d6d;">&#128465; Delete Mail</button><?php endif; ?></div>
<div id="mailManagerModalOverlay" style="display:none;position:fixed;inset:0;background:rgba(4,12,9,.88);z-index:25000;align-items:center;justify-content:center;padding:16px;"><div style="background:#13201b;border:2px solid #00f59b;border-radius:14px;width:100%;max-width:860px;max-height:90vh;display:flex;flex-direction:column;overflow:hidden;"><div style="padding:14px 18px;background:#0f1a15;border-bottom:1px solid #1e332b;display:flex;justify-content:space-between;align-items:center;"><div><h3 id="mmModalSubjectTitle" style="margin:0;color:#00f59b;">Mail Details</h3><small id="mmModalMetaLine" style="color:#9eb3aa;"></small></div><button type="button" onclick="closeMailManagerModal()" style="background:#dc2626;border:1.5px solid #fca5a5;color:#fff;width:32px;height:32px;padding:0;display:inline-flex;align-items:center;justify-content:center;line-height:1;border-radius:7px;font-weight:800;cursor:pointer;">X</button></div><div id="mmModalBodyScroll" style="padding:16px 18px;overflow-y:auto;max-height:430px;color:#f0fdf4;font-size:14.5px;line-height:1.65;white-space:pre-wrap;border-bottom:1px solid #1e332b;"></div><?php if ($isMailCrudManager): ?><form method="POST" id="mmModalEditForm" style="display:none;padding:14px 18px;background:#0b1310;border-bottom:1px solid #1e332b;margin:0;"><input type="hidden" name="update_system_mail_crud" value="1"><input type="hidden" name="edit_mail_id" id="mmEditMailIdInput"><label style="font-size:12px;color:#38bdf8;">Edit Subject *</label><input type="text" name="edit_subject" id="mmEditSubjectInput" required style="margin-bottom:8px;"><label style="font-size:12px;color:#38bdf8;">Edit Body *</label><textarea name="edit_body" id="mmEditBodyInput" rows="3" required style="margin-bottom:8px;"></textarea><button type="submit" class="btn" style="margin:0;">&#128190; Save Changes</button></form><?php endif; ?><div style="padding:12px 18px;background:#0f1a15;display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;"><div style="display:flex;flex-wrap:wrap;gap:8px;"><?php if ($canCompose): ?><button type="button" id="mmModalReplyBtn" class="btn" onclick="replyFromMailManagerModal()" style="margin:0;padding:7px 13px;font-size:12.5px;">&#8617; Reply</button><?php endif; ?><?php if ($isMailCrudManager): ?><button type="button" class="btn btn-edit" onclick="toggleMailModalEditForm()" style="margin:0;padding:7px 13px;font-size:12.5px;">&#9998; Edit</button><button type="button" class="btn btn-edit" onclick="runModalMailCrud('toggle_pin')" style="margin:0;padding:7px 13px;font-size:12.5px;">&#128204; Pin</button><button type="button" class="btn btn-edit" onclick="runModalMailCrud('toggle_fav')" style="margin:0;padding:7px 13px;font-size:12.5px;">&#11088; Favorite</button><button type="button" class="btn btn-danger" onclick="runModalMailCrud('delete')" style="margin:0;padding:7px 13px;font-size:12.5px;">&#128465; Delete</button><?php endif; ?></div><button type="button" class="btn btn-edit" onclick="closeMailManagerModal()" style="margin:0;padding:7px 14px;font-size:12.5px;">Close</button><button type="button" class="btn btn-edit" onclick="printOpenedMailReport()" style="margin:0;padding:7px 13px;font-size:12.5px;border-color:#00f59b;color:#00f59b;">&#128424; Print Mail / Report</button></div></div></div>
<script>
window.IS_MAIL_CRUD_MANAGER = <?= $isMailCrudManager ? "true" : "false" ?>;
window.ACTIVE_CONTEXT_MAIL = null;
window.ACTIVE_MODAL_MAIL = null;
function switchMailFolderTab(f){var i=document.getElementById("mailInboxBox"),s=document.getElementById("mailSentBox"),d=document.getElementById("mailDraftsBox"),ib=document.getElementById("tabInboxFolderBtn"),sb=document.getElementById("tabSentFolderBtn"),db=document.getElementById("tabDraftsFolderBtn");if(!i||!s)return;i.style.display=(f==="inbox")?"block":"none";s.style.display=(f==="sent")?"block":"none";if(d)d.style.display=(f==="drafts")?"block":"none";if(ib)ib.className=(f==="inbox")?"btn":"btn btn-edit";if(sb)sb.className=(f==="sent")?"btn":"btn btn-edit";if(db)db.className=(f==="drafts")?"btn":"btn btn-edit";}
async function refreshMailReceiverOptions(){var ts=document.getElementById("mailRecTypeSelect"),rs=document.getElementById("unifiedReceiverSelect"),qi=document.getElementById("mailReceiverSearchInput");if(!ts||!rs)return;var m=ts.value,q=(qi?qi.value:"").trim();try{var r=await fetch("directory_api.php?q="+encodeURIComponent(q)+"&limit=80"),d=await r.json();rs.innerHTML="";if(m==="broadcast"){var sm=document.getElementById("mailSendModeSelect");if(sm){sm.value="one";toggleMailMultiMode();}var o=document.createElement("option");o.value="Everyone";o.textContent="Everyone (All System Users & Management)";o.selected=true;rs.appendChild(o);return;}if(m==="broadcast"){rs.multiple=false;rs.removeAttribute("size");var o=document.createElement("option");o.value="Everyone";o.textContent="Everyone (All System Users & Management)";o.selected=true;rs.appendChild(o);return;}if(m==="department"){(d.departments||[]).forEach(function(x){var o=document.createElement("option");o.value=x;o.textContent=x;rs.appendChild(o);});}else{(d.users||[]).forEach(function(u){var o=document.createElement("option");o.value=u.val;o.textContent=u.label;rs.appendChild(o);});}}catch(e){}}
async function replyToSystemMail(m,mode){if(!m)return;var p=document.getElementById("mailParentId");if(p)p.value=m.mail_id||"";var sm=document.getElementById("mailSendModeSelect");if(sm){sm.value=(mode==="many")?"many":"one";toggleMailMultiMode();}var ts=document.getElementById("mailRecTypeSelect");if(ts){ts.value="user";await refreshMailReceiverOptions();}var rs=document.getElementById("unifiedReceiverSelect");if(rs&&m.sender_name){var opt=Array.from(rs.options).find(o=>o.textContent.toLowerCase().indexOf(m.sender_name.toLowerCase())!==-1);if(opt){opt.selected=true;rs.value=opt.value;}}var sj=document.getElementById("mailSubjectInput");if(sj){sj.value=(m.subject||"").startsWith("RE:")?m.subject:("RE: "+(m.subject||""));sj.scrollIntoView({behavior:"smooth",block:"center"});}}
async function loadDraftIntoComposer(dr){var did=document.getElementById("mailDraftId");if(did)did.value=dr.draft_id||"";var ts=document.getElementById("mailRecTypeSelect");if(ts&&dr.recipient_type){ts.value=dr.recipient_type;await refreshMailReceiverOptions();}var rs=document.getElementById("unifiedReceiverSelect");if(rs&&dr.recipient_value)rs.value=dr.recipient_value;var sj=document.getElementById("mailSubjectInput");if(sj)sj.value=dr.subject||"";var bd=document.getElementById("mailBodyInput");if(bd)bd.value=dr.body||"";if(sj)sj.scrollIntoView({behavior:"smooth",block:"center"});}
function openMailContextMenu(ev,m,f){ev.preventDefault();ev.stopPropagation();window.ACTIVE_CONTEXT_MAIL=Object.assign({},m,{_folder:f});var menu=document.getElementById("mailContextMenu");if(!menu)return;var rb=document.getElementById("ctxMailReplyBtn");if(rb)rb.style.display=(f==="inbox"&&(window.IS_MAIL_CRUD_MANAGER||!m.user_already_replied))?"flex":"none";menu.style.display="block";menu.style.left=Math.min(ev.clientX,window.innerWidth-235)+"px";menu.style.top=Math.min(ev.clientY,window.innerHeight-250)+"px";}
document.addEventListener("click",function(){var menu=document.getElementById("mailContextMenu");if(menu)menu.style.display="none";});
function openMailManagerModal(m,f,ed){window.ACTIVE_MODAL_MAIL=Object.assign({},m,{_folder:f});document.getElementById("mmModalSubjectTitle").textContent=m.subject||"System Mail";document.getElementById("mmModalMetaLine").textContent="Mail #"+m.mail_id+" | From: "+m.sender_name+" ("+(m.sender_role||"").toUpperCase()+") -> To "+m.recipient_type+": "+m.recipient_value;document.getElementById("mmModalBodyScroll").textContent=m.body||"";var rb=document.getElementById("mmModalReplyBtn");if(rb)rb.style.display=(f==="inbox"&&(window.IS_MAIL_CRUD_MANAGER||!m.user_already_replied))?"inline-block":"none";var ef=document.getElementById("mmModalEditForm");if(ef){document.getElementById("mmEditMailIdInput").value=m.mail_id||"";document.getElementById("mmEditSubjectInput").value=m.subject||"";document.getElementById("mmEditBodyInput").value=m.body||"";ef.style.display=ed?"block":"none";}document.getElementById("mailManagerModalOverlay").style.display="flex";if(Number(m.is_read)===0&&f==="inbox")fetch("mail_center.php?mail_crud_action=mark_read&id="+encodeURIComponent(m.mail_id));}
function closeMailManagerModal(){document.getElementById("mailManagerModalOverlay").style.display="none";}function toggleMailMultiMode(){var m=document.getElementById("mailSendModeSelect"),rs=document.getElementById("unifiedReceiverSelect"),lb=document.getElementById("receiverBoxLabel"),ht=document.getElementById("multiSelectHint");if(!m||!rs)return;if(m.value==="many"){rs.multiple=true;rs.size=5;if(lb)lb.textContent="Select Specific Receivers (One-to-Many) *";if(ht)ht.style.display="block";}else{rs.multiple=false;rs.removeAttribute("size");if(lb)lb.textContent="Select Receiver (One-to-One) *";if(ht)ht.style.display="none";}} function toggleMailModalEditForm(){var f=document.getElementById("mmModalEditForm");if(f)f.style.display=(f.style.display==="none")?"block":"none";}function replyFromMailManagerModal(){var m=window.ACTIVE_MODAL_MAIL;closeMailManagerModal();if(m)replyToSystemMail(m);}function runModalMailCrud(a){var m=window.ACTIVE_MODAL_MAIL;if(!m||!m.mail_id)return;if(a==="delete"&&!confirm("Permanently delete Mail #"+m.mail_id+"?"))return;window.location.href="mail_center.php?mail_crud_action="+encodeURIComponent(a)+"&id="+encodeURIComponent(m.mail_id);}
function ctxMailOpenPopup(){if(window.ACTIVE_CONTEXT_MAIL)openMailManagerModal(window.ACTIVE_CONTEXT_MAIL,window.ACTIVE_CONTEXT_MAIL._folder,false);}function ctxMailReply(){if(window.ACTIVE_CONTEXT_MAIL)replyToSystemMail(window.ACTIVE_CONTEXT_MAIL);}function ctxMailEdit(){if(window.ACTIVE_CONTEXT_MAIL)openMailManagerModal(window.ACTIVE_CONTEXT_MAIL,window.ACTIVE_CONTEXT_MAIL._folder,true);}function ctxMailPin(){if(window.ACTIVE_CONTEXT_MAIL)window.location.href="mail_center.php?mail_crud_action=toggle_pin&id="+window.ACTIVE_CONTEXT_MAIL.mail_id;}function ctxMailFav(){if(window.ACTIVE_CONTEXT_MAIL)window.location.href="mail_center.php?mail_crud_action=toggle_fav&id="+window.ACTIVE_CONTEXT_MAIL.mail_id;}function ctxMailToggleRead(){if(window.ACTIVE_CONTEXT_MAIL)window.location.href="mail_center.php?mail_crud_action=toggle_read&id="+window.ACTIVE_CONTEXT_MAIL.mail_id;}function ctxMailDelete(){if(window.ACTIVE_CONTEXT_MAIL&&confirm("Delete Mail #"+window.ACTIVE_CONTEXT_MAIL.mail_id+"?"))window.location.href="mail_center.php?mail_crud_action=delete&id="+window.ACTIVE_CONTEXT_MAIL.mail_id;}
</script>
<?php include "footer.php"; ?>
</body></html>
