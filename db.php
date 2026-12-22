<?php
if (!function_exists('normalizeUgDateToIso')) {
    function normalizeUgDateToIso(string $raw): string {
        $s = trim($raw);
        if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $s, $m)) {
            $d = str_pad($m[1], 2, '0', STR_PAD_LEFT);
            $mo = str_pad($m[2], 2, '0', STR_PAD_LEFT);
            $y = $m[3];
            return checkdate((int)$mo, (int)$d, (int)$y) ? "$y-$mo-$d" : '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : '';
        }
        return '';
    }
}
if (!function_exists('ensurePdtuPaymentTrackingSchema')) {
    function ensurePdtuPaymentTrackingSchema(PDO $pdo): void {
        try {
            $pdo->exec("ALTER TABLE payments ADD COLUMN transaction_status VARCHAR(80) NULL AFTER payment_status");
        } catch (Throwable $e) {}
    }
}

if (!function_exists('generatePdtuTransactionRef')) {
    function generatePdtuTransactionRef(PDO $pdo, int $bookingId): string {
        ensurePdtuPaymentTrackingSchema($pdo);
        $nextTx = 1;
        try {
            $nextTx = (int)$pdo->query("SELECT COALESCE(MAX(payment_id), 0) + 1 FROM payments")->fetchColumn();
        } catch (Throwable $e) {}
        for ($i = 0; $i < 10; $i++) {
            $rand4 = random_int(1000, 9999);
            $ref = sprintf('PDTU-%04d-TX%05d-BK%05d', $rand4, $nextTx, max(0, $bookingId));
            $chk = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE transaction_ref = ? OR transaction_reference = ?");
            $chk->execute([$ref, $ref]);
            if ((int)$chk->fetchColumn() === 0) {
                return $ref;
            }
        }
        return sprintf('PDTU-%04d-TX%05d-BK%05d', random_int(1000, 9999), $nextTx, max(0, $bookingId));
    }
}

if (!function_exists('computeBookingTransactionStatus')) {
    function computeBookingTransactionStatus(PDO $pdo, int $bookingId, float $newAmountUsd): string {
        ensurePdtuPaymentTrackingSchema($pdo);
        $bStmt = $pdo->prepare("SELECT total_cost FROM bookings WHERE booking_id = ?");
        $bStmt->execute([$bookingId]);
        $totalCost = (float)($bStmt->fetchColumn() ?: 0);

        $pStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(amount_paid_usd), 0) AS paid FROM payments WHERE booking_id = ? AND payment_status != 'Rejected'");
        $pStmt->execute([$bookingId]);
        $row = $pStmt->fetch(PDO::FETCH_ASSOC) ?: ['cnt' => 0, 'paid' => 0];

        $priorCount = (int)($row['cnt'] ?? 0);
        $priorPaid  = (float)($row['paid'] ?? 0);
        $cumPaid    = round($priorPaid + $newAmountUsd, 2);
        $installNum = $priorCount + 1;

        $ordinals = [1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th', 5 => '5th', 6 => '6th', 7 => '7th', 8 => '8th', 9 => '9th', 10 => '10th'];
        $ordLabel = $ordinals[$installNum] ?? ($installNum . 'th');

        if ($priorCount === 0 && $totalCost > 0 && $cumPaid >= ($totalCost - 0.01)) {
            return 'Paid Full amount';
        }
        if ($totalCost > 0 && $cumPaid >= ($totalCost - 0.01)) {
            return "Fully settled ($ordLabel Installment)";
        }
        return "$ordLabel Installment";
    }
}
if (!function_exists('formatUgDateTime')) {
    function formatUgDateTime($val): string {
        $raw = trim((string)($val ?? ''));
        if ($raw === '' || $raw === '0000-00-00' || $raw === '0000-00-00 00:00:00') return 'N/A';
        try {
            $hqTz  = new DateTimeZone('Africa/Kampala');
            // MySQL CURRENT_TIMESTAMP on cloud DBs is stored in UTC (+00:00); convert to Company HQ (Africa/Kampala EAT)
            $utcDt = new DateTimeImmutable($raw, new DateTimeZone('UTC'));
            $hqDt  = $utcDt->setTimezone($hqTz);
            $isoZ  = $utcDt->format('Y-m-d\TH:i:s\Z');
            return '<span class="pt-harmonized-ts" data-utc="' . htmlspecialchars($isoZ, ENT_QUOTES, 'UTF-8') . '">' . $hqDt->format('d/m/Y H:i:s') . ' EAT</span>';
        } catch (Throwable $e) {
            $ts = strtotime($raw);
            return $ts !== false ? date('d/m/Y H:i:s', $ts) . ' EAT' : $raw;
        }
    }
}date_default_timezone_set('Africa/Kampala');
if (!function_exists('formatUgDate')) {
    function formatUgDate($val, bool $withTime = false): string {
        $raw = trim((string)($val ?? ''));
        if ($raw === '' || $raw === '0000-00-00' || $raw === '0000-00-00 00:00:00') return $raw;
        $ts = strtotime($raw);
        if ($ts === false) return $raw;
        $hasTime = $withTime || (strlen($raw) > 10 && strpos($raw, ':') !== false);
        return date($hasTime ? 'd/m/Y H:i' : 'd/m/Y', $ts);
    }
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host    = getenv('MYSQLHOST') ?: 'localhost';
$port    = getenv('MYSQLPORT') ?: '3306';
$dbname  = getenv('MYSQLDATABASE') ?: 'pearl_trails_db';
$user    = getenv('MYSQLUSER') ?: 'root';
$pass    = getenv('MYSQLPASSWORD') !== false ? getenv('MYSQLPASSWORD') : '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_PERSISTENT => true,
        PDO::ATTR_TIMEOUT => 5,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);

    try { $pdo->exec("SET time_zone = '+00:00'"); } catch (Throwable $eTz) {}
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

