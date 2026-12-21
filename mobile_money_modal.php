<?php
// mobile_money_modal.php — Global "Pay with Mobile Money" Webhook Popup & Audit Log
?>
<div id="momoPayModalOverlay" style="display:none; position:fixed; inset:0; background:rgba(5,14,10,0.88); z-index:21000; align-items:center; justify-content:center; padding:14px; overflow-y:auto;">
    <div style="background:#13201b; border:2px solid #ffb703; border-radius:14px; width:100%; max-width:650px; max-height:92vh; overflow-y:auto; padding:22px; box-shadow:0 20px 55px rgba(0,0,0,0.85);">
        <div style="position:relative; text-align:center; border-bottom:1px solid var(--border-color); padding:4px 42px 14px; margin-bottom:14px;">
            <span style="display:inline-block; background:rgba(255,183,3,0.18); border:1px solid rgba(255,183,3,0.45); color:#ffb703; font-size:11.5px; font-weight:800; padding:3px 12px; border-radius:20px; letter-spacing:0.9px;">MTN MoMo &amp; AIRTEL MONEY GATEWAY</span>
            <h2 style="margin:7px 0 0; color:#f0fdf4; font-size:25px; font-weight:800; letter-spacing:0.3px; text-align:center;">📱 Pay with Mobile Money</h2>
            <button type="button" onclick="closeMobileMoneyModal('cancel')" title="Cancel &amp; Close (X)" style="position:absolute; top:2px; right:0; background:#dc2626; border:1.5px solid #fca5a5; color:#ffffff; width:34px; height:34px; padding:0; margin:0; display:inline-flex; align-items:center; justify-content:center; line-height:1; border-radius:8px; font-size:16px; font-weight:800; cursor:pointer; box-shadow:0 4px 12px rgba(220,38,38,0.45);">X</button>
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; width:100%; margin-bottom:14px;">
            <button type="button" id="momoTabPayBtn" class="btn" style="width:100%; height:42px; margin:0; padding:8px 10px; font-size:13px; font-weight:700; display:flex; align-items:center; justify-content:center; text-align:center;" onclick="switchMomoTab('pay')">💳 Authorize Payment</button>
            <button type="button" id="momoTabLogBtn" class="btn btn-edit" style="width:100%; height:42px; margin:0; padding:8px 10px; font-size:13px; font-weight:700; display:flex; align-items:center; justify-content:center; text-align:center;" onclick="switchMomoTab('logs')">📋 Transaction Records &amp; Reasons</button>
        </div>

        <div id="momoPaySection">
            <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:10px 12px; margin-bottom:12px; font-size:12.5px;">
                <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:6px;">
                    <span style="color:var(--accent-neon); font-weight:700;" id="momoWebhookBanner">🟢 Provider Webhook Ready (MTN MoMo / Airtel Money API)</span>
                    <span style="color:#ffb703; font-weight:700;" id="momoAutoBookingTag">Booking: Auto-Detected</span>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:10px;">
                <div>
                    <label style="font-size:12.5px;">Booking ID *</label>
                    <input type="text" id="momoBookingIdInput" readonly style="background:#0b1310; color:var(--accent-neon); font-weight:700; margin:0;">
                </div>
                <div>
                    <label style="font-size:12.5px;">Booking Number *</label>
                    <input type="text" id="momoBookingNumberInput" readonly style="background:#0b1310; color:#ffb703; font-weight:700; margin:0;">
                </div>
            </div>

            <div style="margin-top:10px;">
                <label style="font-size:12.5px;">Select Active Booking to Pay *</label>
                <select id="momoBookingSelect" onchange="onMomoBookingSelectChange()" style="margin:0;">
                    <option value="">Loading your bookings...</option>
                </select>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:10px; margin-top:10px;">
                <div>
                    <label style="font-size:12.5px;">Enter Mobile Money Number * (MTN / Airtel)</label>
                    <input type="tel" id="momoPhoneInput" placeholder="e.g., 0772845910 or 0752845910" style="margin:0;">
                </div>
                <div>
                    <label style="font-size:12.5px;">Enter Amount (UGX) *</label>
                    <input type="number" id="momoAmountInput" min="500" step="100" placeholder="e.g., 150000" style="margin:0;">
                </div>
            </div>

            <div style="margin-top:10px;">
                <label style="font-size:12.5px;">Reason / Purpose of Payment * (What are you paying for?)</label>
                <input type="text" id="momoPurposeInput" placeholder="e.g., Safari Deposit, Hotel Accommodation, Gorilla Permit, Full Tour Payment" style="margin:0;" required>
            </div>

            <div style="margin-top:10px;">
                <label style="font-size:12.5px;">Enter PIN (4–5 Digit Mobile Money PIN to Authorize) *</label>
                <input type="password" id="momoPinInput" maxlength="5" inputmode="numeric" placeholder="••••" autocomplete="new-password" style="margin:0; letter-spacing:6px; font-size:18px; font-weight:700; max-width:220px;">
                <small style="display:block; color:var(--text-muted); margin-top:4px;">Initializes provider STK Push webhook to authorize debit immediately.</small>
            </div>

            <div id="momoStatusFeedback" style="display:none; margin-top:12px; padding:11px 14px; border-radius:8px; font-size:13px; line-height:1.45;"></div>

            <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; width:100%; margin-top:16px; padding-top:12px; border-top:1px solid var(--border-color);">
                <button type="button" class="btn btn-danger" style="width:100%; height:44px; margin:0; padding:6px 8px; font-size:12.5px; font-weight:700; display:flex; align-items:center; justify-content:center; text-align:center; line-height:1.2;" onclick="submitMobileMoneyTx('cancel')">Cancel Tx</button>
                <button type="button" class="btn btn-edit" style="width:100%; height:44px; margin:0; padding:6px 8px; font-size:12.5px; font-weight:700; display:flex; align-items:center; justify-content:center; text-align:center; line-height:1.2;" onclick="submitMobileMoneyTx('terminate')">Simulate Timeout / Terminate</button>
                <button type="button" id="momoAuthorizeBtn" class="btn" style="width:100%; height:44px; margin:0; padding:6px 8px; font-size:12.5px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center; line-height:1.2;" onclick="submitMobileMoneyTx('authorize')">✅ Authorize Mobile Money Payment</button>
            </div>
        </div>

        <div id="momoLogsSection" style="display:none;">
            <p style="font-size:12.5px; color:var(--text-muted); margin-top:0;">
                Complete audit log of Mobile Money webhook attempts (<strong>Successful</strong>, <strong>Failed</strong>, <strong>Cancelled</strong>, and <strong>Terminated</strong>) with exact technical &amp; user reasons.
            </p>
            <div id="momoLogsContainer" style="max-height:360px; overflow-y:auto;"></div>
        </div>
    </div>
