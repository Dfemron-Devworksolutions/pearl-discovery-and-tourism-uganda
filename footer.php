<footer class="site-footer">
    <div class="footer-content">
        <p>&copy; <?= date('Y') ?> <strong>Pearl Discovery and Tourism Uganda</strong>. All Rights Reserved.</p>
        <p class="footer-sub">
            Plot 14, Kampala-Jinja Highway, Nagojje, Mukono District, Uganda &bull;
            <a href="about.php">About Us &amp; Contacts</a> &bull;
            <a href="index.php?offers=1">Weekend &amp; Holiday Offers</a> &bull;
            <a href="privacy_policy.php">Privacy Policy</a>
        </p>
    </div>
</footer>

<?php
if (file_exists(__DIR__ . '/chat_widget.php')) {
    include_once __DIR__ . '/chat_widget.php';
}
if (file_exists(__DIR__ . '/mobile_money_modal.php')) {
    include_once __DIR__ . '/mobile_money_modal.php';
}
?>

<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#00f59b">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Pearl Discovery">
<link rel="apple-touch-icon" href="icon-192.png">

<div id="offlineStatusBanner" style="display:none; position:fixed; top:0; left:0; width:100%; background:#ffb703; color:#0b1310; text-align:center; font-weight:bold; font-size:13px; padding:5px; z-index:9999;">
    📡 Offline Park Mode Active — Viewing Cached Safari Maps, Packages &amp; E-Tickets
</div>

<!-- Floating One-Click App Installer for Laptops, Tablets & Smartphones -->
<button type="button" id="installPwaAppBtn" class="no-print" style="display:none; position:fixed; bottom:20px; right:20px; background:#ffb703; color:#0b1310; border:none; border-radius:30px; padding:12px 18px; font-weight:800; font-size:13.5px; cursor:pointer; box-shadow:0 6px 20px rgba(255,183,3,0.45); z-index:2300;">
    📲 Install Pearl Discovery App
</button>

<script>
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('sw.js').catch(function() {});
}

let deferredInstallPrompt = null;
const installBtn = document.getElementById('installPwaAppBtn');

window.addEventListener('beforeinstallprompt', function(e) {
    e.preventDefault();
    deferredInstallPrompt = e;
    if (installBtn) {
        installBtn.style.display = 'block';
    }
});

if (installBtn) {
    installBtn.addEventListener('click', async function() {
        if (!deferredInstallPrompt) {
            alert('To install on iPhone/iPad: tap the Share button in Safari and select "Add to Home Screen".');
            return;
        }
        deferredInstallPrompt.prompt();
        const choice = await deferredInstallPrompt.userChoice;
        if (choice.outcome === 'accepted') {
            installBtn.style.display = 'none';
        }
        deferredInstallPrompt = null;
    });
}

window.addEventListener('appinstalled', function() {
    if (installBtn) installBtn.style.display = 'none';
});

