<?php
require 'db.php';
require_once 'currency_helper.php';

// ADMIN: SAVE PDF SNAPSHOT FOR WHATSAPP PORTAL LINK SHARING
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_whatsapp_pdf_snapshot'])) {
    header('Content-Type: application/json; charset=utf-8');
    $pdfB64 = (string)($_POST['pdf_base64'] ?? '');
    if ($pdfB64 === '') {
        echo json_encode(['status' => 'error', 'url' => '']);
        exit;
    }
    if (!is_dir(__DIR__ . '/uploads')) { @mkdir(__DIR__ . '/uploads', 0755, true); }
    $fname = 'PDTU_Report_' . date('Ymd_His') . '_' . random_int(100, 999) . '.pdf';
    $bin = base64_decode($pdfB64, true);
    if ($bin !== false && @file_put_contents(__DIR__ . '/uploads/' . $fname, $bin) !== false) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base   = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        $fullUrl = $scheme . '://' . $host . $base . '/uploads/' . $fname;
        echo json_encode(['status' => 'ok', 'url' => $fullUrl, 'filename' => $fname]);
    } else {
        echo json_encode(['status' => 'error', 'url' => '']);
    }
    exit;
}
// ADMIN: SEND SORTED MINI-REPORT VIA IN-SYSTEM MAIL SERVICE (1-TO-1, 1-TO-MANY & 1-TO-ALL ACTIVE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_mini_report_internal_mail'])) {
    header('Content-Type: application/json; charset=utf-8');
    $mode      = trim((string)($_POST['dispatch_mode'] ?? 'single'));
    $subject   = trim((string)($_POST['report_subject'] ?? 'Management Mini-Report'));
    $bodyTxt   = trim((string)($_POST['report_body'] ?? ''));

    $targets = [];
    if ($mode === 'all_active') {
        $targets = [
            'DEPT:Finance & Accounts Department',
            'DEPT:Operations & Safari Dispatch',
            'DEPT:Reservations & Ticketing Desk',
            'DEPT:Executive Management & Director',
            'DEPT:Fleet & Logistics Department'
        ];
        try {
            $activeUsers = $pdo->query("SELECT user_id FROM users WHERE role IN ('admin', 'staff')")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($activeUsers as $auId) {
                $targets[] = (string)(int)$auId;
            }
        } catch (Throwable $eU) {}
    } elseif ($mode === 'many') {
        $rawList = $_POST['recipient_targets'] ?? [];
        if (is_array($rawList)) {
            $targets = array_values(array_unique(array_filter(array_map('trim', $rawList), fn($x) => $x !== '')));
        }
    } else {
        $single = trim((string)($_POST['recipient_user_id'] ?? ''));
        if ($single !== '') $targets[] = $single;
    }

    if (empty($targets) || $bodyTxt === '') {
        echo json_encode(['status' => 'error', 'message' => 'Please select at least one department or recipient first.']);
        exit;
    }

    try {
        $senderId = (int)($_SESSION['user_id'] ?? 0);
        if ($senderId <= 0) {
            $senderId = (int)($pdo->query("SELECT user_id FROM users WHERE role = 'admin' ORDER BY user_id ASC LIMIT 1")->fetchColumn() ?: 1);
        }
        $sStmt = $pdo->prepare("SELECT full_name, role, department_name FROM users WHERE user_id = ? LIMIT 1");
        $sStmt->execute([$senderId]);
        $sRow = $sStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $senderName = trim((string)($sRow['full_name'] ?? ($_SESSION['full_name'] ?? 'System Administrator')));
        $senderRole = trim((string)($sRow['role'] ?? 'admin'));
        $senderDept = trim((string)($sRow['department_name'] ?? 'Administration'));

        $htmlDoc = trim((string)($_POST['report_html'] ?? ''));
        $storedBody = ($htmlDoc !== '') ? $htmlDoc : $bodyTxt;

        $attPath = null;
        $attName = null;
        if (!is_dir(__DIR__ . '/uploads')) { @mkdir(__DIR__ . '/uploads', 0755, true); }
        $pdfB64 = (string)($_POST['pdf_base64'] ?? '');
        $pdfBin = ($pdfB64 !== '') ? base64_decode($pdfB64, true) : false;
        if ($pdfBin !== false && strlen($pdfBin) > 100) {
            $safeFile = 'PDTU_Ruled_Mini_Report_' . date('Ymd_His') . '_' . random_int(100, 999) . '.pdf';
            if (@file_put_contents(__DIR__ . '/uploads/' . $safeFile, $pdfBin) !== false) {
                $attPath = 'uploads/' . $safeFile;
                $attName = $safeFile;
            }
        } else {
            $safeFile = 'PDTU_Mini_Report_' . date('Ymd_His') . '_' . random_int(100, 999) . '.html';
            if (@file_put_contents(__DIR__ . '/uploads/' . $safeFile, $storedBody) !== false) {
                $attPath = 'uploads/' . $safeFile;
                $attName = $safeFile;
            }
        }

        $ins = $pdo->prepare("
            INSERT INTO system_mails
            (parent_mail_id, sender_id, sender_name, sender_role, sender_department, recipient_type, recipient_value, subject, body, attachment_path, attachment_name)
            VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $sentLabels = [];
        foreach ($targets as $tRaw) {
            if (strpos($tRaw, 'DEPT:') === 0) {
                $recType  = 'department';
                $recValue = substr($tRaw, 5);
                $sentLabels[] = $recValue;
            } else {
                $recType  = 'individual';
                $uStmt = $pdo->prepare("SELECT email, full_name FROM users WHERE user_id = ? LIMIT 1");
                $uStmt->execute([(int)$tRaw]);
                $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
                if (!$uRow) continue;
                $recValue = trim((string)$uRow['email']);
                $sentLabels[] = trim((string)$uRow['full_name']);
            }
            $ins->execute([
                $senderId, $senderName, $senderRole, $senderDept !== '' ? $senderDept : 'Management',
                $recType, $recValue, $subject, $storedBody, $attPath, $attName
            ]);
        }

        $countSent = count($sentLabels);
        $previewNames = implode(', ', array_slice($sentLabels, 0, 4)) . ($countSent > 4 ? ' + ' . ($countSent - 4) . ' more' : '');
        echo json_encode(['status' => 'ok', 'message' => "Dispatched to $countSent mailbox(es): $previewNames"]);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => 'Mail Dispatch Error: ' . $e->getMessage()]);
    }
    exit;
}