</div>
<script>
window.ptMomoBookingsList = [];
window.ptMomoActiveStarted = false;

function switchMomoTab(tab) {
    const paySec = document.getElementById('momoPaySection');
    const logSec = document.getElementById('momoLogsSection');
    const payBtn = document.getElementById('momoTabPayBtn');
    const logBtn = document.getElementById('momoTabLogBtn');
    if (tab === 'logs') {
        paySec.style.display = 'none';
        logSec.style.display = 'block';
        payBtn.className = 'btn btn-edit';
        logBtn.className = 'btn';
    } else {
        paySec.style.display = 'block';
        logSec.style.display = 'none';
        payBtn.className = 'btn';
        logBtn.className = 'btn btn-edit';
    }
}

function detectCurrentPageBookingId() {
    const urlParams = new URLSearchParams(window.location.search);
    const fromUrl = parseInt(urlParams.get('booking_id') || '0', 10);
    if (fromUrl > 0) return fromUrl;

    const linkEl = document.querySelector('a[href*="booking_id="]');
    if (linkEl) {
        const m = linkEl.getAttribute('href').match(/booking_id=(\d+)/);
        if (m && parseInt(m[1], 10) > 0) return parseInt(m[1], 10);
    }
    return 0;
}

window.openMobileMoneyModal = async function (prefillBookingId = 0, prefillAmountUgx = 0, prefillPurpose = '', prefillPhone = '') {
    const overlay = document.getElementById('momoPayModalOverlay');
    if (!overlay) return;
    overlay.style.display = 'flex';
    switchMomoTab('pay');

    const fb = document.getElementById('momoStatusFeedback');
    fb.style.display = 'none';
    document.getElementById('momoPinInput').value = '';
    window.ptMomoActiveStarted = true;

    const resolvedId = (prefillBookingId && prefillBookingId > 0) ? prefillBookingId : detectCurrentPageBookingId();
    if (resolvedId > 0) {
        document.getElementById('momoBookingIdInput').value = resolvedId;
        document.getElementById('momoBookingNumberInput').value = 'PTU-BK-' + String(resolvedId).padStart(5, '0');
        document.getElementById('momoAutoBookingTag').textContent = 'Auto-Extracted: PTU-BK-' + String(resolvedId).padStart(5, '0');
    }

    try {
        const res = await fetch('mobile_money_helper.php?momo_api=load_context&booking_id=' + encodeURIComponent(resolvedId), { cache: 'no-store' });
        const data = await res.json();
        if (data.status !== 'ok') {
            window.location.href = 'login.php';
            return;
        }

        window.ptMomoBookingsList = data.bookings || [];
        const sel = document.getElementById('momoBookingSelect');

        if (window.ptMomoBookingsList.length === 0) {
            sel.innerHTML = '<option value="">No active bookings found — please book a safari or hotel first</option>';
        } else {
            sel.innerHTML = window.ptMomoBookingsList.map(b =>
                `<option value="${b.booking_id}">${b.booking_number} — ${b.title} (Bal: UGX ${Number(b.balance_ugx).toLocaleString()})</option>`
            ).join('');

            const targetId = resolvedId > 0 ? resolvedId : window.ptMomoBookingsList[0].booking_id;
            sel.value = String(targetId);
            onMomoBookingSelectChange();
        }

        if (prefillPhone && !isNaN(Number(prefillPhone))) { prefillAmountUgx = Number(prefillPhone); prefillPhone = ''; }
        if (prefillPhone) document.getElementById('momoPhoneInput').value = prefillPhone;
        if (prefillAmountUgx > 0) document.getElementById('momoAmountInput').value = Math.round(prefillAmountUgx);
        if (prefillPurpose) document.getElementById('momoPurposeInput').value = prefillPurpose;

        renderMomoAuditLogs(data.logs || []);
    } catch (e) {
        fb.style.display = 'block';
        fb.style.background = 'rgba(255,77,109,0.15)';
        fb.style.color = '#ff4d6d';
        fb.textContent = 'Unable to reach Mobile Money Webhook API. Please verify your login session.';
    }
};

