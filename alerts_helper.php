<?php
// 1. Reusable Function: Trigger a Real-Time Admin Alert
function triggerAdminAlert(
    PDO $pdo,
    string $type,
    string $severity,
    string $title,
    string $message,
    string $channel = 'Web App',
    ?float $lat = null,
    ?float $lng = null,
    ?float $alt = null,
    string $medium = 'Ground',
    ?int $rttMs = null
): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO admin_alerts
            (alert_type, severity, title, message, source_channel, latitude, longitude, altitude_m, terrain_medium, network_rtt_ms, is_read)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
        ");
        $stmt->execute([$type, $severity, $title, $message, $channel, $lat, $lng, $alt, $medium, $rttMs]);
    } catch (PDOException $e) {
        // Fallback if optional telemetry columns are not yet present
        try {
            $fallback = $pdo->prepare("INSERT INTO admin_alerts (alert_type, severity, title, message, is_read) VALUES (?, ?, ?, ?, 0)");
            $fallback->execute([$type, $severity, $title, "[$channel] $message"]);
        } catch (PDOException $ignored) {}
    }
}

// 2. Automated Violent & Abusive Language Scanner
function checkAndAlertAbusiveLanguage(PDO $pdo, string $text, string $contextLabel = 'User Input', ?int $userId = null): bool {
    $badPatterns = [
        'kill', 'murder', 'bomb', 'attack', 'shoot', 'terror', 'threat', 'stab',
        'idiot', 'stupid', 'bastard', 'fuck', 'shit', 'bitch', 'hater', 'motherfuck',
        'asshole', 'scam', 'fraud', 'thief'
    ];

    $lowerText = strtolower($text);
    $matchedWords = [];

    foreach ($badPatterns as $word) {
        if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $lowerText)) {
            $matchedWords[] = $word;
        }
    }

    if (!empty($matchedWords)) {
        $flaggedList = implode(', ', array_unique($matchedWords));
        $userInfo = $userId ? "User ID #$userId" : "Guest Visitor";
        $alertMsg = "$userInfo used restricted/abusive language ($flaggedList) in $contextLabel: \"" . mb_substr($text, 0, 140) . "\"";

        triggerAdminAlert(
            $pdo,
            'ABUSE_DETECTED',
            'DANGER',
            '🚨 Violent / Abusive Language Detected!',
            $alertMsg,
            $contextLabel
        );

        if ($userId) {
            try {
                $flagStmt = $pdo->prepare("UPDATE users SET account_status = 'Flagged', flag_reason = ? WHERE user_id = ? AND role != 'admin'");
                $flagStmt->execute(["Auto-flagged for abusive language ($flaggedList) in $contextLabel", $userId]);
            } catch (PDOException $e) {}
        }
        return true;
    }
    return false;
}

// 3. Classify User Geographic Medium (Ground, Air, or Water)
function classifyUgandaTerrainMedium(float $lat, float $lng, ?float $altMeters = null, ?float $speedMps = null): string {
    // Air detection: altitude above 2,600m (above Uganda's main plateau) or aircraft speed (> 42 m/s ~ 150 km/h)
    if (($altMeters !== null && $altMeters > 2600) || ($speedMps !== null && $speedMps > 42)) {
        return 'Air';
    }

    // Major Uganda Water Bodies bounding boxes (Lake Victoria, Lake Albert, Lake Edward, Lake George, Lake Kyoga, Lake Bunyonyi, Kazinga Channel)
    $waterZones = [
        ['name' => 'Lake Victoria',   'minLat' => -1.00, 'maxLat' => 0.45,  'minLng' => 31.65, 'maxLng' => 34.00],
        ['name' => 'Lake Albert',     'minLat' => 1.05,  'maxLat' => 2.30,  'minLng' => 30.35, 'maxLng' => 31.45],
        ['name' => 'Lake Edward',     'minLat' => -0.65, 'maxLat' => -0.10, 'minLng' => 29.35, 'maxLng' => 29.85],
        ['name' => 'Lake George',     'minLat' => -0.10, 'maxLat' => 0.15,  'minLng' => 30.00, 'maxLng' => 30.25],
        ['name' => 'Lake Kyoga',      'minLat' => 1.25,  'maxLat' => 1.75,  'minLng' => 32.35, 'maxLng' => 33.45],
        ['name' => 'Lake Bunyonyi',   'minLat' => -1.35, 'maxLat' => -1.22, 'minLng' => 29.88, 'maxLng' => 29.96]
    ];

    foreach ($waterZones as $z) {
        if ($lat >= $z['minLat'] && $lat <= $z['maxLat'] && $lng >= $z['minLng'] && $lng <= $z['maxLng']) {
            // Exclude Kampala/Entebbe mainland north shore strip
            if ($z['name'] === 'Lake Victoria' && $lat > 0.08 && $lng < 32.65) {
                continue;
            }
            return 'Water (' . $z['name'] . ')';
        }
    }

    return 'Ground';
}

