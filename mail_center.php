<?php
require_once 'db.php';
require_once 'currency_helper.php';
require_once 'rbac_helper.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
ensureRbacAndMailSchema($pdo);
$uid = (int)$_SESSION['user_id'];
$role = (string)($_SESSION['role'] ?? 'tourist');
$canCompose = userCanComposeMail($pdo);
$uStmt = $pdo->prepare("SELECT full_name, email, role, department_name, can_send_mail FROM users WHERE user_id = ?");
$uStmt->execute([$uid]);
$me = $uStmt->fetch(PDO::FETCH_ASSOC) ?: [];
$myName = (string)($me['full_name'] ?? $_SESSION['full_name'] ?? 'User');
$myEmail = (string)($me['email'] ?? '');
$myDept = (string)($me['department_name'] ?? '');
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_system_mail'])) {
    if (!$canCompose) {
        $flash = "Error: Read-Only Mail status. Request Administration to upgrade your Mail Rights.";
    } else {
        $recType = ($_POST['recipient_type'] ?? 'department') === 'user' ? 'user' : 'department';
        $recVal  = trim((string)($_POST['recipient_value'] ?? ''));
        $subj    = trim((string)($_POST['subject'] ?? ''));
        $bodyTxt = trim((string)($_POST['body'] ?? ''));
        $parentId = !empty($_POST['parent_mail_id']) ? (int)$_POST['parent_mail_id'] : null;
        if ($recVal !== '' && $subj !== '' && $bodyTxt !== '') {
            $ins = $pdo->prepare("INSERT INTO system_mails (parent_mail_id, sender_id, sender_name, sender_role, sender_department, recipient_type, recipient_value, subject, body) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $ins->execute([$parentId, $uid, $myName, $role, $myDept !== '' ? $myDept : ucfirst($role), $recType, $recVal, $subj, $bodyTxt]);
            $flash = "Mail sent successfully to " . htmlspecialchars($recVal) . "!";
        } else {
            $flash = "Error: Please select a recipient, enter a subject, and write your message.";
        }
    }
}
if (isset($_GET['mark_mail_read'])) {
    $pdo->prepare("UPDATE system_mails SET is_read = 1 WHERE mail_id = ?")->execute([(int)$_GET['mark_mail_read']]);
}
if (in_array($role, ['director', 'admin'], true)) {
    $mails = $pdo->query("SELECT * FROM system_mails ORDER BY mail_id DESC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $mStmt = $pdo->prepare("SELECT * FROM system_mails WHERE sender_id = ? OR (recipient_type = 'user' AND (recipient_value = ? OR recipient_value = ?)) OR (recipient_type = 'department' AND ? != '' AND recipient_value = ?) ORDER BY mail_id DESC LIMIT 150");
    $mStmt->execute([$uid, (string)$uid, $myEmail, $myDept, $myDept]);
    $mails = $mStmt->fetchAll(PDO::FETCH_ASSOC);
}
$inboxMails = [];
$sentMails  = [];
foreach ($mails as $mItem) {
    if ((int)($mItem['sender_id'] ?? 0) === $uid) {
        $sentMails[] = $mItem;
    } else {
        $inboxMails[] = $mItem;
    }
}
$unreadInboxCount = count(array_filter($inboxMails, fn($x) => (int)($x['is_read'] ?? 0) === 0));
$draftMails = [];
try { $dSt = $pdo->prepare("SELECT * FROM system_mail_drafts WHERE user_id = ? ORDER BY updated_at DESC, draft_id DESC"); $dSt->execute([$uid]); $draftMails = $dSt->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$departments = getSystemDepartments();
$directoryUsers = $pdo->query("SELECT user_id, full_name, username, email, role, department_name FROM users ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>System Mail Center - Pearl Discovery and Tourism Uganda</title><link rel="stylesheet" href="style.css?v=20261220"></head>
<body>
<?php include 'navbar.php'; ?>
<div class="container" style="max-width:1160px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
        <div><h2 style="margin:0;">&#9993; System Mail &amp; Departmental Communications</h2><p style="margin:4px 0 0; color:var(--text-muted); font-size:13.5px;">Pearl Discovery and Tourism Uganda — Secure internal messaging across Top Management, Administration, Departments &amp; Upgraded Users.</p></div>
        <span style="padding:6px 14px; border-radius:20px; font-size:12.5px; font-weight:700; background:rgba(0,245,155,0.12); color:var(--accent-neon);"><?= $canCompose ? 'Direct Compose & Reply Rights Active' : 'Read-Only Inbox (Upgrade Required)' ?></span>
    </div>
    <?php if ($flash): ?><div class="alert <?= strpos($flash, 'Error') === 0 ? 'error' : '' ?>"><?= $flash ?></div><?php endif; ?>
    <?php if ($canCompose): ?>
        <div class="card" style="margin-bottom:20px; border:1px solid var(--accent-neon);">
            <h3 style="margin-top:0; color:var(--accent-neon);">Compose / Reply System Mail</h3>
            <form method="POST">
                <input type="hidden" name="parent_mail_id" id="mailParentId" value="">
                <div style="margin-bottom:10px;">
                    <label style="font-size:12.5px; color:#38bdf8;">&#128269; Quick Search Receiver (Name, @Username, Email, Role, or Department):</label>
                    <div style="display:flex; gap:8px; align-items:center;"><input type="text" id="mailReceiverSearchInput" oninput="refreshMailReceiverOptions()" onkeydown="if(event.key==='Enter'){event.preventDefault();refreshMailReceiverOptions();}" placeholder="Type to filter departments, directors, admins, staff, or users..." style="flex:1; margin:0; padding:8px 12px;"><button type="button" class="btn btn-edit" onclick="refreshMailReceiverOptions()" style="margin:0; padding:8px 16px; white-space:nowrap;">&#128269; Search</button></div>
                </div>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px;">
                    <div>
                        <label>Send To Type *</label>
                        <select name="recipient_type" id="mailRecTypeSelect" onchange="refreshMailReceiverOptions()">
                            <option value="department">Company Department</option>
                            <option value="user">Specific System User / Staff / Admin</option>
                        </select>
                    </div>
                    <div>
                        <label id="selectReceiverLabel">Select Receiver *</label>
                        <select name="recipient_value" id="unifiedReceiverSelect" required><?php foreach ($departments as $dName): ?><option value="<?= htmlspecialchars($dName) ?>"><?= htmlspecialchars($dName) ?></option><?php endforeach; ?></select>
                    </div>
                </div>
                <label>Subject *</label><input type="text" name="subject" id="mailSubjectInput" required placeholder="Enter mail subject...">
                <label>Message Body *</label><textarea name="body" id="mailBodyInput" rows="3" required placeholder="Type your message..."></textarea>
                <button type="submit" name="send_system_mail" class="btn">&#9993; Send Mail</button>
            </form>
        </div>
    <?php endif; ?>
    <!-- End-to-End Balanced Folder Switcher Tabs: Inbox vs Sent Mail -->
    <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; width:100%; margin-bottom:14px;">
        <button type="button" id="tabInboxFolderBtn" class="btn" onclick="switchMailFolderTab('inbox')" style="width:100%; height:44px; margin:0; padding:8px 12px; font-size:14px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center;">
            &#128229; Inbox (<?= count($inboxMails) ?><?= $unreadInboxCount > 0 ? ' &bull; ' . $unreadInboxCount . ' Unread' : '' ?>)
        </button>
        <button type="button" id="tabSentFolderBtn" class="btn btn-edit" onclick="switchMailFolderTab('sent')" style="width:100%; height:44px; margin:0; padding:8px 12px; font-size:14px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center;">
            &#128228; Sent Mail (<?= count($sentMails) ?>)</button>
        <button type="button" id="tabDraftsFolderBtn" class="btn btn-edit" onclick="switchMailFolderTab('drafts')" style="width:100%; height:44px; margin:0; padding:8px 12px; font-size:13.5px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center; white-space:nowrap; box-sizing:border-box;">&#128221; Drafts (<?= count($draftMails) ?>)</button>
    </div>

    <!-- BOX 1: INBOX -->
    <div id="mailInboxBox" class="card" style="border-left:4px solid var(--accent-neon);">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <h3 style="margin:0; color:var(--accent-neon);">&#128229; Inbox — Received Communications (<?= count($inboxMails) ?>)</h3>
            <?php if ($unreadInboxCount > 0): ?>
                <span style="background:rgba(0,245,155,0.16); color:#00f59b; padding:3px 10px; border-radius:14px; font-size:12px; font-weight:700;"><?= $unreadInboxCount ?> Unread</span>
            <?php endif; ?>
        </div>
        <?php if (empty($inboxMails)): ?>
            <p style="color:var(--text-muted); margin:0;">Your Inbox is empty.</p>
        <?php else: ?>
            <div style="max-height:460px; overflow-y:auto; padding-right:8px;">
                <?php foreach ($inboxMails as $m): ?>
                    <div style="padding:13px 15px; border-bottom:1px solid #1e332b; background:<?= (int)$m['is_read'] === 0 ? 'rgba(0,245,155,0.07)' : 'transparent' ?>;">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
                            <strong style="color:var(--accent-neon); font-size:15px;"><?= (int)$m['is_read'] === 0 ? '&#128309; ' : '' ?><?= htmlspecialchars($m['subject']) ?></strong>
                            <small style="color:#94a3b8;"><?= htmlspecialchars($m['created_at']) ?></small>
                        </div>
                        <div style="font-size:12px; color:#ffb703; margin:3px 0 6px;">
                            From: <strong><?= htmlspecialchars($m['sender_name']) ?></strong> (<?= strtoupper(htmlspecialchars($m['sender_role'])) ?>) &rarr; To <?= htmlspecialchars(ucfirst($m['recipient_type'])) ?>: <strong><?= htmlspecialchars($m['recipient_value']) ?></strong>
                        </div>
                        <div style="color:#f0fdf4; font-size:14px; line-height:1.5; white-space:pre-wrap;"><?= htmlspecialchars($m['body']) ?></div>
                        <div style="display:flex; gap:14px; margin-top:8px; font-size:12px;">
                            <?php if ((int)$m['is_read'] === 0): ?>
                                <a href="mail_center.php?mark_mail_read=<?= (int)$m['mail_id'] ?>" style="color:#00f59b; font-weight:700;">&#10003; Mark Read</a>
                            <?php endif; ?>
                            <?php if ($canCompose): ?>
                                <a href="javascript:void(0)" onclick='replyToSystemMail(<?= json_encode($m, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>)' style="color:#38bdf8; font-weight:700;">&#8617; Reply</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- BOX 2: SENT MAIL -->
    <div id="mailSentBox" class="card" style="display:none; border-left:4px solid #ffb703;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <h3 style="margin:0; color:#ffb703;">&#128228; Sent Mail — Outgoing Communications (<?= count($sentMails) ?>)</h3>
        </div>
        <?php if (empty($sentMails)): ?>
            <p style="color:var(--text-muted); margin:0;">You have not sent any system mails yet.</p>
        <?php else: ?>
            <div style="max-height:460px; overflow-y:auto; padding-right:8px;">
                <?php foreach ($sentMails as $sm): ?>
                    <div style="padding:13px 15px; border-bottom:1px solid #1e332b;">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
                            <strong style="color:#ffb703; font-size:15px;">&#9993; <?= htmlspecialchars($sm['subject']) ?></strong>
                            <small style="color:#94a3b8;"><?= htmlspecialchars($sm['created_at']) ?></small>
                        </div>
                        <div style="font-size:12px; color:#38bdf8; margin:3px 0 6px;">
                            Sent To <?= htmlspecialchars(ucfirst($sm['recipient_type'])) ?>: <strong><?= htmlspecialchars($sm['recipient_value']) ?></strong>
                        </div>
                        <div style="color:#f0fdf4; font-size:14px; line-height:1.5; white-space:pre-wrap;"><?= htmlspecialchars($sm['body']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<div id="mailDraftsBox" class="card" style="display:none; border-left:4px solid #38bdf8;"><h3 style="margin:0 0 10px; color:#38bdf8;">&#128221; Drafts — Unsent Saved Messages (<?= count($draftMails) ?>)</h3><?php if (empty($draftMails)): ?><p style="color:var(--text-muted); margin:0;">No saved drafts yet.</p><?php else: ?><div style="max-height:460px; overflow-y:auto; padding-right:8px;"><?php foreach ($draftMails as $dr): ?><div style="padding:13px 15px; border-bottom:1px solid #1e332b; background:rgba(56,189,248,0.05);"><div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;"><strong style="color:#38bdf8; font-size:15px;">&#128221; <?= htmlspecialchars($dr["subject"] ?: "(No Subject)") ?></strong><small style="color:#94a3b8;">Saved: <?= htmlspecialchars($dr["updated_at"]) ?></small></div><div style="font-size:12px; color:#ffb703; margin:3px 0 6px;">Target <?= htmlspecialchars(ucfirst($dr["recipient_type"])) ?>: <strong><?= htmlspecialchars($dr["recipient_value"] ?: "Not selected") ?></strong></div><div style="color:#f0fdf4; font-size:14px; line-height:1.5; white-space:pre-wrap;"><?= htmlspecialchars($dr["body"]) ?></div><div style="display:flex; gap:14px; margin-top:8px; font-size:12.5px;"><?php if ($canCompose): ?><a href="javascript:void(0)" onclick='loadDraftIntoComposer(<?= json_encode($dr, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>)' style="color:#00f59b; font-weight:700;">&#9998; Continue Editing</a><?php endif; ?><a href="mail_center.php?delete_draft=<?= (int)$dr["draft_id"] ?>" onclick="return confirm('Delete this draft?')" style="color:#f87171; font-weight:700;">&#128465; Delete Draft</a></div></div><?php endforeach; ?></div><?php endif; ?></div>
<script>
window.MAIL_DEPARTMENTS_DATA = <?= json_encode(array_values($departments), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
window.MAIL_USERS_DATA = <?= json_encode(array_map(function($du) {
    $uname = !empty($du["username"]) ? "@" . $du["username"] : "";
    $tierLabel = strtoupper((string)($du["role"] ?? "tourist"));
    $deptPart = !empty($du["department_name"]) ? " | Dept: " . $du["department_name"] : "";
    $emailPart = !empty($du["email"]) ? " | " . $du["email"] : "";
    return [
        "val" => (string)($du["email"] ?: $du["user_id"]),
        "label" => trim($du["full_name"] . ($uname ? " ($uname)" : "") . " — [$tierLabel$deptPart$emailPart]"),
        "search" => strtolower(trim($du["full_name"] . " " . ($du["username"] ?? "") . " " . ($du["email"] ?? "") . " " . ($du["role"] ?? "") . " " . ($du["department_name"] ?? "")))
    ];
}, $directoryUsers), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
let mailSearchTimer = null;
async function refreshMailReceiverOptions() {
    var typeSel = document.getElementById("mailRecTypeSelect");
    var recSel  = document.getElementById("unifiedReceiverSelect");
    var qInput  = document.getElementById("mailReceiverSearchInput");
    if (!typeSel || !recSel) return;
    var mode = typeSel.value;
    var q = (qInput ? qInput.value : "").trim();
    try {
        var res = await fetch("directory_api.php?q=" + encodeURIComponent(q) + "&limit=80");
        var data = await res.json();
        recSel.innerHTML = "";
        if (mode === "department") {
            var depts = data.departments || [];
            if (depts.length === 0) { var o0 = document.createElement("option"); o0.value = ""; o0.textContent = "-- No matching department found --"; recSel.appendChild(o0); return; }
            depts.forEach(function(dName) { var o = document.createElement("option"); o.value = dName; o.textContent = dName; recSel.appendChild(o); });
        } else {
            var users = data.users || [];
            if (users.length === 0) { var u0 = document.createElement("option"); u0.value = ""; u0.textContent = "-- No matching Director, Admin, Staff, or User found --"; recSel.appendChild(u0); return; }
            users.forEach(function(uObj) { var o = document.createElement("option"); o.value = uObj.val; o.textContent = uObj.label; recSel.appendChild(o); });
        }
    } catch (e) {}
}
function switchMailFolderTab(folder){var i=document.getElementById("mailInboxBox"),s=document.getElementById("mailSentBox"),d=document.getElementById("mailDraftsBox"),ib=document.getElementById("tabInboxFolderBtn"),sb=document.getElementById("tabSentFolderBtn"),db=document.getElementById("tabDraftsFolderBtn");if(!i||!s)return;i.style.display=(folder==="inbox")?"block":"none";s.style.display=(folder==="sent")?"block":"none";if(d)d.style.display=(folder==="drafts")?"block":"none";ib.className=(folder==="inbox")?"btn":"btn btn-edit";sb.className=(folder==="sent")?"btn":"btn btn-edit";if(db)db.className=(folder==="drafts")?"btn":"btn btn-edit";}
async function loadDraftIntoComposer(dr){var did=document.getElementById("mailDraftId");if(did)did.value=dr.draft_id||"";var ts=document.getElementById("mailRecTypeSelect");if(ts&&dr.recipient_type){ts.value=dr.recipient_type;await refreshMailReceiverOptions();}var rs=document.getElementById("unifiedReceiverSelect");if(rs&&dr.recipient_value)rs.value=dr.recipient_value;var sj=document.getElementById("mailSubjectInput");if(sj)sj.value=dr.subject||"";var bd=document.getElementById("mailBodyInput");if(bd)bd.value=dr.body||"";if(sj)sj.scrollIntoView({behavior:"smooth",block:"center"});}
function replyToSystemMail(m) {
    document.getElementById("mailParentId").value = m.mail_id || "";
    document.getElementById("mailSubjectInput").value = "RE: " + (m.subject || "");
    document.getElementById("mailSubjectInput").scrollIntoView({ behavior: "smooth", block: "center" });
}
document.addEventListener("DOMContentLoaded", refreshMailReceiverOptions);
</script>
<?php include "footer.php"; ?>
</body>
</html>