function onMomoBookingSelectChange() {
    const sel = document.getElementById('momoBookingSelect');
    const id = parseInt(sel.value || '0', 10);
    const found = window.ptMomoBookingsList.find(b => b.booking_id === id);
    if (found) {
        document.getElementById('momoBookingIdInput').value = found.booking_id;
        document.getElementById('momoBookingNumberInput').value = found.booking_number;
        document.getElementById('momoAutoBookingTag').textContent = 'Auto-Extracted: ' + found.booking_number;
        if (found.phone && !document.getElementById('momoPhoneInput').value) {
            document.getElementById('momoPhoneInput').value = found.phone;
        }
        if (found.balance_ugx > 0) {
            document.getElementById('momoAmountInput').value = found.balance_ugx;
        }
        const purposeEl = document.getElementById('momoPurposeInput');
        if (purposeEl) {
            purposeEl.value = 'Payment for ' + found.title + ' (' + found.booking_number + ')';
        }
    }
}

function renderMomoAuditLogs(logs) {
    const box = document.getElementById('momoLogsContainer');
    if (!box) return;
    if (!logs.length) {
        box.innerHTML = '<div style="padding:14px; color:var(--text-muted);">No Mobile Money webhook transactions recorded yet.</div>';
        return;
    }
    box.innerHTML = logs.map(tx => {
        const col = tx.tx_status === 'Successful' ? '#00f59b' : (tx.tx_status === 'Failed' ? '#ff4d6d' : '#ffb703');
        const purposeLine = tx.payment_purpose ? `<div><strong>Paid For:</strong> ${tx.payment_purpose}</div>` : '';
        return `<div style="background:#0b1310; border:1px solid var(--border-color); border-left:4px solid ${col}; border-radius:8px; padding:10px 12px; margin-bottom:8px; font-size:12.5px;">
            <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:6px;">
                <strong style="color:${col};">[${tx.tx_status.toUpperCase()}] ${tx.booking_number} — ${tx.provider}</strong>
                <span style="color:var(--text-muted);">${tx.created_at}</span>
            </div>
            <div style="margin:4px 0; color:#f0fdf4;">Phone: <strong>${tx.msisdn}</strong> &bull; Amount: <strong>UGX ${Number(tx.amount_ugx).toLocaleString()}</strong> &bull; Webhook: <code>${tx.webhook_ref}</code></div>
            ${purposeLine}
            <div style="color:#cbd5e1;"><strong>Reason:</strong> ${tx.status_reason}</div>
        </div>`;
    }).join('');
}