function updateNetworkBanner() {
    var b = document.getElementById('offlineStatusBanner');
    if (b) b.style.display = navigator.onLine ? 'none' : 'block';
}
window.addEventListener('online', updateNetworkBanner);
window.addEventListener('offline', updateNetworkBanner);
updateNetworkBanner();
</script>
<style>
@keyframes ptAlertPulse {
    0%   { box-shadow: 0 0 0 0 rgba(0, 245, 155, 0.50); }
    70%  { box-shadow: 0 0 0 10px rgba(0, 245, 155, 0); }
    100% { box-shadow: 0 0 0 0 rgba(0, 245, 155, 0); }
}
.pt-alert-highlight, .pt-panel-focused {
    animation: ptAlertPulse 1.2s ease-out 1;
}
.booking-modal-bg, .booking-modal-card,
#momoPayModalOverlay, #momoPayModalOverlay > div,
#adminAlertsDropdown, #adminAlertsPanel, .admin-alerts-dropdown,
#safariChatBox, #settingsModal, #editHolidayModal, #editPhotoModal, #editVaultModal,
#unsavedRouteWarningModal, #momoLogsContainer,
textarea, [style*="overflow-y:auto"], [style*="overflow-y: auto"], [style*="overflow:auto"], [style*="overflow: auto"] {
    overscroll-behavior: contain !important;
}
body.pt-modal-scroll-locked {
    overflow: hidden !important;
}
</style>
<script>
(function () {
    const STORAGE_KEY = 'pt_action_scroll_state';
    const MODAL_SELECTORS = [
        '.booking-modal-bg', '#momoPayModalOverlay', '#settingsModal',
        '#editHolidayModal', '#editPhotoModal', '#editVaultModal',
        '#unsavedRouteWarningModal', '#liveSafariRouteModal', '#inAppGoogleMapModal'
    ];
    const revealedOnce = new WeakSet();

    function scrollElementIntoViewOnce(el) {
        if (!el || !(el instanceof HTMLElement)) return;
        const st = window.getComputedStyle(el);
        if (st.display === 'none' || st.visibility === 'hidden') return;

        if (st.position === 'fixed') {
            el.style.alignItems = 'center';
            el.style.justifyContent = 'center';
            if (!revealedOnce.has(el)) {
                revealedOnce.add(el);
                el.scrollTop = 0;
                if (el.firstElementChild) {
                    el.firstElementChild.scrollTop = 0;
                    el.firstElementChild.style.maxHeight = '90vh';
                    el.firstElementChild.style.overflowY = 'auto';
                }
            }
            return;
        }

        if (revealedOnce.has(el)) return;
        const rect = el.getBoundingClientRect();
        if (rect.height < 18) return;
        revealedOnce.add(el);

        const topOffset = 86;
        const targetY = Math.max(0, window.scrollY + rect.top - topOffset);
        window.scrollTo({ top: targetY, behavior: 'smooth' });
        el.classList.add('pt-panel-focused');
    }

    function saveActionPosition() {
        try {
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
                path: window.location.pathname,
                scrollX: window.scrollX || 0,
                scrollY: window.scrollY || 0,
                ts: Date.now()
            }));
        } catch (e) {}
    }

    document.addEventListener('submit', function () {
        saveActionPosition();
    }, true);

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('button, input[type="submit"], a[href]');
        if (!btn) return;

        if (btn.tagName === 'BUTTON' && btn.type !== 'submit') {
            setTimeout(function () {
                const openTarget = document.querySelector(
                    '#momoLogsSection:not([style*="display: none"]), ' +
                    '#momoPaySection:not([style*="display: none"]), ' +
                    'details[open], .booking-modal-bg[style*="flex"], #momoPayModalOverlay[style*="flex"]'
                );
                if (openTarget) scrollElementIntoViewOnce(openTarget);
            }, 80);
            return;
        }

        if (btn.tagName === 'A') {
            const href = btn.getAttribute('href') || '';
            const isInPlaceAction = href.includes('delete_') || href.includes('remove_') || href.includes('toggle_');
            if (isInPlaceAction) {
                saveActionPosition();
            } else {
                try { sessionStorage.removeItem(STORAGE_KEY); } catch (e) {}
            }
        }
    }, true);

    function syncBodyModalScrollLock() {
        let anyOpen = false;
        for (let i = 0; i < MODAL_SELECTORS.length; i++) {
            const nodes = document.querySelectorAll(MODAL_SELECTORS[i]);
            for (let j = 0; j < nodes.length; j++) {
                const st = window.getComputedStyle(nodes[j]);
                if (st.display !== 'none' && st.visibility !== 'hidden') {
                    anyOpen = true;
                    break;
                }
            }
            if (anyOpen) break;
        }
        document.body.classList.toggle('pt-modal-scroll-locked', anyOpen);
    }

    const observer = new MutationObserver(function (mutations) {
        syncBodyModalScrollLock();
        for (let i = 0; i < mutations.length; i++) {
            const m = mutations[i];
            if (m.attributeName === 'class') continue;
            const t = m.target;
            if (t instanceof HTMLElement && t.matches('form, table, .card, .ticket-box, #adminAlertsListContainer, #momoLogsSection, .booking-modal-bg, [id*="Modal"], [id*="Receipt"], [id*="receipt"]')) {
                const st = window.getComputedStyle(t);
                if (st.display === 'none' || st.visibility === 'hidden') {
                    revealedOnce.delete(t);
                } else {
                    setTimeout(function () { scrollElementIntoViewOnce(t); }, 60);
                }
            }
        }
    });

    document.addEventListener('toggle', function (e) {
        if (e.target && e.target.tagName === 'DETAILS') {
            if (e.target.open) {
                setTimeout(function () { scrollElementIntoViewOnce(e.target); }, 60);
            } else {
                revealedOnce.delete(e.target);
            }
        }
    }, true);

    // Prevent background scroll chaining ONLY when cursor reaches top/bottom boundary of an inner scrollable box
    document.addEventListener('wheel', function (e) {
        let el = e.target;
        while (el && el !== document.body && el !== document.documentElement) {
            const st = window.getComputedStyle(el);
            if ((st.overflowY === 'auto' || st.overflowY === 'scroll') && el.scrollHeight > el.clientHeight) {
                const atTop = el.scrollTop <= 0;
                const atBottom = Math.ceil(el.scrollTop + el.clientHeight) >= el.scrollHeight;
                if ((e.deltaY < 0 && atTop) || (e.deltaY > 0 && atBottom)) e.preventDefault();
                return;
            }
            el = el.parentElement;
        }
    }, { passive: false });

    window.addEventListener('DOMContentLoaded', function () {
        observer.observe(document.body, { attributes: true, subtree: true, attributeFilter: ['style', 'hidden'] });
        syncBodyModalScrollLock();

        let saved = null;
        try {
            const raw = sessionStorage.getItem(STORAGE_KEY);
            if (raw) {
                saved = JSON.parse(raw);
                sessionStorage.removeItem(STORAGE_KEY);
            }
        } catch (e) {}

        const alerts = Array.from(document.querySelectorAll('.alert, [role="alert"]')).filter(function (el) {
            return el.offsetParent !== null && el.textContent.trim() !== '';
        });

        if (alerts.length > 0) {
            scrollElementIntoViewOnce(alerts[0]);
            return;
        }

        if (saved && saved.path === window.location.pathname && (Date.now() - saved.ts) < 15000) {
            window.scrollTo(saved.scrollX, saved.scrollY);
            return;
        }

        if ('scrollRestoration' in history) {
            history.scrollRestoration = 'manual';
        }
        const mainTarget = document.querySelector('#adminAlertsListContainer, .ticket-box, .container h1, .container h2, .container .card, .container table, .container');
        if (mainTarget) {
            const rect = mainTarget.getBoundingClientRect();
            const targetY = Math.max(0, window.scrollY + rect.top - 86);
            window.scrollTo(0, targetY);
            mainTarget.classList.add('pt-panel-focused');
            revealedOnce.add(mainTarget);
        }
    });
})();
</script>
<script>
(function () {
    let activeCodeVersion = null;
    let reloadQueued = false;

    function isUserBusyTypingOrInModal() {
        const el = document.activeElement;
        if (el && ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName)) {
            return true;
        }
        const openModals = document.querySelectorAll('.booking-modal-bg, .modal-backdrop, #momoPayModalOverlay, #settingsModal, #editHolidayModal, #editPhotoModal, #editVaultModal, #unsavedRouteWarningModal');
        for (let i = 0; i < openModals.length; i++) {
            const st = window.getComputedStyle(openModals[i]);
            if (st.display !== 'none' && st.visibility !== 'hidden') {
                return true;
            }
        }
        return false;
    }

    async function performSeamlessRefresh() {
        try {
            sessionStorage.setItem('pt_action_scroll_state', JSON.stringify({
                path: window.location.pathname,
                scrollX: window.scrollX || window.pageXOffset || 0,
                scrollY: window.scrollY || window.pageYOffset || 0,
                ts: Date.now()
            }));
        } catch (e) {}

        if ('caches' in window) {
            try {
                const keys = await caches.keys();
                await Promise.all(keys.map(k => caches.delete(k)));
            } catch (e) {}
        }
        window.location.reload();
    }

    async function checkForSystemUpdate() {
        if (document.hidden) return;
        try {
            const res = await fetch('version_check.php?_=' + Date.now(), { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (!data || !data.version) return;

            if (activeCodeVersion === null) {
                activeCodeVersion = data.version;
            } else if (data.version !== activeCodeVersion) {
                activeCodeVersion = data.version;
                reloadQueued = true;
            }

            if (reloadQueued && !isUserBusyTypingOrInModal()) {
                reloadQueued = false;
                await performSeamlessRefresh();
            }
        } catch (e) {}
    }

    setInterval(checkForSystemUpdate, 3500);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) checkForSystemUpdate();
    });
})();
</script>
</body>
</html>

<script>
if (window.history && window.history.replaceState) {
    window.history.replaceState(null, null, window.location.href);
}
</script>
