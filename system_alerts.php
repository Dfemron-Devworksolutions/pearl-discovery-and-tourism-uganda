<?php
require_once 'db.php';
require_once 'currency_helper.php';

// Strictly block non-admins and guests from accessing System Alerts
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Alerts - Pearl Trails Tours &amp; Travel Uganda Ltd</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width: 1180px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
        <div>
            <h2 style="margin:0;">🔔 System Alerts &amp; Live Security / Telemetry Feed</h2>
            <p style="margin:4px 0 0; color:var(--text-muted); font-size:13.5px;">Admin-only monitoring for intrusion attempts, abusive language, GPS terrain telemetry, weather warnings, and user activity.</p>
        </div>
        <span id="alertsSummaryBadge" style="font-size:13px; color:var(--accent-neon); background:var(--accent-neon-soft); padding:6px 14px; border-radius:20px; font-weight:700;">
            Loading...
        </span>
    </div>

    <!-- Filter & Bulk Actions Toolbar (Matches your existing alerts_helper.php endpoints) -->
    <div style="background:#13201b; border:1px solid var(--border-color); border-radius:10px; padding:12px 16px; margin-bottom:16px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label style="margin:0; font-size:13px; cursor:pointer;">
                <input type="checkbox" id="selectAllPageAlerts" onchange="document.querySelectorAll('.alert-select-cb').forEach(cb => cb.checked = this.checked)" style="width:auto; margin-right:5px;">
                Select All
            </label>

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
            <button type="button" class="btn btn-edit" style="margin:0; padding:6px 12px; font-size:12.5px;" onclick="quickBulkAlerts('mark_all')">✓ Mark All Read</button>
            <button type="button" class="btn btn-danger" style="margin:0; padding:6px 12px; font-size:12.5px;" onclick="quickBulkAlerts('delete_selected')">🗑️ Delete Selected</button>
        </div>
    </div>

    <!-- Alerts List Container -->
    <div id="adminAlertsListContainer" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; overflow:hidden;">
        <div style="padding:18px; color:var(--text-muted); font-size:13.5px;">Loading real-time system alerts...</div>
    </div>
</div>

<script>
let currentAlertFilter = 'all';

function escAlertText(val) {
    const d = document.createElement('div');
    d.textContent = val == null ? '' : String(val);
    return d.innerHTML;
}

