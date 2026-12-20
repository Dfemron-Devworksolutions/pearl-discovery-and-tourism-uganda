<?php
require_once 'db.php';
require_once 'rbac_helper.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['departments' => [], 'users' => []]);
    exit;
}

// Release PHP session lock immediately so concurrent AJAX searches never block other tabs/modules
session_write_close();
header('Content-Type: application/json');

$q = trim((string)($_GET['q'] ?? ''));
$limit = max(10, min(100, (int)($_GET['limit'] ?? 60)));

$depts = getSystemDepartments();
if ($q !== '') {
    $depts = array_values(array_filter($depts, fn($d) => stripos($d, $q) !== false));
}

$usersOut = [];
try {
    if ($q !== '') {
        $like = '%' . $q . '%';
        $st = $pdo->prepare("
            SELECT user_id, full_name, username, email, role, department_name, can_send_mail
            FROM users
            WHERE full_name LIKE ? OR username LIKE ? OR email LIKE ? OR role LIKE ? OR department_name LIKE ?
            ORDER BY FIELD(role, 'director', 'admin', 'operations', 'tourist'), full_name ASC
            LIMIT $limit
        ");
        $st->execute([$like, $like, $like, $like, $like]);
    } else {
        $st = $pdo->query("
            SELECT user_id, full_name, username, email, role, department_name, can_send_mail
            FROM users
            ORDER BY FIELD(role, 'director', 'admin', 'operations', 'tourist'), full_name ASC
            LIMIT $limit
        ");
    }
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $du) {
        $uname = !empty($du['username']) ? '@' . $du['username'] : '';
        $tierLabel = strtoupper((string)($du['role'] ?? 'tourist'));
        $deptPart = !empty($du['department_name']) ? ' | Dept: ' . $du['department_name'] : '';
        $emailPart = !empty($du['email']) ? ' | ' . $du['email'] : '';
        $usersOut[] = [
            'user_id' => (int)$du['user_id'],
            'val' => (string)($du['email'] ?: $du['user_id']),
            'label' => trim($du['full_name'] . ($uname ? " ($uname)" : '') . " — [$tierLabel$deptPart$emailPart]"),
            'role' => $tierLabel
        ];
    }
} catch (Throwable $e) {}

echo json_encode(['departments' => $depts, 'users' => $usersOut]);