// 4. Automated Attempted Hacking & Intrusion Scanner (Runs on every request)
if (isset($pdo) && $pdo instanceof PDO && PHP_SAPI !== 'cli') {
    $rawPayload = urldecode(($_SERVER['REQUEST_URI'] ?? '') . ' ' . json_encode($_GET) . ' ' . json_encode($_POST));
    $hackSignatures = [
        'union select', 'drop table', 'information_schema', 'sleep(', 'benchmark(',
        '<script', 'javascript:', 'onerror=', 'onload=', '../', '..\\', '/etc/passwd', 'cmd.exe'
    ];
    foreach ($hackSignatures as $sig) {
        if (stripos($rawPayload, $sig) !== false) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown IP';
            $page = basename($_SERVER['SCRIPT_NAME'] ?? 'Web');
            $actor = isset($_SESSION['user_id']) ? "User #{$_SESSION['user_id']}" : "Guest ($ip)";
            triggerAdminAlert(
                $pdo,
                'HACK_ATTEMPT',
                'DANGER',
                '🛡️ System Attempted Hacking Blocked!',
                "Suspicious payload ($sig) detected from $actor on $page.",
                $page
            );
            break;
        }
    }

    // 5. Automatic Visitor, Search, Sign-Out & Periodic User Volume Digest
    $script = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $ignoredScripts = ['alerts_helper.php', 'download_vault_media.php', 'save_booking_route.php'];

    if (!isset($_GET['alerts_api']) && !in_array($script, $ignoredScripts, true)) {
        $actorName = isset($_SESSION['full_name'])
            ? $_SESSION['full_name'] . ' (ID #' . $_SESSION['user_id'] . ')'
            : 'Guest Visitor (' . ($_SERVER['REMOTE_ADDR'] ?? 'IP Unknown') . ')';

        // Track Sign-Out
        if ($script === 'logout.php') {
            triggerAdminAlert($pdo, 'USER_SIGNOUT', 'INFO', '🚪 User Signed Out', "$actorName signed out of the system.", 'logout.php');
        }

        // Track Search Queries across site
        $searchTerm = trim((string)($_GET['search'] ?? $_GET['q'] ?? $_GET['search_user'] ?? $_GET['destination'] ?? ''));
        if ($searchTerm !== '' && ($_SESSION['last_logged_search'] ?? '') !== $searchTerm) {
            $_SESSION['last_logged_search'] = $searchTerm;
            triggerAdminAlert($pdo, 'USER_SEARCH', 'INFO', '🔍 System Search Performed', "$actorName searched for: \"$searchTerm\" on $script.", $script);
        }

        // Track Page Visits (throttled to once per page per 5 mins to prevent spam)
        $now = time();
        $lastVisitTime = (int)($_SESSION['last_visit_alert_ts'] ?? 0);
        $lastVisitPage = (string)($_SESSION['last_visit_alert_page'] ?? '');
        if (($now - $lastVisitTime) > 300 || $lastVisitPage !== $script) {
            $_SESSION['last_visit_alert_ts'] = $now;
            $_SESSION['last_visit_alert_page'] = $script;
            triggerAdminAlert($pdo, 'PAGE_VISIT', 'INFO', '👁️ User Visit Activity', "$actorName visited $script.", $script);
        }

        // Periodic User Volume (Day / Week / Month / Year) & Average Network Coverage Report (every 6 hours)
        $lastDigest = (int)($_SESSION['last_digest_alert_ts'] ?? 0);
        if (($now - $lastDigest) > 21600) {
            $_SESSION['last_digest_alert_ts'] = $now;
            try {
                $uDay   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 1 DAY")->fetchColumn();
                $uWeek  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 7 DAY")->fetchColumn();
                $uMonth = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 30 DAY")->fetchColumn();
                $uYear  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 365 DAY")->fetchColumn();
                $avgRtt = (int)$pdo->query("SELECT COALESCE(AVG(network_rtt_ms), 140) FROM admin_alerts WHERE network_rtt_ms IS NOT NULL")->fetchColumn();
                $covLabel = $avgRtt <= 250 ? 'Strong (4G/Fiber)' : ($avgRtt <= 800 ? 'Moderate (3G)' : 'Poor Coverage');

                triggerAdminAlert(
                    $pdo,
                    'TRAFFIC_COVERAGE_DIGEST',
                    'INFO',
                    '📊 User Volume & Network Coverage Summary',
                    "New Users — Day: $uDay | Week: $uWeek | Month: $uMonth | Year: $uYear. Avg Network Coverage: $covLabel ({$avgRtt}ms RTT).",
                    'Telemetry Engine',
                    null,
                    null,
                    null,
                    'Ground',
                    $avgRtt
                );
            } catch (Throwable $e) {}
        }
    }
}

