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
    try {
    $pdo->exec("ALTER TABLE payments ADD COLUMN proof_blob LONGBLOB NULL");
    $pdo->exec("ALTER TABLE payments ADD COLUMN proof_mime VARCHAR(80) NULL");
} catch (Throwable $eBlobCol) {}
if (!empty($proofPath) && is_file(__DIR__ . '/' . ltrim($proofPath, '/\\'))) {
    try {
        $rawBytes = @file_get_contents(__DIR__ . '/' . ltrim($proofPath, '/\\'));
        $mimeType = function_exists('mime_content_type') ? (@mime_content_type(__DIR__ . '/' . ltrim($proofPath, '/\\')) ?: 'image/jpeg') : 'image/jpeg';
        if ($rawBytes !== false) {
            $pdo->prepare("UPDATE payments SET proof_blob = ?, proof_mime = ? WHERE booking_id = ? ORDER BY payment_id DESC LIMIT 1")
                ->execute([$rawBytes, $mimeType, $bookingId]);
        }
    } catch (Throwable $eSaveBlob) {}
}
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
    try {
    $pdo->exec("ALTER TABLE payments ADD COLUMN proof_blob LONGBLOB NULL");
    $pdo->exec("ALTER TABLE payments ADD COLUMN proof_mime VARCHAR(80) NULL");
} catch (Throwable $eBlobCol) {}
if (!empty($proofPath) && is_file(__DIR__ . '/' . ltrim($proofPath, '/\\'))) {
    try {
        $rawBytes = @file_get_contents(__DIR__ . '/' . ltrim($proofPath, '/\\'));
        $mimeType = function_exists('mime_content_type') ? (@mime_content_type(__DIR__ . '/' . ltrim($proofPath, '/\\')) ?: 'image/jpeg') : 'image/jpeg';
        if ($rawBytes !== false) {
            $pdo->prepare("UPDATE payments SET proof_blob = ?, proof_mime = ? WHERE booking_id = ? ORDER BY payment_id DESC LIMIT 1")
                ->execute([$rawBytes, $mimeType, $bookingId]);
        }
    } catch (Throwable $eSaveBlob) {}
}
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
        $isMomoMethod = (stripos($paymentMethod, 'Mobile Money') !== false || stripos($paymentMethod, 'Airtel Money') !== false);
        $hasProofFile = (!empty($_FILES['payment_proof']['name']) && is_uploaded_file($_FILES['payment_proof']['tmp_name'] ?? ''));
        if ($isMomoMethod && !$hasProofFile) {
            $error = "Error: For Mobile Money payments, please click 'Proceed to Mobile Money Prompt' to complete the live MTN MoMo / Airtel Money prompt (or upload a valid receipt screenshot).";
        } elseif (!$isMomoMethod && $txRef === '' && !$hasProofFile) {
            $error = "Error: Please enter your Bank / Card / PayPal Transaction Reference ID or upload a payment receipt before submitting.";
        }
    }

    if (!$error) {
        if ($txRef === '') {
            $txRef = generatePdtuTransactionRef($pdo, $bookingId);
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
        if (function_exists('ensurePdtuPaymentTrackingSchema')) {
            ensurePdtuPaymentTrackingSchema($pdo);
        }
        try {
            // Direct atomic execution

            $txStatusLabel = function_exists('computeBookingTransactionStatus')
                ? computeBookingTransactionStatus($pdo, $bookingId, $payAmountUsd)
                : '1st Installment';

            $destAcct = 'Pearl Discovery & Tourism Uganda (Merchant 0772 841 920 / HFB 1210000206626)';
            $eftBankSel = trim((string)($_POST['eft_bank_select'] ?? ''));
            $eftBankName = ($eftBankSel === '__OTHER__') ? trim((string)($_POST['eft_bank_custom'] ?? '')) : $eftBankSel;
            $eftAcctName = trim((string)($_POST['eft_account_name'] ?? ''));
            $eftAcctNum  = trim((string)($_POST['eft_account_number'] ?? ''));
            if (stripos($paymentMethod, 'Bank') !== false && ($eftBankName !== '' || $eftAcctName !== '' || $eftAcctNum !== '')) {
                $payerAcct = trim($eftBankName . ' | ' . $eftAcctName . ' | A/C: ' . $eftAcctNum, ' |');
            } else {
                $payerAcct = trim((string)($_POST['payer_account_or_phone'] ?? ($booking['tourist_name'] ?? 'Client Direct')));
            }

            $insPay = $pdo->prepare("
                INSERT INTO payments
                (booking_id, user_id, payment_method, company_destination_account, payer_account_or_phone, amount_paid_usd, transaction_ref, transaction_reference, currency_code, amount_in_currency, payment_type, payment_status, transaction_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'USD', ?, ?, 'Pending Verification', ?)
            ");
            $insPay->execute([
                $bookingId, $userId, $paymentMethod, $destAcct, $payerAcct,
                $payAmountUsd, $txRef, $txRef, $payAmountUsd, ucfirst($paymentOption), $txStatusLabel
            ]);

            if (!empty($proofPath)) {
                $newPayId = (int)$pdo->lastInsertId();
                try {
                    $pdo->prepare("UPDATE payments SET proof_file = ? WHERE payment_id = ?")->execute([$proofPath, $newPayId]);
                } catch (Throwable $eProof) {}
            }

            $newPaidTotal = $totalPaidUsd + $payAmountUsd;
            $newStatus = ($newPaidTotal >= $totalCostUsd) ? 'Confirmed' : 'Pending';
            $reasonMsg = "[$txStatusLabel] Payment of $" . number_format($payAmountUsd, 2) . " submitted via $paymentMethod (Ref: $txRef)";

            $updBooking = $pdo->prepare("UPDATE bookings SET status = ?, status_reason = ? WHERE booking_id = ?");
            $updBooking->execute([$newStatus, $reasonMsg, $bookingId]);

            try {
                $insLedger = $pdo->prepare("INSERT INTO financial_ledger (entry_date, entry_type, account_type, account_title, description, amount_usd) VALUES (CURDATE(), 'Booking Revenue', 'Revenue', 'Safari Booking Revenue', ?, ?)");
                $insLedger->execute(["Safari Payment for Booking #$bookingId ($paymentMethod - Ref: $txRef)", $payAmountUsd]);
            } catch (Throwable $eLed) {}

            // Committed cleanly

            if (function_exists('triggerAdminAlert')) {
                triggerAdminAlert(
                    $pdo,
                    'NEW_PAYMENT',
                    'INFO',
                    "Payment Submitted for Booking #$bookingId",
                    "{$booking['tourist_name']} submitted $" . number_format($payAmountUsd, 2) . " via $paymentMethod ($txStatusLabel - Ref: $txRef).",
                    'Checkout Portal'
                );
            }

            $totalPaidUsd  = $newPaidTotal;
            $balanceDueUsd = max(0, round($totalCostUsd - $totalPaidUsd, 2));
            $success = "Payment of " . formatPrice($payAmountUsd) . " ($txStatusLabel) submitted successfully! Reference: $txRef.";
        } catch (Throwable $e) {
            
            $error = "Payment Error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Checkout - Pearl Discovery and Tourism Uganda</title>
    <link rel="stylesheet" href="style.css?v=20261220">
<style>.pt-chk-close-x{transition:transform .16s ease,background .16s ease,box-shadow .16s ease}.pt-chk-close-x:hover{background:#ef4444!important;transform:scale(1.09);box-shadow:0 0 18px rgba(239,68,68,.85)!important}</style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:860px;">
    <div style="position:relative; text-align:center; padding:6px 46px 10px; margin-bottom:14px;">
        <a href="my_bookings.php" class="pt-chk-close-x" title="Close Checkout (X)" style="position:absolute; top:2px; right:0; background:#dc2626; border:1.5px solid #fca5a5; color:#ffffff; width:36px; height:36px; padding:0; margin:0; display:inline-flex; align-items:center; justify-content:center; line-height:1; border-radius:8px; font-size:16px; font-weight:800; text-decoration:none; box-shadow:0 4px 12px rgba(220,38,38,0.45);">X</a>
        <h2 style="margin:0; text-align:center;">Electronic Funds Transfer &amp; Mobile Wallet Checkout</h2>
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
                <span style="font-size:12.5px; color:var(--text-muted);">Total Safari Cost (VAT inclusive)</span>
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

    

<?php if ($balanceDueUsd > 0): $depPayUsd = min($balanceDueUsd, max($deposit30Usd, 1.00)); $depPayUgx = (int)round($depPayUsd * 3720); $fullPayUgx = (int)round($balanceDueUsd * 3720); $pkgReason = "Package/Offer Booking #" . $bookingId . " - " . ($booking["package_title"] ?? "Uganda Safari"); ?>
<div class="card" style="background:#13201b; border:2px solid #00f59b; border-radius:14px; padding:22px;"><div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:12px;"><h3 style="margin:0; color:#00f59b;">&#128179; Select Payment Mode / Method &amp; Checkout</h3><span style="font-size:12px; font-weight:700; color:#ffb703;">Merchant Deposit Account: 0772 841 920</span></div><div style="display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin-bottom:14px;"><button type="button" onclick="pickCheckoutMethod('MTN Mobile Money Uganda')" style="background:#0b1310; border:1.5px solid #ffb703; color:#ffb703; border-radius:8px; padding:9px 6px; font-size:12px; font-weight:800; cursor:pointer;">&#128241; MoMo / Airtel</button><button type="button" onclick="pickCheckoutMethod('Visa / Mastercard Gateway')" style="background:#0b1310; border:1.5px solid #38bdf8; color:#38bdf8; border-radius:8px; padding:9px 6px; font-size:12px; font-weight:800; cursor:pointer;">&#128179; Visa / Card</button><button type="button" onclick="pickCheckoutMethod('Electronic Bank Transfer (EFT / RTGS)')" style="background:#0b1310; border:1.5px solid #00f59b; color:#00f59b; border-radius:8px; padding:9px 6px; font-size:12px; font-weight:800; cursor:pointer;">&#127974; Bank EFT</button><button type="button" onclick="pickCheckoutMethod('PayPal / International Wire')" style="background:#0b1310; border:1.5px solid #a78bfa; color:#a78bfa; border-radius:8px; padding:9px 6px; font-size:12px; font-weight:800; cursor:pointer;">&#127760; PayPal / Wire</button></div><form method="POST" enctype="multipart/form-data" id="unifiedPkgCheckoutForm"><input type="hidden" name="booking_id" value="<?= $bookingId ?>"><label style="color:#ffb703; font-weight:700;">1. Select Payment Plan (30% Deposit, Full Balance, or Custom Amount) *</label><select name="payment_option" id="paymentOptionSelect" onchange="toggleCustomAmount(); updateLiveCheckoutAmount();" required style="border-color:#00f59b; font-weight:600;"><option value="deposit" data-usd="<?= $depPayUsd ?>">30% Confirmation Deposit — <?= formatPrice($depPayUsd) ?> (UGX <?= number_format($depPayUgx) ?>)</option><option value="full" data-usd="<?= $balanceDueUsd ?>">100% Full Balance Settlement — <?= formatPrice($balanceDueUsd) ?> (UGX <?= number_format($fullPayUgx) ?>)</option><option value="custom" data-usd="0">Custom Partial Amount (Type Any USD Amount)</option></select><div id="customAmountBox" style="display:none; margin-top:8px;"><label>Enter Custom Payment Amount in USD (Max: $<?= number_format($balanceDueUsd, 2) ?>) *</label><input type="number" step="0.01" min="1" max="<?= $balanceDueUsd ?>" name="custom_amount_usd" id="customAmountUsdInput" oninput="updateLiveCheckoutAmount()" placeholder="e.g., 500.00"></div><label style="margin-top:10px; color:#ffb703; font-weight:700;">2. Payment Mode / Method *</label><select name="payment_method" id="checkoutMethodDropdown" onchange="switchCheckoutMethodPanels()" required style="border-color:#00f59b; font-weight:600;"><option value="MTN Mobile Money Uganda">&#128241; Mobile Money (MTN MoMo / Airtel Money Prompt)</option><option value="Airtel Money Uganda">&#128241; Airtel Money Uganda (Merchant 119402 / 0772 841 920)</option><option value="Visa / Mastercard Gateway">&#128179; Visa / Mastercard (Debit or Credit Card)</option><option value="Electronic Bank Transfer (EFT / RTGS)">&#127974; Electronic Bank Transfer (Housing Finance / Stanbic / Centenary / Equity)</option><option value="PayPal / International Wire">&#127760; PayPal / International SWIFT Wire</option></select><div id="ckMomoPanel" style="background:#0b1310; border:1px solid #ffb703; border-radius:8px; padding:11px; margin:10px 0; font-size:13px; color:#e2f1ec;">Booking <strong>#<?= $bookingId ?></strong> &bull; Payable: <strong id="ckLiveAmountBadge" style="color:#00f59b;"><?= formatPrice($depPayUsd) ?> (UGX <?= number_format($depPayUgx) ?>)</strong> &bull; Merchant <strong>0772 841 920</strong>. Click <strong>Proceed to Mobile Money Prompt &rarr;</strong> or submit a receipt below.</div><div id="ckCardPanel" style="display:none; background:#0b1310; border:1px solid #38bdf8; border-radius:8px; padding:11px; margin:10px 0;"><input type="text" placeholder="Cardholder Full Name" style="margin-bottom:7px; padding:6px 10px;"><div style="display:grid; grid-template-columns:2fr 1fr 1fr; gap:8px;"><input type="text" maxlength="19" placeholder="4532 0000 0000 8890" style="margin:0;"><input type="text" maxlength="5" placeholder="MM/YY" style="margin:0;"><input type="password" maxlength="4" placeholder="CVV" style="margin:0;"></div></div><div id="ckBankPanel" style="display:none; background:#0b1310; border:1px solid #00f59b; border-radius:8px; padding:12px; margin:10px 0;">
      <div style="font-size:11.5px; color:#00f59b; margin-bottom:8px;">Official Receiving Accounts: Housing Finance Bank (1210000206626 | SWIFT: HFBUGKX) &bull; Stanbic (9030019482710) &bull; Centenary (3100084921) &bull; Equity (1004201893412)</div>
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:10px;">
        <div>
          <label style="font-size:12px; color:#ffb703; font-weight:700;">1. Bank Name *</label>
          <select name="eft_bank_select" id="eftBankSelect" onchange="toggleCustomEftBank()" style="margin:0; padding:7px 10px; font-size:12.5px;">
            <option value="Housing Finance Bank Uganda">Housing Finance Bank Uganda</option>
            <option value="Stanbic Bank Uganda">Stanbic Bank Uganda</option>
            <option value="Centenary Bank Uganda">Centenary Bank Uganda</option>
            <option value="Equity Bank Uganda">Equity Bank Uganda</option>
            <option value="Absa Bank Uganda">Absa Bank Uganda</option>
            <option value="Standard Chartered Bank Uganda">Standard Chartered Bank Uganda</option>
            <option value="DFCU Bank Uganda">DFCU Bank Uganda</option>
            <option value="Bank of Baroda Uganda">Bank of Baroda Uganda</option>
            <option value="__OTHER__">+ Other Bank (Type Bank Name)</option>
          </select>
          <input type="text" name="eft_bank_custom" id="eftBankCustomInput" placeholder="Enter your bank name..." style="display:none; margin-top:6px; margin-bottom:0; padding:7px 10px; font-size:12.5px; border-color:#ffb703;">
        </div>
        <div>
          <label style="font-size:12px; color:#ffb703; font-weight:700;">2. Account Name *</label>
          <input type="text" name="eft_account_name" id="eftAccountNameInput" placeholder="e.g., Akullo Morrine" style="margin:0; padding:7px 10px; font-size:12.5px;">
        </div>
        <div>
          <label style="font-size:12px; color:#ffb703; font-weight:700;">3. Account Number *</label>
          <input type="text" name="eft_account_number" id="eftAccountNumberInput" placeholder="e.g., 1210000206626" style="margin:0; padding:7px 10px; font-size:12.5px;">
        </div>
      </div>
    </div><div id="ckPaypalPanel" style="display:none; background:#0b1310; border:1px solid #a78bfa; border-radius:8px; padding:11px; margin:10px 0; font-size:12.5px;">PayPal / SWIFT Merchant: <strong>billing@pearldiscoverytourism.ug</strong> / <code>payments@pearltrails.ug</code></div><div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px; margin-top:8px;"><div><label><strong>3. Transaction Reference / ID</strong> (Leave blank to auto-generate)</label><input type="text" name="transaction_ref" autocomplete="off" readonly onfocus="this.removeAttribute('readonly')" placeholder="Auto-generates PDTU-XXXX-TX00001-BK<?= str_pad((string)$bookingId, 5, '0', STR_PAD_LEFT) ?> if blank" style="margin:0;"></div><div><label><strong>4. Upload Screenshot / Bank Receipt</strong> (JPG, PNG, WEBP, PDF)</label><input type="file" name="payment_proof" accept=".jpg,.jpeg,.png,.webp,.pdf" style="margin:0; padding:7px 10px; background:#0b1310; border:1px solid #1e332b; border-radius:8px; color:#f0fdf4;"></div></div><div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; width:100%; margin-top:16px;">
      <button type="button" id="ckLaunchMomoBtn" onclick="launchCheckoutMomoPrompt()" class="btn" style="width:100%; height:46px; margin:0; padding:6px 10px; font-size:13px; font-weight:800; background:#ffb703; color:#0b1310; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">&#128241; Proceed to Mobile Money Prompt &rarr;</button>
      <button type="submit" id="ckConfirmSubmitBtn" name="submit_payment" class="btn" style="width:100%; height:46px; margin:0; padding:6px 10px; font-size:13px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">&#10003; Confirm &amp; Submit Payment</button>
      <a href="index.php" class="btn btn-edit" style="width:100%; height:46px; margin:0; padding:6px 10px; font-size:13px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center; text-decoration:none; box-sizing:border-box;">&larr; Back to Packages</a>
    </div>
</form></div>
<?php else: ?>
        <div class="card" style="background:#13201b; border:1px solid #00f59b; border-radius:12px; padding:20px; text-align:center;">
            <h3 style="color:#00f59b; margin-top:0;">Booking Fully Paid / Submitted</h3>
            <p style="color:var(--text-muted);">Your safari reservation is settled. You can print your official QR boarding pass below.</p>
            <a href="voucher.php?booking_id=<?= $bookingId ?>" class="btn">Open QR Boarding E-Ticket</a>
        </div>
    <?php endif; ?>
</div>

<script>
function toggleCustomEftBank() { var s = document.getElementById("eftBankSelect"), c = document.getElementById("eftBankCustomInput"); if (s && c) { c.style.display = (s.value === "__OTHER__") ? "block" : "none"; if (s.value === "__OTHER__") c.focus(); } }
function toggleCustomAmount() {
    const sel = document.getElementById('paymentOptionSelect').value;
    document.getElementById('customAmountBox').style.display = (sel === 'custom') ? 'block' : 'none';
}
function getSelectedPayUsd() {
    const optSel = document.getElementById('paymentOptionSelect');
    if (!optSel) return <?= (float)$balanceDueUsd ?>;
    if (optSel.value === 'custom') {
        const cVal = parseFloat(document.getElementById('customAmountUsdInput')?.value || '0');
        return Math.min(<?= (float)$balanceDueUsd ?>, Math.max(0, isNaN(cVal) ? 0 : cVal));
    }
    const selOpt = optSel.options[optSel.selectedIndex];
    return parseFloat(selOpt?.getAttribute('data-usd') || '0');
}
function updateLiveCheckoutAmount() {
    const usd = getSelectedPayUsd();
    const ugx = Math.round(usd * 3720);
    const badge = document.getElementById('ckLiveAmountBadge');
    if (badge) badge.textContent = 'USD ' + usd.toFixed(2) + ' (UGX ' + ugx.toLocaleString() + ')';
}
function enforceCheckoutButtonMutualLock() {
    var dd = document.getElementById('checkoutMethodDropdown');
    var momoBtn = document.getElementById('ckLaunchMomoBtn');
    var subBtn  = document.getElementById('ckConfirmSubmitBtn');
    if (!dd || !momoBtn || !subBtn) return;
    var val = String(dd.value || '').toLowerCase();
    var isMomo = (val.indexOf('mobile money') !== -1 || val.indexOf('airtel money') !== -1);

    if (isMomo) {
        // Mobile Money active -> Activate MoMo Prompt button, DEACTIVATE Confirm & Submit button
        momoBtn.disabled = false;
        momoBtn.style.opacity = '1';
        momoBtn.style.pointerEvents = 'auto';
        momoBtn.style.cursor = 'pointer';
        momoBtn.title = 'Launch MTN MoMo / Airtel Money Prompt';

        subBtn.disabled = true;
        subBtn.style.opacity = '0.32';
        subBtn.style.pointerEvents = 'none';
        subBtn.style.cursor = 'not-allowed';
        subBtn.title = 'Deactivated for Mobile Money — click Proceed to Mobile Money Prompt instead';
    } else {
        // Other Payment Method (Visa/Card, Bank EFT, PayPal) -> DEACTIVATE MoMo Prompt button, Activate Confirm & Submit button
        momoBtn.disabled = true;
        momoBtn.style.opacity = '0.32';
        momoBtn.style.pointerEvents = 'none';
        momoBtn.style.cursor = 'not-allowed';
        momoBtn.title = 'Deactivated for Card / Bank EFT / PayPal — use Confirm & Submit Payment';

        subBtn.disabled = false;
        subBtn.style.opacity = '1';
        subBtn.style.pointerEvents = 'auto';
        subBtn.style.cursor = 'pointer';
        subBtn.title = 'Submit verified Card / Bank EFT / PayPal payment';
    }
}
document.addEventListener('DOMContentLoaded', enforceCheckoutButtonMutualLock);
function pickCheckoutMethod(val) {
    const dd = document.getElementById('checkoutMethodDropdown');
    if (dd) { dd.value = val; switchCheckoutMethodPanels(); }
}
function switchCheckoutMethodPanels() {
    enforceCheckoutButtonMutualLock();
    const dd = document.getElementById('checkoutMethodDropdown');
    if (!dd) return;
    const v = dd.value || '';
    document.getElementById('ckMomoPanel').style.display   = (v.indexOf('Mobile Money') !== -1 || v.indexOf('Airtel') !== -1) ? 'block' : 'none';
    document.getElementById('ckCardPanel').style.display   = (v.indexOf('Visa') !== -1) ? 'block' : 'none';
    document.getElementById('ckBankPanel').style.display   = (v.indexOf('Bank') !== -1) ? 'block' : 'none';
    document.getElementById('ckPaypalPanel').style.display = (v.indexOf('PayPal') !== -1) ? 'block' : 'none';
}
function launchCheckoutMomoPrompt() {
    const bId = <?= (int)$bookingId ?>;
    const usd = getSelectedPayUsd();
    const ugx = Math.round(usd * 3720);
    const reason = <?= json_encode($pkgReason ?? ("Booking #" . $bookingId)) ?>;
    if (typeof window.openMobileMoneyModal === 'function') {
        window.openMobileMoneyModal(bId, ugx, reason);
    }
}
</script>

<?php include 'footer.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const bId = <?= (int)($bookingId ?? $_GET['booking_id'] ?? 0) ?>;
    document.querySelectorAll('select').forEach(function (sel) {
        sel.addEventListener('change', function () {
            const val = (this.value || '').toLowerCase();
            if ((val.includes('momo') || val.includes('airtel') || val.includes('mobile money')) && typeof window.openMobileMoneyModal === 'function') {
                window.openMobileMoneyModal(bId);
            }
        });
    });
});
</script>
</body>
</html>