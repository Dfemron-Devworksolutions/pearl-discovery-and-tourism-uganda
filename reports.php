<?php
require 'db.php';
require_once 'currency_helper.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$statusFilter = $_GET['status'] ?? 'ALL';
$allowedStatuses = ['ALL', 'Pending', 'Confirmed', 'Concluded', 'Cancelled'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'ALL';
}

// Ensure fast composite index on system_logs so multi-period analytics execute instantaneously
try {
    $pdo->exec("CREATE INDEX idx_syslogs_event_created ON system_logs (event_type, created_at)");
} catch (Throwable $e) {}

// 1. MULTI-PERIOD TRAFFIC, LOGIN & REGISTRATION ANALYTICS
$trafficStats = $pdo->query("
    SELECT
        SUM(CASE WHEN event_type = 'PAGE_VISIT' AND created_at >= NOW() - INTERVAL 1 HOUR THEN 1 ELSE 0 END) AS visits_hour,
        SUM(CASE WHEN event_type = 'PAGE_VISIT' AND created_at >= CURDATE() THEN 1 ELSE 0 END) AS visits_day,
        SUM(CASE WHEN event_type = 'PAGE_VISIT' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS visits_week,
        SUM(CASE WHEN event_type = 'PAGE_VISIT' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS visits_month,
        SUM(CASE WHEN event_type = 'PAGE_VISIT' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY) THEN 1 ELSE 0 END) AS visits_year,
        SUM(CASE WHEN event_type = 'LOGIN' AND created_at >= NOW() - INTERVAL 1 HOUR THEN 1 ELSE 0 END) AS logins_hour,
        SUM(CASE WHEN event_type = 'LOGIN' AND created_at >= CURDATE() THEN 1 ELSE 0 END) AS logins_day,
        SUM(CASE WHEN event_type = 'LOGIN' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS logins_week,
        SUM(CASE WHEN event_type = 'LOGIN' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS logins_month,
        SUM(CASE WHEN event_type = 'LOGIN' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY) THEN 1 ELSE 0 END) AS logins_year,
        GREATEST(
            SUM(CASE WHEN event_type = 'REGISTER' AND created_at >= NOW() - INTERVAL 1 HOUR THEN 1 ELSE 0 END),
            (SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 1 HOUR)
        ) AS reg_hour,
        GREATEST(
            SUM(CASE WHEN event_type = 'REGISTER' AND created_at >= CURDATE() THEN 1 ELSE 0 END),
            (SELECT COUNT(*) FROM users WHERE created_at >= CURDATE())
        ) AS reg_day,
        GREATEST(
            SUM(CASE WHEN event_type = 'REGISTER' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END),
            (SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY))
        ) AS reg_week,
        GREATEST(
            SUM(CASE WHEN event_type = 'REGISTER' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END),
            (SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY))
        ) AS reg_month,
        GREATEST(
            SUM(CASE WHEN event_type = 'REGISTER' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY) THEN 1 ELSE 0 END),
            (SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY))
        ) AS reg_year
    FROM system_logs
")->fetch();

