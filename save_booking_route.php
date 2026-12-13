<?php
require_once 'db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid request method']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

$points    = $data['points'] ?? [];
$bookingId = (int)($data['booking_id'] ?? 0);

if (!is_array($points) || count($points) < 2) {
    echo json_encode(['ok' => false, 'message' => 'Please map at least 2 sites before saving your route.']);
    exit;
}

$cleanPoints = [];
foreach ($points as $p) {
    if (isset($p['lat'], $p['lng'])) {
        $cleanPoints[] = [
            'name' => substr(trim((string)($p['name'] ?? 'Site')), 0, 80),
            'lat'  => round((float)$p['lat'], 6),
            'lng'  => round((float)$p['lng'], 6)
        ];
    }
}

$routeJson = json_encode($cleanPoints);
$_SESSION['pending_saved_route'] = $routeJson;

if (isset($_SESSION['user_id'])) {
    $userId = (int)$_SESSION['user_id'];
    if ($bookingId > 0) {
        $stmt = $pdo->prepare("UPDATE bookings SET saved_route_json = ? WHERE booking_id = ? AND user_id = ?");
        $stmt->execute([$routeJson, $bookingId, $userId]);
        echo json_encode(['ok' => true, 'message' => "Route plan saved to Booking #$bookingId!"]);
        exit;
    } else {
        // Attach to user's most recent booking if available
        $latest = $pdo->prepare("SELECT booking_id FROM bookings WHERE user_id = ? ORDER BY booking_id DESC LIMIT 1");
        $latest->execute([$userId]);
        $row = $latest->fetch();
        if ($row) {
            $upd = $pdo->prepare("UPDATE bookings SET saved_route_json = ? WHERE booking_id = ?");
            $upd->execute([$routeJson, (int)$row['booking_id']]);
            echo json_encode(['ok' => true, 'message' => "Route plan saved to your latest Booking #{$row['booking_id']}!"]);
            exit;
        }
    }
}

echo json_encode(['ok' => true, 'message' => 'Route plan saved! It will attach automatically when you confirm your booking.']);

