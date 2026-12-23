<?php
require 'db.php';
require_once 'currency_helper.php';
require_once 'rbac_helper.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['director', 'admin'], true)) {
    header("Location: login.php");
    exit;
}

$message = '';

// 0. ADMIN CRUD: Republic of Uganda (Pearl of Africa) Top Geo Banner Panel
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_ug_geo_banner'])) {
    $bId   = (int)($_POST['geo_banner_id'] ?? 0);
    $bTit  = trim((string)($_POST['geo_title'] ?? ''));
    $bGps  = trim((string)($_POST['geo_gps_elevation'] ?? ''));
    $bGeo  = trim((string)($_POST['geo_geography_text'] ?? ''));
    $bClim = trim((string)($_POST['geo_climate_text'] ?? ''));
    $bOrd  = max(1, (int)($_POST['geo_sort_order'] ?? 1));
    if ($bTit !== '' && $bGeo !== '') {
        if ($bId > 0) {
            $pdo->prepare("UPDATE uganda_geo_banners SET title=?, gps_elevation=?, geography_text=?, climate_text=?, sort_order=? WHERE banner_id=?")->execute([$bTit, $bGps, $bGeo, $bClim, $bOrd, $bId]);
            $message = "Updated Republic of Uganda geographical banner entry!";
        } else {
            $pdo->prepare("INSERT INTO uganda_geo_banners (title, gps_elevation, geography_text, climate_text, sort_order) VALUES (?, ?, ?, ?, ?)")->execute([$bTit, $bGps, $bGeo, $bClim, $bOrd]);
            $message = "Added new geographical banner entry to top navigation panel!";
        }
    }
}
if (isset($_GET['delete_ug_geo_banner'])) {
    $delId = (int)$_GET['delete_ug_geo_banner'];
    if ($delId > 0 && (int)$pdo->query("SELECT COUNT(*) FROM uganda_geo_banners")->fetchColumn() > 1) {
        $pdo->prepare("DELETE FROM uganda_geo_banners WHERE banner_id = ?")->execute([$delId]);
        $message = "Removed geographical banner entry.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_system_note_banner'])) {
    getSystemNoteBanner($pdo);
    $nBadge  = trim((string)($_POST['note_badge_label'] ?? 'NOTE:'));
    $nBefore = trim((string)($_POST['note_message_before'] ?? ''));
    $nLinkTx = trim((string)($_POST['note_link_text'] ?? ''));
    $nLinkUr = trim((string)($_POST['note_link_url'] ?? ''));
    $nAfter  = trim((string)($_POST['note_message_after'] ?? ''));
    $nAud    = ($_POST['note_audience'] ?? 'guests_only') === 'all' ? 'all' : 'guests_only';
    $nSpeed  = max(10, min(90, (int)($_POST['note_speed_seconds'] ?? 28)));
    $nActive = isset($_POST['note_is_active']) ? 1 : 0;

    $updN = $pdo->prepare("UPDATE system_note_banner SET badge_label=?, message_before=?, link_text=?, link_url=?, message_after=?, audience=?, speed_seconds=?, is_active=? WHERE id=1");
    $updN->execute([$nBadge, $nBefore, $nLinkTx, $nLinkUr, $nAfter, $nAud, $nSpeed, $nActive]);
    $message = "Running NOTE banner updated and published live below the navigation bar!";
}
$activeNoteBanner = getSystemNoteBanner($pdo);

// 1. CREATE Tour Package (with Optional Weekend & Ugandan Holiday Offer %)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_package'])) {
    $discount = max(0, min(90, (int)($_POST['discount_percent'] ?? 0)));
    $promoValidity = ($discount > 0) ? 'WEEKENDS_AND_UG_HOLIDAYS' : 'NONE';

    $stmt = $pdo->prepare("
        INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, promo_validity, max_capacity, description) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        trim($_POST['title']),
        trim($_POST['destination']),
        (int)$_POST['duration_days'],
        (float)$_POST['price_usd'],
        $discount,
        $promoValidity,
        (int)$_POST['max_capacity'],
        trim($_POST['description'])
    ]);
    $message = $discount > 0
        ? "Tour package created with a {$discount}% Weekend & Ugandan Holiday Offer!"
        : "Tour package created successfully!";
}

// 2. DELETE Tour Package
if (isset($_GET['delete_pkg'])) {
    $stmt = $pdo->prepare("DELETE FROM tour_packages WHERE package_id = ?");
    $stmt->execute([(int)$_GET['delete_pkg']]);
    $message = "Tour package deleted.";
}

// 3. ADD or DELETE Ugandan Public Holiday
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_holiday'])) {
    $hDate = $_POST['holiday_date'];
    $hName = trim($_POST['holiday_name']);
    if ($hDate !== '' && $hName !== '') {
        try {
            $stmt = $pdo->prepare("INSERT INTO uganda_holidays (holiday_date, holiday_name, is_active) VALUES (?, ?, 1)");
            $stmt->execute([$hDate, $hName]);
            $message = "Ugandan Public Holiday '{$hName}' ({$hDate}) added to promotional calendar.";
        } catch (PDOException $e) {
            $message = "Error: That date is already listed in the Ugandan holidays table.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_holiday'])) {
    $hId   = (int)$_POST['holiday_id'];
    $hDate = trim($_POST['holiday_date'] ?? '');
    $hName = trim($_POST['holiday_name'] ?? '');
    if ($hId > 0 && $hDate !== '' && $hName !== '') {
        try {
            $stmt = $pdo->prepare("UPDATE uganda_holidays SET holiday_date = ?, holiday_name = ? WHERE holiday_id = ?");
            $stmt->execute([$hDate, $hName, $hId]);
            $message = "Public holiday updated to '{$hName}' ({$hDate}).";
        } catch (PDOException $e) {
            $message = "Error: Another holiday already uses that date.";
        }
    }
}

if (isset($_GET['delete_holiday'])) {
    $stmt = $pdo->prepare("DELETE FROM uganda_holidays WHERE holiday_id = ?");
    $stmt->execute([(int)$_GET['delete_holiday']]);
    $message = "Public holiday removed.";
}

// 4. UPDATE Booking Status + Reason Note
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_booking_status'])) {
    $booking_id = (int)$_POST['booking_id'];
    $status = $_POST['status'];
    $reason = trim($_POST['status_reason']);
    if ($reason === '') {
        $reason = "Status updated to " . $status . " by Administrator";
    }
    $stmt = $pdo->prepare("UPDATE bookings SET status = ?, status_reason = ? WHERE booking_id = ?");
    $stmt->execute([$status, $reason, $booking_id]);
    $message = "The Systems Admin has now updated Booking #" . $booking_id . " as " . $status;
}

