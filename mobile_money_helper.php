<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/currency_helper.php';

function ensureMobileMoneyTable(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS mobile_money_transactions (
            momo_tx_id INT AUTO_INCREMENT PRIMARY KEY,
            booking_id INT NOT NULL,
            booking_number VARCHAR(40) NOT NULL,
            user_id INT NOT NULL,
            provider VARCHAR(40) NOT NULL DEFAULT 'MTN MoMo Uganda',
            msisdn VARCHAR(30) NOT NULL,
            amount_ugx DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            amount_usd DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            webhook_ref VARCHAR(80) NOT NULL,
            provider_tx_ref VARCHAR(80) NULL,
            tx_status ENUM('Initiated','Successful','Failed','Cancelled','Terminated') NOT NULL DEFAULT 'Initiated',
            status_reason VARCHAR(255) NOT NULL,
            webhook_payload TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

ensureMobileMoneyTable($pdo);

// Handle AJAX API calls from the "Pay with Mobile Money" popup
if (isset($_GET['momo_api'])) {
    header('Content-Type: application/json; charset=utf-8');

    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'Please login first to use Mobile Money payment.']);
        exit;
    }

    $userId  = (int)$_SESSION['user_id'];
    $isAdmin = (($_SESSION['role'] ?? '') === 'admin');
    $action  = $_GET['momo_api'];

    // A. Load user's bookings + recent Mobile Money audit log
    if ($action === 'load_context') {
        $prefillBookingId = (int)($_GET['booking_id'] ?? 0);

        if ($isAdmin) {
            $bStmt = $pdo->query("
                SELECT b.booking_id, b.total_cost, b.status, b.travel_date, t.title, u.full_name, u.mobile_contact,
                       COALESCE((SELECT SUM(p.amount_paid_usd) FROM payments p WHERE p.booking_id = b.booking_id AND p.payment_status != 'Rejected'), 0) AS paid_usd
                FROM bookings b
                JOIN tour_packages t ON b.package_id = t.package_id
                JOIN users u ON b.user_id = u.user_id
                WHERE b.status != 'Cancelled'
                ORDER BY b.booking_id DESC
                LIMIT 30
            ");
        } else {
            $bStmt = $pdo->prepare("
                SELECT b.booking_id, b.total_cost, b.status, b.travel_date, t.title, u.full_name, u.mobile_contact,
                       COALESCE((SELECT SUM(p.amount_paid_usd) FROM payments p WHERE p.booking_id = b.booking_id AND p.payment_status != 'Rejected'), 0) AS paid_usd
                FROM bookings b
                JOIN tour_packages t ON b.package_id = t.package_id
                JOIN users u ON b.user_id = u.user_id
                WHERE b.user_id = ? AND b.status != 'Cancelled'
                ORDER BY b.booking_id DESC
            ");
            $bStmt->execute([$userId]);
        }

        $bookings = [];
        foreach ($bStmt->fetchAll() as $row) {
            $balUsd = max(0, (float)$row['total_cost'] - (float)$row['paid_usd']);
            $ugxRate = (float)($exchangeRates['UGX'] ?? 3700);
            $bookings[] = [
                'booking_id'     => (int)$row['booking_id'],
                'booking_number' => 'PTU-BK-' . str_pad((string)$row['booking_id'], 5, '0', STR_PAD_LEFT),
                'title'          => $row['title'],
                'customer_name'  => $row['full_name'],
                'phone'          => $row['mobile_contact'] ?? '',
                'travel_date'    => $row['travel_date'],
                'status'         => $row['status'],
                'total_usd'      => round((float)$row['total_cost'], 2),
                'balance_usd'    => round($balUsd, 2),
                'balance_ugx'    => round($balUsd * $ugxRate, 0)
            ];
        }

        if ($isAdmin) {
            $logStmt = $pdo->query("SELECT m.*, u.full_name FROM mobile_money_transactions m LEFT JOIN users u ON m.user_id = u.user_id ORDER BY m.momo_tx_id DESC LIMIT 25");
        } else {
            $logStmt = $pdo->prepare("SELECT m.*, u.full_name FROM mobile_money_transactions m LEFT JOIN users u ON m.user_id = u.user_id WHERE m.user_id = ? ORDER BY m.momo_tx_id DESC LIMIT 15");
            $logStmt->execute([$userId]);
        }

        echo json_encode([
            'status'             => 'ok',
            'ugx_rate'           => (float)($exchangeRates['UGX'] ?? 3700),
            'prefill_booking_id' => $prefillBookingId,
            'bookings'           => $bookings,
            'logs'               => $logStmt->fetchAll()
        ]);
        exit;
    }

    // B. Initialize Webhook & Process PIN Authorization or User Cancellation/Termination
    if ($action === 'process' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data       = json_decode(file_get_contents('php://input'), true) ?: [];
        $bookingId  = (int)($data['booking_id'] ?? 0);
        $msisdn     = preg_replace('/\s+/', '', trim((string)($data['msisdn'] ?? '')));
        $amountUgx  = (float)($data['amount_ugx'] ?? 0);
        $pin        = trim((string)($data['pin'] ?? ''));
        $outcomeReq = trim((string)($data['outcome'] ?? 'authorize')); // authorize | cancel | terminate

        $bkNum = 'PTU-BK-' . str_pad((string)$bookingId, 5, '0', STR_PAD_LEFT);
        $ugxRate = max(1, (float)($exchangeRates['UGX'] ?? 3700));
        $amountUsd = round($amountUgx / $ugxRate, 2);

        // Detect Uganda Mobile Money Operator from prefix
        $digits = preg_replace('/^\+?256/', '0', $msisdn);
        $provider = 'MTN MoMo Uganda';
        if (preg_match('/^0(70|74|75)/', $digits)) {
            $provider = 'Airtel Money Uganda';
        } elseif (preg_match('/^0(76|77|78|39)/', $digits)) {
            $provider = 'MTN MoMo Uganda';
        }

        $webhookRef = 'WHK-' . strtoupper(substr(md5(uniqid((string)$bookingId, true)), 0, 10));
        $providerRef = 'MOMO-' . date('YmdHis') . '-' . rand(100, 999);
        $webhookPayload = json_encode([
            'event'          => 'collection.requesttopay',
            'webhook_ref'    => $webhookRef,
            'provider'       => $provider,
            'booking_id'     => $bookingId,
            'booking_number' => $bkNum,
            'msisdn'         => $msisdn,
            'amount_ugx'     => $amountUgx,
            'currency'       => 'UGX',
            'timestamp'      => date('c')
        ]);

        // Determine Transaction Outcome & Clear Technical/User Reason
        $finalStatus = 'Failed';
        $reason = '';

        if ($outcomeReq === 'cancel') {
            $finalStatus = 'Cancelled';
            $reason = 'Cancelled by payer before PIN authorization prompt was completed.';
        } elseif ($outcomeReq === 'terminate') {
            $finalStatus = 'Terminated';
            $reason = 'Session terminated due to USSD/STK Push timeout or gateway connection drop (Code: USSD_TIMEOUT_408).';
        } elseif ($bookingId <= 0) {
            $finalStatus = 'Failed';
            $reason = 'Missing or invalid Booking ID reference in collection payload (Code: ERR_INVALID_BOOKING).';
        } elseif (!preg_match('/^(0|\+?256)(70|74|75|76|77|78|39)\d{7}$/', $msisdn)) {
            $finalStatus = 'Failed';
            $reason = "Invalid Uganda Mobile Money subscriber number '$msisdn' (Code: MSISDN_FORMAT_400).";
        } elseif ($amountUgx < 500) {
            $finalStatus = 'Failed';
            $reason = 'Transaction amount below minimum Mobile Money threshold of UGX 500 (Code: MIN_AMOUNT_422).';
        } elseif (!preg_match('/^\d{4,5}$/', $pin)) {
            $finalStatus = 'Failed';
            $reason = 'Invalid Mobile Money PIN format — subscriber entered non-numeric or incomplete PIN (Code: AUTH_PIN_INVALID).';
        } elseif ($pin === '0000' || $pin === '00000') {
            $finalStatus = 'Failed';
            $reason = 'Subscriber Mobile Money wallet declined transaction: Insufficient funds or wrong PIN (Code: WALLET_DECLINED_402).';
        } else {
            $finalStatus = 'Successful';
            $reason = "Authorized via $provider STK Push ($msisdn) — Ref: $providerRef.";
        }

        // 1. Always log the audit record in mobile_money_transactions (Successful, Failed, Cancelled, or Terminated)
        $insLog = $pdo->prepare("
            INSERT INTO mobile_money_transactions
            (booking_id, booking_number, user_id, provider, msisdn, amount_ugx, amount_usd, webhook_ref, provider_tx_ref, tx_status, status_reason, webhook_payload)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insLog->execute([
            $bookingId, $bkNum, $userId, $provider, $msisdn ?: 'N/A', $amountUgx, $amountUsd,
            $webhookRef, $providerRef, $finalStatus, $reason, $webhookPayload
        ]);

        // 2. If Successful, post into `payments`, mark booking Confirmed, and alert Admin
        if ($finalStatus === 'Successful' && $bookingId > 0) {
            $companyDest = ($provider === 'Airtel Money Uganda')
                ? 'Airtel Money Merchant (+256 752 845 910 - Pearl Discovery & Tourism Uganda)'
                : 'MTN MoMo Merchant (+256 772 845 910 - Pearl Discovery & Tourism Uganda)';
            $amtFormatted = 'UGX ' . number_format($amountUgx, 0);

            $insPay = $pdo->prepare("
                INSERT INTO payments
            $insPay = $pdo->prepare("
                INSERT INTO payments
                (booking_id, user_id, payment_method, company_destination_account, payer_account_or_phone, transaction_reference, amount_paid_usd, amount_in_currency, payment_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Verified & Paid')
            ");
            $insPay->execute([
                $bookingId, $userId, $provider, $companyDest, $msisdn, $providerRef, $amountUsd, $amtFormatted
            ]);

            $updBook = $pdo->prepare("UPDATE bookings SET status = 'Confirmed' WHERE booking_id = ?");
            $updBook->execute([$bookingId]);

            if (function_exists('triggerAdminAlert')) {
                triggerAdminAlert(
                    $pdo,
                    'MOMO_PAYMENT_SUCCESS',
                    'INFO',
                    "Mobile Money Payment Received ($bkNum)",
                    "$provider payment of $amtFormatted ($" . number_format($amountUsd, 2) . ") from $msisdn verified via webhook $webhookRef.",
                    'Mobile Money Webhook'
                );
            }
        } elseif ($finalStatus !== 'Successful' && function_exists('triggerAdminAlert')) {
            triggerAdminAlert(
                $pdo,
                'MOMO_PAYMENT_' . strtoupper($finalStatus),
                'WARNING',
                "Mobile Money Transaction $finalStatus ($bkNum)",
                "$provider ($msisdn) — $reason",
                'Mobile Money Webhook'
            );
        }

        echo json_encode([
            'status'          => strtolower($finalStatus),
            'tx_status'       => $finalStatus,
            'provider'        => $provider,
            'booking_number'  => $bkNum,
            'webhook_ref'     => $webhookRef,
            'provider_tx_ref' => $providerRef,
            'message'         => $reason
        ]);
        exit;
    }
}