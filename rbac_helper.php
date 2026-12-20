<?php
// rbac_helper.php — 4-Tier Governance Hierarchy & Module Boundaries for Pearl Discovery and Tourism Uganda

function ensureRbacAndMailSchema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        // Expand users.role to support all 4 hierarchy tiers + mail rights + module boundaries + department
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role VARCHAR(32) NOT NULL DEFAULT 'tourist'");
    } catch (Throwable $e) {}

    $cols = [
        "department_name VARCHAR(120) NULL",
        "can_send_mail TINYINT(1) NOT NULL DEFAULT 0",
        "allowed_modules TEXT NULL"
    ];
    foreach ($cols as $def) {
        $cName = explode(' ', $def)[0];
        try {
            $chk = $pdo->query("SHOW COLUMNS FROM users LIKE '$cName'")->fetch();
            if (!$chk) {
                $pdo->exec("ALTER TABLE users ADD COLUMN $def");
            }
        } catch (Throwable $e) {}
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_mails (
                mail_id INT AUTO_INCREMENT PRIMARY KEY,
                parent_mail_id INT NULL,
                sender_id INT NOT NULL,
                sender_name VARCHAR(160) NOT NULL,
                sender_role VARCHAR(32) NOT NULL,
                sender_department VARCHAR(120) NULL,
                recipient_type VARCHAR(20) NOT NULL DEFAULT 'user',
                recipient_value VARCHAR(255) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                body TEXT NOT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {}
}

function getTierCatalog(): array {
    return [
        'director'   => ['tier' => 1, 'label' => 'Tier 1: Top Management - Director(s)', 'short' => 'Director (Full Rights)'],
        'admin'      => ['tier' => 2, 'label' => 'Tier 2: Administration - Administrator(s)', 'short' => 'Administrator (2nd Hierarchy)'],
        'operations' => ['tier' => 3, 'label' => 'Tier 3: Operations - Staffs & Departments', 'short' => 'Operations / Department'],
        'tourist'    => ['tier' => 4, 'label' => 'Tier 4: Users - Clients / Tourists', 'short' => 'Client / Tourist']
    ];
}

function getSystemDepartments(): array {
    return [
        'Top Management & Directors Office',
        'Administration & Human Resource',
        'Safari Operations & Dispatch Desk',
        'Tour Guides & Field Rangers Unit',
        'Finance, Accounts & URA Tax Office',
        'Fleet, Vehicles & Logistics Unit',
        'Client Relations & Reservations Desk',
        'Security & Wildlife Telemetry Control'
    ];
}

function getSystemModuleCatalog(): array {
    return [
        'packages'        => 'Packages & Special Offers',
        'booking'         => 'Safari Booking & Cost Calculator',
        'safari_map'      => 'Live Safari Map & Waypoints',
        'gallery'         => 'Safari Gallery & Vault Albums',
        'feedback'        => 'Client Feedback & Reviews',
        'weather_geo'     => 'Weather & Geography Hub',
        'records_manager' => 'Records Manager (CRUD Dashboard)',
        'manage_users'    => 'Manage Users & Rights Boundaries',
        'inventory'       => 'Company Inventory & Fleet',
        'finances'        => 'Finances, Ledger & URA Tax',
        'reports'         => 'Executive & Operational Reports',
        'weather_report'  => 'Weather & Telemetry Reports',
        'system_alerts'   => 'System Alerts & Security Feed',
        'system_mail'     => 'System Mail Center'
    ];
}

function getDefaultModulesForRole(string $role): array {
    if ($role === 'director' || $role === 'admin') {
        return array_keys(getSystemModuleCatalog());
    }
    if ($role === 'operations') {
        return ['packages', 'booking', 'safari_map', 'gallery', 'feedback', 'weather_geo', 'inventory', 'weather_report', 'system_mail'];
    }
    return ['packages', 'booking', 'safari_map', 'gallery', 'feedback', 'weather_geo', 'system_mail'];
}

function userHasModuleAccess(PDO $pdo, string $moduleKey): bool {
    if (!isset($_SESSION['user_id'])) {
        return in_array($moduleKey, ['packages', 'booking', 'safari_map', 'gallery', 'feedback', 'weather_geo'], true);
    }
    $role = (string)($_SESSION['role'] ?? 'tourist');
    if ($role === 'director') return true; // Tier 1 Top Management always has full unrestricted access

    ensureRbacAndMailSchema($pdo);
    static $cachedModules = null;
    if ($cachedModules === null) {
        $st = $pdo->prepare("SELECT role, allowed_modules FROM users WHERE user_id = ?");
        $st->execute([(int)$_SESSION['user_id']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row && !empty($row['allowed_modules'])) {
            $dec = json_decode((string)$row['allowed_modules'], true);
            $cachedModules = is_array($dec) ? $dec : getDefaultModulesForRole($role);
        } else {
            $cachedModules = getDefaultModulesForRole($role);
        }
    }
    return in_array($moduleKey, $cachedModules, true);
}

function userCanComposeMail(PDO $pdo): bool {
    if (!isset($_SESSION['user_id'])) return false;
    $role = (string)($_SESSION['role'] ?? 'tourist');
    // Tier 1 (Directors), Tier 2 (Administrators), and Tier 3 (Operations/Departments) have direct rights to compose & reply
    if (in_array($role, ['director', 'admin', 'operations'], true)) {
        return true;
    }
    ensureRbacAndMailSchema($pdo);
    $st = $pdo->prepare("SELECT can_send_mail FROM users WHERE user_id = ?");
    $st->execute([(int)$_SESSION['user_id']]);
    return ((int)$st->fetchColumn()) === 1;
}

function getUnreadMailCount(PDO $pdo): int {
    if (!isset($_SESSION['user_id'])) return 0;
    ensureRbacAndMailSchema($pdo);
    $uid = (int)$_SESSION['user_id'];
    $role = (string)($_SESSION['role'] ?? 'tourist');
    $st = $pdo->prepare("SELECT email, department_name FROM users WHERE user_id = ?");
    $st->execute([$uid]);
    $u = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $email = (string)($u['email'] ?? '');
    $dept  = (string)($u['department_name'] ?? '');

    if ($role === 'director' || $role === 'admin') {
        $q = $pdo->prepare("SELECT COUNT(*) FROM system_mails WHERE is_read = 0 AND sender_id != ?");
        $q->execute([$uid]);
        return (int)$q->fetchColumn();
    }
    $q = $pdo->prepare("
        SELECT COUNT(*) FROM system_mails
        WHERE is_read = 0 AND sender_id != ?
          AND (
              (recipient_type = 'user' AND (recipient_value = ? OR recipient_value = ?))
              OR (recipient_type = 'department' AND ? != '' AND recipient_value = ?)
          )
    ");
    $q->execute([$uid, (string)$uid, $email, $dept, $dept]);
    return (int)$q->fetchColumn();
}

function syncCurrentUserSessionRights(PDO $pdo): void {
    if (!isset($_SESSION['user_id'])) return;
    ensureRbacAndMailSchema($pdo);
    static $synced = false;
    if ($synced) return;
    $synced = true;

    try {
        $st = $pdo->prepare("SELECT role, account_status, department_name, can_send_mail, full_name, username FROM users WHERE user_id = ? LIMIT 1");
        $st->execute([(int)$_SESSION['user_id']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || ($row['account_status'] ?? 'Active') === 'Suspended') {
            session_unset();
            session_destroy();
            return;
        }
        $_SESSION['role']            = (string)$row['role'];
        $_SESSION['department_name'] = (string)($row['department_name'] ?? '');
        $_SESSION['can_send_mail']   = (int)($row['can_send_mail'] ?? 0);
        if (!empty($row['full_name'])) $_SESSION['full_name'] = (string)$row['full_name'];
        if (!empty($row['username']))  $_SESSION['username']  = (string)$row['username'];
    } catch (Throwable $e) {}
}

function ensureHighConcurrencyIndexes(PDO $pdo): void {
    static $idxDone = false;
    if ($idxDone) return;
    $idxDone = true;
    $indexes = [
        "CREATE INDEX idx_users_role_name ON users (role, full_name)",
        "CREATE INDEX idx_users_email ON users (email)",
        "CREATE INDEX idx_alerts_poll ON admin_alerts (is_pinned, is_favorite, alert_id)",
        "CREATE INDEX idx_alerts_read ON admin_alerts (is_read, created_at)",
        "CREATE INDEX idx_mails_rec ON system_mails (recipient_type, recipient_value, is_read)",
        "CREATE INDEX idx_mails_sender ON system_mails (sender_id, mail_id)"
    ];
    foreach ($indexes as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) {}
    }
}


if (!function_exists('getSystemNoteBanner')) {
    function getSystemNoteBanner(PDO $pdo): array {
        static $cachedNote = null;
        if ($cachedNote !== null) return $cachedNote;
        $default = [
            'badge_label' => 'NOTE:',
            'message_before' => 'Please',
            'link_text' => 'log-in',
            'link_url' => 'login.php',
            'message_after' => "to see your Offers for Classic Uganda Holidays and weekend Discounts. Don't miss out on the opportunity!!",
            'audience' => 'guests_only',
            'speed_seconds' => 28,
            'is_active' => 1
        ];
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS system_note_banner (
                id INT PRIMARY KEY DEFAULT 1,
                badge_label VARCHAR(40) NOT NULL DEFAULT 'NOTE:',
                message_before VARCHAR(255) NOT NULL DEFAULT 'Please',
                link_text VARCHAR(80) NOT NULL DEFAULT 'log-in',
                link_url VARCHAR(180) NOT NULL DEFAULT 'login.php',
                message_after TEXT NOT NULL,
                audience VARCHAR(30) NOT NULL DEFAULT 'guests_only',
                speed_seconds INT NOT NULL DEFAULT 28,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $row = $pdo->query("SELECT * FROM system_note_banner WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $ins = $pdo->prepare("INSERT INTO system_note_banner (id, badge_label, message_before, link_text, link_url, message_after, audience, speed_seconds, is_active) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->execute([$default['badge_label'], $default['message_before'], $default['link_text'], $default['link_url'], $default['message_after'], $default['audience'], $default['speed_seconds'], $default['is_active']]);
                $cachedNote = $default;
            } else {
                $cachedNote = array_merge($default, $row);
            }
        } catch (Throwable $e) {
            $cachedNote = $default;
        }
        return $cachedNote;
    }
}
