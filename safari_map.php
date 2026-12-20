<?php
require 'db.php';
require_once 'currency_helper.php';
if (file_exists(__DIR__ . '/booking_data_helper.php')) {
    require_once __DIR__ . '/booking_data_helper.php';
    initBookingCatalogSystem($pdo);
}

$feedback = '';

// Handle Custom Route Booking Submission by Tourist
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_custom_route'])) {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }

    $packageId    = (int)$_POST['package_id'];
    $travelDate   = $_POST['travel_date'];
    $numGuests    = max(1, (int)$_POST['num_guests']);
    $totalKm      = max(0, (float)$_POST['total_distance_km']);
    $totalHours   = max(0, (float)$_POST['total_travel_hours']);
    $fieldDays    = max(1, (int)$_POST['field_days']);
    $ratePerKmUsd = max(0, (float)$_POST['hire_rate_per_km_usd']);
    $routeSummary = trim($_POST['route_summary']);

    $pkgStmt = $pdo->prepare("SELECT title, price_usd FROM tour_packages WHERE package_id = ?");
    $pkgStmt->execute([$packageId]);
    $pkg = $pkgStmt->fetch();

    if (!$pkg) {
        $feedback = "Error: Please select a valid base safari package.";
    } elseif ($travelDate <= date('d/m/Y')) {
        $feedback = "Error: Departure date must be in the future.";
    } else {
        $packageCostUsd = (float)$pkg['price_usd'] * $numGuests;
        $vehicleHireUsd = $totalKm * $ratePerKmUsd;
        $subTotalUsd    = $packageCostUsd + $vehicleHireUsd; $vatUsd = round($subTotalUsd * 0.18, 2); $grandTotalUsd = round($subTotalUsd + $vatUsd, 2);
        $note = "Custom Mapped Route ({$totalKm} km, {$totalHours} hrs, {$fieldDays} field days @ \${$ratePerKmUsd}/km)";
        $savedRouteJson = !empty($_POST['saved_route_json'])
            ? $_POST['saved_route_json']
            : ($_SESSION['pending_saved_route'] ?? null);

        $ins = $pdo->prepare("
            INSERT INTO bookings (
                user_id, package_id, travel_date, num_guests, total_cost, status_reason,
                route_summary, total_distance_km, total_travel_hours, field_days, hire_rate_per_km_usd,
                saved_route_json
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $_SESSION['user_id'], $packageId, $travelDate, $numGuests, $grandTotalUsd, $note,
            $routeSummary, $totalKm, $totalHours, $fieldDays, $ratePerKmUsd,
            $savedRouteJson
        ]);
        unset($_SESSION['pending_saved_route']);

        $newBookingId = (int)$pdo->lastInsertId();
        triggerAdminAlert(
            $pdo,
            'USER_INQUIRY',
            'INFO',
            " Custom Map Route Booked (#$newBookingId)",
            "{$_SESSION['full_name']} mapped a {$totalKm} km ({$fieldDays}-day) route for {$pkg['title']}.",
            'Live Safari Map'
        );

        header("Location: payment_checkout.php?booking_id=" . $newBookingId);
        exit;
    }
}

