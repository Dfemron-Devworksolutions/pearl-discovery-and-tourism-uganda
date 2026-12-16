<?php
ob_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once 'db.php';
require_once 'currency_helper.php';

if (!function_exists('formatPrice')) {
    function formatPrice($amountUsd) {
        if (function_exists('displayPrice')) return displayPrice($amountUsd);
        if (function_exists('convertCurrency')) return convertCurrency($amountUsd);
        $cur = $_SESSION['currency'] ?? 'USD';
        $rates = ['USD'=>1,'UGX'=>3720,'KES'=>129,'TZS'=>2650,'RWF'=>1350,'EUR'=>0.92,'GBP'=>0.79];
        $rate = $rates[$cur] ?? 1;
        $val = (float)$amountUsd * $rate;
        return $cur . ' ' . number_format($val, in_array($cur, ['USD', 'EUR', 'GBP'], true) ? 2 : 0);
    }
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId    = (int)$_SESSION['user_id'];
$role      = $_SESSION['role'] ?? 'tourist';
$bookingId = (int)($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);

if ($bookingId <= 0) {
    header("Location: my_bookings.php");
    exit;
}

if ($role === 'admin') {
    $stmt = $pdo->prepare("
        SELECT b.*, p.title AS package_title, p.destination, p.duration_days, u.full_name AS tourist_name
        FROM bookings b
        JOIN tour_packages p ON b.package_id = p.package_id
        JOIN users u ON b.user_id = u.user_id
        WHERE b.booking_id = ?
    ");
    $stmt->execute([$bookingId]);
} else {
    $stmt = $pdo->prepare("
        SELECT b.*, p.title AS package_title, p.destination, p.duration_days, u.full_name AS tourist_name
        FROM bookings b
        JOIN tour_packages p ON b.package_id = p.package_id
        JOIN users u ON b.user_id = u.user_id
        WHERE b.booking_id = ? AND b.user_id = ?
    ");
    $stmt->execute([$bookingId, $userId]);
}

$booking = $stmt->fetch();
if (!$booking) {
    header("Location: my_bookings.php");
    exit;
}

$paidStmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid_usd), 0) FROM payments WHERE booking_id = ? AND payment_status IN ('Verified', 'Pending')");
$paidStmt->execute([$bookingId]);
$totalPaidUsd = (float)$paidStmt->fetchColumn();

$totalCostUsd  = (float)$booking['total_cost'];
$balanceDueUsd = max(0, round($totalCostUsd - $totalPaidUsd, 2));
$deposit30Usd  = round($totalCostUsd * 0.30, 2);

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_payment'])) {
    $paymentOption = $_POST['payment_option'] ?? 'deposit';
    $paymentMethod = trim($_POST['payment_method'] ?? 'MTN Mobile Money Uganda');
    $txRef         = strtoupper(trim($_POST['transaction_ref'] ?? ''));

    if ($paymentOption === 'full') {
        $payAmountUsd = $balanceDueUsd;
    } elseif ($paymentOption === 'deposit') {
        $payAmountUsd = min($balanceDueUsd, max($deposit30Usd, 1.00));
    } else {
        $customVal    = (float)($_POST['custom_amount_usd'] ?? 0);
        $payAmountUsd = min($balanceDueUsd, round($customVal, 2));
    }

    if ($balanceDueUsd <= 0) {
        $error = "This booking is already fully paid or awaiting verification.";
    } elseif ($payAmountUsd <= 0) {
        $error = "Please enter a valid payment amount greater than $0.00.";
    }

    if (!$error) {
        if ($txRef === '') {
            $txRef = 'PT-REF-' . strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 10));
        } else {
            $dupStmt = $pdo->prepare("SELECT payment_id FROM payments WHERE transaction_ref = ? AND payment_status IN ('Verified', 'Pending') LIMIT 1");
            $dupStmt->execute([$txRef]);
            if ($dupStmt->fetch()) {
                $error = "Error: Transaction Reference '" . htmlspecialchars($txRef) . "' is already linked to a Pending or Verified payment. Please enter a new transaction ID.";
            }
        }
    }

    $proofPath = null;
    if (!$error && !empty($_FILES['payment_proof']['name'])) {
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        $ext = strtolower(pathinfo($_FILES['payment_proof']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            $error = "Invalid proof file format. Allowed: JPG, PNG, WEBP, or PDF.";
        } else {
            if (!is_dir(__DIR__ . '/uploads')) {
                @mkdir(__DIR__ . '/uploads', 0755, true);
            }
            $newFileName = 'proof_' . $bookingId . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['payment_proof']['tmp_name'], __DIR__ . '/uploads/' . $newFileName)) {
                $proofPath = 'uploads/' . $newFileName;
            }
        }
    }

    if (!$error) {
        try {
            $pdo->beginTransaction();

            $insPay = $pdo->prepare("INSERT INTO payments (booking_id, user_id, amount_paid_usd, payment_method, transaction_ref, transaction_reference, currency_code, amount_in_currency, payment_type, proof_file, payment_status) VALUES (?, ?, ?, ?, ?, ?, 'USD', ?, ?, ?, 'Pending')");
            $insPay->execute([$bookingId, $userId, $payAmountUsd, $paymentMethod, $txRef, $txRef, $payAmountUsd, ucfirst($paymentOption), $proofPath]);

            $newPaidTotal = $totalPaidUsd + $payAmountUsd;
            $newStatus = ($newPaidTotal >= $totalCostUsd) ? 'Confirmed' : 'Pending';
            $reasonMsg = "Payment of $" . number_format($payAmountUsd, 2) . " submitted via $paymentMethod (Ref: $txRef)";

            $updBooking = $pdo->prepare("UPDATE bookings SET status = ?, status_reason = ? WHERE booking_id = ?");
            $updBooking->execute([$newStatus, $reasonMsg, $bookingId]);

            $insLedger = $pdo->prepare("INSERT INTO financial_ledger (entry_date, account_type, description, amount_usd) VALUES (CURDATE(), 'Revenue', ?, ?)");
            $insLedger->execute(["Safari Payment for Booking #$bookingId ($paymentMethod - Ref: $txRef)", $payAmountUsd]);

            $pdo->commit();

            if (function_exists('triggerAdminAlert')) {
                triggerAdminAlert(
                    $pdo,
                    'NEW_PAYMENT',
                    'INFO',
                    "Payment Submitted for Booking #$bookingId",
                    "{$booking['tourist_name']} submitted $" . number_format($payAmountUsd, 2) . " via $paymentMethod (Ref: $txRef).",
                    'Checkout Portal'
                );
            }

            $totalPaidUsd  = $newPaidTotal;
            $balanceDueUsd = max(0, round($totalCostUsd - $totalPaidUsd, 2));
            $success = "Payment of " . formatPrice($payAmountUsd) . " submitted successfully! Reference: $txRef.";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Unable to record payment right now. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Checkout - Pearl Trails Tours &amp; Travel Uganda Ltd</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:860px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
        <h2 style="margin:0;">Electronic Funds Transfer &amp; Mobile Wallet Checkout</h2>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" onclick="openMobileMoneyModal(<?= (int)$bookingId ?>)" class="btn" style="margin:0; background:#ffb703; color:#0b1310; font-weight:800;">
                📱 Pay with Mobile Money
            </button>
            <a href="my_bookings.php" class="btn btn-edit" style="margin:0;">&larr; Back to My Bookings</a>
        </div>
    </div>

    <?php if ($error): ?>
        <div style="background:rgba(255,77,77,0.15); border-left:4px solid #ff4d4d; color:#ff8080; padding:12px; border-radius:6px; margin-bottom:16px;">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div style="background:rgba(0,245,155,0.14); border-left:4px solid #00f59b; color:#00f59b; padding:14px; border-radius:6px; margin-bottom:16px;">
            <strong><?= htmlspecialchars($success) ?></strong>
            <div style="margin-top:8px;">
                <a href="voucher.php?booking_id=<?= $bookingId ?>" class="btn">View / Print QR Boarding E-Ticket</a>
            </div>
        </div>
    <?php endif; ?>

    <div class="card" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:20px; margin-bottom:18px;">
        <h3 style="margin-top:0; color:#00f59b;">
            Booking #<?= $bookingId ?> &mdash; <?= htmlspecialchars($booking['package_title']) ?>
        </h3>
        <p style="color:var(--text-muted); margin-bottom:16px;">
            Destination: <strong><?= htmlspecialchars($booking['destination']) ?></strong> &bull;
            Date: <strong><?= htmlspecialchars($booking['travel_date']) ?></strong> &bull;
            Guests: <strong><?= (int)$booking['num_guests'] ?></strong>
        </p>

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:12px;">
            <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:14px;">
                <span style="font-size:12.5px; color:var(--text-muted);">Total Safari Cost</span>
                <div style="font-size:20px; font-weight:bold; color:#f0fdf4; margin-top:4px;">
                    <?= formatPrice($totalCostUsd) ?>
                </div>
            </div>
            <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:14px;">
                <span style="font-size:12.5px; color:var(--text-muted);">Amount Paid / Submitted</span>
                <div style="font-size:20px; font-weight:bold; color:#00f59b; margin-top:4px;">
                    <?= formatPrice($totalPaidUsd) ?>
                </div>
            </div>
            <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:14px;">
                <span style="font-size:12.5px; color:var(--text-muted);">Remaining Balance Due</span>
                <div style="font-size:20px; font-weight:bold; color:#ffb703; margin-top:4px;">
                    <?= formatPrice($balanceDueUsd) ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($balanceDueUsd > 0): ?>
        <div class="card" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:20px;">
            <h3 style="margin-top:0;">Complete Payment Submission</h3>

            <div style="background:#0b1310; border-left:4px solid #00f59b; padding:12px 14px; border-radius:6px; margin-bottom:16px; font-size:13.5px; line-height:1.6;">
                <strong style="color:#00f59b;">Official Payment Channels (Pearl Trails Tours &amp; Travel Uganda Ltd):</strong><br>
                &bull; <strong>MTN MoMo Merchant Code:</strong> <code>482910</code> (Tel: +256 778100580)<br>
                &bull; <strong>Airtel Money Merchant Code:</strong> <code>119402</code> (Tel: +256 705881755)<br>
                &bull; <strong>Housing Finance Bank Uganda (USD / UGX):</strong> Account No. <code>1210000206626</code> &bull; SWIFT: <code>HFBUGKX</code><br>
                &bull; <strong>Centenary Bank &amp; Housing Finance Bank Uganda:</strong> EFT / SWIFT Transfers Supported<br>
                &bull; <strong>PayPal International:</strong> <code>payments@pearltrails.ug</code>
            </div>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="booking_id" value="<?= $bookingId ?>">

                <label><strong>1. Select Payment Plan *</strong></label>
                <select name="payment_option" id="paymentOptionSelect" onchange="toggleCustomAmount()" required>
                    <option value="deposit">30% Confirmation Deposit (<?= formatPrice(min($balanceDueUsd, $deposit30Usd)) ?>)</option>
                    <option value="full">100% Full Balance Settlement (<?= formatPrice($balanceDueUsd) ?>)</option>
                    <option value="custom">Custom Partial Amount (USD)</option>
                </select>

                <div id="customAmountBox" style="display:none; margin-top:8px;">
                    <label>Custom Amount in USD *</label>
                    <input type="number" step="0.01" min="1" max="<?= $balanceDueUsd ?>" name="custom_amount_usd" placeholder="e.g., 500.00">
                </div>

                <label style="margin-top:10px;"><strong>2. Payment Channel / Method *</strong></label>
                <select name="payment_method" required>
                    <option value="MTN Mobile Money Uganda">MTN Mobile Money Uganda</option>
                    <option value="Airtel Money Uganda">Airtel Money Uganda</option>
                    <option value="Stanbic Bank EFT / Wire Transfer">Stanbic Bank EFT / Wire Transfer</option>
                    <option value="Centenary Bank EFT / Wire Transfer">Centenary Bank EFT / Wire Transfer</option>
                    <option value="Housing Finance Bank EFT / Wire Transfer">Housing Finance Bank EFT / Wire Transfer</option>
                    <option value="PayPal International">PayPal International</option>
                    <option value="Visa / Mastercard Gateway">Visa / Mastercard Gateway</option>
                </select>

                <label style="margin-top:10px;">
                    <strong>3. Transaction Reference / Receipt ID</strong>
                    <span style="color:var(--text-muted); font-weight:normal;">(Leave blank to auto-generate if paying at office)</span>
                </label>
                <input type="text" name="transaction_ref" placeholder="e.g., KY67543256896T65 or leave blank">

                <label style="margin-top:10px;"><strong>4. Upload Screenshot / Bank Receipt (Optional)</strong></label>
                <input type="file" name="payment_proof" accept=".jpg,.jpeg,.png,.webp,.pdf">

                <button type="submit" name="submit_payment" class="btn" style="width:100%; margin-top:16px;">
                    Submit Payment &amp; Update Booking
                </button>
            </form>
        </div>
    <?php else: ?>
        <div class="card" style="background:#13201b; border:1px solid #00f59b; border-radius:12px; padding:20px; text-align:center;">
            <h3 style="color:#00f59b; margin-top:0;">Booking Fully Paid / Submitted</h3>
            <p style="color:var(--text-muted);">Your safari reservation is settled. You can print your official QR boarding pass below.</p>
            <a href="voucher.php?booking_id=<?= $bookingId ?>" class="btn">Open QR Boarding E-Ticket</a>
        </div>
    <?php endif; ?>
</div>

<script>
function toggleCustomAmount() {
    const sel = document.getElementById('paymentOptionSelect').value;
    document.getElementById('customAmountBox').style.display = (sel === 'custom') ? 'block' : 'none';
}
</script>

<?php include 'footer.php';

<script>
document.addEventListener('DOMContentLoaded', function () {
    const bId = <?= (int)($bookingId ?? <?php
ob_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once 'db.php';
require_once 'currency_helper.php';

if (!function_exists('formatPrice')) {
    function formatPrice($amountUsd) {
        if (function_exists('displayPrice')) return displayPrice($amountUsd);
        if (function_exists('convertCurrency')) return convertCurrency($amountUsd);
        $cur = $_SESSION['currency'] ?? 'USD';
        $rates = ['USD'=>1,'UGX'=>3720,'KES'=>129,'TZS'=>2650,'RWF'=>1350,'EUR'=>0.92,'GBP'=>0.79];
        $rate = $rates[$cur] ?? 1;
        $val = (float)$amountUsd * $rate;
        return $cur . ' ' . number_format($val, in_array($cur, ['USD', 'EUR', 'GBP'], true) ? 2 : 0);
    }
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId    = (int)$_SESSION['user_id'];
$role      = $_SESSION['role'] ?? 'tourist';
$bookingId = (int)($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);

if ($bookingId <= 0) {
    header("Location: my_bookings.php");
    exit;
}

if ($role === 'admin') {
    $stmt = $pdo->prepare("
        SELECT b.*, p.title AS package_title, p.destination, p.duration_days, u.full_name AS tourist_name
        FROM bookings b
        JOIN tour_packages p ON b.package_id = p.package_id
        JOIN users u ON b.user_id = u.user_id
        WHERE b.booking_id = ?
    ");
    $stmt->execute([$bookingId]);
} else {
    $stmt = $pdo->prepare("
        SELECT b.*, p.title AS package_title, p.destination, p.duration_days, u.full_name AS tourist_name
        FROM bookings b
        JOIN tour_packages p ON b.package_id = p.package_id
        JOIN users u ON b.user_id = u.user_id
        WHERE b.booking_id = ? AND b.user_id = ?
    ");
    $stmt->execute([$bookingId, $userId]);
}

$booking = $stmt->fetch();
if (!$booking) {
    header("Location: my_bookings.php");
    exit;
}

$paidStmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid_usd), 0) FROM payments WHERE booking_id = ? AND payment_status IN ('Verified', 'Pending')");
$paidStmt->execute([$bookingId]);
$totalPaidUsd = (float)$paidStmt->fetchColumn();

$totalCostUsd  = (float)$booking['total_cost'];
$balanceDueUsd = max(0, round($totalCostUsd - $totalPaidUsd, 2));
$deposit30Usd  = round($totalCostUsd * 0.30, 2);

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_payment'])) {
    $paymentOption = $_POST['payment_option'] ?? 'deposit';
    $paymentMethod = trim($_POST['payment_method'] ?? 'MTN Mobile Money Uganda');
    $txRef         = strtoupper(trim($_POST['transaction_ref'] ?? ''));

    if ($paymentOption === 'full') {
        $payAmountUsd = $balanceDueUsd;
    } elseif ($paymentOption === 'deposit') {
        $payAmountUsd = min($balanceDueUsd, max($deposit30Usd, 1.00));
    } else {
        $customVal    = (float)($_POST['custom_amount_usd'] ?? 0);
        $payAmountUsd = min($balanceDueUsd, round($customVal, 2));
    }

    if ($balanceDueUsd <= 0) {
        $error = "This booking is already fully paid or awaiting verification.";
    } elseif ($payAmountUsd <= 0) {
        $error = "Please enter a valid payment amount greater than $0.00.";
    }

    if (!$error) {
        if ($txRef === '') {
            $txRef = 'PT-REF-' . strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 10));
        } else {
            $dupStmt = $pdo->prepare("SELECT payment_id FROM payments WHERE transaction_ref = ? AND payment_status IN ('Verified', 'Pending') LIMIT 1");
            $dupStmt->execute([$txRef]);
            if ($dupStmt->fetch()) {
                $error = "Error: Transaction Reference '" . htmlspecialchars($txRef) . "' is already linked to a Pending or Verified payment. Please enter a new transaction ID.";
            }
        }
    }

    $proofPath = null;
    if (!$error && !empty($_FILES['payment_proof']['name'])) {
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        $ext = strtolower(pathinfo($_FILES['payment_proof']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            $error = "Invalid proof file format. Allowed: JPG, PNG, WEBP, or PDF.";
        } else {
            if (!is_dir(__DIR__ . '/uploads')) {
                @mkdir(__DIR__ . '/uploads', 0755, true);
            }
            $newFileName = 'proof_' . $bookingId . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['payment_proof']['tmp_name'], __DIR__ . '/uploads/' . $newFileName)) {
                $proofPath = 'uploads/' . $newFileName;
            }
        }
    }

    if (!$error) {
        try {
            $pdo->beginTransaction();

            $insPay = $pdo->prepare("INSERT INTO payments (booking_id, user_id, amount_paid_usd, payment_method, transaction_ref, transaction_reference, currency_code, amount_in_currency, payment_type, proof_file, payment_status) VALUES (?, ?, ?, ?, ?, ?, 'USD', ?, ?, ?, 'Pending')");
            $insPay->execute([$bookingId, $userId, $payAmountUsd, $paymentMethod, $txRef, $txRef, $payAmountUsd, ucfirst($paymentOption), $proofPath]);

            $newPaidTotal = $totalPaidUsd + $payAmountUsd;
            $newStatus = ($newPaidTotal >= $totalCostUsd) ? 'Confirmed' : 'Pending';
            $reasonMsg = "Payment of $" . number_format($payAmountUsd, 2) . " submitted via $paymentMethod (Ref: $txRef)";

            $updBooking = $pdo->prepare("UPDATE bookings SET status = ?, status_reason = ? WHERE booking_id = ?");
            $updBooking->execute([$newStatus, $reasonMsg, $bookingId]);

            $insLedger = $pdo->prepare("INSERT INTO financial_ledger (entry_date, account_type, description, amount_usd) VALUES (CURDATE(), 'Revenue', ?, ?)");
            $insLedger->execute(["Safari Payment for Booking #$bookingId ($paymentMethod - Ref: $txRef)", $payAmountUsd]);

            $pdo->commit();

            if (function_exists('triggerAdminAlert')) {
                triggerAdminAlert(
                    $pdo,
                    'NEW_PAYMENT',
                    'INFO',
                    "Payment Submitted for Booking #$bookingId",
                    "{$booking['tourist_name']} submitted $" . number_format($payAmountUsd, 2) . " via $paymentMethod (Ref: $txRef).",
                    'Checkout Portal'
                );
            }

            $totalPaidUsd  = $newPaidTotal;
            $balanceDueUsd = max(0, round($totalCostUsd - $totalPaidUsd, 2));
            $success = "Payment of " . formatPrice($payAmountUsd) . " submitted successfully! Reference: $txRef.";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Unable to record payment right now. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Checkout - Pearl Trails Tours &amp; Travel Uganda Ltd</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:860px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
        <h2 style="margin:0;">Electronic Funds Transfer &amp; Mobile Wallet Checkout</h2>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" onclick="openMobileMoneyModal(<?= (int)$bookingId ?>)" class="btn" style="margin:0; background:#ffb703; color:#0b1310; font-weight:800;">
                📱 Pay with Mobile Money
            </button>
            <a href="my_bookings.php" class="btn btn-edit" style="margin:0;">&larr; Back to My Bookings</a>
        </div>
    </div>

    <?php if ($error): ?>
        <div style="background:rgba(255,77,77,0.15); border-left:4px solid #ff4d4d; color:#ff8080; padding:12px; border-radius:6px; margin-bottom:16px;">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div style="background:rgba(0,245,155,0.14); border-left:4px solid #00f59b; color:#00f59b; padding:14px; border-radius:6px; margin-bottom:16px;">
            <strong><?= htmlspecialchars($success) ?></strong>
            <div style="margin-top:8px;">
                <a href="voucher.php?booking_id=<?= $bookingId ?>" class="btn">View / Print QR Boarding E-Ticket</a>
            </div>
        </div>
    <?php endif; ?>

    <div class="card" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:20px; margin-bottom:18px;">
        <h3 style="margin-top:0; color:#00f59b;">
            Booking #<?= $bookingId ?> &mdash; <?= htmlspecialchars($booking['package_title']) ?>
        </h3>
        <p style="color:var(--text-muted); margin-bottom:16px;">
            Destination: <strong><?= htmlspecialchars($booking['destination']) ?></strong> &bull;
            Date: <strong><?= htmlspecialchars($booking['travel_date']) ?></strong> &bull;
            Guests: <strong><?= (int)$booking['num_guests'] ?></strong>
        </p>

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:12px;">
            <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:14px;">
                <span style="font-size:12.5px; color:var(--text-muted);">Total Safari Cost</span>
                <div style="font-size:20px; font-weight:bold; color:#f0fdf4; margin-top:4px;">
                    <?= formatPrice($totalCostUsd) ?>
                </div>
            </div>
            <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:14px;">
                <span style="font-size:12.5px; color:var(--text-muted);">Amount Paid / Submitted</span>
                <div style="font-size:20px; font-weight:bold; color:#00f59b; margin-top:4px;">
                    <?= formatPrice($totalPaidUsd) ?>
                </div>
            </div>
            <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:14px;">
                <span style="font-size:12.5px; color:var(--text-muted);">Remaining Balance Due</span>
                <div style="font-size:20px; font-weight:bold; color:#ffb703; margin-top:4px;">
                    <?= formatPrice($balanceDueUsd) ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($balanceDueUsd > 0): ?>
        <div class="card" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:20px;">
            <h3 style="margin-top:0;">Complete Payment Submission</h3>

            <div style="background:#0b1310; border-left:4px solid #00f59b; padding:12px 14px; border-radius:6px; margin-bottom:16px; font-size:13.5px; line-height:1.6;">
                <strong style="color:#00f59b;">Official Payment Channels (Pearl Trails Tours &amp; Travel Uganda Ltd):</strong><br>
                &bull; <strong>MTN MoMo Merchant Code:</strong> <code>482910</code> (Tel: +256 778100580)<br>
                &bull; <strong>Airtel Money Merchant Code:</strong> <code>119402</code> (Tel: +256 705881755)<br>
                &bull; <strong>Housing Finance Bank Uganda (USD / UGX):</strong> Account No. <code>1210000206626</code> &bull; SWIFT: <code>HFBUGKX</code><br>
                &bull; <strong>Centenary Bank &amp; Housing Finance Bank Uganda:</strong> EFT / SWIFT Transfers Supported<br>
                &bull; <strong>PayPal International:</strong> <code>payments@pearltrails.ug</code>
            </div>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="booking_id" value="<?= $bookingId ?>">

                <label><strong>1. Select Payment Plan *</strong></label>
                <select name="payment_option" id="paymentOptionSelect" onchange="toggleCustomAmount()" required>
                    <option value="deposit">30% Confirmation Deposit (<?= formatPrice(min($balanceDueUsd, $deposit30Usd)) ?>)</option>
                    <option value="full">100% Full Balance Settlement (<?= formatPrice($balanceDueUsd) ?>)</option>
                    <option value="custom">Custom Partial Amount (USD)</option>
                </select>

                <div id="customAmountBox" style="display:none; margin-top:8px;">
                    <label>Custom Amount in USD *</label>
                    <input type="number" step="0.01" min="1" max="<?= $balanceDueUsd ?>" name="custom_amount_usd" placeholder="e.g., 500.00">
                </div>

                <label style="margin-top:10px;"><strong>2. Payment Channel / Method *</strong></label>
                <select name="payment_method" required>
                    <option value="MTN Mobile Money Uganda">MTN Mobile Money Uganda</option>
                    <option value="Airtel Money Uganda">Airtel Money Uganda</option>
                    <option value="Stanbic Bank EFT / Wire Transfer">Stanbic Bank EFT / Wire Transfer</option>
                    <option value="Centenary Bank EFT / Wire Transfer">Centenary Bank EFT / Wire Transfer</option>
                    <option value="Housing Finance Bank EFT / Wire Transfer">Housing Finance Bank EFT / Wire Transfer</option>
                    <option value="PayPal International">PayPal International</option>
                    <option value="Visa / Mastercard Gateway">Visa / Mastercard Gateway</option>
                </select>

                <label style="margin-top:10px;">
                    <strong>3. Transaction Reference / Receipt ID</strong>
                    <span style="color:var(--text-muted); font-weight:normal;">(Leave blank to auto-generate if paying at office)</span>
                </label>
                <input type="text" name="transaction_ref" placeholder="e.g., KY67543256896T65 or leave blank">

                <label style="margin-top:10px;"><strong>4. Upload Screenshot / Bank Receipt (Optional)</strong></label>
                <input type="file" name="payment_proof" accept=".jpg,.jpeg,.png,.webp,.pdf">

                <button type="submit" name="submit_payment" class="btn" style="width:100%; margin-top:16px;">
                    Submit Payment &amp; Update Booking
                </button>
            </form>
        </div>
    <?php else: ?>
        <div class="card" style="background:#13201b; border:1px solid #00f59b; border-radius:12px; padding:20px; text-align:center;">
            <h3 style="color:#00f59b; margin-top:0;">Booking Fully Paid / Submitted</h3>
            <p style="color:var(--text-muted);">Your safari reservation is settled. You can print your official QR boarding pass below.</p>
            <a href="voucher.php?booking_id=<?= $bookingId ?>" class="btn">Open QR Boarding E-Ticket</a>
        </div>
    <?php endif; ?>
</div>

<script>
function toggleCustomAmount() {
    const sel = document.getElementById('paymentOptionSelect').value;
    document.getElementById('customAmountBox').style.display = (sel === 'custom') ? 'block' : 'none';
}
</script>

<?php include 'footer.php'; ?>
</body>
</html>GET['booking_id'] ?? 0) ?>;
    document.querySelectorAll('select').forEach(function (sel) {
        sel.addEventListener('change', function () {
            const val = (this.value || '').toLowerCase();
            if ((val.includes('momo') || val.includes('airtel') || val.includes('mobile money')) && typeof window.openMobileMoneyModal === 'function') {
                window.openMobileMoneyModal(bId);
            }
        });
    });
});
</script> ?>
</body>
</html>