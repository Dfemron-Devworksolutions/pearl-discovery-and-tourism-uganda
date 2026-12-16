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
    0%   { box-shadow: 0 0 0 0 rgba(0, 245, 155, 0.55); }
    70%  { box-shadow: 0 0 0 10px rgba(0, 245, 155, 0); }
    100% { box-shadow: 0 0 0 0 rgba(0, 245, 155, 0); }
}
.pt-alert-highlight {
    animation: ptAlertPulse 1.4s ease-out 2;
}
</style>
<script>
(function () {
    const STORAGE_KEY = 'pt_action_scroll_state';

    function saveCurrentActionPosition() {
        try {
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
                path: window.location.pathname,
                scrollX: window.scrollX || window.pageXOffset || 0,
                scrollY: window.scrollY || window.pageYOffset || 0,
                ts: Date.now()
            }));
        } catch (e) {}
    }

    // Capture exact cursor/scroll position on every form submit or action button/link click
    document.addEventListener('submit', function () {
        saveCurrentActionPosition();
    }, true);

    document.addEventListener('click', function (e) {
        const actionEl = e.target.closest('button, input[type="submit"], a[href]');
        if (!actionEl) return;
        if (actionEl.tagName === 'A') {
            const href = actionEl.getAttribute('href') || '';
            if (href === '' || href.startsWith('#') || href.startsWith('javascript:')) return;
        }
        saveCurrentActionPosition();
    }, true);

    // Restore exact position after reload, or scroll smoothly to any off-screen notification banner
    window.addEventListener('DOMContentLoaded', function () {
        let saved = null;
        try {
            const raw = sessionStorage.getItem(STORAGE_KEY);
            if (raw) {
                saved = JSON.parse(raw);
                sessionStorage.removeItem(STORAGE_KEY);
            }
        } catch (e) {}

        const isSamePage = saved && saved.path === window.location.pathname && (Date.now() - saved.ts) < 20000;

        if (isSamePage) {
            if ('scrollRestoration' in history) {
                history.scrollRestoration = 'manual';
            }
            window.scrollTo(saved.scrollX, saved.scrollY);
        }

        // Check for any visible notification/alert banner on the page
        const alerts = Array.from(document.querySelectorAll('.alert, [role="alert"]')).filter(function (el) {
            return el.offsetParent !== null && el.textContent.trim() !== '';
        });

        if (alerts.length > 0) {
            const targetAlert = alerts[0];
            targetAlert.classList.add('pt-alert-highlight');

            const rect = targetAlert.getBoundingClientRect();
            const isInViewport = rect.top >= 0 && rect.bottom <= (window.innerHeight || document.documentElement.clientHeight);

            if (!isInViewport) {
                setTimeout(function () {
                    targetAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 120);
            }
        } else if (isSamePage) {
            // Re-apply after images/tables finish layout so long pages stay pinned at your exact action row
            setTimeout(function () {
                window.scrollTo(saved.scrollX, saved.scrollY);
            }, 120);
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
        const openModals = document.querySelectorAll('.booking-modal-bg, .modal-backdrop, #customBookingModal, #editPhotoModal, #editVaultModal, #unsavedRouteWarningModal');
        for (let i = 0; i < openModals.length; i++) {
            if (window.getComputedStyle(openModals[i]).display !== 'none') {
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

    setInterval(checkForSystemUpdate, 4000);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) checkForSystemUpdate();
    });
})();
</script>
<style>
/* Prevent scroll-chaining from any modal, popup, alert panel, chat box, or scrollable container to the main page */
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
    const MODAL_SELECTORS = [
        '.booking-modal-bg',
        '#momoPayModalOverlay',
        '#settingsModal',
        '#editHolidayModal',
        '#editPhotoModal',
        '#editVaultModal',
        '#unsavedRouteWarningModal',
        '#liveSafariRouteModal',
        '#inAppGoogleMapModal'
    ];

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

    // Watch for any modal opening or closing across the entire system
    const observer = new MutationObserver(syncBodyModalScrollLock);
    observer.observe(document.body, { attributes: true, subtree: true, attributeFilter: ['style', 'class'] });
    window.addEventListener('DOMContentLoaded', syncBodyModalScrollLock);

    // Strictly trap wheel scrolling inside any scrollable sub-window/panel/dropdown when cursor is over it
    document.addEventListener('wheel', function (e) {
        let el = e.target;
        while (el && el !== document.body && el !== document.documentElement) {
            const st = window.getComputedStyle(el);
            const overflowY = st.overflowY;
            const isScrollable = (overflowY === 'auto' || overflowY === 'scroll') && el.scrollHeight > el.clientHeight;

            if (isScrollable) {
                const atTop = el.scrollTop <= 0;
                const atBottom = Math.ceil(el.scrollTop + el.clientHeight) >= el.scrollHeight;
                if ((e.deltaY < 0 && atTop) || (e.deltaY > 0 && atBottom)) {
                    e.preventDefault();
                }
                return;
            }
            el = el.parentElement;
        }
    }, { passive: false });
})();
</script>
</body>
</html>

<script>
if (window.history && window.history.replaceState) {
    window.history.replaceState(null, null, window.location.href);
}
</script>