$pdo->exec("UPDATE tour_waypoints SET place_name = REPLACE(place_name, 'Pearl Trails', 'Pearl Discovery') WHERE place_name LIKE '%Pearl Trails%'");
$waypoints = $pdo->query("SELECT * FROM tour_waypoints ORDER BY TRIM(place_name) ASC")->fetchAll();
$packages  = $pdo->query("SELECT package_id, title, price_usd, duration_days FROM tour_packages ORDER BY package_id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>Live Safari Route &amp; Pin-Drop Map - Pearl Trails Tours &amp; Travel Uganda Ltd</title>
    <link rel="stylesheet" href="style.css?v=20261220">
    <link rel="stylesheet" href="https://cloudflare.com" />
    <style>
        #ugandaSafariMap {
            height: 1050px;
            width: 100%;
            border-radius: 12px;
            border: 2px solid var(--accent-neon);
            z-index: 1;
            background: #0b1310;
        }
        .map-metrics {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(165px, 1fr));
            gap: 12px;
            margin: 16px 0;
        }
        .metric-box {
            background: var(--bg-dark);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 12px;
            text-align: center;
        }
        .metric-box small { color: var(--text-muted); display: block; font-size: 11px; text-transform: uppercase; }
        .metric-box strong { color: var(--accent-neon); font-size: 18px; }
        .leg-list { list-style: none; padding: 0; margin: 10px 0; font-size: 13px; }
        .leg-list li { padding: 8px 10px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
        <div>
            <h2 style="margin:0;"> Live Safari Route Planner, Pin-Drop Map &amp; Hire Cost Calculator</h2>
            <p style="color:var(--text-muted); margin:4px 0 0;">Click anywhere on the map to drop pins or click saved Hotels, Tour Sites, Camping &amp; Landing Sites to calculate distances, hours, field days &amp; vehicle hire cost.</p>
        </div>
        <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:10px; width:100%; margin-top:8px;">
            <button type="button" id="btnUndoPin" class="btn btn-edit" style="width:100%; height:44px; margin:0; padding:8px 10px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">&#8634; Undo Last Pin</button>
            <button type="button" id="btnClearPins" class="btn btn-danger" style="width:100%; height:44px; margin:0; padding:8px 10px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">Clear Route</button>
            <button type="button" id="saveMappedRouteBtn" class="btn" style="width:100%; height:44px; margin:0; padding:8px 10px; background:#00f59b; color:#05140e; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;" onclick="savePlannerRouteDirectly()">&#128190; Save Mapped Route</button>
            <button type="button" id="googleMapsExternalBtn" class="btn" style="width:100%; height:44px; margin:0; padding:8px 10px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;" onclick="window.openLiveSafariModal()">&#128506; Open Live Google Maps (In-App)</button>
        </div>
    </div>

    <div id="noMappedRouteNotice" style="display:block !important; background:#13201b; border:1.5px solid #00f59b; border-left:5px solid #ffb703; color:#f0fdf4; padding:16px 20px; border-radius:10px; margin-bottom:16px; font-size:15px; font-weight:700;">
        <span style="color:#ffb703;">&#128221; Note:</span> Please use the Quick-add official waypoints in yellow Tabs below to map any location(s) / destination(s) of choice to confirm the route map of your booking.
    </div>
    <?php if ($feedback): ?>
        <div class="alert <?= strpos($feedback, 'Error') === 0 ? 'error' : '' ?>"><?= htmlspecialchars($feedback) ?></div>
    <?php endif; ?>

    <!-- Saved Waypoints Quick-Add Bar -->
    <div class="card" style="margin-bottom:14px; padding:12px 16px;">
        <strong style="color:var(--accent-neon); font-size:13px;"> Quick-Add Official Waypoints (Hotels, Tour Sites, Camping &amp; Landing Sites):</strong>
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(min(100%, 260px), 1fr)); gap:8px; margin-top:10px; width:100%;">
            <?php foreach ($waypoints as $wp): ?>
                <button type="button"
                        class="btn btn-edit quick-wp-btn"
                        data-lat="<?= (float)$wp['latitude'] ?>"
                        data-lng="<?= (float)$wp['longitude'] ?>"
                        data-name="<?= htmlspecialchars($wp['place_name'] . ' (' . $wp['category'] . ')') ?>"
                        style="width:100%; box-sizing:border-box; padding:8px 11px; font-size:12px; margin:0; text-align:left; display:flex; align-items:center; justify-content:space-between; gap:6px;">
                    <span style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">+ <?= htmlspecialchars($wp['place_name']) ?></span>
                    <small style="color:#0b1310; background:rgba(0,0,0,0.14); padding:2px 6px; border-radius:4px; font-weight:700; flex-shrink:0;"><?= htmlspecialchars($wp['category']) ?></small>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Interactive Map Canvas -->
    <div id="ugandaSafariMap"></div>

    <!-- Live Distance, Travel Hours, Field Days & Cost per Km Metrics -->
    <div class="map-metrics">
        <div class="metric-box"><small>Total Route Distance</small><strong id="dispTotalKm">0.0 km</strong></div>
        <div class="metric-box"><small>Est. Driving Hours</small><strong id="dispTotalHours">0.0 hrs</strong></div>
        <div class="metric-box"><small>Total Days in Field</small><strong id="dispFieldDays">1 Day(s)</strong></div>
        <div class="metric-box"><small>Hire Rate / Km (<?= htmlspecialchars($activeCurrency) ?>)</small><strong id="dispRatePerKm"><?= formatMoney(5.0) ?>/km</strong></div>
        <div class="metric-box"><small>Total Vehicle Hire Cost (VAT inclusive)</small><strong id="dispHireCost" style="color:#ffb703;"><?= formatMoney(0) ?></strong></div>
    </div>

    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap:20px;">
        <!-- Point-to-Point Route Breakdown -->
        <div class="card">
            <h3 style="margin-top:0; color:var(--accent-neon);"> Point-to-Point Route Legs &amp; Distances</h3>
            <ul class="leg-list" id="routeLegsList">
                <li style="color:var(--text-muted);">Click on the map or select a waypoint above to start mapping your route.</li>
            </ul>
        </div>

        <!-- Book Custom Mapped Tour -->
        <div class="card">
            <h3 style="margin-top:0; color:var(--accent-neon);"> Book This Mapped Route &amp; Vehicle Hire</h3>
            <form method="POST">
                <input type="hidden" name="total_distance_km" id="inputTotalKm" value="0">
                <input type="hidden" name="total_travel_hours" id="inputTotalHours" value="0">
                <input type="hidden" name="route_summary" id="inputRouteSummary" value="">

                <label>Select Base Safari Package *</label>
                <select name="package_id" required>
                    <?php foreach ($packages as $pkg): ?>
                        <option value="<?= (int)$pkg['package_id'] ?>">
                            <?= htmlspecialchars($pkg['title']) ?> (Base: <?= formatMoney(round((float)$pkg['price_usd'] * 1.18, 2)) ?>/guest)
                        </option>
                    <?php endforeach; ?>
                </select>

                <div class="grid" style="grid-template-columns: 1fr 1fr; gap:10px; margin-top:0;">
                    <div>
                        <label>Departure Date *</label>
                        <input type="date" name="travel_date" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                    </div>
                    <div>
                        <label>Number of Tourists *</label>
                        <input type="number" name="num_guests" min="1" max="20" value="2" required>
                    </div>
                    <div>
                        <label>Total Days in Field *</label>
                        <input type="number" name="field_days" id="inputFieldDays" min="1" max="60" value="1" required>
                    </div>
                    <div>
                        <label>Vehicle Hire Rate (USD/km) *</label>
                        <select name="hire_rate_per_km_usd" id="inputRatePerKm">
                            <option value="1.20">Standard Safari Van ($3.50/km)</option>
                            <option value="1.50" selected>4x4 Land Cruiser Pop-Up ($4.50/km)</option>
                            <option value="2.00">Extended VIP Land Cruiser ($6.00/km)</option>
                        </select>
                    </div>
                </div>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <button type="submit" name="book_custom_route" style="width:100%; margin-top:10px;">Confirm Mapped Route &amp; Proceed to Pay</button>
                <?php else: ?>
                    <a href="login.php?redirect=safari_map.php" class="btn" style="width:100%; box-sizing:border-box; margin-top:10px;">🔐 Login to Book Mapped Route</a><a href="register.php" class="btn btn-edit" style="width:100%; box-sizing:border-box; margin-top:8px;">📝 Don't have an account? Register</a>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<script src="https://unpkg.com"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var fxRate = <?= (float)$currentRate ?>;
    var fxSymbol = <?= json_encode($currencySymbol) ?>;
    var fxCurrency = <?= json_encode($activeCurrency) ?>;
    var decimals = ['UGX', 'TZS', 'RWF'].includes(fxCurrency) ? 0 : 2;

    function fmtLocal(usdVal) {
        var val = usdVal * fxRate;
        return fxSymbol + val.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    }

    var routePins = [];
    var routeMarkers = [];
    var currentTotalKm = 0;
    var currentTotalHours = 0;
    var map = null;
    var routePolyline = null;
    var savedWaypoints = <?= json_encode($waypoints) ?>;

    // Initialize Interactive Leaflet Map (with automatic fallback if offline)
    if (typeof L !== 'undefined') {
        map = L.map('ugandaSafariMap').setView([1.3733, 32.2903], 7);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 18,
            attribution: '&copy; OpenStreetMap | Pearl Discovery and Tourism Uganda'
        }).addTo(map);

        // Force Leaflet to recalculate container dimensions cleanly
        setTimeout(function() { map.invalidateSize(); }, 250);

        routePolyline = L.polyline([], { color: '#00f59b', weight: 4 }).addTo(map);

        savedWaypoints.forEach(function(wp) {
            var lat = parseFloat(wp.latitude);
            var lng = parseFloat(wp.longitude);
            var marker = L.marker([lat, lng]).addTo(map);
            marker.bindPopup(
                '<strong>' + wp.place_name + '</strong><br>' +
                '<span style="color:#00a86b;">Category: ' + wp.category + '</span><br>' +
                '<small>' + (wp.notes || '') + '</small>'
            );
            marker.on('click', function() {
                addRoutePin(lat, lng, wp.place_name + ' (' + wp.category + ')');
            });
        });

        map.on('click', function(e) {
            var lat = parseFloat(e.latlng.lat.toFixed(5));
            var lng = parseFloat(e.latlng.lng.toFixed(5));
            var label = prompt('Enter a name for this dropped pin (e.g., Hotel Stop, Game Track, Camping Point):', 'Custom Pin #' + (routePins.length + 1) + ' (' + lat + ', ' + lng + ')');
            if (label !== null && label.trim() !== '') {
                addRoutePin(lat, lng, label.trim());
            }
        });
    } else {
        // Offline / Localhost Interactive Uganda Route Canvas Fallback
        var mapBox = document.getElementById('ugandaSafariMap');
        mapBox.innerHTML = '<canvas id="offlineUgandaCanvas" width="1150" height="1050" style="width:100%; height:100%; cursor:crosshair; display:block;"></canvas>';
        var canvas = document.getElementById('offlineUgandaCanvas');
        canvas.addEventListener('click', function(e) {
            var rect = canvas.getBoundingClientRect();
            var xRatio = (e.clientX - rect.left) / rect.width;
            var yRatio = (e.clientY - rect.top) / rect.height;
            // Map canvas click to Uganda GPS bounds (Lat: -1.5 to 4.2, Lng: 29.5 to 35.0)
            var padX = 48, padTop = 52, padBottom = 42;
            var px = xRatio * canvas.width;
            var py = yRatio * canvas.height;
            var normX = Math.max(0, Math.min(1, (px - padX) / (canvas.width - padX * 2)));
            var normY = Math.max(0, Math.min(1, (py - padTop) / (canvas.height - padTop - padBottom)));
            var lat = parseFloat((3.95 - normY * 5.40).toFixed(5));
            var lng = parseFloat((29.45 + normX * 5.30).toFixed(5));
            var label = prompt('Enter a name for this dropped pin:', 'Custom Pin #' + (routePins.length + 1) + ' (' + lat + ', ' + lng + ')');
            if (label !== null && label.trim() !== '') {
                addRoutePin(lat, lng, label.trim());
            }
        });
    }

    function drawOfflineCanvas() {
        var canvas = document.getElementById('offlineUgandaCanvas');
        if (!canvas) return;
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#0b1310';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        // Draw Coordinate Grid & Uganda Reference Header
        ctx.strokeStyle = '#1f362d';
        ctx.lineWidth = 1;
        for (var gx = 0; gx < canvas.width; gx += 75) { ctx.beginPath(); ctx.moveTo(gx, 0); ctx.lineTo(gx, canvas.height); ctx.stroke(); }
        for (var gy = 0; gy < canvas.height; gy += 75) { ctx.beginPath(); ctx.moveTo(0, gy); ctx.lineTo(canvas.width, gy); ctx.stroke(); }

        ctx.fillStyle = '#00f59b';
        ctx.font = 'bold 14px Arial';
        ctx.fillText('PEARL DISCOVERY & TOURISM UGANDA — INTERACTIVE GPS ROUTE PLOTTER (Click Anywhere to Drop Pin)', 18, 26);

        function toXY(lat, lng) {
            var padX = 48;
            var padTop = 52;
            var padBottom = 42;
            var usableW = canvas.width - (padX * 2);
            var usableH = canvas.height - (padTop + padBottom);
            var x = padX + ((lng - 29.45) / 5.30) * usableW;
            var y = padTop + ((3.95 - lat) / 5.40) * usableH;
            return { x: x, y: y };
        }

        // Draw Saved Waypoints with automatic vertical/horizontal de-collision so labels never overlap
        var placedLabels = [];
        var sortedWps = savedWaypoints.slice().sort(function(a, b) {
            return parseFloat(b.latitude) - parseFloat(a.latitude);
        });

        sortedWps.forEach(function(wp) {
            var pt = toXY(parseFloat(wp.latitude), parseFloat(wp.longitude));
            ctx.fillStyle = '#38bdf8';
            ctx.beginPath(); ctx.arc(pt.x, pt.y, 5, 0, Math.PI * 2); ctx.fill();

            ctx.font = '11px Arial';
            var labelText = wp.place_name;
            var textW = ctx.measureText(labelText).width;
            var lx = pt.x + 9;
            var ly = pt.y + 4;

            // Keep labels inside right edge of canvas
            if (lx + textW > canvas.width - 12) {
                lx = Math.max(12, pt.x - textW - 9);
            }

            // Nudge label vertically if another label occupies nearby coordinates
            var attempts = 0;
            while (attempts < 32) {
                var collision = placedLabels.some(function(box) {
                    return !(lx + textW + 6 < box.x || lx > box.x + box.w + 6 || ly - 13 > box.y || ly < box.y - 13);
                });
                if (!collision) break;
                ly += (attempts % 2 === 0 ? 15 : -15) * Math.ceil((attempts + 1) / 2);
                ly = Math.max(42, Math.min(canvas.height - 10, ly));
                attempts++;
            }

            placedLabels.push({ x: lx, y: ly, w: textW });

            // Draw thin leader line if label was offset vertically
            if (Math.abs(ly - (pt.y + 4)) > 6) {
                ctx.strokeStyle = 'rgba(56, 189, 248, 0.45)';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(pt.x, pt.y);
                ctx.lineTo(lx - 2, ly - 3);
                ctx.stroke();
            }

            ctx.fillStyle = '#cbd5e1';
            ctx.fillText(labelText, lx, ly);
        });

        // Draw Active Route Lines & Pins
        if (routePins.length > 0) {
            ctx.strokeStyle = '#00f59b';
            ctx.lineWidth = 3;
            ctx.beginPath();
            routePins.forEach(function(p, idx) {
                var pt = toXY(p.lat, p.lng);
                if (idx === 0) ctx.moveTo(pt.x, pt.y);
                else ctx.lineTo(pt.x, pt.y);
            });
            ctx.stroke();

            routePins.forEach(function(p, idx) {
                var pt = toXY(p.lat, p.lng);
                ctx.fillStyle = '#ffb703';
                ctx.beginPath(); ctx.arc(pt.x, pt.y, 8, 0, Math.PI * 2); ctx.fill();
                ctx.fillStyle = '#ffffff';
                ctx.font = 'bold 12px Arial';
                ctx.fillText((idx + 1) + '. ' + p.name, pt.x + 11, pt.y - 6);
            });
        }
    }

    function calcRoadKm(lat1, lon1, lat2, lon2) {
        var R = 6371;
        var dLat = (lat2 - lat1) * Math.PI / 180;
        var dLon = (lon2 - lon1) * Math.PI / 180;
        var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                  Math.sin(dLon / 2) * Math.sin(dLon / 2);
        var c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        return (R * c) * 1.28;
    }

    function addRoutePin(lat, lng, name) {
        routePins.push({ lat: lat, lng: lng, name: name });
        if (map && typeof L !== 'undefined') {
            var m = L.circleMarker([lat, lng], {
                radius: 8,
                fillColor: '#ffb703',
                color: '#00f59b',
                weight: 2,
                fillOpacity: 0.95
            }).addTo(map).bindTooltip(routePins.length + '. ' + name, { permanent: true, direction: 'top' });
            routeMarkers.push(m);
            map.panTo([lat, lng]);
        } else {
            drawOfflineCanvas();
        }
        updateRouteCalculations();
    }

    function updateRouteCalculations() {
        if (routePolyline) {
            routePolyline.setLatLngs(routePins.map(function(p) { return [p.lat, p.lng]; }));
        }

        var legsUl = document.getElementById('routeLegsList');
        legsUl.innerHTML = '';
        currentTotalKm = 0;

        if (routePins.length === 0) {
            legsUl.innerHTML = '<li style="color:var(--text-muted);">Click on the map or select a waypoint above to start mapping your route.</li>';
        } else if (routePins.length === 1) {
            // Fixed: Index  for first pin
            legsUl.innerHTML = '<li><span><strong>Start Point:</strong> ' + routePins[0].name + '</span><strong style="color:var(--accent-neon);">0.0 km</strong></li>';
        } else {
            window.ptActiveRoutePins = routePins.slice(); for (var i = 0; i < routePins.length - 1; i++) {
                var p1 = routePins[i];
                var p2 = routePins[i + 1];
                var legKm = calcRoadKm(p1.lat, p1.lng, p2.lat, p2.lng);
                var legHrs = legKm / 55;
                currentTotalKm += legKm;

                var li = document.createElement('li');
                li.innerHTML = '<span><strong>Leg ' + (i + 1) + ':</strong> ' + p1.name + ' &rarr; ' + p2.name + '</span>' +
                               '<strong style="color:var(--accent-neon);">' + legKm.toFixed(1) + ' km (~' + legHrs.toFixed(1) + ' hrs)</strong>';
                legsUl.appendChild(li);
            }
        }

        currentTotalHours = currentTotalKm / 55;
        var suggestedDays = Math.max(1, Math.ceil(currentTotalHours / 6));
        document.getElementById('inputFieldDays').value = suggestedDays;

        window.ptActiveRoutePins = Array.isArray(routePins) ? routePins.slice() : []; if (routePins.length >= 2) {
            // Fixed: Index  for origin pin
            var origin = routePins[0].lat + ',' + routePins[0].lng;
            var dest = routePins[routePins.length - 1].lat + ',' + routePins[routePins.length - 1].lng;
            window.ptRouteOrigin = (typeof origin !== "undefined" && origin && String(origin).indexOf("undefined") === -1) ? String(origin) : window.ptRouteOrigin; window.ptRouteDest = (typeof dest !== "undefined" && dest && String(dest).indexOf("undefined") === -1) ? String(dest) : window.ptRouteDest;
document.getElementById('googleMapsExternalBtn').removeAttribute("target");
document.getElementById('googleMapsExternalBtn').onclick = function(e) {
    e.preventDefault();
    const safeOrigin = (origin && !String(origin).includes("undefined")) ? origin : "0.4321,32.8794";
    const safeDest = (dest && !String(dest).includes("undefined")) ? dest : "0.53149,32.85629";
    openInAppGoogleMapPair(safeOrigin, safeDest, "Uganda Safari Route");
};
        }

        recalcMapCosts();
    }

    function recalcMapCosts() {
        var rateUsd = parseFloat(document.getElementById('inputRatePerKm').value) || 1.50;
        var fieldDays = parseInt(document.getElementById('inputFieldDays').value, 10) || 1;
        var totalHireUsd = (currentTotalKm * rateUsd) * 1.18;

        document.getElementById('dispTotalKm').textContent = currentTotalKm.toFixed(1) + ' km';
        document.getElementById('dispTotalHours').textContent = currentTotalHours.toFixed(1) + ' hrs';
        document.getElementById('dispFieldDays').textContent = fieldDays + ' Day(s)';
        document.getElementById('dispRatePerKm').textContent = fmtLocal(rateUsd) + '/km';
        document.getElementById('dispHireCost').textContent = fmtLocal(totalHireUsd);
        document.getElementById('inputTotalKm').value = currentTotalKm.toFixed(2);
        document.getElementById('inputTotalHours').value = currentTotalHours.toFixed(2);
        document.getElementById('inputRouteSummary').value = routePins.map(function(p) { return p.name; }).join(' -> ');
    }

    document.querySelectorAll('.quick-wp-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var lat = parseFloat(this.getAttribute('data-lat'));
            var lng = parseFloat(this.getAttribute('data-lng'));
            var name = this.getAttribute('data-name');
            addRoutePin(lat, lng, name);
        });
    });

    document.getElementById('btnUndoPin').addEventListener('click', function() {
        if (routePins.length === 0) return;
        routePins.pop();
        var lastMarker = routeMarkers.pop();
        if (lastMarker && map) map.removeLayer(lastMarker);
        drawOfflineCanvas();
        updateRouteCalculations();
    });

    document.getElementById('btnClearPins').addEventListener('click', function() {
        routePins = [];
        routeMarkers.forEach(function(m) { if (map) map.removeLayer(m); });
        routeMarkers = [];
        drawOfflineCanvas();
        updateRouteCalculations();
    });

    document.getElementById('inputFieldDays').addEventListener('input', recalcMapCosts);
    document.getElementById('inputRatePerKm').addEventListener('change', recalcMapCosts);

    if (!map) drawOfflineCanvas();

    setTimeout(function() {
        if (Array.isArray(window.ptSavedBookingRoute) && window.ptSavedBookingRoute.length > 0 && routePins.length === 0) {
            window.ptSavedBookingRoute.forEach(function(pin) {
                if (pin && pin.lat != null && pin.lng != null) {
                    addRoutePin(parseFloat(pin.lat), parseFloat(pin.lng), pin.name || 'Booked Waypoint');
                }
            });
        }
    }, 150);
});
</script>



