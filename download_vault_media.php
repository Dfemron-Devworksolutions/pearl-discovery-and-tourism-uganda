<?php
require_once 'db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access Denied: Administrator privileges required.');
}

$mediaId = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM admin_media_vault WHERE media_id = ?");
$stmt->execute([$mediaId]);
$item = $stmt->fetch();

if (!$item || !file_exists(__DIR__ . '/' . $item['file_path'])) {
    http_response_code(404);
    exit('File not found on server.');
}

$fullPath = __DIR__ . '/' . $item['file_path'];
$fileSize = filesize($fullPath);
$startTime = microtime(true);

header('Content-Description: File Transfer');
header('Content-Type: ' . ($item['mime_type'] ?: 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . basename($item['file_name']) . '"');
header('Content-Length: ' . $fileSize);
header('Cache-Control: no-cache, must-revalidate');

readfile($fullPath);
flush();

$elapsed = max(0.001, microtime(true) - $startTime);
$speedKbps = round(($fileSize / 1024) / $elapsed, 2);

$upd = $pdo->prepare("UPDATE admin_media_vault SET download_speed_kbps = ? WHERE media_id = ?");
$upd->execute([$speedKbps, $mediaId]);
exit;