async function loadAdminAlerts(filter = 'all') {
    const listEl = document.getElementById('adminAlertsListContainer');
    const summaryEl = document.getElementById('alertsSummaryBadge');
    if (!listEl) return;

    try {
        const res = await fetch('alerts_helper.php?alerts_api=poll&filter=' + encodeURIComponent(filter));
        const data = await res.json();
        const alerts = data.alerts || [];

        if (summaryEl) {
            summaryEl.textContent = `${data.unread_count ?? 0} Unread • ${alerts.length} Displayed`;
        }
        const navBadge = document.getElementById('navSystemAlertCount');
        if (navBadge) {
            navBadge.textContent = data.unread_count ?? 0;
        }

        if (alerts.length === 0) {
            listEl.innerHTML = '<div style="padding:22px; text-align:center; color:#9eb3aa; font-size:13.5px;">No system alerts match this filter.</div>';
            return;
        }

        listEl.innerHTML = alerts.map(a => {
            const isUnread = Number(a.is_read) === 0;
            const isPinned = Number(a.is_pinned) === 1;
            const isFav    = Number(a.is_favorite) === 1;
            const rowBg    = isUnread ? 'rgba(0, 245, 155, 0.06)' : 'transparent';
            const titleCol = a.severity === 'DANGER' ? '#ff4d6d' : (a.severity === 'WARNING' ? '#ffb703' : (isUnread ? '#00f59b' : '#cbd5e1'));

            let telemetryBadge = '';
            if (a.terrain_medium || a.network_rtt_ms) {
                const parts = [];
                if (a.terrain_medium) parts.push('Medium: ' + escAlertText(a.terrain_medium));
                if (a.network_rtt_ms) parts.push('RTT: ' + Number(a.network_rtt_ms) + 'ms');
                if (a.latitude && a.longitude) parts.push(`GPS: ${Number(a.latitude).toFixed(4)}, ${Number(a.longitude).toFixed(4)}`);
                telemetryBadge = `<div style="font-size:11.5px; color:#ffb703; margin-top:3px;">🛰️ ${parts.join(' • ')}</div>`;
            }

            return `
            <div style="padding:13px 16px; border-bottom:1px solid #1e332b; background:${rowBg}; font-size:13px;">
                <div style="display:flex; align-items:flex-start; gap:10px;">
                    <input type="checkbox" class="alert-select-cb" value="${Number(a.alert_id)}" style="margin-top:4px; width:auto;">
                    <div style="flex:1;">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
                            <strong style="color:${titleCol}; font-size:14.5px;">
                                ${isPinned ? '📌 ' : ''}${isFav ? '⭐ ' : ''}${escAlertText(a.title)}
                            </strong>
                            <span style="color:#94a3b8; font-size:11.5px;">
                                ${escAlertText(a.source_channel || 'System')} &bull; ${escAlertText(a.created_at || '')}
                            </span>
                        </div>
                        <div style="color:#e2f1ec; margin:5px 0 6px; line-height:1.45;">${escAlertText(a.message)}</div>
                        ${telemetryBadge}
                        <div style="display:flex; gap:14px; font-size:12px; margin-top:6px;">
                            <a href="javascript:void(0)" onclick="runSingleAlertAction('toggle_pin', ${Number(a.alert_id)})" style="color:${isPinned ? '#ffb703' : '#94a3b8'}; text-decoration:none; font-weight:600;">
                                ${isPinned ? 'Unpin' : '📌 Pin'}
                            </a>
                            <a href="javascript:void(0)" onclick="runSingleAlertAction('toggle_favorite', ${Number(a.alert_id)})" style="color:${isFav ? '#facc15' : '#94a3b8'}; text-decoration:none; font-weight:600;">
                                ${isFav ? '⭐ Favorited' : '☆ Mark favorite'}
                            </a>
                            <a href="javascript:void(0)" onclick="runSingleAlertAction('delete', ${Number(a.alert_id)})" style="color:#f87171; text-decoration:none; font-weight:600;">
                                🗑️ Delete
                            </a>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');
    } catch (e) {
        listEl.innerHTML = '<div style="padding:16px; color:#f87171; font-size:13px;">Unable to load alerts feed.</div>';
    }
}

async function handleAdminAlertMenu(selectEl) {
    const val = selectEl.value;
    if (val === 'mark_all' || val === 'mark' || val === 'delete_selected') {
        await quickBulkAlerts(val);
        selectEl.value = currentAlertFilter;
        return;
    }
    currentAlertFilter = val;
    loadAdminAlerts(currentAlertFilter);
}

async function quickBulkAlerts(val) {
    if (val === 'mark_all') {
        await fetch('alerts_helper.php?alerts_api=mark_all');
        loadAdminAlerts(currentAlertFilter);
        return;
    }
    const checkedIds = Array.from(document.querySelectorAll('.alert-select-cb:checked')).map(cb => cb.value);
    if (checkedIds.length === 0) {
        alert('Please tick the checkbox beside at least one alert message first.');
        return;
    }
    if (val === 'delete_selected' && !confirm('Permanently delete ' + checkedIds.length + ' selected alert(s)?')) {
        return;
    }
    const apiAction = (val === 'mark') ? 'mark_selected' : 'delete_selected';
    await fetch('alerts_helper.php?alerts_api=' + apiAction, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ids: checkedIds })
    });
    const selAll = document.getElementById('selectAllPageAlerts');
    if (selAll) selAll.checked = false;
    loadAdminAlerts(currentAlertFilter);
}

async function runSingleAlertAction(action, id) {
    await fetch('alerts_helper.php?alerts_api=' + encodeURIComponent(action) + '&id=' + encodeURIComponent(id));
    loadAdminAlerts(currentAlertFilter);
}

document.addEventListener('DOMContentLoaded', () => {
    loadAdminAlerts('all');
    setInterval(() => loadAdminAlerts(currentAlertFilter), 6000);
});
</script>

<?php include 'footer.php'; ?>
</body>
</html>
