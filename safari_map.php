<?php
require 'db.php';
require_once 'currency_helper.php';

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
    } elseif ($travelDate <= date('Y-m-d')) {
        $feedback = "Error: Departure date must be in the future.";
    } else {
        $packageCostUsd = (float)$pkg['price_usd'] * $numGuests;
        $vehicleHireUsd = $totalKm * $ratePerKmUsd;
        $grandTotalUsd  = $packageCostUsd + $vehicleHireUsd;

        $note = "Custom Mapped Route ({$totalKm} km, {$totalHours} hrs, {$fieldDays} field days @ \${$ratePerKmUsd}/km)";

        $ins = $pdo->prepare("
            INSERT INTO bookings (
                user_id, package_id, travel_date, num_guests, total_cost, status_reason,
                route_summary, total_distance_km, total_travel_hours, field_days, hire_rate_per_km_usd
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $_SESSION['user_id'], $packageId, $travelDate, $numGuests, $grandTotalUsd, $note,
            $routeSummary, $totalKm, $totalHours, $fieldDays, $ratePerKmUsd
        ]);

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

$waypoints = $pdo->query("SELECT * FROM tour_waypoints ORDER BY category ASC, place_name ASC")->fetchAll();
$packages  = $pdo->query("SELECT package_id, title, price_usd, duration_days FROM tour_packages ORDER BY package_id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Live Safari Route &amp; Pin-Drop Map - Pearl Trails Tours &amp; Travel Uganda Ltd</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cloudflare.com" />
    <style>
        #ugandaSafariMap {
            height: 480px;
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
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" id="btnUndoPin" class="btn btn-edit"> &#8634; Undo Last Pin</button>
            <button type="button" id="btnClearPins" class="btn btn-danger"> Clear Route</button>
            <button type="button" id="googleMapsExternalBtn" class="btn" onclick="window.openLiveSafariModal()">&#128506; Open Live Google Maps (In-App)</button>
        </div>
    </div>

    <?php if ($feedback): ?>
        <div class="alert <?= strpos($feedback, 'Error') === 0 ? 'error' : '' ?>"><?= htmlspecialchars($feedback) ?></div>
    <?php endif; ?>

    <!-- Saved Waypoints Quick-Add Bar -->
    <div class="card" style="margin-bottom:14px; padding:12px 16px;">
        <strong style="color:var(--accent-neon); font-size:13px;"> Quick-Add Official Waypoints (Hotels, Tour Sites, Camping &amp; Landing Sites):</strong>
        <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:8px;">
            <?php foreach ($waypoints as $wp): ?>
                <button type="button"
                        class="btn btn-edit quick-wp-btn"
                        data-lat="<?= (float)$wp['latitude'] ?>"
                        data-lng="<?= (float)$wp['longitude'] ?>"
                        data-name="<?= htmlspecialchars($wp['place_name'] . ' (' . $wp['category'] . ')') ?>"
                        style="padding:6px 10px; font-size:12px; margin:0;">
                    + <?= htmlspecialchars($wp['place_name']) ?> <small style="color:#ffb703;">[<?= htmlspecialchars($wp['category']) ?>]</small>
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
        <div class="metric-box"><small>Total Vehicle Hire Cost</small><strong id="dispHireCost" style="color:#ffb703;"><?= formatMoney(0) ?></strong></div>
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
                            <?= htmlspecialchars($pkg['title']) ?> (Base: <?= formatMoney((float)$pkg['price_usd']) ?>/guest)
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
                    <a href="login.php" class="btn" style="width:100%; box-sizing:border-box; margin-top:10px;">Login to Book Mapped Route</a>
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
            attribution: '&copy; OpenStreetMap | Pearl Trails Tours & Travel Uganda Ltd'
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
        mapBox.innerHTML = '<canvas id="offlineUgandaCanvas" width="900" height="460" style="width:100%; height:100%; cursor:crosshair; display:block;"></canvas>';
        var canvas = document.getElementById('offlineUgandaCanvas');
        canvas.addEventListener('click', function(e) {
            var rect = canvas.getBoundingClientRect();
            var xRatio = (e.clientX - rect.left) / rect.width;
            var yRatio = (e.clientY - rect.top) / rect.height;
            // Map canvas click to Uganda GPS bounds (Lat: -1.5 to 4.2, Lng: 29.5 to 35.0)
            var lat = parseFloat((4.2 - yRatio * 5.7).toFixed(5));
            var lng = parseFloat((29.5 + xRatio * 5.5).toFixed(5));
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
        ctx.fillText('PEARL TRAILS UGANDA  INTERACTIVE GPS ROUTE PLOTTER (Click Anywhere to Drop Pin)', 18, 26);

        function toXY(lat, lng) {
            var x = ((lng - 29.5) / 5.5) * canvas.width;
            var y = ((4.2 - lat) / 5.7) * canvas.height;
            return { x: x, y: y };
        }

        // Draw Saved Waypoints
        savedWaypoints.forEach(function(wp) {
            var pt = toXY(parseFloat(wp.latitude), parseFloat(wp.longitude));
            ctx.fillStyle = '#38bdf8';
            ctx.beginPath(); ctx.arc(pt.x, pt.y, 5, 0, Math.PI * 2); ctx.fill();
            ctx.fillStyle = '#9eb3aa';
            ctx.font = '11px Arial';
            ctx.fillText(wp.place_name, pt.x + 8, pt.y + 4);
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
            legsUl.innerHTML = '<li><span><strong>Start Point:</strong> ' + routePins.name + '</span><strong style="color:var(--accent-neon);">0.0 km</strong></li>';
        } else {
            for (var i = 0; i < routePins.length - 1; i++) {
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

        if (routePins.length >= 2) {
            // Fixed: Index  for origin pin
            var origin = routePins.lat + ',' + routePins.lng;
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
        var totalHireUsd = currentTotalKm * rateUsd;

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
});
</script>



<?php include 'footer.php'; ?>
</body>
</html>










<script>
// Live tracker that automatically records EVERY pin plotted on the main Leaflet map
window.ptLivePlottedPins = [];
window.ptMainLeafletMap = null;

(function installLiveLeafletHook() {
    if (typeof L === 'undefined') return;

    // Hook into L.Map to grab reference to the main map instance
    if (L.Map && L.Map.addInitHook) {
        L.Map.addInitHook(function() {
            if (this._container && this._container.id !== 'inAppLiveLeafletCanvas') {
                window.ptMainLeafletMap = this;
            }
        });
    }

    // Hook into L.Marker so every marker added or removed on the main map updates live
    if (L.Marker && L.Marker.addInitHook) {
        L.Marker.addInitHook(function() {
            const marker = this;
            marker.on('add', function() {
                if (marker._map && marker._map._container && marker._map._container.id !== 'inAppLiveLeafletCanvas') {
                    window.syncMainMapMarkers(marker._map);
                }
            });
            marker.on('remove', function() {
                if (window.ptMainLeafletMap) {
                    window.syncMainMapMarkers(window.ptMainLeafletMap);
                }
            });
        });
    }
})();

window.syncMainMapMarkers = function(mapInstance) {
    if (!mapInstance || typeof mapInstance.eachLayer !== 'function') return;
    const freshPins = [];
    mapInstance.eachLayer(function(layer) {
        if (typeof L !== 'undefined' && layer instanceof L.Marker) {
            const ll = layer.getLatLng();
            if (ll && typeof ll.lat === 'number' && typeof ll.lng === 'number') {
                let title = 'Mapped Site ' + (freshPins.length + 1);
                if (layer.options && layer.options.title) {
                    title = layer.options.title;
                } else if (layer.getPopup && layer.getPopup()) {
                    const clean = String(layer.getPopup().getContent() || '')
                        .replace(/<br\s*\/?>/gi, ' - ')
                        .replace(/<[^>]*>/g, '')
                        .replace(/\s+/g, ' ')
                        .trim();
                    if (clean) title = clean.split('Lat:')[0].trim().slice(0, 48);
                }
                freshPins.push({ name: title, lat: ll.lat, lng: ll.lng });
            }
        }
    });
    window.ptLivePlottedPins = freshPins;
};

// Intercept clicks on #googleMapsExternalBtn
document.addEventListener('click', function(e) {
    const trigger = e.target.closest('#googleMapsExternalBtn, [data-live-google-map]');
    if (trigger) {
        e.preventDefault();
        e.stopPropagation();
        if (window.ptMainLeafletMap) {
            window.syncMainMapMarkers(window.ptMainLeafletMap);
        }
        window.openLiveSafariModal(trigger.getAttribute('data-dest') || '');
    }
}, true);

const UGANDA_SAFARI_COORDS = {
    'nagojje': { name: 'Pearl Trails HQ (Nagojje, Mukono)', lat: 0.432100, lng: 32.879400 },
    'kampala': { name: 'Kampala City Center', lat: 0.347596, lng: 32.582520 },
    'entebbe': { name: 'Entebbe International Airport', lat: 0.042360, lng: 32.443500 },
    'bwindi': { name: 'Bwindi Impenetrable National Park (Buhoma)', lat: -0.985200, lng: 29.615600 },
    'buhoma': { name: 'Buhoma Lodge (Bwindi)', lat: -0.985200, lng: 29.615600 },
    'murchison': { name: 'Murchison Falls National Park (Paraa)', lat: 2.275600, lng: 31.571400 },
    'paraa': { name: 'Paraa Safari Lodge (Murchison Falls)', lat: 2.275600, lng: 31.571400 },
    'queen elizabeth': { name: 'Queen Elizabeth National Park (Mweya)', lat: -0.193200, lng: 29.898600 },
    'mweya': { name: 'Mweya Safari Lodge (Queen Elizabeth)', lat: -0.193200, lng: 29.898600 },
    'kazinga': { name: 'Kazinga Channel (Queen Elizabeth NP)', lat: -0.205400, lng: 29.892100 },
    'kibale': { name: 'Kibale Forest National Park (Kanyanchu)', lat: 0.486600, lng: 30.390500 },
    'lake mburo': { name: 'Lake Mburo National Park', lat: -0.606700, lng: 30.946900 },
    'kidepo': { name: 'Kidepo Valley National Park (Apoka)', lat: 3.896500, lng: 33.788500 },
    'jinja': { name: 'Source of the Nile (Jinja)', lat: 0.447860, lng: 33.202610 },
    'sipi': { name: 'Sipi Falls (Kapchorwa)', lat: 1.336400, lng: 34.374200 },
    'bunyonyi': { name: 'Lake Bunyonyi (Kabale)', lat: -1.292500, lng: 29.914200 },
    'rwenzori': { name: 'Rwenzori Mountains National Park', lat: 0.386000, lng: 29.871000 },
    'ziwa': { name: 'Ziwa Rhino Sanctuary (Nakasongola)', lat: 1.474200, lng: 32.091900 },
    'semuliki': { name: 'Semuliki National Park', lat: 0.840000, lng: 30.160000 },
    'mgahinga': { name: 'Mgahinga Gorilla National Park', lat: -1.373600, lng: 29.627500 }
};

function resolveDestinationCoord(text) {
    if (!text) return null;
    const lower = text.toLowerCase();
    for (const key of Object.keys(UGANDA_SAFARI_COORDS)) {
        if (lower.includes(key)) return UGANDA_SAFARI_COORDS[key];
    }
    return null;
}

window.collectAllSafariWaypoints = function(explicitDest) {
    // 1. Always prioritize freshly plotted pins on the main map!
    if (Array.isArray(window.ptLivePlottedPins) && window.ptLivePlottedPins.length >= 2) {
        return window.ptLivePlottedPins.map(p => ({ ...p }));
    }

    // 2. Check booked destination query parameter (?destination=...)
    const params = new URLSearchParams(window.location.search);
    const bookedDest = explicitDest || params.get('destination') || params.get('park') || params.get('route') || '';
    const matched = resolveDestinationCoord(bookedDest);
    if (matched) {
        return [
            UGANDA_SAFARI_COORDS['nagojje'],
            UGANDA_SAFARI_COORDS['kampala'],
            matched
        ];
    }

    // 3. Fallback default if user opened modal before plotting 2+ pins
    return [
        UGANDA_SAFARI_COORDS['nagojje'],
        UGANDA_SAFARI_COORDS['jinja']
    ];
};

function calcAerialKm(lat1, lon1, lat2, lon2) {
    const R = 6371;
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLon = (lon2 - lon1) * Math.PI / 180;
    const a = Math.sin(dLat/2) * Math.sin(dLat/2) +
              Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
              Math.sin(dLon/2) * Math.sin(dLon/2);
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function formatDurationHrs(hoursFloat) {
    const totalMins = Math.round(hoursFloat * 60);
    const hrs = Math.floor(totalMins / 60);
    const mins = totalMins % 60;
    if (hrs === 0) return mins + ' mins';
    return hrs + ' hr ' + (mins > 0 ? mins + ' mins' : '');
}

let inAppLeafletMap = null;
let inAppRouteLayerGroup = null;
let inAppBaseLayers = {};
let lastComputedRouteData = null;

window.openLiveSafariModal = async function(explicitDest) {
    const points = window.collectAllSafariWaypoints(explicitDest);

    let modal = document.getElementById('inAppMapModal');
    if (!modal) {
        modal = document.createElement('div');
        modal.id = 'inAppMapModal';
        modal.style.cssText = 'display:flex; position:fixed; inset:0; background:rgba(4,10,8,0.94); z-index:999999; align-items:center; justify-content:center; padding:12px;';
        modal.innerHTML = `
            <div style="background:#13201b; border:1px solid #00f59b; border-radius:12px; width:100%; max-width:1200px; height:90vh; display:flex; flex-direction:column; overflow:hidden;">
                <div style="display:flex; justify-content:space-between; align-items:center; padding:10px 16px; background:#0b1310; border-bottom:1px solid #243b32; flex-wrap:wrap; gap:10px;">
                    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                        <button type="button" id="closeInAppMapBtn" class="btn btn-danger" style="padding:6px 12px; margin:0;">&times; Close Window</button>
                        <strong id="inAppMapTitle" style="color:#00f59b; font-size:15px;">&#128506; Mapped Routes with Their Calculated Distances and Time</strong>
                    </div>
                    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                        <select id="inAppTravelModeFilter" style="margin:0; padding:5px 9px; font-size:12.5px; background:#13201b; color:#00f59b; border:1px solid #00f59b; border-radius:6px;">
                            <option value="all">Mode: All (Car, Cycle &amp; Foot)</option>
                            <option value="car">Mode: By Car (4x4 Safari)</option>
                            <option value="cycle">Mode: By Cycle</option>
                            <option value="foot">Mode: By Foot (Trekking)</option>
                        </select>
                        <select id="inAppTileLayer" style="margin:0; padding:5px 9px; font-size:12.5px; background:#13201b; color:#f0fdf4; border:1px solid #243b32; border-radius:6px;">
                            <option value="google_hybrid">Map View: Google Hybrid (Satellite + Roads)</option>
                            <option value="google_streets">Map View: Google Road Map</option>
                            <option value="osm">Map View: OpenStreetMap Topo</option>
                        </select>
                    </div>
                </div>

                <!-- Dynamic Summary KPI Strip -->
                <div id="routeSummaryKpis" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:8px; padding:10px 14px; background:#0e1915; border-bottom:1px solid #243b32; font-size:12.5px;">
                    <div>Calculating live road network...</div>
                </div>

                <!-- Interactive Split View: Live Map Canvas + Segment Breakdown -->
                <!-- Interactive Split View: Live Map Canvas + Segment Breakdown -->
                <div style="display:grid; grid-template-columns:1.45fr 1fr; flex:1; min-height:0;" id="modalSplitBody">
                    <div id="inAppLiveLeafletCanvas" style="width:100%; height:100%; min-height:440px; background:#09110e; position:relative; z-index:1;"></div>
                    <div style="overflow-y:auto; padding:12px; background:#0b1310; border-left:1px solid #243b32;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                            <h4 style="margin:0; color:#ffb703; font-size:13.5px;">&#128205; Segment-by-Segment Route Breakdown</h4>
                            <span id="mappedSitesBadge" style="background:#13201b; color:#00f59b; border:1px solid #00f59b; padding:2px 8px; border-radius:12px; font-size:11px;">0 Sites</span>
                        </div>
                        <div id="routeLegsBreakdown" style="font-size:12px; color:#e2f1ec;">Loading leg distances...</div>
                    </div>
                </div>
            </div>`;
        document.body.appendChild(modal);

        if (window.innerWidth < 780) {
            document.getElementById('modalSplitBody').style.gridTemplateColumns = '1fr';
        }

        document.getElementById('closeInAppMapBtn').onclick = function() {
            modal.style.display = 'none';
        };

        document.getElementById('inAppTravelModeFilter').onchange = function() {
            if (lastComputedRouteData) window.renderRouteSummaryAndTable(lastComputedRouteData);
        };
    }

    modal.style.display = 'flex';
    document.getElementById('inAppMapTitle').innerHTML = '&#128506; Mapped Routes with Their Calculated Distances and Time';
    document.getElementById('mappedSitesBadge').textContent = points.length + ' Mapped Sites';
    document.getElementById('routeSummaryKpis').innerHTML = 'Recalculating live road paths for ' + points.length + ' mapped sites...';

    if (!inAppLeafletMap && typeof L !== 'undefined') {
        inAppLeafletMap = L.map('inAppLiveLeafletCanvas').setView([points[0].lat, points[0].lng], 8);

        const gHost = ['mt1', 'google', 'com'].join('.');
const osmHost = ['tile', 'openstreetmap', 'org'].join('.');
inAppBaseLayers = {
    google_hybrid: L.tileLayer('https://' + gHost + '/vt/lyrs=y&x={x}&y={y}&z={z}', { maxZoom: 19, attribution: 'Google Hybrid' }),
    google_streets: L.tileLayer('https://' + gHost + '/vt/lyrs=m&x={x}&y={y}&z={z}', { maxZoom: 19, attribution: 'Google Maps' }),
    osm: L.tileLayer('https://' + osmHost + '/{z}/{x}/{y}.png', { maxZoom: 19, attribution: 'OpenStreetMap' })
};
inAppBaseLayers.google_hybrid.addTo(inAppLeafletMap);

        document.getElementById('inAppTileLayer').onchange = function() {
            const chosen = this.value;
            Object.keys(inAppBaseLayers).forEach(k => {
                if (inAppLeafletMap.hasLayer(inAppBaseLayers[k])) {
                    inAppLeafletMap.removeLayer(inAppBaseLayers[k]);
                }
            });
            if (inAppBaseLayers[chosen]) {
                inAppBaseLayers[chosen].addTo(inAppLeafletMap);
            }
        };

        inAppRouteLayerGroup = L.layerGroup().addTo(inAppLeafletMap);
    }

    setTimeout(() => { if (inAppLeafletMap) inAppLeafletMap.invalidateSize(true); }, 150);

    const coordStr = points.map(p => p.lng.toFixed(6) + ',' + p.lat.toFixed(6)).join(';');
    let osrmData = null;
    try {
        const osrmServer = 'router.' + 'project-osrm.org';
        const resp = await fetch('https://' + osrmServer + '/route/v1/driving/' + coordStr + '?overview=full&geometries=geojson&steps=false');
        if (resp.ok) osrmData = await resp.json();
    } catch (e) {}

    if (inAppRouteLayerGroup) inAppRouteLayerGroup.clearLayers();

    const latLngList = points.map(p => [p.lat, p.lng]);
    points.forEach((p, idx) => {
        const badge = idx === 0 ? 'START' : (idx === points.length - 1 ? 'END' : 'STOP ' + idx);
        if (inAppRouteLayerGroup) {
            L.marker([p.lat, p.lng])
                .bindPopup('<strong>[' + badge + '] ' + p.name + '</strong><br>Lat: ' + p.lat.toFixed(5) + ', Lng: ' + p.lng.toFixed(5)).bindTooltip(badge + ': ' + p.name, { permanent: true, direction: 'top', offset: [0, -10] })
                .addTo(inAppRouteLayerGroup);
        }
    });

    if (inAppRouteLayerGroup) {
        L.polyline(latLngList, { color: '#ffb703', weight: 2.5, dashArray: '6, 8', opacity: 0.85 })
            .bindTooltip('Aerial (Straight-Line) Distance Path')
            .addTo(inAppRouteLayerGroup);
    }

    const osrmRoute = (osrmData && osrmData.routes && osrmData.routes[0]) ? osrmData.routes[0] : null;
    if (osrmRoute && osrmRoute.geometry && inAppRouteLayerGroup) {
        const roadLatLngs = osrmRoute.geometry.coordinates.map(c => [c[1], c[0]]);
        const roadPoly = L.polyline(roadLatLngs, { color: '#00f59b', weight: 5, opacity: 0.94 })
            .bindTooltip('Actual Usable Road Path')
            .addTo(inAppRouteLayerGroup);
        inAppLeafletMap.fitBounds(roadPoly.getBounds(), { padding: [30, 30] });
    } else if (inAppLeafletMap && latLngList.length >= 2) {
        inAppLeafletMap.fitBounds(L.latLngBounds(latLngList), { padding: [30, 30] });
    }

    let totalAerialKm = 0;
    let totalRoadKm = 0;
    let totalCarHrs = 0;
    const legs = [];

    for (let i = 0; i < points.length - 1; i++) {
        const pA = points[i];
        const pB = points[i + 1];
        const aerialKm = calcAerialKm(pA.lat, pA.lng, pB.lat, pB.lng);
        const legObj = (osrmRoute && osrmRoute.legs && osrmRoute.legs[i]) ? osrmRoute.legs[i] : null;
        const roadKm = legObj ? (legObj.distance / 1000) : (aerialKm * 1.28);
        const carHrs = legObj ? (legObj.duration / 3600) : (roadKm / 55);
        const cycleHrs = roadKm / 16;
        const footHrs  = roadKm / 4.8;

        totalAerialKm += aerialKm;
        totalRoadKm   += roadKm;
        totalCarHrs   += carHrs;

        legs.push({
            index: i + 1,
            fromName: pA.name,
            toName: pB.name,
            aerialKm,
            roadKm,
            carHrs,
            cycleHrs,
            footHrs
        });
    }

    lastComputedRouteData = {
        totalAerialKm,
        totalRoadKm,
        totalCarHrs,
        totalCycleHrs: totalRoadKm / 16,
        totalFootHrs: totalRoadKm / 4.8,
        legs
    };

    window.renderRouteSummaryAndTable(lastComputedRouteData);
};

window.renderRouteSummaryAndTable = function(data) {
    const modeFilter = (document.getElementById('inAppTravelModeFilter') || {}).value || 'all';

    let modeKpiHtml = '';
    if (modeFilter === 'car') {
        modeKpiHtml = `
            <div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #38bdf8;">
                <span style="color:#94a3b8; display:block;">&#128665; Total Time (By Car)</span>
                <strong style="color:#38bdf8; font-size:15px;">${formatDurationHrs(data.totalCarHrs)}</strong>
            </div>`;
    } else if (modeFilter === 'cycle') {
        modeKpiHtml = `
            <div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #a78bfa;">
                <span style="color:#94a3b8; display:block;">&#128690; Total Time (By Cycle)</span>
                <strong style="color:#a78bfa; font-size:15px;">${formatDurationHrs(data.totalCycleHrs)}</strong>
            </div>`;
    } else if (modeFilter === 'foot') {
        modeKpiHtml = `
            <div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #f472b6;">
                <span style="color:#94a3b8; display:block;">&#128694; Total Time (By Foot)</span>
                <strong style="color:#f472b6; font-size:15px;">${formatDurationHrs(data.totalFootHrs)}</strong>
            </div>`;
    } else {
        modeKpiHtml = `
            <div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #38bdf8;">
                <span style="color:#94a3b8; display:block;">&#128665; Total Time (By Car)</span>
                <strong style="color:#f0fdf4; font-size:14px;">${formatDurationHrs(data.totalCarHrs)}</strong>
            </div>
            <div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #a78bfa;">
                <span style="color:#94a3b8; display:block;">&#128690; By Cycle / &#128694; By Foot</span>
                <strong style="color:#f0fdf4; font-size:13px;">${formatDurationHrs(data.totalCycleHrs)} / ${formatDurationHrs(data.totalFootHrs)}</strong>
            </div>`;
    }

    document.getElementById('routeSummaryKpis').innerHTML = `
        <div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #ffb703;">
            <span style="color:#94a3b8; display:block;">Total Aerial Distance</span>
            <strong style="color:#ffb703; font-size:15px;">${data.totalAerialKm.toFixed(1)} km</strong>
        </div>
        <div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #00f59b;">
            <span style="color:#94a3b8; display:block;">Total Actual Road Distance</span>
            <strong style="color:#00f59b; font-size:15px;">${data.totalRoadKm.toFixed(1)} km</strong>
        </div>
        ${modeKpiHtml}`;

    let legsHtml = '<table style="width:100%; border-collapse:collapse; font-size:11.5px;">' +
        '<tr style="border-bottom:1px solid #243b32; color:#94a3b8; text-align:left;">' +
        '<th style="padding:5px;">Segment</th><th style="padding:5px;">Aerial</th><th style="padding:5px;">Road</th><th style="padding:5px;">Travel Time</th></tr>';

    data.legs.forEach(leg => {
        let timeCell = '';
        if (modeFilter === 'car') {
            timeCell = `&#128665; <strong style="color:#38bdf8;">${formatDurationHrs(leg.carHrs)}</strong>`;
        } else if (modeFilter === 'cycle') {
            timeCell = `&#128690; <strong style="color:#a78bfa;">${formatDurationHrs(leg.cycleHrs)}</strong>`;
        } else if (modeFilter === 'foot') {
            timeCell = `&#128694; <strong style="color:#f472b6;">${formatDurationHrs(leg.footHrs)}</strong>`;
        } else {
            timeCell = `
                &#128665; <strong>${formatDurationHrs(leg.carHrs)}</strong><br>
                &#128690; ${formatDurationHrs(leg.cycleHrs)}<br>
                &#128694; ${formatDurationHrs(leg.footHrs)}`;
        }

        legsHtml += `
            <tr style="border-bottom:1px solid #1c2e27;">
                <td style="padding:6px 5px;"><strong>${leg.index}.</strong> ${leg.fromName} &rarr; ${leg.toName}</td>
                <td style="padding:6px 5px; color:#ffb703;">${leg.aerialKm.toFixed(1)} km</td>
                <td style="padding:6px 5px; color:#00f59b;"><strong>${leg.roadKm.toFixed(1)} km</strong></td>
                <td style="padding:6px 5px;">${timeCell}</td>
            </tr>`;
    });
    legsHtml += '</table>';

    document.getElementById('routeLegsBreakdown').innerHTML = legsHtml;
};
</script>