// 6. AJAX Endpoints: Live Polling for Admins + Real-Time GPS / Network / Weather Telemetry from All Users
if (isset($_GET['alerts_api'])) {
    if (!isset($pdo)) {
        require_once 'db.php';
    }
    header('Content-Type: application/json');

    // A. Receive Real-Time GPS, Ground/Air/Water Medium, Network & Weather Check from any user browser
    if ($_GET['alerts_api'] === 'telemetry' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $payload = json_decode(file_get_contents('php://input'), true) ?: [];
        $lat   = isset($payload['lat']) ? (float)$payload['lat'] : null;
        $lng   = isset($payload['lng']) ? (float)$payload['lng'] : null;
        $alt   = isset($payload['alt']) && $payload['alt'] !== null ? (float)$payload['alt'] : null;
        $speed = isset($payload['speed']) && $payload['speed'] !== null ? (float)$payload['speed'] : null;
        $rtt   = isset($payload['rtt']) ? (int)$payload['rtt'] : null;
        $page = substr((string)($payload['page'] ?? 'Web App'), 0, 80);

        $actor = isset($_SESSION['full_name'])
            ? $_SESSION['full_name'] . ' (ID #' . $_SESSION['user_id'] . ')'
            : 'Guest Visitor (' . ($_SERVER['REMOTE_ADDR'] ?? 'Unknown IP') . ')';

        // 1. Poor Network Coverage Warning
        if ($rtt !== null && $rtt > 1500 && empty($_SESSION['warned_poor_net'])) {
            $_SESSION['warned_poor_net'] = true;
            triggerAdminAlert(
                $pdo,
                'POOR_NETWORK',
                'WARNING',
                '📶 Poor Network Coverage Detected',
                "$actor is experiencing high network latency ({$rtt}ms RTT) on $page.",
                $page,
                $lat,
                $lng,
                $alt,
                'Ground',
                $rtt
            );
        }

        // 2. Real-Time GPS Position & Ground/Air/Water Alert + Harsh Weather Prediction Check
        if ($lat !== null && $lng !== null) {
            $medium = classifyUgandaTerrainMedium($lat, $lng, $alt, $speed);
            $lastGpsTs = (int)($_SESSION['last_gps_alert_ts'] ?? 0);

            if ((time() - $lastGpsTs) > 600) {
                $_SESSION['last_gps_alert_ts'] = time();
                $altText = $alt !== null ? round($alt) . 'm ASL' : 'Standard Elevation';
                triggerAdminAlert(
                    $pdo,
                    'GPS_LOCATION',
                    'INFO',
                    "🛰️ Live GPS Position [$medium]",
                    "$actor located at Lat " . round($lat, 5) . ", Lng " . round($lng, 5) . " ($altText) — Medium: $medium.",
                    $page,
                    $lat,
                    $lng,
                    $alt,
                    $medium,
                    $rtt
                );

                // Query Open-Meteo for Harsh Weather Prediction at User's Exact GPS Coordinates
                $wUrl = "https://open-meteo.com" . round($lat, 4) . "&longitude=" . round($lng, 4) . "&current=weather_code,wind_speed_10m,precipitation&timezone=Africa%2FKampala";
                $ctx = stream_context_create(['http' => ['timeout' => 3]]);
                $wJson = @file_get_contents($wUrl, false, $ctx);
                if ($wJson) {
                    $wData = json_decode($wJson, true);
                    $cur   = $wData['current'] ?? [];
                    $wCode = (int)($cur['weather_code'] ?? 0);
                    $wind  = (float)($cur['wind_speed_10m'] ?? 0);
                    $rain  = (float)($cur['precipitation'] ?? 0);

                    // WMO codes >= 65 (heavy rain), >= 80 (violent showers), >= 95 (thunderstorms), or wind >= 45 km/h
                    if ($wCode >= 65 || $wind >= 45.0 || $rain >= 8.0) {
                        triggerAdminAlert(
                            $pdo,
                            'HARSH_WEATHER',
                            'DANGER',
                            '⛈️ Harsh Weather Prediction Warning!',
                            "Severe weather detected near $actor ($medium @ " . round($lat, 4) . ", " . round($lng, 4) . "): Wind {$wind} km/h, Precip {$rain} mm, WMO Code {$wCode}.",
                            'Weather Radar',
                            $lat,
                            $lng,
                            $alt,
                            $medium,
                            $rtt
                        );
                    }
                }
            }
        }

        echo json_encode(['status' => 'recorded']);
        exit;
    }

        // B. Admin-Only Alert Feed, Filters & Message Actions
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        echo json_encode(['unread_count' => 0, 'alerts' => []]);
        exit;
    }

    $action = $_GET['alerts_api'];

    if ($action === 'mark_all' || $action === 'mark_read') {
        $pdo->exec("UPDATE admin_alerts SET is_read = 1 WHERE is_read = 0");
        echo json_encode(['status' => 'ok']);
        exit;
    }

    if ($action === 'mark_selected' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $ids = array_filter(array_map('intval', $body['ids'] ?? []));
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("UPDATE admin_alerts SET is_read = 1 WHERE alert_id IN ($placeholders)");
            $stmt->execute($ids);
        }
        echo json_encode(['status' => 'ok']);
        exit;
    }

    if ($action === 'delete_selected' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $ids = array_filter(array_map('intval', $body['ids'] ?? []));
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("DELETE FROM admin_alerts WHERE alert_id IN ($placeholders)");
            $stmt->execute($ids);
        }
        echo json_encode(['status' => 'ok']);
        exit;
    }

    if ($action === 'delete' && isset($_GET['id'])) {
        $stmt = $pdo->prepare("DELETE FROM admin_alerts WHERE alert_id = ?");
        $stmt->execute([(int)$_GET['id']]);
        echo json_encode(['status' => 'ok']);
        exit;
    }

    if ($action === 'toggle_pin' && isset($_GET['id'])) {
        $stmt = $pdo->prepare("UPDATE admin_alerts SET is_pinned = 1 - is_pinned WHERE alert_id = ?");
        $stmt->execute([(int)$_GET['id']]);
        echo json_encode(['status' => 'ok']);
        exit;
    }

    if ($action === 'toggle_favorite' && isset($_GET['id'])) {
        $stmt = $pdo->prepare("UPDATE admin_alerts SET is_favorite = 1 - is_favorite WHERE alert_id = ?");
        $stmt->execute([(int)$_GET['id']]);
        echo json_encode(['status' => 'ok']);
        exit;
    }

    if ($action === 'mark_single_read' && isset($_GET['id'])) {
        $stmt = $pdo->prepare("UPDATE admin_alerts SET is_read = 1 WHERE alert_id = ?");
        $stmt->execute([(int)$_GET['id']]);
        echo json_encode(['status' => 'ok']);
        exit;
    }

    if ($action === 'distribute_msg' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($body['id'] ?? 0);
        $recList = is_array($body['recipients'] ?? null) ? $body['recipients'] : [];
        if (empty($recList) && !empty($body['recipient'])) {
            $recList = array_filter(array_map('trim', explode(',', (string)$body['recipient'])));
        }
        $recList = array_values(array_unique(array_filter(array_map('trim', $recList))));

        $stmt = $pdo->prepare("SELECT * FROM admin_alerts WHERE alert_id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && !empty($recList)) {
            $joinedRecipients = implode(', ', $recList);
            triggerAdminAlert(
                $pdo,
                'DISTRIBUTED_NOTICE',
                $row['severity'] ?? 'INFO',
                '📤 Distributed Alert (' . count($recList) . ' Recipients) -> ' . mb_substr($joinedRecipients, 0, 120),
                "Recipients: {$joinedRecipients}\n\nOriginal Alert (#{$id} - {$row['title']}):\n{$row['message']}",
                'Admin Distribution'
            );
            echo json_encode([
                'status' => 'ok',
                'message' => "Alert #$id distributed to " . count($recList) . " recipient(s): $joinedRecipients"
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Please select or add at least one user or department recipient.']);
        }
        exit;
    }

    if ($action === 'broadcast_msg' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($body['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM admin_alerts WHERE alert_id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS system_broadcasts (
                    broadcast_id INT AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(200) NOT NULL,
                    message TEXT NOT NULL,
                    severity VARCHAR(30) NOT NULL DEFAULT 'INFO',
                    created_by INT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $insB = $pdo->prepare("INSERT INTO system_broadcasts (title, message, severity, created_by) VALUES (?, ?, ?, ?)");
            $insB->execute([$row['title'], $row['message'], $row['severity'] ?? 'INFO', (int)($_SESSION['user_id'] ?? 0)]);
            triggerAdminAlert(
                $pdo,
                'SYSTEM_BROADCAST',
                'WARNING',
                '📢 System-Wide Broadcast Sent: ' . $row['title'],
                $row['message'],
                'Broadcast Engine'
            );
            echo json_encode(['status' => 'ok', 'message' => "Alert #$id broadcasted across all system channels."]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Alert record not found.']);
        }
        exit;
    }

    if ($action === 'send_custom_mail' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_once __DIR__ . '/rbac_helper.php';
        ensureRbacAndMailSchema($pdo);
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $recipients = is_array($body['recipients'] ?? null) ? $body['recipients'] : [];
        $subject = trim((string)($body['subject'] ?? 'Official Communication - Pearl Discovery and Tourism Uganda'));
        $msgBody = trim((string)($body['message'] ?? ''));
        if (empty($recipients) || $msgBody === '') {
            echo json_encode(['status' => 'error', 'message' => 'Please add at least one Department or User recipient and enter your message.']);
            exit;
        }
        $senderId = (int)($_SESSION['user_id'] ?? 0);
        $senderName = (string)($_SESSION['full_name'] ?? 'System Administration');
        $senderRole = (string)($_SESSION['role'] ?? 'admin');
        $insM = $pdo->prepare("INSERT INTO system_mails (sender_id, sender_name, sender_role, sender_department, recipient_type, recipient_value, subject, body) VALUES (?, ?, ?, 'Administration & Management', ?, ?, ?, ?)");
        $sentLabels = [];
        foreach ($recipients as $rec) {
            $recStr = trim((string)$rec);
            if ($recStr === '') continue;
            if (stripos($recStr, 'Dept:') === 0) {
                $deptName = trim(substr($recStr, 5));
                $insM->execute([$senderId, $senderName, $senderRole, 'department', $deptName, $subject, $msgBody]);
                $sentLabels[] = $deptName;
            } else {
                $targetVal = preg_match('/-\s*([^\s)]+@[^\s)]+)\)/', $recStr, $m) ? $m[1] : $recStr;
                $insM->execute([$senderId, $senderName, $senderRole, 'user', $targetVal, $subject, $msgBody]);
                $sentLabels[] = $recStr;
            }
        }
        echo json_encode(['status' => 'ok', 'message' => 'Mail sent to ' . count($sentLabels) . ' recipient(s): ' . implode(', ', $sentLabels)]);
        exit;
    }

    if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
    // Filter query: all | new | unread | read
    $filter = $_GET['filter'] ?? 'all';
    $whereSql = '';
    if ($filter === 'new') {
        $whereSql = "WHERE is_read = 0 AND created_at >= NOW() - INTERVAL 1 HOUR";
    } elseif ($filter === 'unread') {
        $whereSql = "WHERE is_read = 0";
    } elseif ($filter === 'read') {
        $whereSql = "WHERE is_read = 1";
    }

    $rowLimit = (isset($_GET['full']) && $_GET['full'] === '1') ? 250 : 25;
    $unreadCount = (int)$pdo->query("SELECT COUNT(*) FROM admin_alerts WHERE is_read = 0")->fetchColumn();
    $latestAlerts = $pdo->query("
        SELECT * FROM admin_alerts
        $whereSql
        ORDER BY is_pinned DESC, is_favorite DESC, alert_id DESC
        LIMIT " . (int)$rowLimit . "
    ")->fetchAll();

    echo json_encode([
        'unread_count' => $unreadCount,
        'alerts' => $latestAlerts
    ]);
    exit;
}
?>