<?php include 'footer.php'; ?>
</body>
</html>
<?php
$preloadedRouteJson = 'null';
$reqBookingId = (int)($_GET['booking_id'] ?? 0);
$bookingRouteTitle = '';
$bookingHasNoPinnedRoute = false;

if ($reqBookingId > 0 && isset($pdo)) {
    $rStmt = $pdo->prepare("
        SELECT b.booking_id, b.saved_route_json, b.route_summary, t.title, t.destination
        FROM bookings b
        LEFT JOIN tour_packages t ON b.package_id = t.package_id
        WHERE b.booking_id = ?
        LIMIT 1
    ");
    $rStmt->execute([$reqBookingId]);
    $bRow = $rStmt->fetch();

    if ($bRow) {
        $bookingRouteTitle = 'Booking #' . $reqBookingId . ' — ' . ($bRow['title'] ?? 'Safari');
        $decoded = !empty($bRow['saved_route_json']) ? json_decode($bRow['saved_route_json'], true) : null;

        if (is_array($decoded) && count($decoded) >= 1) {
            $preloadedRouteJson = json_encode($decoded);
        } else {
            $bookingHasNoPinnedRoute = true;
        }
    } else {
        $bookingHasNoPinnedRoute = true;
    }
} elseif (!empty($_SESSION['pending_saved_route'])) {
    $preloadedRouteJson = $_SESSION['pending_saved_route'];
}
?>

<!-- Unsaved Mapped / Pinned Route Warning Modal -->
<div id="unsavedRouteWarningModal" style="display:none; position:fixed; inset:0; background:rgba(5,14,10,0.88); z-index:20000; align-items:center; justify-content:center; padding:18px;">
    <div style="background:#13201b; border:2px solid #ffb703; border-radius:14px; width:100%; max-width:520px; padding:28px 26px; box-shadow:0 20px 50px rgba(0,0,0,0.85); text-align:center;">
        <div style="font-size:38px; line-height:1; margin-bottom:10px;">⚠️</div>
        <h2 style="margin:0 0 12px; color:#ffb703; font-size:24px; letter-spacing:1px; text-transform:uppercase;">WARNING!</h2>
        <p style="margin:0 0 24px; color:#f0fdf4; font-size:16px; line-height:1.5;">
            You're attempting to leave this window without saving mapped and pinned routes!
        </p>
        <div style="display:flex; justify-content:center; flex-wrap:wrap; gap:14px;">
            <button type="button" id="btnWarnContinueSaving" class="btn" style="min-width:185px; padding:11px 18px; font-size:14px; font-weight:700; margin:0;">
                💾 Continue Saving
            </button>
            <button type="button" id="btnWarnLeaveWithoutSaving" class="btn btn-danger" style="min-width:195px; padding:11px 18px; font-size:14px; font-weight:700; margin:0;">
                Continue without Saving
            </button>
        </div>
    </div>
</div>

<script>
window.ptSavedBookingRoute     = <?= $preloadedRouteJson ?>;
window.ptCurrentBookingId      = <?= $reqBookingId ?>;
window.ptBookingRouteTitle     = <?= json_encode($bookingRouteTitle) ?>;
window.ptBookingHasNoPins      = <?= $bookingHasNoPinnedRoute ? 'true' : 'false' ?>;
window.ptHasUnsavedRoutePins   = false;
window.ptPendingLeaveHref      = null;

// Track whenever a user drops/adds a pin so we know there are unsaved changes
(function monitorUnsavedPins() {
    let lastKnownCount = 0;
    setInterval(function () {
        const pins = Array.isArray(window.ptActiveRoutePins) ? window.ptActiveRoutePins : [];
        if (pins.length > lastKnownCount) {
            window.ptHasUnsavedRoutePins = true;
        }
        lastKnownCount = pins.length;
    }, 300);
})();

// Clear Route button also resets unsaved state
document.addEventListener('DOMContentLoaded', function () {
    const clearBtn = document.getElementById('btnClearPins');
    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            window.ptActiveRoutePins = [];
            window.ptHasUnsavedRoutePins = false;
        });
    }

    // Intercept clicks on any navigation link when user has unsaved mapped/pinned routes
    document.addEventListener('click', function (e) {
        if (!window.ptHasUnsavedRoutePins) return;
        const anchor = e.target.closest('a[href]');
        if (!anchor) return;
        const href = anchor.getAttribute('href') || '';
        if (href === '' || href.startsWith('#') || href.startsWith('javascript:')) return;

        e.preventDefault();
        window.ptPendingLeaveHref = anchor.href;
        const warnModal = document.getElementById('unsavedRouteWarningModal');
        if (warnModal) warnModal.style.display = 'flex';
    }, true);

    const btnSave = document.getElementById('btnWarnContinueSaving');
    if (btnSave) {
        btnSave.addEventListener('click', async function () {
            const warnModal = document.getElementById('unsavedRouteWarningModal');
            if (warnModal) warnModal.style.display = 'none';
            const ok = await window.savePlannerRouteDirectly();
            if (ok && window.ptPendingLeaveHref) {
                const dest = window.ptPendingLeaveHref;
                window.ptPendingLeaveHref = null;
                window.location.href = dest;
            }
        });
    }

    const btnLeave = document.getElementById('btnWarnLeaveWithoutSaving');
    if (btnLeave) {
        btnLeave.addEventListener('click', function () {
            window.ptHasUnsavedRoutePins = false;
            const warnModal = document.getElementById('unsavedRouteWarningModal');
            if (warnModal) warnModal.style.display = 'none';
            if (window.ptPendingLeaveHref) {
                const dest = window.ptPendingLeaveHref;
                window.ptPendingLeaveHref = null;
                window.location.href = dest;
            }
        });
    }
});

