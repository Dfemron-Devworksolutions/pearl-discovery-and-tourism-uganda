<?php
require 'db.php';
require_once 'currency_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$feedback = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_booking'])) {
    $cancel_id = (int)$_POST['booking_id'];
    $reason = trim($_POST['cancel_reason']);
    if ($reason === '') {
        $reason = "Cancelled by tourist";
    }
    $stmt = $pdo->prepare("UPDATE bookings SET status = 'Cancelled', status_reason = ? WHERE booking_id = ? AND user_id = ?");
    $stmt->execute([$reason, $cancel_id, $_SESSION['user_id']]);
    $feedback = "Booking #" . $cancel_id . " has been cancelled.";
}

// Fetch Logged-In Tourist's Bookings along with Total Amount Paid per Booking
$stmt = $pdo->prepare("
    SELECT b.*, t.title, t.destination,
           COALESCE((SELECT SUM(p.amount_paid_usd) FROM payments p WHERE p.booking_id = b.booking_id AND p.payment_status != 'Rejected'), 0) AS paid_usd,
           (SELECT MAX(p.paid_at) FROM payments p WHERE p.booking_id = b.booking_id) AS last_paid_at
    FROM bookings b 
    JOIN tour_packages t ON b.package_id = t.package_id 
    WHERE b.user_id = ? 
    ORDER BY b.booked_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$bookings = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>My Bookings &amp; E-Tickets - Pearl Discovery and Tourism Uganda</title>
    <link rel="stylesheet" href="style.css?v=20261220">
    <style>
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; }
        .badge-Confirmed { background: var(--accent-neon-soft); color: var(--accent-neon); }
        .badge-Concluded { background: rgba(56, 189, 248, 0.15); color: #38bdf8; }
        .badge-Pending { background: rgba(255, 183, 3, 0.15); color: var(--warn-neon); }
        .badge-Cancelled { background: rgba(255, 77, 109, 0.15); color: var(--danger-neon); }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>
<?php include 'crud_table_manager.php'; ?>

<div class="container">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <h2>My Safari Bookings, Payments &amp; Official E-Tickets</h2>
        <a href="index.php" class="btn">+ Book Another Safari</a>
    </div>

    <?php if (isset($_GET['momo_recorded'])): ?><div class="alert">&#9989; Mobile Money payment recorded for Booking #<?= (int)($_GET['booking_id'] ?? 0) ?>! Your receipt is now visible below and queued in the Admin Dashboard for final confirmation.</div><?php endif; ?>
    <?php if ($feedback): ?>
        <div class="alert"><?= htmlspecialchars($feedback) ?></div>
    <?php endif; ?>

    <div class="pt-optc-toolbar"><input type="text" class="pt-optc-search" oninput="ptFilterTable('clientBookingsTbl',this.value)" placeholder="Search My Bookings by ID, Destination, Package, Date, Status..."><span style="font-size:12px;color:#ffb703;font-weight:700;">Double-click or Right-click any booking row for Pay, Map &amp; E-Ticket</span></div>
<table id="clientBookingsTbl"><tr><th>Booking &amp; Safari Package</th><th>Travel Date, Guests &amp; Submitted Time</th><th>Total Cost &amp; Balance (<?= htmlspecialchars($activeCurrency) ?>)</th><th>Status &amp; Note</th></tr><?php if (empty($bookings)): ?><tr><td colspan="4" style="text-align:center;">You have not booked any safaris yet. <a href="index.php" style="color:var(--accent-neon);">Explore Packages</a>.</td></tr><?php else: foreach ($bookings as $b): $totalUsd = (float)$b["total_cost"]; $paidUsd = (float)$b["paid_usd"]; $balanceUsd = max(0, $totalUsd - $paidUsd); $cbPay = ["booking_id"=>(int)$b["booking_id"],"title"=>$b["title"],"destination"=>$b["destination"] ?? "","travel_date"=>formatUgDate($b["travel_date"]),"booked_at"=>formatUgDateTime($b["booked_at"] ?? ""),"last_paid"=>!empty($b["last_paid_at"]) ? formatUgDateTime($b["last_paid_at"]) : "None yet","num_guests"=>(int)$b["num_guests"],"total_fmt"=>formatMoney($totalUsd),"paid_fmt"=>formatMoney($paidUsd),"bal_fmt"=>formatMoney($balanceUsd),"bal_usd"=>$balanceUsd,"status"=>$b["status"],"reason"=>$b["status_reason"] ?? ""]; $cbJson = htmlspecialchars(json_encode($cbPay, JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, "UTF-8"); ?><tr class="pt-optc-row" ondblclick='openClientBookingPopup(<?= $cbJson ?>)' oncontextmenu='openClientBookingCtx(event, <?= $cbJson ?>)'><td><strong>#<?= (int)$b["booking_id"] ?> &mdash; <?= htmlspecialchars($b["title"]) ?></strong><br><small style="color:var(--text-muted);"><?= htmlspecialchars($b["destination"]) ?></small></td><td><strong>Travel: <?= formatUgDate($b["travel_date"]) ?></strong> (<?= (int)$b["num_guests"] ?> Guests)<br><small style="color:#38bdf8;">Booked: <?= formatUgDateTime($b["booked_at"] ?? "") ?></small><?php if (!empty($b["last_paid_at"])): ?><br><small style="color:#00f59b;font-weight:700;">Paid At: <?= formatUgDateTime($b["last_paid_at"]) ?></small><?php endif; ?></td><td><strong>Total: <?= formatMoney($totalUsd) ?></strong><br><small style="color:#ffb703;">Paid: <?= formatMoney($paidUsd) ?></small> &bull; <small style="color:var(--accent-neon);font-weight:bold;">Bal: <?= formatMoney($balanceUsd) ?></small></td><td><span class="badge badge-<?= htmlspecialchars($b["status"]) ?>"><?= htmlspecialchars($b["status"]) ?></span><br><small style="color:var(--text-muted);"><?= htmlspecialchars($b["status_reason"] ?? "") ?></small></td></tr><?php endforeach; endif; ?></table>
<script>
function openClientBookingPopup(b){var h="Destination: "+b.destination+" | Travel Date: "+b.travel_date+" ("+b.num_guests+" Guests) | Booked At: "+b.booked_at+" | Last Payment At: "+b.last_paid+" | Total: "+b.total_fmt+" | Paid: "+b.paid_fmt+" | Balance Due: "+b.bal_fmt+" | Status: "+b.status+" — "+(b.reason||"");var a=[];if(b.status!=="Cancelled"){a.push({label:"Pay with Mobile Money",style:"background:#ffb703;color:#0b1310;font-weight:800;",handler:function(){closePtRecordPopup();if(typeof openMobileMoneyModal==="function")openMobileMoneyModal(b.booking_id);}});a.push({label:b.bal_usd>0.01?"Pay Deposit / Full":"View Receipts",handler:function(){window.location.href="payment_checkout.php?booking_id="+b.booking_id;}});a.push({label:"Live Route Map",cls:"btn btn-edit",handler:function(){window.location.href="safari_map.php?booking_id="+b.booking_id+"&booked_dest="+encodeURIComponent(b.destination);}});a.push({label:"E-Ticket / Voucher",cls:"btn btn-edit",handler:function(){window.location.href="voucher.php?booking_id="+b.booking_id;}});}openPtRecordPopup("Booking #"+b.booking_id+" — "+b.title,b.destination+" | "+b.status,h,a,null);}
function openClientBookingCtx(ev,b){var l=[{label:"Open Booking Details & Actions",handler:function(r){openClientBookingPopup(r);}}];if(b.status!=="Cancelled"){l.push({label:"Pay with Mobile Money",color:"#ffb703",handler:function(r){if(typeof openMobileMoneyModal==="function")openMobileMoneyModal(r.booking_id);}});l.push({label:"Pay Deposit / Full Checkout",color:"#00f59b",handler:function(r){window.location.href="payment_checkout.php?booking_id="+r.booking_id;}});l.push({label:"Open Live Route Map",handler:function(r){window.location.href="safari_map.php?booking_id="+r.booking_id+"&booked_dest="+encodeURIComponent(r.destination);}});l.push({label:"Print E-Ticket / Voucher",handler:function(r){window.location.href="voucher.php?booking_id="+r.booking_id;}});}ptOpenContextMenu(ev,b,l);}
</script>

</div>
<?php include 'footer.php'; ?>
</body>
</html>