$internalMailRecipients = [];
try {
    $internalMailRecipients = $pdo->query("SELECT user_id, full_name, email, role FROM users ORDER BY FIELD(role, 'admin', 'staff', 'tourist'), full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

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
    @media print { @page { margin-bottom: 18mm; @bottom-right { content: "Page " counter(page) " of " counter(pages); font-family: Arial, sans-serif; font-size: 10px; font-weight: bold; color: #14532d; } } .pt-rep-print-endnote { display: flex !important; justify-content: space-between; align-items: center; margin-top: 18px; padding-top: 8px; border-top: 2px solid #f59e0b; font-size: 11px; color: #1e293b; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; } }
</style>

<style id="pt-report-watermark-style">
.pt-report-watermark { position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-32deg); font-size: 46px; font-weight: 900; letter-spacing: 3px; text-transform: uppercase; color: rgba(0, 245, 155, 0.06); pointer-events: none; user-select: none; z-index: 1; white-space: nowrap; text-align: center; line-height: 1.25; }
@media print { .pt-report-watermark { display: block !important; position: fixed !important; top: 50% !important; left: 50% !important; transform: translate(-50%, -50%) rotate(-32deg) !important; color: rgba(20, 83, 45, 0.08) !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; z-index: 9999 !important; } }
@media print { @page { margin-bottom: 18mm; @bottom-right { content: "Page " counter(page) " of " counter(pages); font-family: Arial, sans-serif; font-size: 10px; font-weight: bold; color: #14532d; } } .pt-rep-print-endnote { display: flex !important; justify-content: space-between; align-items: center; margin-top: 18px; padding-top: 8px; border-top: 2px solid #f59e0b; font-size: 11px; color: #1e293b; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; } }
</style>
<div class="pt-report-watermark" aria-hidden="true">PEARL DISCOVERY &amp; TOURISM UGANDA<br><span style="font-size:24px; letter-spacing:5px;">OFFICIAL MANAGEMENT REPORT</span></div>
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
        <button type="button" onclick="openSortedMiniReportModal()" class="btn" style="margin:0 0 0 8px; padding:7px 14px; font-size:13px; font-weight:800; background:#00f59b; color:#06110d; white-space:nowrap;">&#128196; Generate Sorted PDF / Mini-Report</button>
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
    <div class="pt-rep-print-endnote" style="margin-top:20px; padding:10px 14px; border-top:2px solid #f59e0b; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; font-size:12px;"><span>Prepared by and strictly for <span style="background:linear-gradient(90deg,#14532d,#047857); color:#fde68a; padding:3px 10px; border-radius:5px; font-weight:800; border:1px solid #f59e0b;">Pearl Discovery Tourism Uganda</span></span><strong style="color:#00f59b;">Official Analytics &amp; Management Ledger</strong></div>
</div>
</div>
<?php include 'footer.php'; ?>

<style>
#repMiniScrollPreview { background: #f8fafc !important; color: #0f172a !important; }
#repMiniScrollPreview table { background: #ffffff !important; color: #0f172a !important; border-collapse: collapse !important; width: 100% !important; }
#repMiniScrollPreview thead tr th { background: #14532d !important; color: #ffffff !important; font-weight: 700 !important; padding: 8px !important; border: 1px solid #14532d !important; }
#repMiniScrollPreview tbody tr td { background: #ffffff !important; color: #0f172a !important; padding: 7px 8px !important; border: 1px solid #cbd5e1 !important; }
#repMiniScrollPreview tbody tr:nth-child(even) td { background: #f1f5f9 !important; color: #0f172a !important; }
@media print { @page { margin-bottom: 18mm; @bottom-right { content: "Page " counter(page) " of " counter(pages); font-family: Arial, sans-serif; font-size: 10px; font-weight: bold; color: #14532d; } } .pt-rep-print-endnote { display: flex !important; justify-content: space-between; align-items: center; margin-top: 18px; padding-top: 8px; border-top: 2px solid #f59e0b; font-size: 11px; color: #1e293b; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; } }
</style>
<div id="repMiniReportOverlay" class="no-print" style="display:none; position:fixed; inset:0; background:rgba(4,12,9,0.90); z-index:29000; align-items:center; justify-content:center; padding:16px;">
  <div style="background:#13201b; border:2px solid #00f59b; border-radius:14px; width:100%; max-width:860px; max-height:92vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 24px 65px rgba(0,0,0,0.95);">
    <div style="padding:14px 18px; background:#0f1a15; border-bottom:1px solid #1e332b; display:flex; justify-content:space-between; align-items:center; gap:10px;">
      <div><h3 style="margin:0; color:#00f59b; font-size:18px;">&#128196; Management Mini-Report Preview &amp; Dispatch</h3><small id="repMiniSubTitle" style="color:#ffb703; font-size:12px;">Sorted Category Report</small>
        <div style="margin-top:6px; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
          <label style="font-size:12px; color:#38bdf8; font-weight:700; margin:0;">&#8645; Arrange Report By:</label>
          <select id="repMiniOrderSel" onchange="renderSortedMiniReportOrder()" style="width:auto; min-width:225px; margin:0; padding:5px 10px; font-size:12.5px; border-color:#00f59b; background:#13201b; color:#f0fdf4;">
            <option value="id_desc">Booking ID No. (Highest / Latest First)</option>
            <option value="id_asc">Booking ID No. (Lowest / Earliest First)</option>
            <option value="date_desc">Booking Date (Newest First)</option>
            <option value="date_asc">Booking Date (Oldest First)</option>
            <option value="amt_asc">Amount Figure (A-Z / Lowest to Highest)</option>
            <option value="amt_desc">Amount Figure (Z-A / Highest to Lowest)</option>
          </select>
        </div>
      </div>
      <button type="button" onclick="closeSortedMiniReportModal()" style="background:#dc2626; border:1.5px solid #fca5a5; color:#fff; width:34px; height:34px; padding:0; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; font-weight:800; cursor:pointer;">X</button>
    </div>
    <div id="repMiniScrollPreview" style="padding:18px; overflow-y:auto; max-height:360px; background:#ffffff; color:#111827; font-size:13px; line-height:1.5;"></div>
    <div style="padding:12px 18px; background:#0b1310; border-top:1px solid #1e332b;">
      <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
        <strong style="color:#ffb703; font-size:12.5px; white-space:nowrap;">&#9993; In-System Mail Dispatch:</strong>
        <select id="repMailDispatchMode" onchange="toggleMiniMailMode()" style="width:auto; min-width:210px; margin:0; padding:7px 10px; font-size:12.5px; border-color:#ffb703; background:#13201b; color:#ffb703; font-weight:700;">
          <option value="single">1-to-1 (Single Department / Staff)</option>
          <option value="many">1-to-Many (Select Multiple)</option>
          <option value="all_active">1-to-All Active (All Depts &amp; Staff)</option>
        </select>
        <select id="repMailRecipientSel" style="flex:1; min-width:220px; margin:0; padding:7px 10px; font-size:12.5px; border-color:#00f59b; background:#13201b; color:#f0fdf4;">
          <optgroup label="Company Departments">
            <option value="DEPT:Finance & Accounts Department">Finance &amp; Accounts Department</option>
            <option value="DEPT:Operations & Safari Dispatch">Operations &amp; Safari Dispatch</option>
            <option value="DEPT:Reservations & Ticketing Desk">Reservations &amp; Ticketing Desk</option>
            <option value="DEPT:Executive Management & Director">Executive Management &amp; Director</option>
            <option value="DEPT:Fleet & Logistics Department">Fleet &amp; Logistics Department</option>
          </optgroup>
          <?php if (!empty($internalMailRecipients)): ?><optgroup label="Registered Staff &amp; Users"><?php foreach ($internalMailRecipients as $uRec): ?><option value="<?= (int)$uRec['user_id'] ?>"><?= htmlspecialchars($uRec['full_name']) ?> (<?= strtoupper(htmlspecialchars($uRec['role'])) ?>)</option><?php endforeach; ?></optgroup><?php endif; ?>
        </select>
        <span id="repMailAllActiveBadge" style="display:none; flex:1; font-size:12.5px; color:#00f59b; font-weight:700; padding:6px 10px; background:#13201b; border:1px dashed #00f59b; border-radius:6px;">&#128226; Broadcasts to all 5 Company Departments &amp; all Active Staff/Admin accounts</span>
        <button type="button" onclick="sendMiniReportInternalMail()" class="btn" style="margin:0; padding:7px 14px; font-size:12.5px; font-weight:800; background:#38bdf8; color:#06110d; white-space:nowrap;">&#128232; Dispatch Mail</button>
      </div>
      <div id="repMailManyCheckboxes" style="display:none; margin-top:10px; padding:10px; background:#13201b; border:1px solid #1e332b; border-radius:8px; max-height:115px; overflow-y:auto;">
        <div style="display:flex; flex-wrap:wrap; gap:10px; font-size:12px;">
          <?php foreach (["Finance & Accounts Department","Operations & Safari Dispatch","Reservations & Ticketing Desk","Executive Management & Director","Fleet & Logistics Department"] as $dName): ?>
            <label style="margin:0; display:inline-flex; align-items:center; gap:5px; color:#ffb703; cursor:pointer;"><input type="checkbox" class="rep-many-chk" value="DEPT:<?= htmlspecialchars($dName) ?>" style="width:auto; margin:0;"> <?= htmlspecialchars($dName) ?></label>
          <?php endforeach; ?>
          <?php foreach ($internalMailRecipients as $uRec): ?>
            <label style="margin:0; display:inline-flex; align-items:center; gap:5px; color:#f0fdf4; cursor:pointer;"><input type="checkbox" class="rep-many-chk" value="<?= (int)$uRec['user_id'] ?>" style="width:auto; margin:0;"> <?= htmlspecialchars($uRec['full_name']) ?> (<?= strtoupper(htmlspecialchars($uRec['role'])) ?>)</label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div id="repMiniDispatchStatus" style="display:none; padding:8px 18px; background:#0f291e; color:#00f59b; font-size:12.5px; font-weight:700;"></div>
    <div style="padding:12px 18px; background:#0f1a15; border-top:1px solid #1e332b; display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px;">
      <div style="display:flex; flex-wrap:wrap; gap:8px;">
        <button type="button" onclick="downloadSortedMiniReportPdf()" class="btn" style="margin:0; padding:8px 13px; font-size:12.5px; font-weight:800;">&#11015; Download PDF File</button>
        <button type="button" onclick="printSortedMiniReport()" class="btn btn-edit" style="margin:0; padding:8px 13px; font-size:12.5px; font-weight:800;">&#128424; Print Report</button>
        <button type="button" onclick="shareSortedMiniReportWhatsApp()" class="btn" style="margin:0; padding:8px 13px; font-size:12.5px; font-weight:800; background:#25D366; color:#06110d;">&#128172; Share WhatsApp</button>
        <button type="button" onclick="shareSortedMiniReportEmail()" class="btn" style="margin:0; padding:8px 14px; font-size:12.5px; font-weight:800; background:#f59e0b; color:#06110d; border:1.5px solid #fde68a;">&#128231; Share Email</button>
      </div>
      <button type="button" onclick="closeSortedMiniReportModal()" class="btn btn-danger" style="margin:0; padding:8px 14px; font-size:12.5px;">Close</button>
    </div>
  </div>
</div>

<script>
window.PT_MINI_REPORT_DATA = { title: "", subtitle: "", rows: [], plainText: "", htmlDoc: "" };

window.PT_MINI_RAW_ROWS = [];
window.PT_MINI_CLEAN_SUB = "";

function openSortedMiniReportModal() {
  var cntLabel = document.getElementById("repRecordCounter")?.textContent || "All Bookings • All Time";
  window.PT_MINI_CLEAN_SUB = cntLabel.replace(/^Active:\s*/i, "").trim();
  var list = [];
  document.querySelectorAll("#reportsBookingsTbl tr.rep-bk-row").forEach(function (tr) {
    if (tr.style.display === "none") return;
    var tds = tr.querySelectorAll("td");
    if (tds.length < 8) return;
    var idTxt = tds[0].textContent.trim();
    var amtTxt = tds[5].textContent.trim();
    var numId = parseInt(idTxt.replace(/[^0-9]/g, ""), 10) || 0;
    var numAmt = parseFloat(amtTxt.replace(/[^0-9.\-]/g, "")) || 0;
    var isoDt = tr.getAttribute("data-iso-date") || "";
    var epoch = parseInt(tr.getAttribute("data-utc-epoch") || "0", 10) || 0;
    list.push({
      id: idTxt,
      numId: numId,
      tourist: tds[1].textContent.trim().replace(/\s+/g, " "),
      pkg: tds[2].textContent.trim().replace(/\s+/g, " "),
      travel: tds[3].textContent.trim().replace(/\s+/g, " "),
      isoDt: isoDt,
      epoch: epoch,
      guests: tds[4].textContent.trim(),
      total: amtTxt,
      numAmt: numAmt,
      status: tds[6].textContent.trim(),
      note: tds[7].textContent.trim()
    });
  });
  window.PT_MINI_RAW_ROWS = list;
  renderSortedMiniReportOrder();
  var stBox = document.getElementById("repMiniDispatchStatus");
  if (stBox) stBox.style.display = "none";
  document.getElementById("repMiniReportOverlay").style.display = "flex";
}

function renderSortedMiniReportOrder() {
  var mode = document.getElementById("repMiniOrderSel")?.value || "id_desc";
  var visibleRows = (window.PT_MINI_RAW_ROWS || []).slice();
  visibleRows.sort(function (a, b) {
    if (mode === "id_asc")   return a.numId - b.numId;
    if (mode === "id_desc")  return b.numId - a.numId;
    if (mode === "date_asc") return (a.epoch || 0) - (b.epoch || 0) || a.isoDt.localeCompare(b.isoDt);
    if (mode === "date_desc")return (b.epoch || 0) - (a.epoch || 0) || b.isoDt.localeCompare(a.isoDt);
    if (mode === "amt_asc")  return a.numAmt - b.numAmt;
    if (mode === "amt_desc") return b.numAmt - a.numAmt;
    return 0;
  });

  var cleanSub = window.PT_MINI_CLEAN_SUB || "Sorted Report";
  var orderLabel = document.getElementById("repMiniOrderSel")?.selectedOptions[0]?.textContent || "";
  var nowStr = new Date().toLocaleString("en-GB", { timeZone: "Africa/Kampala" }) + " EAT";

  var tRowsHtml = visibleRows.length === 0
    ? '<tr><td colspan="8" style="text-align:center; padding:12px;">No records matched the selected filter.</td></tr>'
    : visibleRows.map(function (r, idx) {
        return '<tr><td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">' + (idx + 1) + '</td>'
             + '<td style="border:1px solid #cbd5e1; padding:6px; font-weight:bold;">' + r.id + '</td>'
             + '<td style="border:1px solid #cbd5e1; padding:6px;">' + r.tourist + '</td>'
             + '<td style="border:1px solid #cbd5e1; padding:6px;">' + r.pkg + '</td>'
             + '<td style="border:1px solid #cbd5e1; padding:6px;">' + r.travel + '</td>'
             + '<td style="border:1px solid #cbd5e1; padding:6px; text-align:center;">' + r.guests + '</td>'
             + '<td style="border:1px solid #cbd5e1; padding:6px; font-weight:bold;">' + r.total + '</td>'
             + '<td style="border:1px solid #cbd5e1; padding:6px;">' + r.status + '</td></tr>';
      }).join("");

  var docHtml = "<div class=\"pt-rich-mini-report\" style=\"position:relative; background:#f8fafc; padding:14px; border-radius:8px; font-family:Arial,sans-serif; color:#111827; overflow:hidden;\"><div style=\"position:fixed; top:50%; left:50%; transform:translate(-50%,-50%) rotate(-30deg); font-size:38px; font-weight:900; color:rgba(20,83,45,0.08); letter-spacing:2px; pointer-events:none; white-space:nowrap; text-align:center; z-index:9999; -webkit-print-color-adjust:exact; print-color-adjust:exact;\">PEARL DISCOVERY &amp; TOURISM UGANDA<br><span style=\"font-size:20px; letter-spacing:4px;\">OFFICIAL MANAGEMENT REPORT</span></div>"
    + '<div style="border-bottom:3px solid #1b4332; padding-bottom:10px; margin-bottom:12px; display:flex; justify-content:space-between; align-items:center;">'
    + '<div><h2 style="margin:0; color:#1b4332; font-size:18px;">PEARL DISCOVERY AND TOURISM UGANDA</h2>'
    + '<div style="font-size:12px; color:#8c6239; font-weight:bold;">Official Management Mini-Report &bull; ' + cleanSub + '</div>'
    + '<div style="font-size:11.5px; color:#14532d; font-weight:bold;">Ordered By: ' + orderLabel + '</div></div>'
    + '<div style="text-align:right; font-size:11px; color:#475569;">Generated: ' + nowStr + '<br>Total Records: <strong>' + visibleRows.length + '</strong></div></div>'
    + '<table style="width:100%; border-collapse:collapse; font-size:12px;">'
    + '<thead><tr style="background:#1b4332; color:#ffffff;">'
    + '<th style="border:1px solid #1b4332; padding:6px;">#</th>'
    + '<th style="border:1px solid #1b4332; padding:6px;">ID</th><th style="border:1px solid #1b4332; padding:6px;">Tourist</th>'
    + '<th style="border:1px solid #1b4332; padding:6px;">Package &amp; Destination</th><th style="border:1px solid #1b4332; padding:6px;">Travel / Booked</th>'
    + '<th style="border:1px solid #1b4332; padding:6px;">Guests</th><th style="border:1px solid #1b4332; padding:6px;">Amount</th>'
    + '<th style="border:1px solid #1b4332; padding:6px;">Status</th></tr></thead><tbody>' + tRowsHtml + '</tbody></table>'
    + '<div style="margin-top:12px; font-size:11px; color:#64748b; border-top:1px solid #cbd5e1; padding-top:6px;">Prepared by and strictly for <span style="background:linear-gradient(90deg,#14532d,#047857); color:#fde68a; padding:2px 9px; border-radius:4px; font-weight:800; letter-spacing:0.3px;">Pearl Discovery Tourism Uganda</span> &nbsp;|&nbsp; <strong style="color:#14532d;">Page 1 of 1</strong></div></div>';

  var plainLines = [
    "PEARL DISCOVERY AND TOURISM UGANDA - MANAGEMENT MINI-REPORT",
    "Filter Scope: " + cleanSub + " | Ordered By: " + orderLabel,
    "Generated: " + nowStr + " | Total Records: " + visibleRows.length,
    "------------------------------------------------------------"
  ];
  visibleRows.forEach(function (r, idx) {
    plainLines.push((idx + 1) + ". " + r.id + " | " + r.tourist + " | " + r.pkg + " | " + r.total + " [" + r.status + "]");
  });

  window.PT_MINI_REPORT_DATA = {
    title: "Management Mini-Report: " + cleanSub + " (" + orderLabel + ")",
    subtitle: cleanSub + " | Ordered By: " + orderLabel,
    rows: visibleRows,
    plainText: plainLines.join("\n"),
    htmlDoc: docHtml
  };

  document.getElementById("repMiniSubTitle").textContent = cleanSub + " (" + visibleRows.length + " Records)";
  document.getElementById("repMiniScrollPreview").innerHTML = docHtml;
}

function closeSortedMiniReportModal() {
  document.getElementById("repMiniReportOverlay").style.display = "none";
}

function printSortedMiniReport() {
  var w = window.open("", "_blank", "width=1050,height=740");
  if (!w) return;
  var printCss = "<style>@page{size:A4 landscape;margin:10mm 10mm 16mm 10mm;@bottom-right{content:'Page ' counter(page) ' of ' counter(pages);font-family:Arial,sans-serif;font-size:10px;font-weight:bold;color:#14532d;}}*{box-sizing:border-box;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}body{font-family:Arial,sans-serif;margin:0;color:#0f172a;}table{width:100%;border-collapse:collapse;font-size:11.5px;}th{background:#14532d!important;color:#ffffff!important;border:1px solid #0f172a!important;padding:7px!important;text-align:left;}td{border:1px solid #94a3b8!important;padding:6px 7px!important;}tr:nth-child(even) td{background:#ecfdf5!important;}tr:nth-child(odd) td{background:#ffffff!important;}</style>";
  w.document.write("<!DOCTYPE html><html><head><title>" + window.PT_MINI_REPORT_DATA.title + "</title>" + printCss + "</head><body onload='window.print()'>" + window.PT_MINI_REPORT_DATA.htmlDoc + "</body></html>");
  w.document.close();
}

function buildSortedMiniReportPdfBlob() {
  // Ruled Landscape A4 (842 x 595 pt) Excel-style Colored Table PDF 1.4 Vector Builder
  var data = window.PT_MINI_REPORT_DATA;
  var rows = data.rows || [];
  function esc(s) {
    return String(s || "").replace(/[^\x20-\x7E]/g, " ").replace(/\\/g, "\\\\").replace(/\(/g, "\\(").replace(/\)/g, "\\)");
  }
  function wrapText(str, maxChars) {
    var words = String(str || "").split(/\s+/), lines = [], cur = "";
    words.forEach(function (w) {
      if (!w) return;
      if ((cur + " " + w).trim().length <= maxChars) { cur = (cur + " " + w).trim(); }
      else { if (cur) lines.push(cur); cur = w.length > maxChars ? w.slice(0, maxChars) : w; }
    });
    if (cur) lines.push(cur);
    return lines.length ? lines : ["-"];
  }

  // Columns: [Header, X_Start, Width, MaxChars]
  var cols = [
    ["#", 28, 26, 4],
    ["Booking ID", 54, 62, 10],
    ["Tourist Name & Email", 116, 175, 31],
    ["Package & Destination", 291, 225, 40],
    ["Travel / Booked Date", 516, 118, 20],
    ["Guests", 634, 44, 6],
    ["Amount", 678, 72, 12],
    ["Status", 750, 64, 11]
  ];
  var tableLeft = 28, tableRight = 814, tableW = tableRight - tableLeft;

  // Paginate rows cleanly across Landscape A4 pages
  var pagesOps = [], curOps = [], y = 555;
  function startPage(isFirst) {
    curOps = [];
    // Top Emerald Title Banner
    curOps.push("0.078 0.325 0.176 rg 28 525 786 44 re f");
    curOps.push("0.961 0.620 0.043 rg 28 522 786 3 re f");
    curOps.push("BT /F2 13 Tf 1 1 1 rg 38 551 Td (PEARL DISCOVERY AND TOURISM UGANDA - MANAGEMENT MINI-REPORT) Tj ET");
    curOps.push("BT /F1 9 Tf 0.99 0.90 0.54 rg 38 534 Td (" + esc(data.subtitle) + "   |   Total Records: " + rows.length + ") Tj ET");
    y = 514;
    // Table Header Row (Dark Emerald #14532d)
    var hdrH = 22;
    curOps.push("0.078 0.325 0.176 rg " + tableLeft + " " + (y - hdrH) + " " + tableW + " " + hdrH + " re f");
    curOps.push("0.06 0.09 0.16 RG 0.8 w " + tableLeft + " " + (y - hdrH) + " " + tableW + " " + hdrH + " re S");
    cols.forEach(function (c) {
      curOps.push(c[1] + " " + y + " m " + c[1] + " " + (y - hdrH) + " l S");
      curOps.push("BT /F2 8.5 Tf 1 1 1 rg " + (c[1] + 4) + " " + (y - 15) + " Td (" + esc(c[0]) + ") Tj ET");
    });
    y -= hdrH;
  }

  startPage(true);

  if (rows.length === 0) {
    curOps.push("1 1 1 rg " + tableLeft + " " + (y - 24) + " " + tableW + " 24 re f");
    curOps.push("0.58 0.64 0.72 RG 0.6 w " + tableLeft + " " + (y - 24) + " " + tableW + " 24 re S");
    curOps.push("BT /F1 9 Tf 0.1 0.1 0.1 rg 38 " + (y - 16) + " Td (No booking records matched the selected filter criteria.) Tj ET");
    y -= 24;
  } else {
    rows.forEach(function (r, idx) {
      var c0 = [String(idx + 1)];
      var c1 = [r.id];
      var c2 = wrapText(r.tourist, cols[2][3]);
      var c3 = wrapText(r.pkg, cols[3][3]);
      var c4 = wrapText(r.travel, cols[4][3]);
      var c5 = [r.guests];
      var c6 = [r.total];
      var c7 = [r.status];
      var cellLines = [c0, c1, c2, c3, c4, c5, c6, c7];
      var maxLines = Math.max.apply(null, cellLines.map(function (a) { return a.length; }));
      var rowH = Math.max(20, maxLines * 11 + 8);

      if (y - rowH < 36) {
        curOps.push("q /GS1 gs 0.866 0.500 -0.500 0.866 175 160 cm BT /F2 27 Tf 0.078 0.325 0.176 rg 0 0 Td (PEARL DISCOVERY & TOURISM UGANDA) Tj ET Q");
    curOps.push("q /GS1 gs 0.866 0.500 -0.500 0.866 270 165 cm BT /F2 16 Tf 0.078 0.325 0.176 rg 0 0 Td (OFFICIAL MANAGEMENT REPORT) Tj ET Q");
    pagesOps.push(curOps.join("\n"));
        startPage(false);
      }

      // Alternating Excel-style row fill: odd = #ffffff, even = #ecfdf5 (soft mint)
      if (idx % 2 === 1) {
        curOps.push("0.925 0.992 0.961 rg " + tableLeft + " " + (y - rowH) + " " + tableW + " " + rowH + " re f");
      } else {
        curOps.push("1 1 1 rg " + tableLeft + " " + (y - rowH) + " " + tableW + " " + rowH + " re f");
      }

      // Ruled outer & vertical cell borders (#94a3b8)
      curOps.push("0.58 0.64 0.72 RG 0.6 w " + tableLeft + " " + (y - rowH) + " " + tableW + " " + rowH + " re S");
      cols.forEach(function (c, ci) {
        curOps.push(c[1] + " " + y + " m " + c[1] + " " + (y - rowH) + " l S");
        var linesArr = cellLines[ci];
        var fontTag = (ci === 1 || ci === 6) ? "/F2" : "/F1";
        linesArr.forEach(function (ln, li) {
          var ty = y - 13 - (li * 11);
          curOps.push("BT " + fontTag + " 8 Tf 0.06 0.09 0.16 rg " + (c[1] + 4) + " " + ty + " Td (" + esc(ln) + ") Tj ET");
        });
      });

      y -= rowH;
    });
  }

  // Summary Footer Row
  var footH = 22;
  if (y - footH < 28) {
    curOps.push("q /GS1 gs 0.866 0.500 -0.500 0.866 175 160 cm BT /F2 27 Tf 0.078 0.325 0.176 rg 0 0 Td (PEARL DISCOVERY & TOURISM UGANDA) Tj ET Q");
    curOps.push("q /GS1 gs 0.866 0.500 -0.500 0.866 270 165 cm BT /F2 16 Tf 0.078 0.325 0.176 rg 0 0 Td (OFFICIAL MANAGEMENT REPORT) Tj ET Q");
    pagesOps.push(curOps.join("\n"));
    startPage(false);
  }
  curOps.push("0.859 0.957 0.914 rg " + tableLeft + " " + (y - footH) + " " + tableW + " " + footH + " re f");
  curOps.push("0.078 0.325 0.176 RG 1 w " + tableLeft + " " + (y - footH) + " " + tableW + " " + footH + " re S");
  curOps.push("BT /F2 8.5 Tf 0.078 0.325 0.176 rg 36 " + (y - 15) + " Td (TOTAL FILTERED RECORDS: " + rows.length + "   |   Official System Export - Pearl Discovery and Tourism Uganda) Tj ET");
  curOps.push("q /GS1 gs 0.866 0.500 -0.500 0.866 175 160 cm BT /F2 27 Tf 0.078 0.325 0.176 rg 0 0 Td (PEARL DISCOVERY & TOURISM UGANDA) Tj ET Q");
    curOps.push("q /GS1 gs 0.866 0.500 -0.500 0.866 270 165 cm BT /F2 16 Tf 0.078 0.325 0.176 rg 0 0 Td (OFFICIAL MANAGEMENT REPORT) Tj ET Q");
    pagesOps.push(curOps.join("\n"));

  // Assemble multi-page PDF 1.4 objects
  var objs = [];
  var pageIds = [];
  var nextId = 3;
  var fontRegId = nextId++;
  var fontBoldId = nextId++;

  var totalPgs = pagesOps.length;
  pagesOps.forEach(function (opStr, pgIdx) {
    var footerRule = "0.961 0.620 0.043 rg 28 24 786 1.5 re f";
    var endnoteOp  = "BT /F1 8.5 Tf 0.28 0.33 0.41 rg 28 13 Td (Prepared by and strictly for ) Tj /F2 8.5 Tf 0.078 0.325 0.176 rg (Pearl Discovery Tourism Uganda) Tj ET";
    var pageNumOp  = "BT /F2 8.5 Tf 0.078 0.325 0.176 rg 745 13 Td (Page " + (pgIdx + 1) + " of " + totalPgs + ") Tj ET";
    var fullOpStr  = opStr + "\n" + footerRule + "\n" + endnoteOp + "\n" + pageNumOp;
    var pId = nextId++;
    var cId = nextId++;
    pageIds.push(pId);
    objs[pId] = pId + " 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Contents " + cId + " 0 R /Resources << /Font << /F1 " + fontRegId + " 0 R /F2 " + fontBoldId + " 0 R >> /ExtGState << /GS1 << /Type /ExtGState /ca 0.10 /CA 0.10 >> >> >> >> endobj";
    objs[cId] = cId + " 0 obj << /Length " + fullOpStr.length + " >> stream\n" + fullOpStr + "\nendstream endobj";
  });

  objs[1] = "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj";
  objs[2] = "2 0 obj << /Type /Pages /Kids [" + pageIds.map(function (id) { return id + " 0 R"; }).join(" ") + "] /Count " + pageIds.length + " >> endobj";
  objs[fontRegId]  = fontRegId + " 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj";
  objs[fontBoldId] = fontBoldId + " 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >> endobj";

  var pdf = "%PDF-1.4\n";
  var offsets = [];
  for (var id = 1; id < nextId; id++) {
    offsets[id] = pdf.length;
    pdf += objs[id] + "\n";
  }
  var xrefPos = pdf.length;
  pdf += "xref\n0 " + nextId + "\n0000000000 65535 f \n";
  for (var k = 1; k < nextId; k++) {
    pdf += String(offsets[k]).padStart(10, "0") + " 00000 n \n";
  }
  pdf += "trailer << /Size " + nextId + " /Root 1 0 R >>\nstartxref\n" + xrefPos + "\n%%EOF";

  return new Blob([pdf], { type: "application/pdf" });
}

function downloadSortedMiniReportPdf() {
  var blob = buildSortedMiniReportPdfBlob();
  var url = URL.createObjectURL(blob);
  var a = document.createElement("a");
  a.href = url;
  a.download = "PDTU_Ruled_Mini_Report_" + new Date().toISOString().slice(0, 10) + ".pdf";
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
}

async function shareSortedMiniReportWhatsApp() {
  var stBox = document.getElementById("repMiniDispatchStatus");
  if (stBox) {
    stBox.style.display = "block";
    stBox.style.color = "#38bdf8";
    stBox.textContent = "⏳ Preparing PDF report and connecting to WhatsApp Portal...";
  }
  var pdfBlob = buildSortedMiniReportPdfBlob();
  var fileName = "PDTU_Mini_Report_" + new Date().toISOString().slice(0, 10) + ".pdf";

  // 1. If device supports native PDF file sharing (Android/iOS/Windows Share Sheet), share the actual PDF file directly
  try {
    var pdfFile = new File([pdfBlob], fileName, { type: "application/pdf" });
    if (navigator.canShare && navigator.canShare({ files: [pdfFile] })) {
      await navigator.share({
        title: window.PT_MINI_REPORT_DATA.title,
        text: window.PT_MINI_REPORT_DATA.subtitle,
        files: [pdfFile]
      });
      if (stBox) { stBox.style.color = "#00f59b"; stBox.textContent = "✅ PDF file shared via device share sheet!"; }
      return;
    }
  } catch (eNative) {}

  // 2. Upload PDF snapshot to server so WhatsApp Portal opens with a direct clickable PDF download link + formatted report
  var pdfUrl = "";
  try {
    var b64 = await new Promise(function (resolve) {
      var r = new FileReader();
      r.onload = function () { resolve(String(r.result || "").split(",")[1] || ""); };
      r.readAsDataURL(pdfBlob);
    });
    var fd = new FormData();
    fd.append("save_whatsapp_pdf_snapshot", "1");
    fd.append("pdf_base64", b64);
    var resp = await fetch("reports.php", { method: "POST", body: fd });
    var j = await resp.json();
    if (j && j.status === "ok" && j.url) pdfUrl = j.url;
  } catch (eUp) {}

  // Also download the PDF locally so Admin has the file ready to drag-and-drop into WhatsApp if desired
  downloadSortedMiniReportPdf();

  var msgText = "*" + window.PT_MINI_REPORT_DATA.title + "*\n"
              + (pdfUrl ? ("📄 *Download Official PDF Report:* " + pdfUrl + "\n\n") : "")
              + window.PT_MINI_REPORT_DATA.plainText;

  var isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent || "");
  var waPortalUrl = (isMobile ? "https://whatsapp.com" : "https://whatsapp.com") + encodeURIComponent(msgText);
  window.open(waPortalUrl, "_blank", "noopener");

  if (stBox) {
    stBox.style.color = "#00f59b";
    stBox.textContent = "✅ WhatsApp Portal opened with your official PDF link & report summary (PDF also saved locally)!";
  }
}

function toggleMiniMailMode() {
  var mode = document.getElementById("repMailDispatchMode")?.value || "single";
  var singleSel = document.getElementById("repMailRecipientSel");
  var manyBox   = document.getElementById("repMailManyCheckboxes");
  var allBadge  = document.getElementById("repMailAllActiveBadge");
  if (singleSel) singleSel.style.display = (mode === "single") ? "inline-block" : "none";
  if (manyBox)   manyBox.style.display   = (mode === "many") ? "block" : "none";
  if (allBadge)  allBadge.style.display  = (mode === "all_active") ? "inline-block" : "none";
}

async function sendMiniReportInternalMail() {
  var mode   = document.getElementById("repMailDispatchMode")?.value || "single";
  var recSel = document.getElementById("repMailRecipientSel");
  var stBox  = document.getElementById("repMiniDispatchStatus");
  var fd = new FormData();
  fd.append("send_mini_report_internal_mail", "1");
  fd.append("dispatch_mode", mode);
  fd.append("report_subject", window.PT_MINI_REPORT_DATA.title);
  fd.append("report_body", window.PT_MINI_REPORT_DATA.plainText);
  fd.append("report_html", window.PT_MINI_REPORT_DATA.htmlDoc);
  try {
    var pBlob = buildSortedMiniReportPdfBlob();
    var pB64 = await new Promise(function (res) {
      var fr = new FileReader();
      fr.onload = function () { res(String(fr.result || "").split(",")[1] || ""); };
      fr.readAsDataURL(pBlob);
    });
    if (pB64) fd.append("pdf_base64", pB64);
  } catch (ePdf) {}

  if (mode === "single") {
    if (!recSel || !recSel.value) { alert("Please select a recipient."); return; }
    fd.append("recipient_user_id", recSel.value);
  } else if (mode === "many") {
    var checked = Array.from(document.querySelectorAll(".rep-many-chk:checked")).map(function (c) { return c.value; });
    if (!checked.length) { alert("Tick at least one department or staff member in the 1-to-Many list."); return; }
    checked.forEach(function (v) { fd.append("recipient_targets[]", v); });
  } else if (mode === "all_active") {
    var allVals = Array.from(document.querySelectorAll(".rep-many-chk")).map(function (c) { return c.value; });
    allVals.forEach(function (v) { fd.append("recipient_targets[]", v); });
    if (allVals.length > 0) fd.append("recipient_user_id", allVals[0]);
  }

  fetch("reports.php", { method: "POST", body: fd })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (stBox) {
        stBox.style.display = "block";
        stBox.style.color = (res.status === "ok") ? "#00f59b" : "#ff4d6d";
        stBox.textContent = (res.status === "ok" ? "✅ " : "⚠️ ") + (res.message || "Done");
      }
    })
    .catch(function () {
      if (stBox) { stBox.style.display = "block"; stBox.style.color = "#ff4d6d"; stBox.textContent = "⚠️ Network error sending internal mail."; }
    });
}



function shareSortedMiniReportEmail() {
  var sub = encodeURIComponent(window.PT_MINI_REPORT_DATA.title);
  var body = encodeURIComponent(window.PT_MINI_REPORT_DATA.plainText);
  window.location.href = "mailto:?subject=" + sub + "&body=" + body;
}
</script>
</body>
</html>