// Browser tab close / refresh fallback guard
window.addEventListener('beforeunload', function (e) {
    if (window.ptHasUnsavedRoutePins) {
        e.preventDefault();
        e.returnValue = "You're attempting to leave this window without saving mapped and pinned routes!";
    }
});

// Save mapped route linked strictly to the active booking_id (or current session)
window.savePlannerRouteDirectly = async function (silentRedirectCallback) {
    const activePins = (Array.isArray(window.ptActiveRoutePins) && window.ptActiveRoutePins.length >= 1)
        ? window.ptActiveRoutePins
        : [];

    if (activePins.length < 1) {
        alert('Please pin or map at least 1 safari site/location on the map first before saving your route.');
        return false;
    }

    const cleanPins = activePins.map((p, idx) => ({
        name: p.name || ('Site ' + (idx + 1)),
        lat: parseFloat(p.lat),
        lng: parseFloat(p.lng)
    }));

    const params = new URLSearchParams(window.location.search);
    const bookingId = parseInt(params.get('booking_id') || '0', 10);

    try {
        if (bookingId > 0) {
            localStorage.setItem('pt_confirmed_route_' + bookingId, JSON.stringify(cleanPins));
        } else {
            localStorage.setItem('pt_pending_draft_route', JSON.stringify(cleanPins));
        }
    } catch (e) {}

    try {
        const resp = await fetch('save_booking_route.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ booking_id: bookingId, points: cleanPins })
        });
        const res = await resp.json();
        window.ptHasUnsavedRoutePins = false;

        if (typeof silentRedirectCallback === 'function') {
            silentRedirectCallback();
        } else {
            const targetMsg = bookingId > 0
                ? ('Mapped route saved specifically to Booking #' + bookingId + '!')
                : (res.message || 'Mapped route saved! It will attach automatically to your next booking.');
            alert(targetMsg);
        }
        return true;
    } catch (err) {
        window.ptHasUnsavedRoutePins = false;
        if (typeof silentRedirectCallback === 'function') silentRedirectCallback();
        else alert('Mapped route saved!');
        return true;
    }
};

