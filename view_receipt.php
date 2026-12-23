<?php
require 'db.php';
require_once 'currency_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$uploadNotice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_reupload_proof']) && ($_SESSION['role'] ?? '') === 'admin') {
    $targetPayId = (int)($_POST['payment_id'] ?? 0);
    if ($targetPayId > 0 && !empty($_FILES['replacement_proof']['tmp_name']) && is_uploaded_file($_FILES['replacement_proof']['tmp_name'])) {
        try {
            $pdo->exec("ALTER TABLE payments ADD COLUMN proof_blob LONGBLOB NULL");
        } catch (Throwable $e1) {}
        try {
            $pdo->exec("ALTER TABLE payments ADD COLUMN proof_mime VARCHAR(80) NULL");
        } catch (Throwable $e2) {}

        $tmp  = $_FILES['replacement_proof']['tmp_name'];
        $orig = basename((string)$_FILES['replacement_proof']['name']);
        $ext  = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];

        if (in_array($ext, $allowedExt, true)) {
            $bytes = @file_get_contents($tmp);
            $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf'];
            $mime = $mimeMap[$ext] ?? 'application/octet-stream';

            if (!is_dir(__DIR__ . '/uploads')) { @mkdir(__DIR__ . '/uploads', 0755, true); }
            $relPath = 'uploads/proof_reattached_' . $targetPayId . '_' . time() . '.' . $ext;
            @move_uploaded_file($tmp, __DIR__ . '/' . $relPath);

            $upd = $pdo->prepare("UPDATE payments SET proof_file = ?, proof_blob = ?, proof_mime = ? WHERE payment_id = ? LIMIT 1");
            $upd->execute([$relPath, $bytes, $mime, $targetPayId]);

            header("Location: view_receipt.php?payment_id=" . $targetPayId);
            exit;
        } else {
            $uploadNotice = "Unsupported file format. Please upload JPG, PNG, WEBP, GIF, or PDF.";
        }
    } else {
        $uploadNotice = "Please choose a valid receipt file before clicking Attach.";
    }
}
$payId = (int)($_GET['payment_id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT p.*, u.full_name, u.email, t.title AS package_title, b.total_cost
    FROM payments p
    JOIN users u ON p.user_id = u.user_id
    JOIN bookings b ON p.booking_id = b.booking_id
    JOIN tour_packages t ON b.package_id = t.package_id
    WHERE p.payment_id = ? LIMIT 1
");
$stmt->execute([$payId]);
$pay = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pay) {
    http_response_code(404);
    echo "Payment record not found.";
    exit;
}

// 1. Stream persistent binary receipt from MySQL if available
if (!empty($pay['proof_blob'])) {
    $mime = !empty($pay['proof_mime']) ? $pay['proof_mime'] : 'image/jpeg';
    header("Content-Type: " . $mime);
    header("Content-Disposition: inline; filename=\"receipt_" . $payId . "\"");
    echo $pay['proof_blob'];
    exit;
}

// 2. Stream from local uploads/ disk if still present
$diskPath = !empty($pay['proof_file']) ? (__DIR__ . '/' . ltrim($pay['proof_file'], '/\\')) : '';
if ($diskPath !== '' && is_file($diskPath)) {
    $ext = strtolower(pathinfo($diskPath, PATHINFO_EXTENSION));
    $map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf'];
    header("Content-Type: " . ($map[$ext] ?? 'application/octet-stream'));
    readfile($diskPath);
    exit;
}

// 3. Graceful Official Electronic Payment Verification Slip when legacy ephemeral file was rotated on deploy
$txRef = trim((string)($pay['transaction_reference'] ?: ($pay['transaction_ref'] ?? 'N/A')));
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>Payment Verification Slip #<?= $payId ?> - Pearl Discovery and Tourism Uganda</title>
    <style>
        body { font-family: Arial, sans-serif; background: #0b1310; color: #f0fdf4; padding: 24px; }
        .slip { max-width: 680px; margin: 0 auto; background: #13201b; border: 2px solid #00f59b; border-radius: 12px; padding: 24px; }
        h2 { margin: 0 0 6px; color: #00f59b; }
        .note { background: rgba(255,183,3,0.12); border: 1px solid #ffb703; color: #fde68a; padding: 10px 12px; border-radius: 8px; font-size: 13px; margin: 14px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        td { padding: 9px 10px; border: 1px solid #1e332b; font-size: 13.5px; }
        td.lbl { color: #ffb703; font-weight: bold; width: 42%; background: #0f1a15; }
        .btn { display: inline-block; margin-top: 16px; background: #00f59b; color: #06110d; padding: 9px 16px; border-radius: 8px; font-weight: bold; text-decoration: none; border: none; cursor: pointer; }
        .btn-close-x { background:#dc2626; border:1.5px solid #fca5a5; color:#ffffff; width:34px; height:34px; padding:0; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; font-size:15px; font-weight:800; line-height:1; cursor:pointer; flex-shrink:0; transition:all 0.18s ease; }
        .btn-close-x:hover { background:#ef4444; border-color:#ffffff; box-shadow:0 0 14px rgba(239,68,68,0.75); transform:scale(1.08); }
        .btn-close-x:active { transform:scale(0.95); }
        @media print { body { background: #fff; color: #000; } .slip { border-color: #14532d; background: #fff; } td.lbl { background: #ecfdf5; color: #14532d; } .no-print { display: none; } }
    </style>
</head>
<body>
<div class="slip">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px;">
        <div>
            <h2>PEARL DISCOVERY AND TOURISM UGANDA</h2>
    <div style="color:#ffb703; font-size:13px; font-weight:bold;">Official Electronic Payment Verification Slip &bull; Receipt #<?= $payId ?></div>
        </div>
        <button type="button" onclick="if(window.opener){window.close();}else if(history.length>1){history.back();}else{window.location.href='admin_dashboard.php';}" class="no-print btn-close-x" title="Close Slip">X</button>
    </div>
    <div class="note">
        <strong>Archive Notice:</strong> The uploaded image file (<code><?= htmlspecialchars((string)($pay['proof_file'] ?? '')) ?></code>) was rotated during a prior server container deployment. All newly uploaded receipts are permanently archived in the database, and the verified transaction metadata below is intact for reconciliation:
    <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
        <?php if (!empty($uploadNotice)): ?><div style="color:#ff4d6d; font-weight:bold; margin-top:8px;"><?= htmlspecialchars($uploadNotice) ?></div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data" class="no-print" style="margin-top:10px; padding-top:10px; border-top:1px dashed rgba(255,183,3,0.45); display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
            <input type="hidden" name="payment_id" value="<?= $payId ?>">
            <input type="file" name="replacement_proof" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf" required style="flex:1; min-width:210px; background:#0b1310; color:#f0fdf4; border:1px solid #00f59b; border-radius:6px; padding:6px 8px; font-size:12.5px;">
            <button type="submit" name="admin_reupload_proof" class="btn" style="margin:0; padding:8px 14px; font-size:12.5px;">&#128206; Attach Replacement Receipt</button>
        </form>
    <?php endif; ?>

    </div>
    <table>
        <tr><td class="lbl">Booking ID</td><td><strong>#<?= (int)$pay['booking_id'] ?></strong> (<?= htmlspecialchars($pay['package_title']) ?>)</td></tr>
        <tr><td class="lbl">Payment Receipt ID</td><td>#<?= $payId ?></td></tr>
        <tr><td class="lbl">Tourist Name &amp; Email</td><td><?= htmlspecialchars($pay['full_name']) ?> (<?= htmlspecialchars($pay['email']) ?>)</td></tr>
        <tr><td class="lbl">Transaction Reference</td><td><strong style="color:#00f59b;"><?= htmlspecialchars($txRef) ?></strong></td></tr>
        <tr><td class="lbl">Payment Channel</td><td><?= htmlspecialchars($pay['payment_method']) ?></td></tr>
        <tr><td class="lbl">Sender Account / Phone</td><td><?= htmlspecialchars($pay['payer_account_or_phone'] ?? 'Client Direct') ?></td></tr>
        <tr><td class="lbl">Company Destination A/C</td><td><?= htmlspecialchars($pay['company_destination_account']) ?></td></tr>
        <tr><td class="lbl">Amount Paid</td><td><strong><?= htmlspecialchars($pay['amount_in_currency'] ?: formatMoney((float)$pay['amount_paid_usd'])) ?></strong> (USD $<?= number_format((float)$pay['amount_paid_usd'], 2) ?>)</td></tr>
        <tr><td class="lbl">Submitted Timestamp</td><td><?= formatUgDateTime($pay['paid_at'] ?? '') ?></td></tr>
        <tr><td class="lbl">Current Verification Status</td><td><strong><?= htmlspecialchars($pay['payment_status']) ?></strong></td></tr>
    </table>
    <button class="btn no-print" onclick="window.print()">&#128424; Print Verification Slip</button>
</div>
</body>
</html>