// 5. UPLOAD Gallery Photo Across All 4 Albums (Public Safari Gallery + 3 Admin Vault Albums)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_photo'])) {
    $albumCat = trim((string)($_POST['album_category'] ?? 'public'));
    $captionNotice = trim((string)($_POST['photo_title'] ?? ''));
    $location = trim((string)($_POST['location'] ?? 'Uganda'));
    if ($location === '') $location = 'Uganda';

    $albumNamesMap = [
        'public'    => 'Public Safari Gallery',
        'equipment' => 'Company Equipment Album',
        'staff'     => "Company Staff's Album",
        'clients'   => "Client's Album"
    ];
    if (!isset($albumNamesMap[$albumCat])) {
        $albumCat = 'public';
    }

    $ext = strtolower(pathinfo($_FILES['photo']['name'] ?? '', PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    if (!empty($_FILES['photo']['tmp_name']) && in_array($ext, $allowed, true) && (int)$_FILES['photo']['size'] <= 8000000) {
        $tStart = microtime(true);
        $origName = basename($_FILES['photo']['name']);
        $sizeBytes = (int)$_FILES['photo']['size'];
        $mime = mime_content_type($_FILES['photo']['tmp_name']) ?: ('image/' . $ext);

        if ($albumCat === 'public') {
            if (!is_dir(__DIR__ . '/uploads')) {
                mkdir(__DIR__ . '/uploads', 0755, true);
            }
            $target = 'uploads/' . uniqid('safari_') . '.' . $ext;
            if (move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/' . $target)) {
                $gCols = $pdo->query("SHOW COLUMNS FROM gallery")->fetchAll(PDO::FETCH_COLUMN);
                if (in_array('location', $gCols, true)) {
                    $stmt = $pdo->prepare("INSERT INTO gallery (title, location, image_url) VALUES (?, ?, ?)");
                    $stmt->execute([$captionNotice, $location, $target]);
                } elseif (in_array('caption', $gCols, true)) {
                    $stmt = $pdo->prepare("INSERT INTO gallery (caption, image_url) VALUES (?, ?)");
                    $stmt->execute([$captionNotice, $target]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO gallery (title, image_url) VALUES (?, ?)");
                    $stmt->execute([$captionNotice, $target]);
                }
                $message = "Photo uploaded to Public Safari Gallery!";
            } else {
                $message = "Error: Could not save uploaded photo file.";
            }
        } else {
            // Ensure admin_media_vault table exists & save to album folder
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS admin_media_vault (
                    media_id INT AUTO_INCREMENT PRIMARY KEY,
                    album_key VARCHAR(40) NOT NULL,
                    title VARCHAR(255) NOT NULL,
                    description TEXT NULL,
                    media_type VARCHAR(20) NOT NULL DEFAULT 'image',
                    file_name VARCHAR(255) NOT NULL,
                    file_path VARCHAR(500) NOT NULL,
                    mime_type VARCHAR(100) NULL,
                    file_size_bytes BIGINT NOT NULL DEFAULT 0,
                    duration_seconds DECIMAL(6,2) NULL,
                    upload_speed_kbps DECIMAL(10,2) NULL,
                    uploaded_by INT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $vaultDir = __DIR__ . '/uploads/admin_vault/' . $albumCat . '/';
            if (!is_dir($vaultDir)) {
                mkdir($vaultDir, 0775, true);
            }
            $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
            $relPath = 'uploads/admin_vault/' . $albumCat . '/' . $safeName;
            if (move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/' . $relPath)) {
                $elapsed = max(0.001, microtime(true) - $tStart);
                $speedKbps = round(($sizeBytes / 1024) / $elapsed, 2);
                $shortTitle = mb_substr($captionNotice, 0, 120);
                $ins = $pdo->prepare("
                    INSERT INTO admin_media_vault
                    (album_key, title, description, media_type, file_name, file_path, mime_type, file_size_bytes, duration_seconds, upload_speed_kbps, uploaded_by)
                    VALUES (?, ?, ?, 'image', ?, ?, ?, ?, NULL, ?, ?)
                ");
                $ins->execute([
                    $albumCat, $shortTitle, $captionNotice, $origName, $relPath, $mime, $sizeBytes, $speedKbps, (int)$_SESSION['user_id']
                ]);
                $message = "Photo uploaded to " . $albumNamesMap[$albumCat] . "!";
            } else {
                $message = "Error: Could not save photo to " . $albumNamesMap[$albumCat] . ".";
            }
        }
    } else {
        $message = "Error: Invalid image format (use JPG, PNG, WEBP, GIF) or file exceeds 8MB.";
    }
}



// 6. VERIFY OR REJECT Electronic Payment Receipt
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_payment'])) {
    $paymentId = (int)$_POST['payment_id'];
    $bookingId = (int)$_POST['booking_id'];
    $decision  = $_POST['payment_decision'];

    $updPay = $pdo->prepare("UPDATE payments SET payment_status = ? WHERE payment_id = ?");
    $updPay->execute([$decision, $paymentId]);

    if ($decision === 'Verified & Paid') {
        $updBook = $pdo->prepare("UPDATE bookings SET status = 'Confirmed', status_reason = ? WHERE booking_id = ?");
        $updBook->execute(["Electronic Payment #$paymentId Verified & Confirmed by Admin", $bookingId]);
        $message = "Payment #$paymentId verified! Booking #$bookingId is now Confirmed.";
    } else {
        $updBook = $pdo->prepare("UPDATE bookings SET status = 'Pending', status_reason = ? WHERE booking_id = ?");
        $updBook->execute(["Payment #$paymentId Rejected — Please submit valid transaction reference", $bookingId]);
        $message = "Payment #$paymentId marked as Rejected.";
    }
}
// 7. ADD OR DELETE Map Waypoint (Hotel, Tour Site, Camping Site, Landing Site)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_waypoint'])) {
    $wpStmt = $pdo->prepare("
        INSERT INTO tour_waypoints (place_name, category, district_or_park, latitude, longitude, notes) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $wpStmt->execute([
        trim($_POST['place_name']),
        $_POST['category'],
        trim($_POST['district_or_park']),
        (float)$_POST['latitude'],
        (float)$_POST['longitude'],
        trim($_POST['notes'])
    ]);
    $message = "New map location '" . htmlspecialchars($_POST['place_name']) . "' published to live client maps!";
}

if (isset($_GET['delete_wp'])) {
    $pdo->prepare("DELETE FROM tour_waypoints WHERE waypoint_id = ?")->execute([(int)$_GET['delete_wp']]);
    $message = "Map location removed.";
}

$allWaypoints = $pdo->query("SELECT * FROM tour_waypoints ORDER BY waypoint_id DESC")->fetchAll();

// Fetch All Records Cleanly
$packages = $pdo->query("SELECT * FROM tour_packages ORDER BY package_id DESC")->fetchAll();
$holidays = $pdo->query("SELECT * FROM uganda_holidays ORDER BY holiday_date ASC")->fetchAll();

// Explicit Customer Bookings Query (Guarantees exact booking_id per tourist row)
$allBookings = $pdo->query("
    SELECT b.booking_id, b.user_id, b.package_id, b.travel_date, b.num_guests, b.total_cost, b.status, b.status_reason,
           u.full_name, u.email, t.title AS package_title,
           COALESCE((
               SELECT GROUP_CONCAT(DISTINCT NULLIF(TRIM(COALESCE(p.transaction_reference, p.transaction_ref, '')), '') ORDER BY p.payment_id ASC SEPARATOR ' | ')
               FROM payments p WHERE p.booking_id = b.booking_id
           ), '') AS linked_tx_refs,
           COALESCE((
               SELECT SUM(p.amount_paid_usd)
               FROM payments p WHERE p.booking_id = b.booking_id AND p.payment_status != 'Rejected'
           ), 0) AS total_submitted_usd,
           COALESCE((
               SELECT SUM(p.amount_paid_usd)
               FROM payments p WHERE p.booking_id = b.booking_id AND p.payment_status = 'Verified & Paid'
           ), 0) AS total_verified_usd
    FROM bookings b
    INNER JOIN users u ON b.user_id = u.user_id
    INNER JOIN tour_packages t ON b.package_id = t.package_id
    ORDER BY b.booking_id DESC
")->fetchAll();

$allPayments = $pdo->query("
    SELECT p.*, u.full_name, t.title AS package_title, b.total_cost AS booking_total_usd, b.status AS booking_status
    FROM payments p
    JOIN users u ON p.user_id = u.user_id
    JOIN bookings b ON p.booking_id = b.booking_id
    JOIN tour_packages t ON b.package_id = t.package_id
    ORDER BY p.booking_id DESC, p.paid_at DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>Records Manager - Pearl Discovery and Tourism Uganda</title>
    <link rel="stylesheet" href="style.css?v=20261220">
    <style>
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; }
        .badge-Confirmed { background: var(--accent-neon-soft); color: var(--accent-neon); }
        .badge-Concluded { background: rgba(56, 189, 248, 0.15); color: #38bdf8; }
        .badge-Pending { background: rgba(255, 183, 3, 0.15); color: var(--warn-neon); }
        .badge-Cancelled { background: rgba(255, 77, 109, 0.15); color: var(--danger-neon); }
        td .btn-edit, td .btn-danger {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 84px;
            min-width: 84px;
            height: 34px;
            padding: 0 12px;
            margin: 3px 0;
            box-sizing: border-box;
            font-size: 13px;
            font-weight: 700;
            text-align: center;
            vertical-align: middle;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>
<?php include 'crud_table_manager.php'; ?>

<div class="container">
        <!-- SECTION 5: VERIFY ELECTRONIC FUNDS TRANSFERS & MOBILE MONEY -->
    <div id="ptTwoFactorReconBar" style="background:#0b1310; border:2px solid #38bdf8; border-radius:12px; padding:14px 16px; margin:14px 0 16px;">
  <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
    <strong style="color:#38bdf8; font-size:13.5px;">&#128270; 2-Factor Payment &amp; Booking Tally (Table 1 &harr; Table 2):</strong>
    <input type="text" id="ptReconBookingIdInp" oninput="runTwoFactorReconciliation()" placeholder="Booking ID # (e.g. 37)" style="width:175px; margin:0; padding:7px 10px; font-size:13px; border-color:#00f59b;">
    <input type="text" id="ptReconTxRefInp" oninput="runTwoFactorReconciliation()" placeholder="Transaction Ref (e.g. PDTU-...)" style="width:240px; margin:0; padding:7px 10px; font-size:13px; border-color:#ffb703;">
    <button type="button" onclick="runTwoFactorReconciliation(true)" class="btn" style="margin:0; padding:7px 14px; font-size:13px; font-weight:800; background:#00f59b; color:#06110d;">&#10003; Verify Dual Match</button>
    <button type="button" onclick="resetTwoFactorReconciliation()" class="btn btn-edit" style="margin:0; padding:7px 12px; font-size:12.5px;">Reset</button>
  </div>
  <div id="ptReconVerdictBox" style="margin-top:8px; font-size:12.5px; color:#9eb3aa;">Enter both Booking ID # and Transaction Reference—or click Tally in Table 2 on any payment row—to verify an exact 2-condition match.</div>
</div>
<h2>1. Verify Electronic Funds Transfers &amp; Mobile Money Receipts</h2>
    <table id="adminPaymentsTbl"><tr><th>Booking ID &amp; Pay ID</th><th>Transaction Reference &amp; Tier</th><th>Tourist &amp; Method</th><th>Company Destination A/C</th><th>Amount Paid vs Total</th><th>Submitted Date &amp; Time</th><th>Verification &amp; Tally Action</th></tr>
<?php if (empty($allPayments)): ?><tr><td colspan="7" style="text-align:center;">No electronic payment receipts submitted yet.</td></tr><?php else: foreach ($allPayments as $pay): $txRefClean = trim((string)($pay['transaction_reference'] ?: ($pay['transaction_ref'] ?? ''))); $paidUsd = (float)($pay['amount_paid_usd'] ?? 0); $bkTotUsd = (float)($pay['booking_total_usd'] ?? 0); $tierLabel = ($paidUsd <= 0) ? 'NO PAY' : (($bkTotUsd > 0 && ($paidUsd + 0.01) >= $bkTotUsd) ? 'FULL PAY' : 'INSTALLMENT PAY'); $tierColor = ($tierLabel === 'FULL PAY') ? '#00f59b' : (($tierLabel === 'INSTALLMENT PAY') ? '#ffb703' : '#ff4d6d'); ?>
<tr class="pt-optc-row pt-recon-pay-row" data-booking-id="<?= (int)$pay['booking_id'] ?>" data-tx-ref="<?= htmlspecialchars(strtolower($txRefClean)) ?>" data-iso-date="<?= htmlspecialchars(substr((string)($pay['paid_at'] ?? ''), 0, 10)) ?>"><td><strong style="color:#00f59b;font-size:14px;">Booking #<?= (int)$pay['booking_id'] ?></strong><br><small style="color:#9eb3aa;">Pay Receipt #<?= (int)$pay['payment_id'] ?></small></td><td><strong style="color:#ffb703;"><?= htmlspecialchars($txRefClean !== '' ? $txRefClean : 'N/A') ?></strong><br><span style="display:inline-block;margin-top:3px;padding:2px 7px;border-radius:4px;font-size:11px;font-weight:800;border:1px solid <?= $tierColor ?>;color:<?= $tierColor ?>;"><?= $tierLabel ?></span><?php if (!empty($pay['proof_file'])): ?><br><a href="view_receipt.php?payment_id=<?= (int)$pay['payment_id'] ?>" target="_blank" style="color:#38bdf8;font-size:12px;font-weight:700;">&#128206; View Receipt</a><?php endif; ?></td><td><strong><?= htmlspecialchars($pay['full_name']) ?></strong><br><span style="color:var(--accent-neon);font-size:12.5px;"><?= htmlspecialchars($pay['payment_method']) ?></span><br><small>From: <?= htmlspecialchars($pay['payer_account_or_phone'] ?? 'Client Direct') ?></small></td><td><small><?= htmlspecialchars($pay['company_destination_account']) ?></small></td><td><strong><?= htmlspecialchars($pay['amount_in_currency'] ?: formatMoney($paidUsd)) ?></strong><br><small style="color:#9eb3aa;">Booking Total: <?= formatMoney($bkTotUsd) ?></small></td><td><strong style="color:#38bdf8;font-size:12.5px;"><?= formatUgDateTime($pay['paid_at'] ?? '') ?></strong></td><td><button type="button" onclick="tallyPaymentToBooking('<?= (int)$pay['booking_id'] ?>', '<?= htmlspecialchars($txRefClean, ENT_QUOTES) ?>')" class="btn" style="width:100%;margin:0 0 6px 0;padding:6px 10px;font-size:12px;font-weight:800;background:#38bdf8;color:#06110d;">&#128270; Tally in Table 2</button><form method="POST" style="display:flex;flex-direction:column;gap:5px;margin:0;"><input type="hidden" name="payment_id" value="<?= (int)$pay['payment_id'] ?>"><input type="hidden" name="booking_id" value="<?= (int)$pay['booking_id'] ?>"><select name="payment_decision" style="margin:0;padding:6px;"><option value="Pending Verification" <?= $pay['payment_status']==='Pending Verification'?'selected':'' ?>>Pending Verification</option><option value="Verified & Paid" <?= $pay['payment_status']==='Verified & Paid'?'selected':'' ?>>&#9989; Verified &amp; Paid</option><option value="Rejected" <?= $pay['payment_status']==='Rejected'?'selected':'' ?>>&#10060; Rejected</option></select><button type="submit" name="verify_payment" style="margin:0;padding:6px 10px;font-size:12px;">Confirm Payment</button></form></td></tr>
<?php endforeach; endif; ?></table>

    <!-- SECTION 4: MANAGE CUSTOMER BOOKINGS & INDIVIDUAL E-TICKETS -->
    <?php if ($message): ?>
        <div class="alert <?= strpos($message, 'Error') === 0 ? 'error' : '' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <h2>2. Manage Customer Bookings &amp; Issue E-Tickets</h2>
    

    <table id="adminBookingsTbl"><tr><th>Booking ID</th><th>Linked Transaction Ref &amp; Payment Tier</th><th>Tourist</th><th>Package</th><th>Travel Date</th><th>Total (<?= htmlspecialchars($activeCurrency) ?>)</th><th>Current Status &amp; Note</th><th>Update Status &amp; View Voucher</th></tr>
<?php foreach ($allBookings as $b): $bRefs = trim((string)($b['linked_tx_refs'] ?? '')); $subUsd = (float)($b['total_submitted_usd'] ?? 0); $verUsd = (float)($b['total_verified_usd'] ?? 0); $totUsd = (float)($b['total_cost'] ?? 0); $bkPayTier = ($subUsd <= 0) ? 'NO PAY / UNPAID' : (($totUsd > 0 && ($subUsd + 0.01) >= $totUsd) ? 'FULL PAY' : 'INSTALLMENT PAY'); $bkTierClr = ($bkPayTier === 'FULL PAY') ? '#00f59b' : (($bkPayTier === 'INSTALLMENT PAY') ? '#ffb703' : '#ff4d6d'); ?>
<tr class="pt-optc-row pt-recon-bk-row" data-booking-id="<?= (int)$b['booking_id'] ?>" data-tx-refs="<?= htmlspecialchars(strtolower($bRefs)) ?>" data-status="<?= htmlspecialchars(strtolower($b['status'] ?? '')) ?>" data-iso-date="<?= htmlspecialchars(substr((string)($b['travel_date'] ?? ''), 0, 10)) ?>"><td><strong style="color:#00f59b;font-size:14px;">#<?= (int)$b['booking_id'] ?></strong></td><td><strong style="color:#ffb703;"><?= htmlspecialchars($bRefs !== '' ? $bRefs : 'No Transaction Ref Yet') ?></strong><br><span style="display:inline-block;margin-top:3px;padding:2px 7px;border-radius:4px;font-size:11px;font-weight:800;border:1px solid <?= $bkTierClr ?>;color:<?= $bkTierClr ?>;"><?= $bkPayTier ?></span><?php if ($subUsd > 0): ?><br><small style="color:#9eb3aa;">Paid: <?= formatMoney($subUsd) ?> (Verified: <?= formatMoney($verUsd) ?>)</small><?php endif; ?></td><td><strong><?= htmlspecialchars($b['full_name']) ?></strong><br><small style="color:var(--text-muted);"><?= htmlspecialchars($b['email']) ?></small></td><td><?= htmlspecialchars($b['package_title']) ?> (<?= (int)$b['num_guests'] ?> guests)</td><td><?= formatUgDate($b['travel_date']) ?></td><td><?= formatMoney($totUsd) ?></td><td><span class="badge badge-<?= htmlspecialchars($b['status']) ?>"><?= htmlspecialchars($b['status']) ?></span><br><small style="color:var(--text-muted);"><?= htmlspecialchars($b['status_reason'] ?? '') ?></small></td><td><form method="POST" style="display:flex;flex-direction:column;gap:5px;margin:0 0 6px 0;"><input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>"><select name="status" style="margin:0;"><option value="Pending" <?= $b['status']=='Pending'?'selected':'' ?>>Pending</option><option value="Confirmed" <?= $b['status']=='Confirmed'?'selected':'' ?>>Confirmed (Successful)</option><option value="Concluded" <?= $b['status']=='Concluded'?'selected':'' ?>>Concluded</option><option value="Cancelled" <?= $b['status']=='Cancelled'?'selected':'' ?>>Cancelled</option></select><input type="text" name="status_reason" placeholder="Reason (e.g. Awaiting deposit)" value="<?= htmlspecialchars($b['status_reason'] ?? '') ?>" style="margin:0;"><button type="submit" name="update_booking_status" style="width:100%;box-sizing:border-box;padding:8px 10px;font-size:12.5px;margin:0;">Update</button></form><a href="voucher.php?booking_id=<?= (int)$b['booking_id'] ?>" class="btn btn-edit" style="display:block;width:100%;box-sizing:border-box;text-align:center;padding:8px 10px;font-size:12.5px;margin:0 0 5px 0;">&#127903; View E-Ticket (#<?= (int)$b['booking_id'] ?>)</a><a href="safari_map.php?booking_id=<?= (int)$b['booking_id'] ?>&open_confirmed=1" class="btn" style="display:block;width:100%;box-sizing:border-box;text-align:center;padding:8px 10px;font-size:12.5px;margin:0;background:#1c3329;border:1px solid #00f59b;color:#00f59b;">&#128506; View Mapped Route</a></td></tr>
<?php endforeach; ?></table>

    
    <!-- Admin Manager: Republic of Uganda (Pearl of Africa) Top Scrollable Banner -->
    <div class="card" style="margin-bottom:20px; border:1.5px solid var(--accent-neon);">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
            <h3 style="margin:0; color:var(--accent-neon);">🌍 Republic of Uganda (The Pearl of Africa) — Scrollable Banner Manager (Add / Edit / Update)</h3>
            <button type="button" class="btn btn-edit" onclick="resetAdmGeoForm()" style="margin:0;">+ New Entry</button>
        </div>

        <form method="POST" style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:14px; margin-bottom:14px;">
            <input type="hidden" name="save_ug_geo_banner" value="1">
            <input type="hidden" name="geo_banner_id" id="admGeoId" value="0">
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:10px;">
                <div>
                    <label>Headline / Region Title *</label>
                    <input type="text" name="geo_title" id="admGeoTitle" required placeholder="e.g., Republic of Uganda (The Pearl of Africa)">
                </div>
                <div>
                    <label>GPS Coordinates &amp; Elevation *</label>
                    <input type="text" name="geo_gps_elevation" id="admGeoGps" required placeholder="e.g., GPS: 1.3733° N, 32.2903° E • Elevation: 1,100m average">
                </div>
                <div>
                    <label>Display Order</label>
                    <input type="number" name="geo_sort_order" id="admGeoOrder" value="1" min="1">
                </div>
            </div>
            <label>Geography &amp; Highlights *</label>
            <textarea name="geo_geography_text" id="admGeoDesc" rows="2" required placeholder="Enter geographical details, borders, rivers, parks..."></textarea>
            <label>Climate &amp; Seasons *</label>
            <textarea name="geo_climate_text" id="admGeoClim" rows="2" required placeholder="Enter climate and seasonal travel details..."></textarea>
            <div style="display:flex; gap:10px; margin-top:8px;">
                <button type="submit" class="btn" style="margin:0;">💾 Save / Update Banner Entry</button>
                <button type="button" class="btn btn-edit" onclick="resetAdmGeoForm()" style="margin:0;">Clear Form</button>
            </div>
        </form>

        <table>
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Title &amp; GPS / Elevation</th>
                    <th>Geography &amp; Climate Details</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (($ugGeoEntries ?? []) as $geRow): ?>
                    <tr>
                        <td><?= (int)($geRow['sort_order'] ?? 1) ?></td>
                        <td>
                            <strong style="color:var(--accent-neon);"><?= htmlspecialchars($geRow['title']) ?></strong><br>
                            <small style="color:#ffb703;"><?= htmlspecialchars($geRow['gps_elevation']) ?></small>
                        </td>
                        <td>
                            <small><strong>Geography:</strong> <?= htmlspecialchars($geRow['geography_text']) ?></small><br>
                            <small><strong>Climate:</strong> <?= htmlspecialchars($geRow['climate_text']) ?></small>
                        </td>
                        <td>
                            <button type="button" class="btn btn-edit" onclick='loadAdmGeoForm(<?= json_encode($geRow, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>)'>Edit</button>
                            <?php if (count($ugGeoEntries ?? []) > 1): ?>
                                <a href="admin_dashboard.php?delete_ug_geo_banner=<?= (int)$geRow['banner_id'] ?>" class="btn btn-danger" onclick="return confirm('Delete this banner entry?')">Delete</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <script>
    function loadAdmGeoForm(row) {
        document.getElementById('admGeoId').value = row.banner_id || 0;
        document.getElementById('admGeoTitle').value = row.title || '';
        document.getElementById('admGeoGps').value = row.gps_elevation || '';
        document.getElementById('admGeoOrder').value = row.sort_order || 1;
        document.getElementById('admGeoDesc').value = row.geography_text || '';
        document.getElementById('admGeoClim').value = row.climate_text || '';
        document.getElementById('admGeoTitle').scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    function resetAdmGeoForm() {
        document.getElementById('admGeoId').value = 0;
        document.getElementById('admGeoTitle').value = '';
        document.getElementById('admGeoGps').value = '';
        document.getElementById('admGeoOrder').value = 1;
        document.getElementById('admGeoDesc').value = '';
        document.getElementById('admGeoClim').value = '';
    }
    </script>

    <div class="card" style="margin-bottom:20px; border:1.5px solid #ffb703;"><div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;"><h3 style="margin:0; color:#ffb703;">&#128226; Running NOTE Banner Manager (Below Menu Bar)</h3><span style="font-size:12px; font-weight:700; padding:4px 11px; border-radius:20px; background:rgba(0,245,155,0.12); color:var(--accent-neon);">Status: <?= (int)$activeNoteBanner["is_active"] === 1 ? "LIVE & RUNNING" : "PAUSED / HIDDEN" ?></span></div><form method="POST" style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:14px; margin:0;"><input type="hidden" name="save_system_note_banner" value="1"><div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:10px;"><div><label style="font-size:12px;">Badge Tag *</label><input type="text" name="note_badge_label" value="<?= htmlspecialchars($activeNoteBanner["badge_label"]) ?>" style="margin:0; padding:7px 10px;"></div><div><label style="font-size:12px;">Text Before Link</label><input type="text" name="note_message_before" value="<?= htmlspecialchars($activeNoteBanner["message_before"]) ?>" style="margin:0; padding:7px 10px;"></div><div><label style="font-size:12px;">Clickable Link Text</label><input type="text" name="note_link_text" value="<?= htmlspecialchars($activeNoteBanner["link_text"]) ?>" style="margin:0; padding:7px 10px;"></div><div><label style="font-size:12px;">Link Target Page / URL</label><input type="text" name="note_link_url" value="<?= htmlspecialchars($activeNoteBanner["link_url"]) ?>" style="margin:0; padding:7px 10px;"></div></div><div style="margin-top:10px;"><label style="font-size:12px;">Main Running Message Text *</label><input type="text" name="note_message_after" value="<?= htmlspecialchars($activeNoteBanner["message_after"]) ?>" required style="margin:0; padding:8px 10px;"></div><div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; margin-top:10px;"><div style="display:flex; flex-wrap:wrap; align-items:center; gap:12px;"><div><label style="font-size:12px; margin-bottom:2px;">Target Audience</label><select name="note_audience" style="margin:0; padding:6px 10px; width:auto;"><option value="guests_only" <?= ($activeNoteBanner["audience"] ?? "") === "guests_only" ? "selected" : "" ?>>Logged-Out Guests Only</option><option value="all" <?= ($activeNoteBanner["audience"] ?? "") === "all" ? "selected" : "" ?>>All Visitors &amp; Logged-In Users</option></select></div><div><label style="font-size:12px; margin-bottom:2px;">Loop Speed (Seconds)</label><input type="number" name="note_speed_seconds" min="10" max="90" value="<?= (int)$activeNoteBanner["speed_seconds"] ?>" style="margin:0; padding:6px 10px; width:85px;"></div><label style="font-size:12.5px; color:var(--accent-neon); display:flex; align-items:center; gap:6px; cursor:pointer; margin:16px 0 0;"><input type="checkbox" name="note_is_active" value="1" <?= (int)$activeNoteBanner["is_active"] === 1 ? "checked" : "" ?> style="width:auto; margin:0;">Banner Active</label></div><button type="submit" class="btn" style="margin:14px 0 0;">&#128190; Publish Running NOTE Banner</button></div></form></div>

<h2>Records Manager — Safari Packages, Bookings &amp; Electronic Payments</h2>
    

    
    <!-- SECTION 3: MANAGE UGANDAN PUBLIC HOLIDAYS -->
    <h2>3. Official Ugandan Public Holidays Calendar</h2>
    <div class="card">
        <form method="POST" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <input type="date" name="holiday_date" required style="width:auto; margin:0;">
            <input type="text" name="holiday_name" placeholder="Holiday Name (e.g., Independence Day)" required style="flex:1; min-width:220px; margin:0;">
            <button type="submit" name="add_holiday">Add Public Holiday</button>
        </form>
    </div>
    <table>
        <tr><th>Date</th><th>Public Holiday Name</th><th>Day of Week</th><th style="text-align:right; padding-right:16px;">Action</th></tr>
        <?php foreach ($holidays as $h): ?>
        <tr>
            <td><strong><?= htmlspecialchars($h['holiday_date']) ?></strong></td>
            <td><?= htmlspecialchars($h['holiday_name']) ?></td>
            <td><?= date('l', strtotime($h['holiday_date'])) ?></td>
            <td style="white-space:nowrap; text-align:right; padding-right:16px;">
                <button type="button" class="btn btn-edit" style="margin-right:6px;" onclick='openEditHolidayModal(<?= (int)$h["holiday_id"] ?>, <?= json_encode($h["holiday_date"]) ?>, <?= json_encode($h["holiday_name"]) ?>)'>Edit</button>
                <a href="?delete_holiday=<?= (int)$h['holiday_id'] ?>" class="btn btn-danger" onclick="return confirm('Remove this public holiday?');">Remove</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>

    <!-- Edit Public Holiday Modal -->
    <div id="editHolidayModal" style="display:none; position:fixed; inset:0; background:rgba(5,14,10,0.86); z-index:10000; align-items:center; justify-content:center; padding:16px;">
        <div style="background:#13201b; border:1.5px solid var(--accent-neon); border-radius:12px; width:100%; max-width:440px; padding:22px; box-shadow:0 16px 40px rgba(0,0,0,0.75);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                <h3 style="margin:0; color:var(--accent-neon);">Edit Ugandan Public Holiday</h3>
                <button type="button" onclick="closeEditHolidayModal()" style="background:none; border:none; font-size:22px; color:var(--text-muted); cursor:pointer;">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="edit_holiday" value="1">
                <input type="hidden" name="holiday_id" id="modalHolidayId">
                <label for="modalHolidayDate">Holiday Date *</label>
                <input type="date" name="holiday_date" id="modalHolidayDate" required>
                <label for="modalHolidayName">Public Holiday Name *</label>
                <input type="text" name="holiday_name" id="modalHolidayName" required>
                <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:14px;">
                    <button type="button" class="btn btn-edit" onclick="closeEditHolidayModal()" style="margin:0;">Cancel</button>
                    <button type="submit" class="btn" style="margin:0;">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
    <script>
    function openEditHolidayModal(id, dateStr, nameStr) {
        document.getElementById('modalHolidayId').value = id;
        document.getElementById('modalHolidayDate').value = dateStr;
        document.getElementById('modalHolidayName').value = nameStr;
        document.getElementById('editHolidayModal').style.display = 'flex';
    }
    function closeEditHolidayModal() {
        document.getElementById('editHolidayModal').style.display = 'none';
    }
    </script>

    
    <!-- SECTION 1: ADD TOUR PACKAGE -->
    <div class="card">
        <h3>4. Add New Tour Package &amp; Promotional Offer</h3>
        <form method="POST">
            <input type="text" name="title" placeholder="Safari Package Title (e.g., Bwindi Gorilla Trekking)" required>
            <input type="text" name="destination" placeholder="Destination (e.g., Bwindi Impenetrable Forest)" required>
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-top: 0;">
                <div><label>Duration (Days)</label><input type="number" name="duration_days" min="1" required></div>
                <div><label>Base Price (USD $)</label><input type="number" step="0.01" name="price_usd" min="1" required></div>
                <div><label>Offer Discount % (Weekends &amp; UG Holidays)</label><input type="number" name="discount_percent" min="0" max="90" value="0"></div>
                <div><label>Max Group Capacity</label><input type="number" name="max_capacity" min="1" value="8" required></div>
            </div>
            <textarea name="description" placeholder="Detailed safari itinerary and inclusions..." required></textarea>
            <button type="submit" name="add_package">Create Package</button>
        </form>
    </div>

    <!-- SECTION 2: MANAGE TOUR PACKAGES -->
    <h2>5. Existing Safari Packages &amp; Active Offers (<?= htmlspecialchars($activeCurrency) ?>)</h2>
    <table>
        <tr>
            <th>Title</th>
            <th>Destination</th>
            <th>Base Price</th>
            <th>Offer Rate (Weekends &amp; UG Holidays)</th>
            <th>Actions</th>
        </tr>
        <?php foreach ($packages as $p): ?>
        <?php $disc = (int)($p['discount_percent'] ?? 0); ?>
        <tr>
            <td><strong><?= htmlspecialchars($p['title']) ?></strong></td>
            <td><?= htmlspecialchars($p['destination']) ?></td>
            <td><?= formatMoney((float)$p['price_usd']) ?></td>
            <td>
                <?php if ($disc > 0): ?>
                    <span class="badge badge-Confirmed"><?= $disc ?>% OFF</span><br>
                    <small style="color:var(--accent-neon);">Promo: <?= formatMoney((float)$p['price_usd'] * (1 - $disc / 100)) ?></small>
                <?php else: ?>
                    <span style="color:var(--text-muted);">Standard Price</span>
                <?php endif; ?>
            </td>
            <td>
                <a href="edit_package.php?id=<?= (int)$p['package_id'] ?>" class="btn btn-edit">Edit</a>
                <a href="?delete_pkg=<?= (int)$p['package_id'] ?>" class="btn btn-danger" onclick="return confirm('Delete this package?');">Delete</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>

    
    
    <div class="card" style="margin-top:26px;">
        <h3>6. Upload Photo to Gallery Albums</h3>
        <form method="POST" enctype="multipart/form-data">
            <label style="font-size:13px; color:var(--accent-neon); font-weight:600;">1. Photo Upload *</label>
            <input type="file" name="photo" accept="image/*" required>

            <label style="font-size:13px; color:var(--accent-neon); font-weight:600;">2. Album Category *</label>
            <select name="album_category" required>
                <option value="public">Public Safari Gallery</option>
                <option value="equipment">Company Equipment Album</option>
                <option value="staff">Company Staff's Album</option>
                <option value="clients">Client's Album</option>
            </select>

            <label style="font-size:13px; color:var(--accent-neon); font-weight:600;">3. Caption Notice *</label>
            <textarea name="photo_title" rows="3" placeholder="Enter Caption Notice / Photo Story (e.g., Our lovely clients having a memorable photo opportunity at the Equator marking point...)" required></textarea>

            <input type="text" name="location" placeholder="Location (Optional — e.g., Uganda Equator Line Point - Masaka)">
            <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:center; margin-top:8px;">
                <button type="submit" name="upload_photo" class="btn" style="width:170px; min-width:170px; height:42px; padding:0 16px; margin:0; display:inline-flex; align-items:center; justify-content:center; font-size:14px; font-weight:700; box-sizing:border-box;">Upload Photo</button>
                <a href="gallery.php" class="btn btn-edit" style="width:170px; min-width:170px; height:42px; padding:0 16px; margin:0; display:inline-flex; align-items:center; justify-content:center; font-size:14px; font-weight:700; text-decoration:none; box-sizing:border-box;">Go to Gallery</a>
            </div>
        </form>

    <!-- SECTION 7: LIVE SAFARI MAP & WAYPOINT MANAGER -->
    <h2 style="margin-top:32px;">7. Live Map Manager — Pin Hotels, Tour Sites, Camping &amp; Landing Sites</h2>
    <div class="card">
        <p style="color:var(--text-muted); margin-top:0;">
            Click anywhere on the map below to capture exact GPS coordinates automatically, then label the Hotel, Tour Site, Camping Site, or Landing Site for client navigation.
        </p>

                <link rel="stylesheet" href="https://unpkg.com" />
        <div id="adminLiveMap" style="height:1050px; width:100%; border-radius:10px; border:2px solid var(--accent-neon); margin-bottom:14px; background:#0b1310; z-index:1;"></div>

        <form method="POST" class="grid" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:10px; margin-top:0;">
            <input type="text" name="place_name" placeholder="Place Name (e.g., Paraa Lodge)" required style="margin:0;">
            <select name="category" style="margin:0;">
                <option value="Tour Site">Tour Site</option>
                <option value="Hotel / Lodge">Hotel / Lodge</option>
                <option value="Camping Site">Camping Site</option>
                <option value="Landing Site">Landing Site</option>
            </select>
            <input type="text" name="district_or_park" placeholder="District / National Park" required style="margin:0;">
            <input type="number" step="any" name="latitude" id="adminLatInput" placeholder="Latitude (Click Map)" required style="margin:0;">
            <input type="number" step="any" name="longitude" id="adminLngInput" placeholder="Longitude (Click Map)" required style="margin:0;">
            <input type="text" name="notes" placeholder="Directions / Notes for Clients" style="margin:0;">
            <button type="submit" name="add_waypoint">Publish Pin to Live Map</button>
        </form>
    </div>

    <table>
        <tr>
            <th>Place Name</th>
            <th>Category</th>
            <th>District / Park</th>
            <th>GPS Coordinates</th>
            <th>Directions Note</th>
            <th>Action</th>
        </tr>
        <?php foreach ($allWaypoints as $wp): ?>
        <tr>
            <td><strong><?= htmlspecialchars($wp['place_name']) ?></strong></td>
            <td><span class="badge badge-Confirmed"><?= htmlspecialchars($wp['category']) ?></span></td>
            <td><?= htmlspecialchars($wp['district_or_park']) ?></td>
            <td><code><?= number_format((float)$wp['latitude'], 4) ?>, <?= number_format((float)$wp['longitude'], 4) ?></code></td>
            <td><?= htmlspecialchars($wp['notes']) ?></td>
            <td>
                <a href="?delete_wp=<?= (int)$wp['waypoint_id'] ?>" class="btn btn-danger" onclick="return confirm('Remove this map pin?');">Remove</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>

    <script src="https://unpkg.com"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var existingAdminPins = <?= json_encode($allWaypoints) ?>;
        var latInput = document.getElementById('adminLatInput');
        var lngInput = document.getElementById('adminLngInput');
        var adminMapBox = document.getElementById('adminLiveMap');

        if (typeof L !== 'undefined') {
            var adminMap = L.map('adminLiveMap').setView([1.3733, 32.2903], 7);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '&copy; OpenStreetMap | Pearl Discovery and Tourism Uganda Admin Map'
            }).addTo(adminMap);

            setTimeout(function() { adminMap.invalidateSize(); }, 250);

            existingAdminPins.forEach(function(wp) {
                L.marker([parseFloat(wp.latitude), parseFloat(wp.longitude)])
                    .addTo(adminMap)
                    .bindPopup('<strong>' + wp.place_name + '</strong><br>' + wp.category + ' (' + wp.district_or_park + ')');
            });

            var adminDropMarker = null;
            adminMap.on('click', function(e) {
                var lat = e.latlng.lat.toFixed(6);
                var lng = e.latlng.lng.toFixed(6);
                latInput.value = lat;
                lngInput.value = lng;

                if (adminDropMarker) {
                    adminMap.removeLayer(adminDropMarker);
                }
                adminDropMarker = L.marker([lat, lng])
                    .addTo(adminMap)
                    .bindPopup('New Pin GPS: ' + lat + ', ' + lng)
                    .openPopup();
            });
        } else {
            // Self-Contained Offline Uganda GPS Coordinate Plotter Fallback
            adminMapBox.innerHTML = '<canvas id="adminOfflineCanvas" width="1150" height="1050" style="width:100%; height:100%; cursor:crosshair; display:block;"></canvas>';
            var canvas = document.getElementById('adminOfflineCanvas');
            var selectedPt = null;

            function drawAdminGrid() {
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#0b1310';
                ctx.fillRect(0, 0, canvas.width, canvas.height);

                ctx.strokeStyle = '#1f362d';
                ctx.lineWidth = 1;
                for (var gx = 0; gx < canvas.width; gx += 75) { ctx.beginPath(); ctx.moveTo(gx, 0); ctx.lineTo(gx, canvas.height); ctx.stroke(); }
                for (var gy = 0; gy < canvas.height; gy += 70) { ctx.beginPath(); ctx.moveTo(0, gy); ctx.lineTo(canvas.width, gy); ctx.stroke(); }

                ctx.fillStyle = '#00f59b';
                ctx.font = 'bold 13px Arial';
                ctx.fillText('ADMIN GPS PIN MAP — Click Anywhere to Capture Coordinates for Hotels, Tour, Camping & Landing Sites', 16, 24);

                function toXY(lat, lng) {
                    var padX = 48, padTop = 52, padBottom = 42;
                    var usableW = canvas.width - (padX * 2);
                    var usableH = canvas.height - (padTop + padBottom);
                    return {
                        x: padX + ((lng - 29.45) / 5.30) * usableW,
                        y: padTop + ((3.95 - lat) / 5.40) * usableH
                    };
                }

                var placedAdminLabels = [];
                var sortedAdminPins = existingAdminPins.slice().sort(function(a, b) {
                    return parseFloat(b.latitude) - parseFloat(a.latitude);
                });

                sortedAdminPins.forEach(function(wp) {
                    var pt = toXY(parseFloat(wp.latitude), parseFloat(wp.longitude));
                    ctx.fillStyle = '#38bdf8';
                    ctx.beginPath(); ctx.arc(pt.x, pt.y, 5, 0, Math.PI * 2); ctx.fill();

                    ctx.font = '11px Arial';
                    var labelText = wp.place_name + ' [' + wp.category + ']';
                    var textW = ctx.measureText(labelText).width;
                    var lx = pt.x + 9;
                    var ly = pt.y + 4;

                    if (lx + textW > canvas.width - 12) {
                        lx = Math.max(12, pt.x - textW - 9);
                    }

                    var attempts = 0;
                    while (attempts < 32) {
                        var collision = placedAdminLabels.some(function(box) {
                            return !(lx + textW + 6 < box.x || lx > box.x + box.w + 6 || ly - 13 > box.y || ly < box.y - 13);
                        });
                        if (!collision) break;
                        ly += (attempts % 2 === 0 ? 15 : -15) * Math.ceil((attempts + 1) / 2);
                        ly = Math.max(42, Math.min(canvas.height - 10, ly));
                        attempts++;
                    }

                    placedAdminLabels.push({ x: lx, y: ly, w: textW });

                    if (Math.abs(ly - (pt.y + 4)) > 6) {
                        ctx.strokeStyle = 'rgba(56, 189, 248, 0.45)';
                        ctx.lineWidth = 1;
                        ctx.beginPath();
                        ctx.moveTo(pt.x, pt.y);
                        ctx.lineTo(lx - 2, ly - 3);
                        ctx.stroke();
                    }

                    ctx.fillStyle = '#cbd5e1';
                    ctx.fillText(labelText, lx, ly);
                });

                if (selectedPt) {
                    var spt = toXY(selectedPt.lat, selectedPt.lng);
                    ctx.fillStyle = '#ffb703';
                    ctx.beginPath(); ctx.arc(spt.x, spt.y, 8, 0, Math.PI * 2); ctx.fill();
                    ctx.fillStyle = '#ffffff';
                    ctx.font = 'bold 12px Arial';
                    ctx.fillText('NEW PIN (' + selectedPt.lat + ', ' + selectedPt.lng + ')', spt.x + 11, spt.y - 6);
                }
            }

            canvas.addEventListener('click', function(e) {
                var rect = canvas.getBoundingClientRect();
                var xRatio = (e.clientX - rect.left) / rect.width;
                var yRatio = (e.clientY - rect.top) / rect.height;
                var padX = 48, padTop = 52, padBottom = 42;
                var px = xRatio * canvas.width;
                var py = yRatio * canvas.height;
                var normX = Math.max(0, Math.min(1, (px - padX) / (canvas.width - padX * 2)));
                var normY = Math.max(0, Math.min(1, (py - padTop) / (canvas.height - padTop - padBottom)));
                var lat = parseFloat((3.95 - normY * 5.40).toFixed(6));
                var lng = parseFloat((29.45 + normX * 5.30).toFixed(6));
                latInput.value = lat;
                lngInput.value = lng;
                selectedPt = { lat: lat, lng: lng };
                drawAdminGrid();
            });

            drawAdminGrid();
        }
    });
    </script>
</div>
<?php include 'footer.php'; ?>
<script>
function tallyPaymentToBooking(bkId, txRef) {
  var bInp = document.getElementById("ptReconBookingIdInp");
  var tInp = document.getElementById("ptReconTxRefInp");
  if (bInp) bInp.value = String(bkId || "").replace(/[^0-9]/g, "");
  if (tInp) tInp.value = String(txRef || "");
  runTwoFactorReconciliation(true);
}
function resetTwoFactorReconciliation() {
  var bInp = document.getElementById("ptReconBookingIdInp"); if (bInp) bInp.value = "";
  var tInp = document.getElementById("ptReconTxRefInp"); if (tInp) tInp.value = "";
  document.querySelectorAll(".pt-recon-pay-row, .pt-recon-bk-row").forEach(function (tr) { tr.style.display = ""; tr.style.outline = ""; });
  var vBox = document.getElementById("ptReconVerdictBox");
  if (vBox) { vBox.style.color = "#9eb3aa"; vBox.innerHTML = "Enter both Booking ID # and Transaction Reference—or click Tally in Table 2 on any payment row—to verify an exact 2-condition match."; }
}
function runTwoFactorReconciliation(scrollToTarget) {
  var qId = (document.getElementById("ptReconBookingIdInp")?.value || "").replace(/[^0-9]/g, "").trim();
  var qTx = (document.getElementById("ptReconTxRefInp")?.value || "").trim().toLowerCase();
  var vBox = document.getElementById("ptReconVerdictBox");
  if (!qId && !qTx) { resetTwoFactorReconciliation(); return; }
  var payMatches = 0, bkMatches = 0, firstMatchedBkRow = null;
  document.querySelectorAll(".pt-recon-pay-row").forEach(function (tr) {
    var rId = tr.getAttribute("data-booking-id") || "";
    var rTx = tr.getAttribute("data-tx-ref") || "";
    var both = (!qId || rId === qId) && (!qTx || rTx.indexOf(qTx) !== -1);
    tr.style.display = both ? "" : "none";
    tr.style.outline = (both && qId && qTx) ? "2px solid #00f59b" : "";
    if (both) payMatches++;
  });
  document.querySelectorAll(".pt-recon-bk-row").forEach(function (tr) {
    var rId = tr.getAttribute("data-booking-id") || "";
    var rTxs = tr.getAttribute("data-tx-refs") || "";
    var both = (!qId || rId === qId) && (!qTx || rTxs.indexOf(qTx) !== -1);
    tr.style.display = both ? "" : "none";
    tr.style.outline = (both && qId && qTx) ? "2px solid #00f59b" : "";
    if (both) { bkMatches++; if (!firstMatchedBkRow) firstMatchedBkRow = tr; }
  });
  if (vBox) {
    if (qId && qTx && payMatches > 0 && bkMatches > 0) {
      vBox.style.color = "#00f59b";
      vBox.innerHTML = "✅ 2-FACTOR RECONCILIATION VERIFIED (TRUE): Booking #" + qId + " AND Transaction Ref " + qTx.toUpperCase() + " matched across Table 1 (" + payMatches + " receipt) &amp; Table 2 (" + bkMatches + " booking).";
    } else if (!qId || !qTx) {
      vBox.style.color = "#ffb703";
      vBox.innerHTML = "⚠️ PARTIAL FILTER: Provide BOTH Booking ID # and Transaction Reference for strict 2-factor verification (Receipts: " + payMatches + ", Bookings: " + bkMatches + ").";
    } else {
      vBox.style.color = "#ff4d6d";
      vBox.innerHTML = "❌ 2-FACTOR MISMATCH (FALSE): Booking #" + qId + " + Ref " + qTx.toUpperCase() + " did NOT match across both tables.";
    }
  }
  if (scrollToTarget && firstMatchedBkRow) firstMatchedBkRow.scrollIntoView({ behavior: "smooth", block: "center" });
}
</script>
</body>
</html>