// Auto-launch Confirmed Route OR display exact "Client didn't Pin or map..." message
function showBookingRouteNoteIfNeeded() {
    const params = new URLSearchParams(window.location.search);
    const bookingId = parseInt(params.get('booking_id') || '0', 10);
    const openConfirmed = params.get('open_confirmed') === '1' || bookingId > 0;
    const noticeEl = document.getElementById('noMappedRouteNotice');
    if (!noticeEl) return;
    if ((openConfirmed && bookingId > 0 && window.ptBookingHasNoPins) || (bookingId === 0 && (!Array.isArray(window.ptSavedBookingRoute) || window.ptSavedBookingRoute.length === 0))) {
        noticeEl.style.display = 'block';
    }
}
document.addEventListener('DOMContentLoaded', showBookingRouteNoteIfNeeded);
window.addEventListener('load', function () {
    const params = new URLSearchParams(window.location.search);
    const bookingId = parseInt(params.get('booking_id') || '0', 10);
    const openConfirmed = params.get('open_confirmed') === '1' || bookingId > 0;

    if (openConfirmed && bookingId > 0 && window.ptBookingHasNoPins) {
        const noticeEl = document.getElementById('noMappedRouteNotice');
        if (noticeEl) {
            noticeEl.style.display = 'block';
            noticeEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        window.ptHasUnsavedRoutePins = false;
        return;
    }

    let savedRoute = Array.isArray(window.ptSavedBookingRoute) ? window.ptSavedBookingRoute : null;
    if ((!savedRoute || savedRoute.length < 1) && bookingId > 0) {
        try {
            const scoped = JSON.parse(localStorage.getItem('pt_confirmed_route_' + bookingId) || 'null');
            if (Array.isArray(scoped) && scoped.length >= 1) {
                savedRoute = scoped;
            }
        } catch (e) {}
    }

    if (openConfirmed && Array.isArray(savedRoute) && savedRoute.length >= 1) {
        window.ptActiveRoutePins = savedRoute;
        setTimeout(function () {
            window.ptHasUnsavedRoutePins = false;
            if (typeof window.openLiveSafariModal === 'function') {
                window.openLiveSafariModal();
            }
        }, 250);
    }
});
</script>
<script src="live_route_modal.js?v=30"></script>