// 2. USER ACCOUNT STATUS SUMMARY
$userStats = $pdo->query("
    SELECT
        COUNT(*) AS total_users,
        SUM(CASE WHEN role = 'tourist' THEN 1 ELSE 0 END) AS total_tourists,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS total_admins,
        SUM(CASE WHEN account_status = 'Active' THEN 1 ELSE 0 END) AS active_users,
        SUM(CASE WHEN account_status = 'Flagged' THEN 1 ELSE 0 END) AS flagged_users,
        SUM(CASE WHEN account_status = 'Suspended' THEN 1 ELSE 0 END) AS suspended_users
    FROM users
")->fetch();

// 3. BOOKING & FINANCIAL KPI TOTALS & AVERAGES
$kpi = $pdo->query("
    SELECT 
        COUNT(*) AS total_bookings,
        SUM(CASE WHEN status = 'Confirmed' THEN 1 ELSE 0 END) AS confirmed_count,
        SUM(CASE WHEN status = 'Concluded' THEN 1 ELSE 0 END) AS concluded_count,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
        COALESCE(SUM(CASE WHEN status IN ('Confirmed', 'Concluded') THEN total_cost ELSE 0 END), 0) AS realized_revenue_usd,
        COALESCE(SUM(CASE WHEN status = 'Pending' THEN total_cost ELSE 0 END), 0) AS pending_revenue_usd,
        COALESCE(AVG(CASE WHEN status IN ('Confirmed', 'Concluded') THEN total_cost ELSE NULL END), 0) AS avg_confirmed_value_usd,
        COALESCE(AVG(total_cost), 0) AS avg_all_orders_value,
        COALESCE(AVG(num_guests), 0) AS avg_group_size
    FROM bookings
")->fetch();

// 4. FILTERED BOOKINGS LIST
if ($statusFilter === 'ALL' || !isset($_GET['export'])) {
    $stmt = $pdo->query("
        SELECT b.booking_id, u.full_name, u.email, t.title, t.destination,
               b.travel_date, b.num_guests, b.total_cost, b.status, b.status_reason
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN tour_packages t ON b.package_id = t.package_id
        ORDER BY b.booked_at DESC
    ");
} else {
    $stmt = $pdo->prepare("
        SELECT b.booking_id, u.full_name, u.email, t.title, t.destination,
               b.travel_date, b.num_guests, b.total_cost, b.status, b.status_reason
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN tour_packages t ON b.package_id = t.package_id
        WHERE b.status = ?
        ORDER BY b.booked_at DESC
    ");
    $stmt->execute([$statusFilter]);
}
$rows = $stmt->fetchAll();

// 5. EXCEL / CSV EXPORT
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pearl_trails_report_' . strtolower($statusFilter) . '_' . strtolower($activeCurrency) . '_' . date('d/m/Y') . '.csv"');
    $out = fopen('php://output', 'w');

    fputcsv($out, ['PEARL DISCOVERY AND TOURISM UGANDA - ANALYTICS REPORT (' . $activeCurrency . ')']);
    fputcsv($out, ['Period', 'Page Visits', 'User Logins', 'New Registrations']);
    fputcsv($out, ['Last 1 Hour', (int)$trafficStats['visits_hour'], (int)$trafficStats['logins_hour'], (int)$trafficStats['reg_hour']]);
    fputcsv($out, ['Today (Day)', (int)$trafficStats['visits_day'], (int)$trafficStats['logins_day'], (int)$trafficStats['reg_day']]);
    fputcsv($out, ['Last 7 Days (Week)', (int)$trafficStats['visits_week'], (int)$trafficStats['logins_week'], (int)$trafficStats['reg_week']]);
    fputcsv($out, ['Last 30 Days (Month)', (int)$trafficStats['visits_month'], (int)$trafficStats['logins_month'], (int)$trafficStats['reg_month']]);
    fputcsv($out, ['Last 365 Days (Year)', (int)$trafficStats['visits_year'], (int)$trafficStats['logins_year'], (int)$trafficStats['reg_year']]);
    fputcsv($out, []);

    fputcsv($out, ['Booking ID', 'Tourist Name', 'Email', 'Package', 'Destination', 'Travel Date', 'Guests', 'Total (' . $activeCurrency . ')', 'Status', 'Status Note']);
    foreach ($rows as $r) {
        $convertedVal = number_format((float)$r['total_cost'] * $currentRate, in_array($activeCurrency, ['UGX', 'TZS', 'RWF'], true) ? 0 : 2, '.', '');
        fputcsv($out, [
            $r['booking_id'], $r['full_name'], $r['email'], $r['title'],
            $r['destination'], $r['travel_date'], $r['num_guests'],
            $convertedVal, $r['status'], $r['status_reason']
        ]);
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>System Traffic, Users &amp; Financial Reports - Pearl Discovery and Tourism Uganda</title>
    <link rel="stylesheet" href="style.css?v=20261220">
        <style>
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 15px; margin: 18px 0; }
        .kpi-card { background: var(--bg-card); border: 1px solid var(--border-color); border-left: 4px solid var(--accent-neon); padding: 15px; border-radius: 8px; }
        .kpi-card.kpi-warn { border-left-color: var(--warn-neon); }
        .kpi-card.kpi-danger { border-left-color: var(--danger-neon); }
        .kpi-card h4 { margin: 0 0 6px; font-size: 12px; color: var(--text-muted); text-transform: uppercase; }
        .kpi-card p { margin: 0; font-size: 21px; font-weight: bold; color: var(--text-light); }
        .kpi-card small { display: block; margin-top: 4px; font-size: 12px; color: var(--accent-neon); }
        .filter-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 16px 0; }
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; }
        .badge-Confirmed { background: var(--accent-neon-soft); color: var(--accent-neon); }
        .badge-Concluded { background: rgba(56, 189, 248, 0.15); color: #38bdf8; }
        .badge-Pending { background: rgba(255, 183, 3, 0.15); color: var(--warn-neon); }
        .badge-Cancelled { background: rgba(255, 77, 109, 0.15); color: var(--danger-neon); }

        @media print {
            /* 1. Keep Top Land Cruiser Banner & Company Title as Official Letterhead */
            .top-safari-header-strip {
                display: flex !important;
                background: #f8f9fa !important;
                border: 2px solid #1b4332 !important;
                border-radius: 8px !important;
                margin-bottom: 16px !important;
                padding: 10px 16px !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .brand-title-box { background: transparent !important; border-right: 2px solid #1b4332 !important; }
            .brand-title-box strong { color: #1b4332 !important; }
            .brand-title-box small { color: #8c6239 !important; }
            .savanna-runway { background: #eef6f1 !important; border: 1px solid #1b4332 !important; }
            .cruiser-hero-rig { animation: none !important; right: 24px !important; }

            /* 2. Keep Bottom Footer & Copyright Markers Visible */
            .site-footer {
                display: block !important;
                margin-top: 24px !important;
                padding-top: 10px !important;
                border-top: 2px solid #1b4332 !important;
                background: transparent !important;
                color: #111111 !important;
                text-align: center !important;
                font-size: 12px !important;
            }
            .site-footer p, .site-footer strong, .site-footer a {
                color: #111111 !important;
                text-decoration: none !important;
            }

            /* 3. Strictly Hide Navigation Tabs, Buttons, Filters, Charts & Floating Widgets */
            header, nav, .no-print, .filter-bar, button, a.btn, form,
            #safariChatToggle, #safariChatBox, #settingsModal, #signLanguageBar,
            #adminAlertDrawer, #liveAlertToast {
                display: none !important;
                visibility: hidden !important;
            }

            /* 4. Clean White-Paper Layout for KPIs & Tables */
            body { background: #ffffff !important; color: #000000 !important; }
            .container { width: 100% !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; }
            .kpi-card { background: #ffffff !important; border: 1px solid #444 !important; box-shadow: none !important; }
            .kpi-card p, .kpi-card h4, .kpi-card small, h2, h3 { color: #000000 !important; }
            table, th, td { border: 1px solid #444 !important; color: #000000 !important; background: #ffffff !important; }
            th { background: #e9ecef !important; font-weight: bold !important; }
            .badge { border: 1px solid #333 !important; background: #f8f9fa !important; color: #000000 !important; }
        }
    </style>

</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <h2>System Traffic, User Status &amp; Financial Reports (<?= htmlspecialchars($activeCurrency) ?>)</h2>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" onclick="window.print()" class="btn btn-edit no-print">🖨️ Print Analytics Report</button>
            <a href="?status=<?= urlencode($statusFilter) ?>&export=csv" class="btn no-print">📥 Export Report (CSV / Excel)</a>
	        <a href="weather_report.php" class="<?= $currentPage === 'weather_report.php' ? 'active' : '' ?>">⛈️ Weather Report</a>
        </div>
    </div>

    <!-- SECTION 1: SYSTEM TRAFFIC, LOGINS & REGISTRATIONS -->
    <h3>1. System Visits, Logins &amp; Registrations (Hour / Day / Week / Month / Year)</h3>
    <table>
        <tr>
            <th>Activity Metric</th>
            <th>Last 1 Hour</th>
            <th>Today (Day)</th>
            <th>Last 7 Days (Week)</th>
            <th>Last 30 Days (Month)</th>
            <th>Last 365 Days (Year)</th>
        </tr>
        <tr>
            <td><strong>Total System Page Visits</strong></td>
            <td><?= (int)$trafficStats['visits_hour'] ?></td>
            <td><?= (int)$trafficStats['visits_day'] ?></td>
            <td><?= (int)$trafficStats['visits_week'] ?></td>
            <td><?= (int)$trafficStats['visits_month'] ?></td>
            <td><strong><?= (int)$trafficStats['visits_year'] ?></strong></td>
        </tr>
        <tr>
            <td><strong>Successful User Logins</strong></td>
            <td><?= (int)$trafficStats['logins_hour'] ?></td>
            <td><?= (int)$trafficStats['logins_day'] ?></td>
            <td><?= (int)$trafficStats['logins_week'] ?></td>
            <td><?= (int)$trafficStats['logins_month'] ?></td>
            <td><strong><?= (int)$trafficStats['logins_year'] ?></strong></td>
        </tr>
        <tr>
            <td><strong>New Account Registrations</strong></td>
            <td><?= (int)$trafficStats['reg_hour'] ?></td>
            <td><?= (int)$trafficStats['reg_day'] ?></td>
            <td><?= (int)$trafficStats['reg_week'] ?></td>
            <td><?= (int)$trafficStats['reg_month'] ?></td>
            <td><strong><?= (int)$trafficStats['reg_year'] ?></strong></td>
        </tr>
    </table>

    <!-- SECTION 2: REGISTERED USERS SUMMARY -->
    <h3 style="margin-top:26px;">2. Registered Users &amp; Account Moderation Summary</h3>
    <div class="kpi-grid">
        <div class="kpi-card">
            <h4>Total Registered Accounts</h4>
            <p><?= (int)$userStats['total_users'] ?></p>
            <small><?= (int)$userStats['total_tourists'] ?> Tourists &bull; <?= (int)$userStats['total_admins'] ?> Admins</small>
        </div>
        <div class="kpi-card">
            <h4>Active Users</h4>
            <p><?= (int)$userStats['active_users'] ?></p>
            <small>In good standing</small>
        </div>
        <div class="kpi-card kpi-warn">
            <h4>Flagged Accounts</h4>
            <p><?= (int)$userStats['flagged_users'] ?></p>
            <small>Under Admin review</small>
        </div>
        <div class="kpi-card kpi-danger">
            <h4>Suspended Accounts</h4>
            <p><?= (int)$userStats['suspended_users'] ?></p>
            <small>Login access blocked</small>
        </div>
    </div>

    <!-- SECTION 3: BOOKING & FINANCIAL TOTALS & AVERAGES -->
    <h3 style="margin-top:26px;">3. Financial Totals &amp; Booking Averages (<?= htmlspecialchars($activeCurrency) ?>)</h3>
    <div class="kpi-grid">
        <div class="kpi-card">
            <h4>Total Realized Revenue</h4>
            <p><?= formatMoney((float)$kpi['realized_revenue_usd']) ?></p>
            <small>From <?= (int)$kpi['confirmed_count'] + (int)$kpi['concluded_count'] ?> Confirmed &amp; Concluded safaris</small>
        </div>
        <div class="kpi-card">
            <h4>Average Confirmed Booking</h4>
            <p><?= formatMoney((float)$kpi['avg_confirmed_value_usd']) ?></p>
            <small>Avg Group Size: <?= number_format((float)$kpi['avg_group_size'], 1) ?> guests</small>
        </div>
        <div class="kpi-card kpi-warn">
            <h4>Pending Revenue Pipeline</h4>
            <p><?= formatMoney((float)$kpi['pending_revenue_usd']) ?></p>
            <small><?= (int)$kpi['pending_count'] ?> Pending bookings</small>
        </div>
        <div class="kpi-card kpi-danger">
            <h4>Cancelled Bookings</h4>
            <p><?= (int)$kpi['cancelled_count'] ?></p>
            <small>Overall Avg Order: <?= formatMoney((float)$kpi['avg_all_orders_value']) ?></small>
        </div>
    </div>

    <!-- VISUAL CHARTS (Hidden on Paper Printout) -->
    <div class="grid no-print" style="margin: 22px 0;">
        <div class="card">
            <h4 style="margin-top:0; color:var(--accent-neon);">📊 Booking Status Breakdown</h4>
            <canvas id="bookingChart" height="190"></canvas>
        </div>
        <div class="card">
            <h4 style="margin-top:0; color:var(--accent-neon);">📈 System Traffic &amp; Logins Overview</h4>
            <canvas id="trafficChart" height="190"></canvas>
        </div>
    </div>

        <!-- FILTER BAR (Hidden on Paper Printout) -->
    <div id="repSmartFilterBar" class="filter-bar no-print" style="background:#13201b; border:1.5px solid #ffb703; border-radius:10px; padding:10px 14px; margin:16px 0 12px; display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
        <strong style="color:#ffb703; font-size:13px;">Filter Detailed Bookings:</strong>
        <?php foreach ($allowedStatuses as $st): ?>
            <button type="button" data-rep-status="<?= strtolower($st) ?>" onclick="repSelectStatusTab('<?= strtolower($st) ?>', this)" class="btn <?= $statusFilter === $st ? 'pt-chrome-tab-active' : 'btn-edit' ?>" style="margin:0; padding:7px 13px; font-size:13px; font-weight:700;"><?= $st === 'ALL' ? 'All Bookings' : $st ?></button>
        <?php endforeach; ?>
        <select id="repPeriodSel" onchange="repApplySmartFilter()" style="width:auto; min-width:175px; margin:0 0 0 8px; padding:7px 10px; font-size:13px; border-color:#00f59b;"><option value="all">All Time (Every Record)</option><option value="last_hour">Last 1 Hour</option><option value="today">Today (24 Hours)</option><option value="yesterday">Yesterday</option><option value="this_week">This Week (Mon - Sun)</option><option value="last_week">Last Week</option><option value="this_month">This Month</option><option value="last_month">Last Month</option><option value="year">Specific Year (2026 / 2025...)</option><option value="calendar">Pick Calendar Date</option></select>
        <select id="repYearSel" onchange="repApplySmartFilter()" style="display:none; width:auto; margin:0; padding:7px 10px; font-size:13px; border-color:#38bdf8;"><?php $rY=(int)date("Y"); for($y=$rY+1;$y>=2023;$y--): ?><option value="<?= $y ?>" <?= $y===$rY?"selected":"" ?>>Year <?= $y ?></option><?php endfor; ?></select>
        <div id="repCalWrap" style="display:none; width:170px;"><input type="date" id="repCalInp" onchange="repApplySmartFilter()" style="margin:0; padding:6px 10px; font-size:13px;"></div>
        <span id="repRecordCounter" style="font-size:12.5px; color:#00f59b; font-weight:800; margin-left:18px;">Active: All Bookings &bull; All Time (<?= count($rows) ?> Records)</span>
    </div>

    <table id="reportsBookingsTbl">
        <tr><th>ID</th><th>Tourist</th><th>Package &amp; Destination</th><th>Travel Date &amp; Submitted</th><th>Guests</th><th>Total (<?= htmlspecialchars($activeCurrency) ?>)</th><th>Status</th><th>Reason / Note</th></tr>
        <?php if (empty($rows)): ?><tr><td colspan="8" style="text-align:center;">No bookings found under this filter.</td></tr><?php else: foreach ($rows as $r): $rawBooked = trim((string)($r['booked_at'] ?? '')); $isoDay = substr($rawBooked !== '' ? $rawBooked : (string)($r['travel_date'] ?? ''), 0, 10); $utcEpoch = (strlen($rawBooked) >= 19) ? (strtotime($rawBooked . ' UTC') ?: 0) : 0; ?>
            <tr class="rep-bk-row" data-status="<?= htmlspecialchars(strtolower($r['status'] ?? '')) ?>" data-iso-date="<?= htmlspecialchars($isoDay) ?>" data-utc-epoch="<?= (int)$utcEpoch ?>"><td>#<?= (int)$r['booking_id'] ?></td><td><?= htmlspecialchars($r['full_name']) ?><br><small style="color:var(--text-muted);"><?= htmlspecialchars($r['email']) ?></small></td><td><strong><?= htmlspecialchars($r['title']) ?></strong><br><small style="color:var(--text-muted);"><?= htmlspecialchars($r['destination']) ?></small></td><td><?= formatUgDate($r['travel_date']) ?><?php if (!empty($r['booked_at'])): ?><br><small style="color:#38bdf8;">Booked: <?= formatUgDateTime($r['booked_at']) ?></small><?php endif; ?></td><td><?= (int)$r['num_guests'] ?></td><td><?= formatMoney((float)$r['total_cost']) ?></td><td><span class="badge badge-<?= htmlspecialchars($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td><td><?= htmlspecialchars($r['status_reason'] ?? '') ?></td></tr>
        <?php endforeach; endif; ?>
    </table>
<script>
window.REP_ACTIVE_CAT = (new URLSearchParams(window.location.search).get("status") || "all").toLowerCase();
function repSelectStatusTab(cat, btn) {
  window.REP_ACTIVE_CAT = cat;
  document.querySelectorAll("#repSmartFilterBar button[data-rep-status]").forEach(function (b) {
    b.className = "btn btn-edit";
    b.style.background = "";
    b.style.color = "";
  });
  if (btn) {
    btn.className = "btn pt-chrome-tab-active";
    btn.style.background = "#00f59b";
    btn.style.color = "#06110d";
  }
  repApplySmartFilter();
}
function repApplySmartFilter() {
  var preset = document.getElementById("repPeriodSel")?.value || "all";
  var yrSel  = document.getElementById("repYearSel");
  var calW   = document.getElementById("repCalWrap");
  var calInp = document.getElementById("repCalInp");
  if (yrSel) yrSel.style.display = (preset === "year") ? "inline-block" : "none";
  if (calW)  calW.style.display  = (preset === "calendar") ? "inline-block" : "none";

  var cat = window.REP_ACTIVE_CAT || "all";
  var pts = new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Kampala", year: "numeric", month: "2-digit", day: "2-digit" }).formatToParts(new Date());
  var m = {}; pts.forEach(function (x) { m[x.type] = x.value; });
  var todayIso = m.year + "-" + m.month + "-" + m.day;
  var p = todayIso.split("-");
  var todayDt = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
  var dow = (todayDt.getDay() + 6) % 7;
  var monThis = new Date(todayDt); monThis.setDate(todayDt.getDate() - dow);
  var sunThis = new Date(monThis); sunThis.setDate(monThis.getDate() + 6);
  var monLast = new Date(monThis); monLast.setDate(monThis.getDate() - 7);
  var sunLast = new Date(monThis); sunLast.setDate(monThis.getDate() - 1);
  var yestDt  = new Date(todayDt); yestDt.setDate(todayDt.getDate() - 1);
  var selYear = yrSel ? yrSel.value : String(todayDt.getFullYear());
  var selCal  = calInp ? calInp.value : "";
  if (typeof window.REP_SRV_OFFSET_SEC === "undefined") { window.REP_SRV_OFFSET_SEC = <?= time() ?> - Math.floor(Date.now() / 1000); } var nowSec = Math.floor(Date.now() / 1000) + window.REP_SRV_OFFSET_SEC;
  var shown   = 0;

  document.querySelectorAll("#reportsBookingsTbl tr.rep-bk-row").forEach(function (tr) {
    var rSt = (tr.getAttribute("data-status") || "").toLowerCase();
    var iso = tr.getAttribute("data-iso-date") || "";
    var ep  = parseInt(tr.getAttribute("data-utc-epoch") || "0", 10);
    var okCat = (cat === "all" || rSt === cat);
    var okDt = true;
    if (preset !== "all") {
      if (preset === "last_hour") { var diffSec = nowSec - ep; okDt = (ep > 0 && diffSec >= -60 && diffSec <= 3600); }
      else if (!iso || iso.length < 10) { okDt = false; }
      else {
        var dp = iso.split("-"), d = new Date(parseInt(dp[0], 10), parseInt(dp[1], 10) - 1, parseInt(dp[2], 10));
        if (preset === "today") okDt = (iso === todayIso);
        else if (preset === "yesterday") okDt = (d.getTime() === yestDt.getTime());
        else if (preset === "this_week") okDt = (d >= monThis && d <= sunThis);
        else if (preset === "last_week") okDt = (d >= monLast && d <= sunLast);
        else if (preset === "this_month") okDt = (d.getFullYear() === todayDt.getFullYear() && d.getMonth() === todayDt.getMonth());
        else if (preset === "last_month") { var lm = new Date(todayDt.getFullYear(), todayDt.getMonth() - 1, 1); okDt = (d.getFullYear() === lm.getFullYear() && d.getMonth() === lm.getMonth()); }
        else if (preset === "year") okDt = (String(d.getFullYear()) === String(selYear));
        else if (preset === "calendar") okDt = (!selCal || iso === selCal);
      }
    }
    tr.style.display = (okCat && okDt) ? "" : "none";
    if (okCat && okDt) shown++;
  });

  var cntEl = document.getElementById("repRecordCounter");
  if (cntEl) {
    var pSel = document.getElementById("repPeriodSel");
    var pTxt = (pSel && pSel.selectedOptions && pSel.selectedOptions[0]) ? pSel.selectedOptions[0].textContent : "All Time";
    if (preset === "year") pTxt = "Year " + selYear;
    if (preset === "calendar" && selCal) pTxt = "Date " + selCal.split("-").reverse().join("/");
    var cTxt = (cat === "all") ? "All Bookings" : (cat.charAt(0).toUpperCase() + cat.slice(1));
    cntEl.textContent = "Active: " + cTxt + " • " + pTxt + " (" + shown + " Records)";
  }
}
document.addEventListener("DOMContentLoaded", function () {
  var activeBtn = document.querySelector('#repSmartFilterBar button[data-rep-status="' + window.REP_ACTIVE_CAT + '"]');
  if (activeBtn) { activeBtn.style.background = "#00f59b"; activeBtn.style.color = "#06110d"; }
  repApplySmartFilter();
});
</script>

    <script>
    window.REP_ACTIVE_CAT = "<?= strtolower($statusFilter) ?>";

    </script>
</div>

<script>
(function() {
    // Fast native HTML5 Canvas charts (0ms render, zero external CDN timeout)
    const bCanvas = document.getElementById('bookingChart');
    if (bCanvas && bCanvas.getContext) {
        const ctx = bCanvas.getContext('2d');
        const vals = [<?= (int)$kpi['confirmed_count'] ?>, <?= (int)$kpi['concluded_count'] ?>, <?= (int)$kpi['pending_count'] ?>, <?= (int)$kpi['cancelled_count'] ?>];
        const labels = ['Confirmed', 'Concluded', 'Pending', 'Cancelled'];
        const colors = ['#00f59b', '#38bdf8', '#ffb703', '#ff4d6d'];
        const total = vals.reduce((a, b) => a + b, 0) || 1;
        let start = -Math.PI / 2;
        vals.forEach((v, i) => {
            const slice = (v / total) * Math.PI * 2;
            ctx.beginPath();
            ctx.moveTo(95, 95);
            ctx.arc(95, 95, 75, start, start + slice);
            ctx.closePath();
            ctx.fillStyle = colors[i];
            ctx.fill();
            start += slice;
        });
        ctx.beginPath(); ctx.arc(95, 95, 42, 0, Math.PI * 2); ctx.fillStyle = '#13201b'; ctx.fill();
        labels.forEach((lbl, i) => {
            ctx.fillStyle = colors[i];
            ctx.fillRect(190, 28 + i * 32, 14, 14);
            ctx.fillStyle = '#f0fdf4';
            ctx.font = '13px Arial';
            ctx.fillText(lbl + ': ' + vals[i], 212, 40 + i * 32);
        });
    }

    const tCanvas = document.getElementById('trafficChart');
    if (tCanvas && tCanvas.getContext) {
        tCanvas.width = 440;
        tCanvas.height = 200;
        tCanvas.style.width = '100%';
        const ctx = tCanvas.getContext('2d');
        const visits = [<?= (int)$trafficStats['visits_hour'] ?>, <?= (int)$trafficStats['visits_day'] ?>, <?= (int)$trafficStats['visits_week'] ?>, <?= (int)$trafficStats['visits_month'] ?>, <?= (int)$trafficStats['visits_year'] ?>];
        const logins = [<?= (int)$trafficStats['logins_hour'] ?>, <?= (int)$trafficStats['logins_day'] ?>, <?= (int)$trafficStats['logins_week'] ?>, <?= (int)$trafficStats['logins_month'] ?>, <?= (int)$trafficStats['logins_year'] ?>];
        const periods = ['Last 1 Hr', 'Today', 'Week', 'Month', 'Year'];
        const maxVal = Math.max(1, ...visits, ...logins);

        // Legend at top
        ctx.fillStyle = '#00f59b'; ctx.fillRect(18, 8, 12, 12);
        ctx.fillStyle = '#f0fdf4'; ctx.font = '12px Arial'; ctx.fillText('Page Visits', 35, 18);
        ctx.fillStyle = '#ffb703'; ctx.fillRect(125, 8, 12, 12);
        ctx.fillStyle = '#f0fdf4'; ctx.fillText('User Logins', 142, 18);

        // Horizontal baseline
        ctx.strokeStyle = '#1e332b';
        ctx.lineWidth = 1;
        ctx.beginPath(); ctx.moveTo(16, 165); ctx.lineTo(424, 165); ctx.stroke();

        periods.forEach((p, i) => {
            const x = 22 + i * 80;
            const vh = visits[i] > 0 ? Math.max(6, (visits[i] / maxVal) * 115) : 3;
            const lh = logins[i] > 0 ? Math.max(6, (logins[i] / maxVal) * 115) : 3;

            ctx.fillStyle = '#00f59b';
            ctx.fillRect(x, 165 - vh, 22, vh);
            ctx.fillStyle = '#f0fdf4';
            ctx.font = 'bold 11px Arial';
            ctx.fillText(String(visits[i]), x + 4, 160 - vh);

            ctx.fillStyle = '#ffb703';
            ctx.fillRect(x + 26, 165 - lh, 22, lh);
            ctx.fillStyle = '#ffb703';
            ctx.fillText(String(logins[i]), x + 30, 160 - lh);

            ctx.fillStyle = '#9eb3aa';
            ctx.font = '11px Arial';
            ctx.fillText(p, x + 2, 184);
        });
    }
})();
</script>
<?php
$vaultReportRows = $pdo->query("
    SELECT
        album_key,
        COUNT(*) AS total_items,
        SUM(CASE WHEN media_type = 'image' THEN 1 ELSE 0 END) AS total_photos,
        SUM(CASE WHEN media_type = 'video' THEN 1 ELSE 0 END) AS total_videos,
        COALESCE(SUM(file_size_bytes), 0) AS total_bytes,
        COALESCE(AVG(upload_speed_kbps), 0) AS avg_up_kbps,
        COALESCE(AVG(NULLIF(download_speed_kbps, 0)), 0) AS avg_down_kbps,
        MAX(updated_at) AS last_updated
    FROM admin_media_vault
    GROUP BY album_key
")->fetchAll(PDO::FETCH_UNIQUE);

$albumLabels = [
    'equipment' => 'Company Equipment Gallery',
    'staff'     => "Company Staff's Album",
    'clients'   => "Client's Album"
];
?>
<div class="card" style="margin-top:20px;">
    <h3>&#128190; Admin Media Storage Vaults: Space Consumed &amp; Transfer Speeds</h3>
    <table>
        <tr>
            <th>Storage Location</th>
            <th>Items (Photos / Videos)</th>
            <th>Space Consumed</th>
            <th>Avg Upload Speed</th>
            <th>Avg Download Speed</th>
            <th>Last Updated</th>
        </tr>
        <?php foreach ($albumLabels as $key => $label):
            $r = $vaultReportRows[$key] ?? ['total_items'=>0, 'total_photos'=>0, 'total_videos'=>0, 'total_bytes'=>0, 'avg_up_kbps'=>0, 'avg_down_kbps'=>0, 'last_updated'=>'Never'];
            $spaceMb = $r['total_bytes'] / (1024 * 1024);
        ?>
        <tr>
            <td><strong><?= htmlspecialchars($label) ?></strong></td>
            <td><?= (int)$r['total_items'] ?> (<?= (int)$r['total_photos'] ?> photos, <?= (int)$r['total_videos'] ?> videos)</td>
            <td><strong><?= number_format($spaceMb, 2) ?> MB</strong> (<?= number_format($r['total_bytes'] / 1024, 1) ?> KB)</td>
            <td><?= number_format((float)$r['avg_up_kbps'], 2) ?> KB/s</td>
            <td><?= number_format((float)$r['avg_down_kbps'], 2) ?> KB/s</td>
            <td><?= htmlspecialchars($r['last_updated'] ?: 'No uploads yet') ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
</div>
<?php include 'footer.php'; ?>
</body>
</html>
