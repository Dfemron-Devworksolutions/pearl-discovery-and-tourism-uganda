<?php
if (!function_exists('formatUgDateTime')) {
    function formatUgDateTime($val): string {
        $raw = trim((string)($val ?? ''));
        if ($raw === '' || $raw === '0000-00-00' || $raw === '0000-00-00 00:00:00') return 'N/A';
        $ts = strtotime($raw);
        if ($ts === false) return $raw;
        return date('d/m/Y H:i:s', $ts);
    }
}
date_default_timezone_set('Africa/Kampala');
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
