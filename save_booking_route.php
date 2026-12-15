<?php
require_once 'db.php';
header('Content-Type: application/json; charset=utf-8');

$payload = json_decode(file_get_contents('php://input'), true) ?: [];
$bookingId = (int)($payload['booking_id'] ?? 0);
$points = $payload['points'] ?? $payload['route'] ?? [];

if (!is_array($points) || count($points) < 2) {
    echo json_encode(['status' => 'error', 'message' => 'Please select at least 2 waypoints.']);
    exit;
}

$cleanPoints = [];
$names = [];
$totalKm = 0.0;

for ($i = 0; $i < count($points); $i++) {
    $lat = (float)($points[$i]['lat'] ?? 0);
    $lng = (float)($points[$i]['lng'] ?? 0);
    $name = trim((string)($points[$i]['name'] ?? ('Pin #' . ($i + 1))));
    $cleanPoints[] = ['name' => $name, 'lat' => $lat, 'lng' => $lng];
    $names[] = $name;

    if ($i > 0) {
        $prevLat = (float)$cleanPoints[$i - 1]['lat'];
        $prevLng = (float)$cleanPoints[$i - 1]['lng'];
        $dLat = deg2rad($lat - $prevLat);
        $dLon = deg2rad($lng - $prevLng);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($prevLat)) * cos(deg2rad($lat)) * sin($dLon / 2) ** 2;
        $totalKm += (6371 * 2 * atan2(sqrt($a), sqrt(1 - $a))) * 1.28;
    }
}

$jsonStr = json_encode($cleanPoints);
$summaryStr = implode(' -> ', $names);
$estHours = round($totalKm / 55, 2);

if ($bookingId > 0 && isset($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? '') === 'admin') {
        $upd = $pdo->prepare("UPDATE bookings SET saved_route_json = ?, route_summary = ?, total_distance_km = ?, total_travel_hours = ? WHERE booking_id = ?");
        $upd->execute([$jsonStr, $summaryStr, round($totalKm, 2), $estHours, $bookingId]);
    } else {
        $upd = $pdo->prepare("UPDATE bookings SET saved_route_json = ?, route_summary = ?, total_distance_km = ?, total_travel_hours = ? WHERE booking_id = ? AND user_id = ?");
        $upd->execute([$jsonStr, $summaryStr, round($totalKm, 2), $estHours, $bookingId, (int)$_SESSION['user_id']]);
    }
    echo json_encode([
        'status' => 'ok',
        'booking_id' => $bookingId,
        'message' => "Confirmed route saved directly to Booking #$bookingId ($summaryStr)!"
    ]);
    exit;
}

$_SESSION['pending_saved_route'] = $jsonStr;
echo json_encode([
    'status' => 'ok',
    'message' => 'Mapped route saved to your session and will link to your booking upon confirmation.'
]);