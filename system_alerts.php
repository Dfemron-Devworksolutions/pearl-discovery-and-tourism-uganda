<?php
require_once 'db.php';
require_once 'currency_helper.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { header("Location: index.php"); exit; }
$allUsersList = [];
try { $allUsersList = $pdo->query("SELECT user_id, full_name, email, role FROM users ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$initialAlerts = [];
$initialUnread = 0;
try {
    $initialUnread = (int)$pdo->query("SELECT COUNT(*) FROM admin_alerts WHERE is_read = 0")->fetchColumn();
    $initialAlerts = $pdo->query("SELECT * FROM admin_alerts ORDER BY is_pinned DESC, is_favorite DESC, alert_id DESC LIMIT 250")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>System Alerts - Pearl Discovery and Tourism Uganda</title>
<link rel="stylesheet" href="style.css?v=20261220">
<style>
#adminAlertsListContainer { height: 540px; min-height: 540px; max-height: 540px; overflow-y: scroll !important; scrollbar-width: auto; scrollbar-color: #00f59b #0b1310; }
#adminAlertsListContainer::-webkit-scrollbar { width: 16px; }
#adminAlertsListContainer::-webkit-scrollbar-track { background: #0b1310; border-left: 1px solid #1e332b; }
#adminAlertsListContainer::-webkit-scrollbar-thumb { background: #00f59b; border-radius: 8px; border: 3px solid #0b1310; }
.alert-feed-item { padding: 13px 16px; border-bottom: 1px solid #1e332b; border-left: 4px solid transparent; font-size: 13px; cursor: pointer; transition: background-color 0.18s ease, border-left-color 0.18s ease, transform 0.14s ease; }
.alert-feed-item:hover { background: rgba(0, 245, 155, 0.11) !important; border-left-color: #00f59b; transform: translateX(3px); }
#alertContextMenu { display: none; position: fixed; z-index: 25000; background: #0b1310; border: 1.5px solid #00f59b; border-radius: 9px; min-width: 210px; box-shadow: 0 14px 36px rgba(0,0,0,0.85); padding: 6px 0; }
.alert-ctx-item { padding: 8px 14px; font-size: 13px; color: #f0fdf4; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: background 0.15s ease, color 0.15s ease; }
.alert-ctx-item:hover { background: rgba(0, 245, 155, 0.16); color: #00f59b; }
#alertReaderModalOverlay { display: none; position: fixed; inset: 0; background: rgba(4, 12, 9, 0.82); z-index: 26000; align-items: center; justify-content: center; padding: 16px; }
.alert-reader-card { background: #13201b; border: 2px solid #00f59b; border-radius: 12px; width: 100%; max-width: 560px; box-shadow: 0 20px 50px rgba(0,0,0,0.9); overflow: hidden; display: flex; flex-direction: column; }
.alert-reader-body-scroll { max-height: 230px; overflow-y: scroll; padding: 14px 18px; background: #0b1310; border-top: 1px solid #1e332b; border-bottom: 1px solid #1e332b; color: #f0fdf4; font-size: 14px; line-height: 1.6; white-space: pre-wrap; word-break: break-word; scrollbar-width: auto; scrollbar-color: #ffb703 #0b1310; }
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
    <span id="alertsSummaryBadge" style="font-size:13px; color:var(--accent-neon); background:var(--accent-neon-soft); padding:6px 14px; border-radius:20px; font-weight:700;"><?= $initialUnread ?> Unread &bull; <?= count($initialAlerts) ?> Total Messages</span>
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
      <button type="button" onclick="closeAlertReaderModal()" title="Close Window (X)" style="background:#2a1215; border:1px solid #ef4444; color:#fca5a5; width:32px; height:32px; padding:0; margin:0; display:inline-flex; align-items:center; justify-content:center; line-height:1; border-radius:6px; font-size:15px; font-weight:700; cursor:pointer; flex-shrink:0;">X</button>
    </div>
    <div id="readerMessageBody" class="alert-reader-body-scroll"></div>
    <div id="readerTelemetryLine" style="padding:8px 18px; background:#0f1a15; color:#ffb703; font-size:12px; display:none;"></div>
    <div id="readerDistributeBox" style="display:none; padding:12px 18px; background:#0f1a15; border-top:1px solid #1e332b;">
      <label style="font-size:12px; color:#00f59b; font-weight:700; display:block; margin-bottom:6px;">
        Distribute to Multiple Users &amp; Departments:
      </label>

      <!-- Quick Search Bar + Search Button -->
      <div style="display:flex; gap:6px; margin-bottom:8px;">
        <input type="text" id="readerRecipientSearchInput" oninput="filterDistributeOptions()" onkeydown="if(event.key==='Enter'){event.preventDefault(); filterDistributeOptions();}" placeholder="Search user name, email, role, or department..." style="flex:1; margin:0; padding:6px 10px; font-size:12.5px; background:#0b1310; color:#f0fdf4; border:1px solid #1e332b; border-radius:6px;">
        <button type="button" class="btn btn-edit" onclick="filterDistributeOptions()" style="margin:0; padding:6px 12px; font-size:12px; white-space:nowrap;">&#128269; Search</button>
      </div>

      <!-- Filtered Dropdown + Add Recipient Button -->
      <div style="display:flex; gap:6px; margin-bottom:8px; flex-wrap:wrap;">
        <select id="readerDistributeSelect" onchange="addRecipientFromDropdown()" style="flex:1; min-width:220px; margin:0; padding:6px 10px; font-size:12.5px; background:#0b1310; color:#00f59b; border:1px solid #00f59b; border-radius:6px;">
          <option value="">-- Select User or Department to Add --</option>
        </select>
        <button type="button" class="btn btn-edit" onclick="addRecipientFromDropdown()" style="margin:0; padding:6px 11px; font-size:12px; white-space:nowrap;">+ Add</button>
      </div>

      <!-- Selected Recipients Chips Container -->
      <div id="selectedRecipientsChips" style="display:flex; flex-wrap:wrap; gap:6px; min-height:26px; padding:6px; background:#0b1310; border:1px dashed #1e332b; border-radius:6px; margin-bottom:8px;">
        <small style="color:#94a3b8; font-size:11.5px;">No recipients added yet — choose one or more users/departments above.</small>
      </div>

      <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
        <button type="button" onclick="clearSelectedRecipients()" style="background:transparent; border:none; color:#94a3b8; font-size:11.5px; cursor:pointer; text-decoration:underline;">Clear All</button>
        <button type="button" class="btn" onclick="submitDistributeMsg()" style="margin:0; padding:6px 14px; font-size:12.5px; font-weight:700;">&#128228; Send Now</button>
      </div>
    </div>
        <div id="readerSendMailBox" style="display:none; padding:12px 18px; background:#0f1a15; border-top:1px solid #1e332b;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
        <label style="font-size:12px; color:#38bdf8; font-weight:700; margin:0;">&#9993; Send Custom Mail to Departments &amp; Users:</label>
        <a href="mail_center.php" style="font-size:11.5px; color:#00f59b; text-decoration:underline;">Open Full Mail Inbox &rarr;</a>
      </div>
      <div style="display:flex; gap:6px; margin-bottom:6px;">
        <input type="text" id="mailRecipientSearchInput" oninput="filterMailRecipientOptions()" placeholder="Search department, user name, or email..." style="flex:1; margin:0; padding:6px 10px; font-size:12px; background:#0b1310; color:#f0fdf4; border:1px solid #1e332b; border-radius:6px;">
        <select id="mailRecipientSelect" onchange="addMailRecipientFromDropdown()" style="flex:1; margin:0; padding:6px 10px; font-size:12px; background:#0b1310; color:#38bdf8; border:1px solid #38bdf8; border-radius:6px;">
          <option value="">-- Add Department / User --</option>
        </select>
      </div>
      <div id="selectedMailRecipientsChips" style="display:flex; flex-wrap:wrap; gap:5px; min-height:24px; padding:5px; background:#0b1310; border:1px dashed #1e332b; border-radius:6px; margin-bottom:6px;">
        <small style="color:#94a3b8; font-size:11px;">Add one or more Departments or Users above...</small>
      </div>
      <input type="text" id="readerCustomMailSubject" placeholder="Mail Subject..." style="width:100%; box-sizing:border-box; margin:0 0 6px; padding:6px 10px; font-size:12px; background:#0b1310; color:#f0fdf4; border:1px solid #1e332b; border-radius:6px;">
      <textarea id="readerCustomMailBody" rows="3" placeholder="Write custom mail message here..." style="width:100%; box-sizing:border-box; margin:0 0 6px; padding:6px 10px; font-size:12px; background:#0b1310; color:#f0fdf4; border:1px solid #1e332b; border-radius:6px;"></textarea>
      <div style="display:flex; justify-content:flex-end; gap:8px;">
        <button type="button" class="btn btn-edit" onclick="document.getElementById('readerSendMailBox').style.display='none'" style="margin:0; padding:5px 10px; font-size:11.5px;">Cancel</button>
        <button type="button" class="btn" onclick="submitCustomReaderMail()" style="margin:0; padding:5px 14px; font-size:12px; font-weight:700;">&#9993; Send Custom Mail</button>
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

<script>
window.INITIAL_ALERTS = <?= json_encode($initialAlerts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
window.INITIAL_UNREAD = <?= (int)$initialUnread ?>;
window.ALL_DISTRIBUTE_DIRECTORY = <?= json_encode(array_merge([
  ['label' => 'Dept: All Tour Guides & Field Staff', 'search' => 'dept all tour guides field staff'],
  ['label' => 'Dept: Safari Operations & Dispatch Desk', 'search' => 'dept safari operations dispatch desk'],
  ['label' => 'Dept: Finance, Accounts & URA Tax Office', 'search' => 'dept finance accounts ura tax office'],
  ['label' => 'Dept: Fleet, Vehicles & Logistics Unit', 'search' => 'dept fleet vehicles logistics unit'],
  ['label' => 'Dept: Client Relations & Reservations Desk', 'search' => 'dept client relations reservations desk'],
  ['label' => 'Dept: Security & Wildlife Telemetry Control', 'search' => 'dept security wildlife telemetry control']
], array_map(fn($u) => [
  'label' => $u['full_name'] . ' (' . $u['role'] . ' - ' . $u['email'] . ')',
  'search' => strtolower($u['full_name'] . ' ' . $u['role'] . ' ' . $u['email'])
], $allUsersList)), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
window.selectedDistributeRecipients = window.selectedDistributeRecipients || [];
let currentAlertFilter = 'all', alertsMapById = {}, activeReaderAlertId = 0, contextTargetAlertId = 0;
function escAlertText(v) { const d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; }

async function loadAdminAlerts(filter = 'all') {
    const listEl = document.getElementById('adminAlertsListContainer'), summaryEl = document.getElementById('alertsSummaryBadge');
    if (!listEl) return;
    const prevScroll = listEl.scrollTop;
    const checkedSet = new Set(Array.from(document.querySelectorAll('.alert-select-cb:checked')).map(cb => String(cb.value)));
    try {
        const res = await fetch('alerts_helper.php?alerts_api=poll&full=1&filter=' + encodeURIComponent(filter));
        const data = await res.json();
        const alerts = data.alerts || [];
        alertsMapById = {}; alerts.forEach(it => { alertsMapById[Number(it.alert_id)] = it; });
        if (summaryEl) summaryEl.textContent = `${data.unread_count ?? 0} Unread • ${alerts.length} Total Messages`;
        const navBadge = document.getElementById('navSystemAlertCount'); if (navBadge) navBadge.textContent = data.unread_count ?? 0;
        if (alerts.length === 0) { listEl.innerHTML = '<div style="padding:28px; text-align:center; color:#9eb3aa; font-size:14px;">No system alerts match this filter.</div>'; return; }
        listEl.innerHTML = alerts.map(a => {
            const aid = Number(a.alert_id), isUnread = Number(a.is_read) === 0, isPinned = Number(a.is_pinned) === 1, isFav = Number(a.is_favorite) === 1;
            const rowBg = isUnread ? 'rgba(0, 245, 155, 0.06)' : 'transparent';
            const titleCol = a.severity === 'DANGER' ? '#ff4d6d' : (a.severity === 'WARNING' ? '#ffb703' : (isUnread ? '#00f59b' : '#cbd5e1'));
            const chk = checkedSet.has(String(aid)) ? 'checked' : '';
            let tel = '';
            if (a.terrain_medium || a.network_rtt_ms) {
                const p = [];
                if (a.terrain_medium) p.push('Medium: ' + escAlertText(a.terrain_medium));
                if (a.network_rtt_ms) p.push('RTT: ' + Number(a.network_rtt_ms) + 'ms');
                if (a.latitude && a.longitude) p.push(`GPS: ${Number(a.latitude).toFixed(4)}, ${Number(a.longitude).toFixed(4)}`);
                tel = `<div style="font-size:11.5px; color:#ffb703; margin-top:3px;">&#128752; ${p.join(' • ')}</div>`;
            }
            return `<div class="alert-feed-item" data-alert-id="${aid}" ondblclick="openAlertReaderModal(${aid})" oncontextmenu="openAlertContextMenu(event, ${aid})" title="Double-click or Right-click to open full message reader" style="background:${rowBg};"><div style="display:flex; align-items:flex-start; gap:10px;"><input type="checkbox" class="alert-select-cb" value="${aid}" ${chk} onclick="event.stopPropagation()" ondblclick="event.stopPropagation()" style="margin-top:4px; width:auto;"><div style="flex:1;"><div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;"><strong style="color:${titleCol}; font-size:14.5px;">${isPinned ? '&#128204; ' : ''}${isFav ? '&#11088; ' : ''}${escAlertText(a.title)}</strong><small style="color:#94a3b8; font-size:11.5px;">${escAlertText(a.source_channel || 'System')} • ${escAlertText(a.created_at || '')}</small></div><div style="color:#e2f1ec; margin:5px 0 6px; line-height:1.45;">${escAlertText(a.message)}</div>${tel}<div style="display:flex; gap:14px; font-size:12px; margin-top:6px;" onclick="event.stopPropagation()" ondblclick="event.stopPropagation()"><a href="javascript:void(0)" onclick="openAlertReaderModal(${aid})" style="color:#00f59b; text-decoration:none; font-weight:600;">&#128214; Read Popup</a><a href="javascript:void(0)" onclick="runSingleAlertAction('toggle_pin', ${aid})" style="color:${isPinned ? '#ffb703' : '#94a3b8'}; text-decoration:none; font-weight:600;">${isPinned ? 'Unpin' : '&#128204; Pin'}</a><a href="javascript:void(0)" onclick="runSingleAlertAction('toggle_favorite', ${aid})" style="color:${isFav ? '#facc15' : '#94a3b8'}; text-decoration:none; font-weight:600;">${isFav ? '&#9733; Favorited' : '&#9734; Mark favorite'}</a><a href="javascript:void(0)" onclick="if(confirm('Delete this alert message?')) runSingleAlertAction('delete', ${aid})" style="color:#f87171; text-decoration:none; font-weight:600;">&#128465; Delete</a></div></div></div></div>`;
        }).join('');
        listEl.scrollTop = prevScroll;
    } catch (e) { listEl.innerHTML = '<div style="padding:16px; color:#f87171; font-size:13px;">Unable to load alerts feed.</div>'; }
}
function openAlertContextMenu(e, id) {
    e.preventDefault(); contextTargetAlertId = Number(id);
    const m = document.getElementById('alertContextMenu'); if (!m) return;
    m.style.display = 'block';
    m.style.left = Math.max(8, Math.min(e.clientX, window.innerWidth - 225)) + 'px';
    m.style.top  = Math.max(8, Math.min(e.clientY, window.innerHeight - 235)) + 'px';
}
document.addEventListener('click', () => { const m = document.getElementById('alertContextMenu'); if (m) m.style.display = 'none'; });
function ctxOpenReader() { if (contextTargetAlertId) openAlertReaderModal(contextTargetAlertId); }
function ctxToggleFav()  { if (contextTargetAlertId) runSingleAlertAction('toggle_favorite', contextTargetAlertId); }
function ctxTogglePin()  { if (contextTargetAlertId) runSingleAlertAction('toggle_pin', contextTargetAlertId); }
function ctxDistribute() { if (contextTargetAlertId) { openAlertReaderModal(contextTargetAlertId); toggleDistributeBox(true); } }
function ctxBroadcast()  { if (contextTargetAlertId) { openAlertReaderModal(contextTargetAlertId); broadcastCurrentReaderAlert(); } }
function ctxDelete()     { if (contextTargetAlertId && confirm('Permanently delete this alert message?')) runSingleAlertAction('delete', contextTargetAlertId); }

function openAlertReaderModal(id) {
    const it = alertsMapById[Number(id)]; if (!it) return; activeReaderAlertId = Number(id);
    document.getElementById('readerTitleText').textContent = it.title || 'System Alert';
    document.getElementById('readerMetaLine').textContent = `Alert #${activeReaderAlertId} • ${it.source_channel || 'System'} • ${it.created_at || ''}`;
    document.getElementById('readerMessageBody').textContent = it.message || '';
    const sevEl = document.getElementById('readerSeverityBadge'), sev = (it.severity || 'INFO').toUpperCase();
    sevEl.textContent = sev; sevEl.style.color = sev === 'DANGER' ? '#ff4d6d' : (sev === 'WARNING' ? '#ffb703' : '#00f59b');
    const telEl = document.getElementById('readerTelemetryLine'), tp = [];
    if (it.terrain_medium) tp.push('Medium: ' + it.terrain_medium);
    if (it.network_rtt_ms) tp.push('RTT: ' + it.network_rtt_ms + 'ms');
    if (it.latitude && it.longitude) tp.push(`GPS: ${Number(it.latitude).toFixed(4)}, ${Number(it.longitude).toFixed(4)}`);
    if (tp.length > 0) { telEl.style.display = 'block'; telEl.textContent = 'Telemetry: ' + tp.join(' • '); } else { telEl.style.display = 'none'; }
    document.getElementById('readerFavBtn').textContent = Number(it.is_favorite) === 1 ? '? Unmark Favorite' : '? Mark Favorite';
    document.getElementById('readerDistributeBox').style.display = 'none';
    document.getElementById('readerActionStatus').style.display = 'none';
    document.getElementById('alertReaderModalOverlay').style.display = 'flex';
    if (Number(it.is_read) === 0) fetch('alerts_helper.php?alerts_api=mark_single_read&id=' + activeReaderAlertId).then(() => loadAdminAlerts(currentAlertFilter));
}
function closeAlertReaderModal() { document.getElementById('alertReaderModalOverlay').style.display = 'none'; activeReaderAlertId = 0; }
function showReaderStatus(msg) { const st = document.getElementById('readerActionStatus'); st.textContent = msg; st.style.display = 'block'; }
async function deleteCurrentReaderAlert() { if (!activeReaderAlertId || !confirm('Permanently delete Alert #' + activeReaderAlertId + '?')) return; await runSingleAlertAction('delete', activeReaderAlertId); closeAlertReaderModal(); }
async function toggleFavoriteCurrentReaderAlert() { if (!activeReaderAlertId) return; await runSingleAlertAction('toggle_favorite', activeReaderAlertId); const u = alertsMapById[activeReaderAlertId]; const f = u && Number(u.is_favorite) === 1; document.getElementById('readerFavBtn').textContent = f ? '? Unmark Favorite' : '? Mark Favorite'; showReaderStatus(f ? 'Marked as Favorite alert.' : 'Removed from Favorites.'); }
async function fetchLiveDirectoryList(qText) {
    try {
        const res = await fetch('directory_api.php?q=' + encodeURIComponent(qText || '') + '&limit=80');
        const data = await res.json();
        const combined = [];
        (data.departments || []).forEach(d => combined.push({ label: 'Dept: ' + d, search: ('dept ' + d).toLowerCase() }));
        (data.users || []).forEach(u => combined.push({ label: u.label, search: u.label.toLowerCase() }));
        window.ALL_DISTRIBUTE_DIRECTORY = combined;
    } catch (e) {}
}
async function renderDistributeDropdown(queryText) {
    const sel = document.getElementById('readerDistributeSelect');
    if (!sel) return;
    await fetchLiveDirectoryList(queryText);
    const list = window.ALL_DISTRIBUTE_DIRECTORY || [];
    sel.innerHTML = `<option value="">-- Select User or Department (${list.length} matches) --</option>` +
        list.map(item => `<option value="${escAlertText(item.label)}">${escAlertText(item.label)}</option>`).join('');
}
window.selectedDistributeRecipients = window.selectedDistributeRecipients || [];
window.selectedMailRecipients = window.selectedMailRecipients || [];

function filterDistributeOptions() {
    const q = (document.getElementById('readerRecipientSearchInput')?.value || '').trim();
    renderDistributeDropdown(q);
}

function renderSelectedRecipientChips() {
    const box = document.getElementById('selectedRecipientsChips');
    if (!box) return;
    if (selectedDistributeRecipients.length === 0) {
        box.innerHTML = '<small style="color:#94a3b8; font-size:11.5px;">No recipients added yet — choose one or more users/departments above.</small>';
        return;
    }
    box.innerHTML = selectedDistributeRecipients.map((rec, idx) => `
        <span style="display:inline-flex; align-items:center; gap:6px; background:rgba(0,245,155,0.16); border:1px solid #00f59b; color:#f0fdf4; padding:3px 9px; border-radius:14px; font-size:11.5px; font-weight:600;">
            ${escAlertText(rec)}
            <button type="button" onclick="removeSelectedRecipient(${idx})" title="Remove" style="background:none; border:none; color:#ff4d6d; font-weight:700; cursor:pointer; padding:0 2px; font-size:13px;">&times;</button>
        </span>
    `).join('');
}

function addRecipientFromDropdown() {
    const sel = document.getElementById('readerDistributeSelect');
    const searchInp = document.getElementById('readerRecipientSearchInput');
    let val = sel ? sel.value.trim() : '';
    if (!val && searchInp && searchInp.value.trim() !== '') {
        val = searchInp.value.trim();
    }
    if (!val) return;
    if (!selectedDistributeRecipients.includes(val)) {
        selectedDistributeRecipients.push(val);
        renderSelectedRecipientChips();
    }
    if (sel) sel.value = '';
}

function removeSelectedRecipient(idx) {
    selectedDistributeRecipients.splice(idx, 1);
    renderSelectedRecipientChips();
}

function clearSelectedRecipients() {
    selectedDistributeRecipients = [];
    renderSelectedRecipientChips();
}

function toggleDistributeBox(forceOpen) {
    const b = document.getElementById('readerDistributeBox');
    if (!b) return;
    const willOpen = (forceOpen === true || b.style.display === 'none');
    b.style.display = willOpen ? 'block' : 'none';
    const mailBox = document.getElementById('readerSendMailBox');
    if (mailBox && willOpen) mailBox.style.display = 'none';
    if (willOpen) {
        const sInp = document.getElementById('readerRecipientSearchInput');
        if (sInp) sInp.value = '';
        renderDistributeDropdown('');
        renderSelectedRecipientChips();
    }
}

async function submitDistributeMsg() {
    if (!activeReaderAlertId) return;
    addRecipientFromDropdown();
    if (selectedDistributeRecipients.length === 0) {
        alert('Please select or add at least one user or department recipient.');
        return;
    }
    const res = await fetch('alerts_helper.php?alerts_api=distribute_msg', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: activeReaderAlertId, recipients: selectedDistributeRecipients })
    });
    const j = await res.json();
    showReaderStatus('📤 ' + (j.message || 'Message distributed.'));
    clearSelectedRecipients();
    document.getElementById('readerDistributeBox').style.display = 'none';
    loadAdminAlerts(currentAlertFilter);
}

async function filterMailRecipientOptions() {
    const sel = document.getElementById('mailRecipientSelect');
    if (!sel) return;
    const q = (document.getElementById('mailRecipientSearchInput')?.value || '').trim();
    await fetchLiveDirectoryList(q);
    const list = window.ALL_DISTRIBUTE_DIRECTORY || [];
    sel.innerHTML = `<option value="">-- Add Department / User (${list.length}) --</option>` +
        list.map(it => `<option value="${escAlertText(it.label)}">${escAlertText(it.label)}</option>`).join('');
}

async function renderSelectedMailChips() {
    const box = document.getElementById('selectedMailRecipientsChips'); if (!box) return;
    if (selectedMailRecipients.length === 0) { box.innerHTML = '<small style="color:#94a3b8; font-size:11px;">Add one or more Departments or Users above...</small>'; return; }
    box.innerHTML = selectedMailRecipients.map((r, i) => `<span style="display:inline-flex; align-items:center; gap:5px; background:rgba(56,189,248,0.16); border:1px solid #38bdf8; color:#f0fdf4; padding:2px 8px; border-radius:12px; font-size:11px;">${escAlertText(r)} <button type="button" onclick="selectedMailRecipients.splice(${i},1);renderSelectedMailChips();" style="background:none;border:none;color:#ff4d6d;font-weight:700;cursor:pointer;padding:0;">&times;</button></span>`).join('');
}
function addMailRecipientFromDropdown() {
    const sel = document.getElementById('mailRecipientSelect'); if (!sel || !sel.value) return;
    if (!selectedMailRecipients.includes(sel.value)) { selectedMailRecipients.push(sel.value); renderSelectedMailChips(); }
    sel.value = '';
}
function toggleSendMailBox() {
    const box = document.getElementById('readerSendMailBox'); if (!box) return;
    const show = (box.style.display === 'none'); box.style.display = show ? 'block' : 'none';
    if (show) {
        const it = alertsMapById[activeReaderAlertId] || {};
        document.getElementById('readerCustomMailSubject').value = 'RE: ' + (it.title || 'System Notice');
        document.getElementById('readerCustomMailBody').value = it.message || '';
        filterMailRecipientOptions(); renderSelectedMailChips();
    }
}
async function submitCustomReaderMail() {
    addMailRecipientFromDropdown();
    const subject = (document.getElementById('readerCustomMailSubject').value || '').trim();
    const message = (document.getElementById('readerCustomMailBody').value || '').trim();
    if (selectedMailRecipients.length === 0 || !message) { alert('Please add at least one Department or User recipient and enter a message.'); return; }
    const res = await fetch('alerts_helper.php?alerts_api=send_custom_mail', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ recipients: selectedMailRecipients, subject, message }) });
    const j = await res.json(); showReaderStatus(j.message || 'Custom mail sent.');
    selectedMailRecipients = []; document.getElementById('readerSendMailBox').style.display = 'none';
}
async function broadcastCurrentReaderAlert() { if (!activeReaderAlertId || !confirm('Broadcast this alert message across the system?')) return; const res = await fetch('alerts_helper.php?alerts_api=broadcast_msg', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: activeReaderAlertId }) }); const j = await res.json(); showReaderStatus(j.message || 'Message broadcasted system-wide.'); loadAdminAlerts(currentAlertFilter); }
async function handleAdminAlertMenu(sel) { const v = sel.value; if (v === 'mark_all' || v === 'mark' || v === 'delete_selected') { await quickBulkAlerts(v); sel.value = currentAlertFilter; return; } currentAlertFilter = v; loadAdminAlerts(currentAlertFilter); }
async function quickBulkAlerts(v) { if (v === 'mark_all') { await fetch('alerts_helper.php?alerts_api=mark_all'); loadAdminAlerts(currentAlertFilter); return; } const ids = Array.from(document.querySelectorAll('.alert-select-cb:checked')).map(cb => cb.value); if (ids.length === 0) { alert('Please tick at least one alert checkbox first.'); return; } if (v === 'delete_selected' && !confirm('Delete ' + ids.length + ' selected alert(s)?')) return; const act = (v === 'mark') ? 'mark_selected' : 'delete_selected'; await fetch('alerts_helper.php?alerts_api=' + act, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ids }) }); const sa = document.getElementById('selectAllPageAlerts'); if (sa) sa.checked = false; loadAdminAlerts(currentAlertFilter); }
async function runSingleAlertAction(act, id) { await fetch('alerts_helper.php?alerts_api=' + encodeURIComponent(act) + '&id=' + encodeURIComponent(id)); await loadAdminAlerts(currentAlertFilter); }
document.addEventListener('DOMContentLoaded', () => {
    if (Array.isArray(window.INITIAL_ALERTS)) {
        alertsMapById = {};
        window.INITIAL_ALERTS.forEach(it => { alertsMapById[Number(it.alert_id)] = it; });
        const listEl = document.getElementById('adminAlertsListContainer');
        if (listEl && window.INITIAL_ALERTS.length === 0) {
            listEl.innerHTML = '<div style="padding:28px; text-align:center; color:#9eb3aa; font-size:14px;">No system alerts recorded yet.</div>';
        } else if (listEl) {
            listEl.innerHTML = window.INITIAL_ALERTS.map(a => {
                const aid = Number(a.alert_id), isUnread = Number(a.is_read) === 0, isPinned = Number(a.is_pinned) === 1, isFav = Number(a.is_favorite) === 1;
                const rowBg = isUnread ? 'rgba(0, 245, 155, 0.06)' : 'transparent';
                const titleCol = a.severity === 'DANGER' ? '#ff4d6d' : (a.severity === 'WARNING' ? '#ffb703' : (isUnread ? '#00f59b' : '#cbd5e1'));
                return `<div class="alert-feed-item" data-alert-id="${aid}" ondblclick="openAlertReaderModal(${aid})" oncontextmenu="openAlertContextMenu(event, ${aid})" title="Double-click or Right-click to open full message reader" style="background:${rowBg};"><div style="display:flex; align-items:flex-start; gap:10px;"><input type="checkbox" class="alert-select-cb" value="${aid}" onclick="event.stopPropagation()" ondblclick="event.stopPropagation()" style="margin-top:4px; width:auto;"><div style="flex:1;"><div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;"><strong style="color:${titleCol}; font-size:14.5px;">${isPinned ? '&#128204; ' : ''}${isFav ? '&#11088; ' : ''}${escAlertText(a.title)}</strong><small style="color:#94a3b8; font-size:11.5px;">${escAlertText(a.source_channel || 'System')} • ${escAlertText(a.created_at || '')}</small></div><div style="color:#e2f1ec; margin:5px 0 6px; line-height:1.45;">${escAlertText(a.message)}</div><div style="display:flex; gap:14px; font-size:12px; margin-top:6px;" onclick="event.stopPropagation()" ondblclick="event.stopPropagation()"><a href="javascript:void(0)" onclick="openAlertReaderModal(${aid})" style="color:#00f59b; text-decoration:none; font-weight:600;">&#128214; Read Popup</a><a href="javascript:void(0)" onclick="runSingleAlertAction('toggle_pin', ${aid})" style="color:${isPinned ? '#ffb703' : '#94a3b8'}; text-decoration:none; font-weight:600;">${isPinned ? 'Unpin' : '&#128204; Pin'}</a><a href="javascript:void(0)" onclick="runSingleAlertAction('toggle_favorite', ${aid})" style="color:${isFav ? '#facc15' : '#94a3b8'}; text-decoration:none; font-weight:600;">${isFav ? '&#9733; Favorited' : '&#9734; Mark favorite'}</a><a href="javascript:void(0)" onclick="if(confirm('Delete this alert message?')) runSingleAlertAction('delete', ${aid})" style="color:#f87171; text-decoration:none; font-weight:600;">&#128465; Delete</a></div></div></div></div>`;
            }).join('');
        }
    }
    loadAdminAlerts('all');
    setInterval(() => { if (!document.hidden) loadAdminAlerts(currentAlertFilter); }, 15000);
});

</script>
<?php include 'footer.php'; ?>
</body>
</html>