window.submitMobileMoneyTx = async function (outcomeMode) {
    const bookingId = parseInt(document.getElementById('momoBookingIdInput').value || '0', 10);
    const msisdn    = document.getElementById('momoPhoneInput').value.trim();
    const amountUgx = parseFloat(document.getElementById('momoAmountInput').value || '0');
    const purpose   = document.getElementById('momoPurposeInput').value.trim();
    const pin       = document.getElementById('momoPinInput').value.trim();
    const fb        = document.getElementById('momoStatusFeedback');
    const authBtn   = document.getElementById('momoAuthorizeBtn');

    fb.style.display = 'block';
    fb.style.background = 'rgba(255,183,3,0.14)';
    fb.style.color = '#ffb703';
    fb.textContent = 'Initializing Mobile Money Provider Webhook & awaiting PIN authorization...';
    if (authBtn) authBtn.disabled = true;

    try {
        const res = await fetch('mobile_money_helper.php?momo_api=process', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ booking_id: bookingId, msisdn: msisdn, amount_ugx: amountUgx, purpose: purpose, pin: pin, outcome: outcomeMode })
        });
        const data = await res.json();
        window.ptMomoActiveStarted = false;

        if (data.tx_status === 'Successful') {
            fb.style.background = 'rgba(0,245,155,0.15)';
            fb.style.color = '#00f59b';
            fb.innerHTML = `<strong>Transaction Successful (${data.booking_number})!</strong><br>${data.message}<br><small>Webhook Ref: ${data.webhook_ref}</small>`;
            setTimeout(() => { window.location.href = "my_bookings.php?momo_recorded=1&booking_id=" + encodeURIComponent(bookingId); }, 1600);
        } else {
            fb.style.background = 'rgba(255,77,109,0.15)';
            fb.style.color = '#ff4d6d';
            const stLbl = data.tx_status || "Declined"; const bkLbl = data.booking_number || ("PTU-BK-" + String(bookingId).padStart(5, "0")); const whLbl = data.webhook_ref || "GW-NOTICE"; fb.innerHTML = `<strong>Transaction ${stLbl} (${bkLbl})</strong><br><strong>Reason:</strong> ${data.message || "Unable to authorize"}<br><small>Logged under Webhook Ref: ${whLbl}</small>`;
        }

        const logRes = await fetch('mobile_money_helper.php?momo_api=load_context&booking_id=' + bookingId, { cache: 'no-store' });
        const logData = await logRes.json();
        if (logData.logs) renderMomoAuditLogs(logData.logs);
    } catch (e) {
        fb.style.background = 'rgba(255,77,109,0.15)';
        fb.style.color = '#ff4d6d';
        fb.textContent = 'Terminated: Network connection interrupted during Mobile Money webhook call.';
    } finally {
        if (authBtn) authBtn.disabled = false;
    }
};

window.closeMobileMoneyModal = function (closeAction) {
    const overlay = document.getElementById('momoPayModalOverlay');
    const bookingId = parseInt(document.getElementById('momoBookingIdInput').value || '0', 10);
    if (window.ptMomoActiveStarted && bookingId > 0 && closeAction === 'cancel') {
        fetch('mobile_money_helper.php?momo_api=process', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                booking_id: bookingId,
                msisdn: document.getElementById('momoPhoneInput').value.trim(),
                amount_ugx: parseFloat(document.getElementById('momoAmountInput').value || '0'),
                purpose: document.getElementById('momoPurposeInput').value.trim(),
                outcome: 'cancel'
            })
        }).catch(() => {});
    }
    window.ptMomoActiveStarted = false;
    if (overlay) overlay.style.display = 'none';
};

document.addEventListener('DOMContentLoaded', function () {
    const params = new URLSearchParams(window.location.search);
    if (params.get('open_momo') === '1') {
        const bId = parseInt(params.get('booking_id') || '0', 10);
        window.openMobileMoneyModal(bId);
    }
});
</script>