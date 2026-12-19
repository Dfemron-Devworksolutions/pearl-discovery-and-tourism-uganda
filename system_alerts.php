<?php
require_once 'db.php';
require_once 'currency_helper.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { header("Location: index.php"); exit; }
$allUsersList = [];
try { $allUsersList = $pdo->query("SELECT user_id, full_name, email, role FROM users ORDER BY full_name ASC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>System Alerts - Pearl Discovery and Tourism Uganda</title>
<link rel="stylesheet" href="style.css">
<style>
#adminAlertsListContainer { max-height: 520px; overflow-y: scroll !important; scrollbar-width: thin; scrollbar-color: #00f59b #0b1310; }
#adminAlertsListContainer::-webkit-scrollbar { width: 9px; }
#adminAlertsListContainer::-webkit-scrollbar-track { background: #0b1310; border-left: 1px solid #1e332b; }
#adminAlertsListContainer::-webkit-scrollbar-thumb { background: #00f59b; border-radius: 6px; }
.alert-feed-item { padding: 13px 16px; border-bottom: 1px solid #1e332b; border-left: 4px solid transparent; font-size: 13px; cursor: pointer; transition: background-color 0.18s ease, border-left-color 0.18s ease, transform 0.14s ease; }
.alert-feed-item:hover { background: rgba(0, 245, 155, 0.11) !important; border-left-color: #00f59b; transform: translateX(3px); }
#alertContextMenu { display: none; position: fixed; z-index: 25000; background: #0b1310; border: 1.5px solid #00f59b; border-radius: 9px; min-width: 210px; box-shadow: 0 14px 36px rgba(0,0,0,0.85); padding: 6px 0; }
.alert-ctx-item { padding: 8px 14px; font-size: 13px; color: #f0fdf4; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: background 0.15s ease, color 0.15s ease; }
.alert-ctx-item:hover { background: rgba(0, 245, 155, 0.16); color: #00f59b; }
#alertReaderModalOverlay { display: none; position: fixed; inset: 0; background: rgba(4, 12, 9, 0.82); z-index: 26000; align-items: center; justify-content: center; padding: 16px; }
.alert-reader-card { background: #13201b; border: 2px solid #00f59b; border-radius: 12px; width: 100%; max-width: 560px; box-shadow: 0 20px 50px rgba(0,0,0,0.9); overflow: hidden; display: flex; flex-direction: column; }
.alert-reader-body-scroll { max-height: 230px; overflow-y: scroll; padding: 14px 18px; background: #0b1310; border-top: 1px solid #1e332b; border-bottom: 1px solid #1e332b; color: #f0fdf4; font-size: 14px; line-height: 1.6; white-space: pre-wrap; word-break: break-word; scrollbar-width: thin; scrollbar-color: #ffb703 #0b1310; }
.alert-reader-body-scroll::-webkit-scrollbar { width: 8px; }
.alert-reader-body-scroll::-webkit-scrollbar-track { background: #0b1310; }
.alert-reader-body-scroll::-webkit-scrollbar-thumb { background: #ffb703; border-radius: 5px; }
</style>
</head>
<body>
<?php include 'navbar.php'; ?>
<div class="container" style="max-width: 1180px;">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
    <div>
      <h2 style="margin:0;">&#128276; System Alerts &amp; Live Security / Telemetry Feed</h2>
      <p style="margin:4px 0 0; color:var(--text-muted); font-size:13.5px;">Admin-only monitoring — Scroll through messages, or <strong>double-click / right-click</strong> any message to open it in the Popup Reader.</p>
    </div>
    <span id="alertsSummaryBadge" style="font-size:13px; color:var(--accent-neon); background:var(--accent-neon-soft); padding:6px 14px; border-radius:20px; font-weight:700;">Loading...</span>
  </div>
  <div style="background:#13201b; border:1px solid var(--border-color); border-radius:10px; padding:12px 16px; margin-bottom:16px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
      <label style="margin:0; font-size:13px; cursor:pointer;"><input type="checkbox" id="selectAllPageAlerts" onchange="document.querySelectorAll('.alert-select-cb').forEach(cb => cb.checked = this.checked)" style="width:auto; margin-right:5px;"> Select All</label>
      <select id="adminAlertFilterMenu" onchange="handleAdminAlertMenu(this)" style="margin:0; padding:6px 10px; font-size:13px; width:auto; background:#0b1310; color:#00f59b; border:1px solid #00f59b; border-radius:6px;">
        <option value="all">View: All Alerts</option>
        <option value="new">New (Last 1 Hr)</option>
        <option value="unread">Unread</option>
        <option value="read">Read</option>
        <option value="mark">Mark (Selected)</option>
        <option value="mark_all">Mark all (As Read)</option>
        <option value="delete_selected">Delete (Selected)</option>
      </select>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <button type="button" class="btn btn-edit" style="margin:0; padding:6px 12px; font-size:12.5px;" onclick="quickBulkAlerts('mark_all')">&#10003; Mark All Read</button>
      <button type="button" class="btn btn-danger" style="margin:0; padding:6px 12px; font-size:12.5px;" onclick="quickBulkAlerts('delete_selected')">&#128465; Delete Selected</button>
    </div>
  </div>
  <div id="adminAlertsListContainer" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px;"><div style="padding:18px; color:var(--text-muted); font-size:13.5px;">Loading real-time system alerts...</div></div>
</div>
<div id="alertContextMenu">
  <div class="alert-ctx-item" onclick="ctxOpenReader()">&#128214; Open &amp; Read Message</div>
  <div class="alert-ctx-item" onclick="ctxToggleFav()">&#11088; Mark / Unmark Favorite</div>
  <div class="alert-ctx-item" onclick="ctxTogglePin()">&#128204; Pin / Unpin Alert</div>
  <div class="alert-ctx-item" onclick="ctxDistribute()">&#128228; Distribute Msg</div>
  <div class="alert-ctx-item" onclick="ctxBroadcast()">&#128226; Broadcast Msg</div>
  <div class="alert-ctx-item" style="color:#f87171; border-top:1px solid #1e332b;" onclick="ctxDelete()">&#128465; Delete Message</div>
</div>
<div id="alertReaderModalOverlay" onclick="if (event.target === this) closeAlertReaderModal()">
  <div class="alert-reader-card">
    <div style="padding:14px 18px; display:flex; justify-content:space-between; align-items:flex-start; gap:12px; background:#13201b;">
      <div>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
          <span id="readerSeverityBadge" style="font-size:11px; font-weight:700; padding:2px 8px; border-radius:4px; background:rgba(0,245,155,0.15); color:#00f59b;">INFO</span>
          <small id="readerMetaLine" style="color:#9eb3aa; font-size:12px;"></small>
        </div>
        <h3 id="readerTitleText" style="margin:6px 0 0; color:#f0fdf4; font-size:16.5px;">System Alert Message</h3>
      </div>
      <button type="button" onclick="closeAlertReaderModal()" title="Close Window (X)" style="background:#2a1215; border:1px solid #ef4444; color:#fca5a5; width:30px; height:30px; border-radius:6px; font-size:15px; font-weight:700; cursor:pointer; flex-shrink:0;">X</button>
    </div>
    <div id="readerMessageBody" class="alert-reader-body-scroll"></div>
    <div id="readerTelemetryLine" style="padding:8px 18px; background:#0f1a15; color:#ffb703; font-size:12px; display:none;"></div>
    <div id="readerDistributeBox" style="display:none; padding:10px 18px; background:#0f1a15; border-top:1px solid #1e332b;">
      <label style="font-size:12px; color:#00f59b; display:block; margin-bottom:4px;">Select or Enter Recipient (Staff / Client / Department):</label>
      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <input type="text" id="readerDistributeInput" list="ugStaffUsersList" placeholder="Type name, role, or email..." style="flex:1; margin:0; padding:6px 10px; font-size:12.5px;">
        <datalist id="ugStaffUsersList">
          <?php foreach ($allUsersList as $uRow): ?>
            <option value="<?= htmlspecialchars($uRow['full_name'] . ' (' . $uRow['role'] . ' - ' . $uRow['email'] . ')') ?>">
          <?php endforeach; ?>
        </datalist>
        <button type="button" class="btn" onclick="submitDistributeMsg()" style="margin:0; padding:6px 12px; font-size:12px;">Send Now</button>
      </div>
    </div>
    <div id="readerActionStatus" style="display:none; padding:7px 18px; background:rgba(0,245,155,0.12); color:#00f59b; font-size:12px; font-weight:600;"></div>
    <div style="padding:12px 16px; background:#13201b; border-top:1px solid #1e332b; display:flex; flex-wrap:wrap; gap:8px; justify-content:space-between; align-items:center;">
      <div style="display:flex; flex-wrap:wrap; gap:6px;">
        <button type="button" class="btn btn-edit" onclick="closeAlertReaderModal()" style="margin:0; padding:6px 11px; font-size:12px;">Close</button>
        <button type="button" class="btn btn-danger" onclick="deleteCurrentReaderAlert()" style="margin:0; padding:6px 11px; font-size:12px;">&#128465; Delete</button>
      </div>
      <div style="display:flex; flex-wrap:wrap; gap:6px;">
        <button type="button" id="readerFavBtn" class="btn btn-edit" onclick="toggleFavoriteCurrentReaderAlert()" style="margin:0; padding:6px 11px; font-size:12px;">&#11088; Mark Favorite</button>
        <button type="button" class="btn btn-edit" onclick="toggleDistributeBox()" style="margin:0; padding:6px 11px; font-size:12px;">&#128228; Distribute Msg</button>
        <button type="button" class="btn" onclick="broadcastCurrentReaderAlert()" style="margin:0; padding:6px 11px; font-size:12px;">&#128226; Broadcast Msg</button>
      </div>
    </div>
  </div>
</div>