if (file_exists(__DIR__ . '/alerts_helper.php')) {
    require_once __DIR__ . '/alerts_helper.php';
}

$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

// 1. Trigger First-Time Visitor Alert Once Per Session
if (
    !in_array($currentScript, ['alerts_helper.php', 'chat_api.php', 'api.php', 'payment_webhook.php'], true)
    && empty($_SESSION['visitor_alert_sent'])
    && function_exists('triggerAdminAlert')
) {
    triggerAdminAlert(
        $pdo,
        'NEW_VISITOR',
        'INFO',
        '👀 New Visitor on Web App',
        "A new visitor ($ip) opened $currentScript.",
        'Web Browser'
    );
    $_SESSION['visitor_alert_sent'] = true;
}

// 2. Automatic Page Visit / View Logger
$lastLoggedKey = 'last_visit_' . $currentScript;
if (
    !in_array($currentScript, ['alerts_helper.php', 'chat_api.php', 'api.php', 'payment_webhook.php'], true)
    && (!isset($_SESSION[$lastLoggedKey]) || (time() - $_SESSION[$lastLoggedKey]) > 60)
) {
    try {
        $logStmt = $pdo->prepare("INSERT INTO system_logs (event_type, user_id, page_visited, ip_address) VALUES ('PAGE_VIEW', ?, ?, ?)");
        $logStmt->execute([
            $_SESSION['user_id'] ?? null,
            $currentScript,
            $ip
        ]);
        $_SESSION[$lastLoggedKey] = time();
    } catch (Exception $e) {
        // Ignore logging failure if table is not yet imported
    }
}

require_once __DIR__ . '/rbac_helper.php';
if (isset($pdo) && $pdo instanceof PDO) {
    $bootLock = sys_get_temp_dir() . '/pt_schema_booted_' . md5(__DIR__) . '.lock';
    if (!file_exists($bootLock)) {
        ensureRbacAndMailSchema($pdo);
        ensureHighConcurrencyIndexes($pdo);
        @file_put_contents($bootLock, (string)time());
    }
    syncCurrentUserSessionRights($pdo);
}

if (!function_exists('logSystemActivityEvent')) {
    function logSystemActivityEvent(PDO $pdo, string $eventType, ?int $userId = null, string $details = ''): void {
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS system_logs (
                    log_id INT AUTO_INCREMENT PRIMARY KEY,
                    event_type VARCHAR(40) NOT NULL,
                    user_id INT NULL,
                    ip_address VARCHAR(64) NULL,
                    details VARCHAR(255) NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $ip = substr((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''), 0, 60);
            $stmt = $pdo->prepare("INSERT INTO system_logs (event_type, user_id, ip_address, details) VALUES (?, ?, ?, ?)");
            $stmt->execute([$eventType, $userId, $ip, substr($details, 0, 250)]);
        } catch (Throwable $e) {}
    }
}
if (isset($pdo) && $pdo instanceof PDO && php_sapi_name() !== 'cli') {
    $curScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    if (!in_array($curScript, ['mobile_money_helper.php', 'payment_webhook.php'], true)) {
        logSystemActivityEvent($pdo, 'PAGE_VISIT', isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null, $curScript);
    }
}
