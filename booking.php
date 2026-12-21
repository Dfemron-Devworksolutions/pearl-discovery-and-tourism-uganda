<?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
}
require_once 'db.php';
require_once 'currency_helper.php';
require_once 'booking_data_helper.php';

try { initBookingCatalogSystem($pdo); } catch (Throwable $initErr) { $feedback = "Error: Catalog init — " . $initErr->getMessage(); }

$isAdmin = (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin');
$subMenu = $_GET['tab'] ?? 'accommodation';
$validTabs = [
    'accommodation' => '🏨 Accommodation (Hotels & Safari Lodges)',
    'heritage'      => '🏛️ UG Heritage Sites',
    'other_site'    => '🌿 Other Tourism Sites',
    'vehicle'       => '🚙 Tour Vehicles',
    'destination'   => '🗺️ Destinations (Districts & Cities)',
    'visa'          => '🛂 Visa and Permit Processing',
    'guide'         => '🧭 Tour Guides'
];
if (!isset($validTabs[$subMenu])) {
    $subMenu = 'accommodation';
}

$feedback = $_SESSION['booking_page_msg'] ?? '';
unset($_SESSION['booking_page_msg']);

// Helper to parse "Activity Name:Price" lines from Admin form into JSON
function parseLineItemsToJson(string $rawLines): string {
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', trim($rawLines)) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (str_contains($line, ':')) {
            [$label, $price] = array_map('trim', explode(':', $line, 2));
            $out[] = ['name' => $label, 'price' => (float)$price];
        } else {
            $out[] = ['name' => $line, 'price' => 0.0];
        }
    }
    return json_encode($out);
}

// 1. ADMIN: Add or Update Catalog Item (Hotels, Heritage Sites, Vehicles, Guides, Visas)
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_catalog_item'])) {
    $editId     = (int)($_POST['item_id'] ?? 0);
    $category   = $_POST['category'] ?? 'accommodation';
    $name       = trim($_POST['name'] ?? '');
    $district   = trim($_POST['district_city'] ?? 'Kampala');
    $locDetails = trim($_POST['location_details'] ?? '');
    $stars      = max(1, min(5, (int)($_POST['star_rating'] ?? 4)));
    $distKm     = max(0, (int)($_POST['distance_from_kampala_km'] ?? 0));
    $timeHrs    = max(0.2, (float)($_POST['travel_time_hours'] ?? 1.0));
    $maxGroup   = max(1, (int)($_POST['max_group_limit'] ?? 12));
    $priceDay   = max(0, (float)($_POST['price_day_usd'] ?? 0));
    $priceDN    = max(0, (float)($_POST['price_day_night_usd'] ?? 0));
    $intro      = trim($_POST['intro_background'] ?? '');
    $actsJson   = parseLineItemsToJson($_POST['activities_lines'] ?? '');
    $servJson   = parseLineItemsToJson($_POST['services_lines'] ?? '');
    $retTab     = $_POST['return_tab'] ?? $category;

    if ($name !== '' && $locDetails !== '') {
        if ($editId > 0) {
            $upd = $pdo->prepare("
                UPDATE booking_catalog_items SET
                category=?, name=?, district_city=?, location_details=?, star_rating=?,
                distance_from_kampala_km=?, travel_time_hours=?, max_group_limit=?,
                price_day_usd=?, price_day_night_usd=?, intro_background=?, activities_json=?, services_json=?
                WHERE item_id=?
            ");
            $upd->execute([$category, $name, $district, $locDetails, $stars, $distKm, $timeHrs, $maxGroup, $priceDay, $priceDN, $intro, $actsJson, $servJson, $editId]);
            $_SESSION['booking_page_msg'] = "Updated '$name' successfully.";
        } else {
            $ins = $pdo->prepare("
                INSERT INTO booking_catalog_items
                (category, name, district_city, location_details, star_rating, distance_from_kampala_km, travel_time_hours, max_group_limit, price_day_usd, price_day_night_usd, intro_background, activities_json, services_json)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([$category, $name, $district, $locDetails, $stars, $distKm, $timeHrs, $maxGroup, $priceDay, $priceDN, $intro, $actsJson, $servJson]);
            $_SESSION['booking_page_msg'] = "Added '$name' to booking catalog.";
        }
    } else {
        $_SESSION['booking_page_msg'] = "Error: Name and Location details are required.";
    }
    header("Location: booking.php?tab=" . urlencode($retTab));
    exit;
}

// 2. ADMIN: Delete Catalog Item
if ($isAdmin && isset($_GET['delete_item'])) {
    $delId = (int)$_GET['delete_item'];
    $retTab = $_GET['tab'] ?? 'accommodation';
    $pdo->prepare("DELETE FROM booking_catalog_items WHERE item_id = ?")->execute([$delId]);
    $_SESSION['booking_page_msg'] = "Catalog item #$delId removed.";
    header("Location: booking.php?tab=" . urlencode($retTab));
    exit;
}

// 3. TOURIST / USER: Submit Custom Booking with Full Route, Duration, Guests, Activities, Services & Vehicle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_payment_mode_popup']) && isset($_SESSION['user_id'])) {
    $pmBookingId = (int)($_POST['pm_booking_id'] ?? 0);
    $pmMethod    = trim((string)($_POST['pm_method'] ?? 'Bank EFT Transfer'));
    $pmRef       = trim((string)($_POST['pm_reference'] ?? ('PTU-EFT-' . strtoupper(substr(uniqid(), -6)))));
    $pmAccount   = trim((string)($_POST['pm_sender_account'] ?? ''));

    $bCheck = $pdo->prepare("SELECT booking_id, total_cost FROM bookings WHERE booking_id = ? AND user_id = ?");
    $bCheck->execute([$pmBookingId, (int)$_SESSION['user_id']]);
    $bRow = $bCheck->fetch(PDO::FETCH_ASSOC);

    if ($bRow) {
        $amtUsd = (float)$bRow['total_cost'];
        $insPay = $pdo->prepare("
            INSERT INTO payments (booking_id, user_id, amount_paid_usd, payment_method, transaction_ref, transaction_reference, currency_code, amount_in_currency, payment_type, payment_status)
            VALUES (?, ?, ?, ?, ?, ?, 'USD', ?, 'Full', 'Pending')
        ");
        $insPay->execute([$pmBookingId, (int)$_SESSION['user_id'], $amtUsd, $pmMethod . ($pmAccount ? " ($pmAccount)" : ''), $pmRef, $pmRef, $amtUsd]);
        $pdo->prepare("UPDATE bookings SET status_reason = CONCAT(COALESCE(status_reason, ''), ?) WHERE booking_id = ?")
            ->execute([" | Payment Submitted via $pmMethod (Ref: $pmRef)", $pmBookingId]);
        header("Location: my_bookings.php?paid_submitted=1&booking_id=" . $pmBookingId);
        exit;
    }
}

$choosePayBooking = null;
if (isset($_GET['choose_payment']) && $_GET['choose_payment'] === '1' && isset($_SESSION['user_id'])) {
    $cpId = (int)($_GET['booking_id'] ?? 0);
    if ($cpId > 0) {
        $cpStmt = $pdo->prepare("
            SELECT b.booking_id, b.travel_date, b.num_guests, b.total_cost, b.route_summary, t.title, t.destination
            FROM bookings b
            LEFT JOIN tour_packages t ON b.package_id = t.package_id
            WHERE b.booking_id = ? AND b.user_id = ?
        ");
        $cpStmt->execute([$cpId, (int)$_SESSION['user_id']]);
        $choosePayBooking = $cpStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_custom_booking'])) {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }

    $itemId       = (int)($_POST['primary_item_id'] ?? 0);
    $fromLoc      = trim($_POST['from_location'] ?? 'Kampala / Entebbe Airport');
    $travelDate   = $_POST['travel_date'] ?? '';
    $durationDays = max(1, (int)($_POST['duration_days'] ?? 1));
    $stayMode     = ($_POST['stay_mode'] ?? 'Day & Night') === 'Day Only' ? 'Day Only' : 'Day & Night';
    $numGuests    = max(1, (int)($_POST['num_guests'] ?? 1));
    $vehicleId    = (int)($_POST['vehicle_item_id'] ?? 0);
    $specialNotes = trim($_POST['special_notes'] ?? '');
    $retTab       = $_POST['return_tab'] ?? 'accommodation';

    $itemStmt = $pdo->prepare("SELECT * FROM booking_catalog_items WHERE item_id = ?");
    $itemStmt->execute([$itemId]);
    $item = $itemStmt->fetch();

    if (!$item) {
        $feedback = "Error: Please select a valid hotel, heritage site, or service to book.";
    } elseif ($travelDate <= date('Y-m-d')) {
        $feedback = "Error: Travel date must be in the future.";
    } elseif ($numGuests > (int)$item['max_group_limit']) {
        $feedback = "Error: Group size ($numGuests) exceeds maximum limit of {$item['max_group_limit']} guests for {$item['name']}.";
    } else {
        $unitStayUsd = ($stayMode === 'Day Only') ? (float)$item['price_day_usd'] : (float)$item['price_day_night_usd'];
        $siteStayTotalUsd = $unitStayUsd * $durationDays * $numGuests;

        // Calculate selected activities
        $chosenActs = $_POST['chosen_activities'] ?? [];
        $actCatalog = json_decode($item['activities_json'] ?? '[]', true) ?: [];
        $actMap = [];
        foreach ((is_array($actCatalog) ? $actCatalog : []) as $a) { if (is_array($a) && isset($a['name'])) { $actMap[$a['name']] = (float)($a['price'] ?? 0); } elseif (is_string($a)) { $actMap[$a] = 0.0; } }
        $actNames = [];
        $actTotalUsd = 0.0;
        foreach ($chosenActs as $cName) {
            if (isset($actMap[$cName])) {
                $actNames[] = $cName . ' ($' . number_format($actMap[$cName], 2) . ')';
                $actTotalUsd += ($actMap[$cName] * $numGuests);
            }
        }

        // Calculate selected services
        $chosenServs = $_POST['chosen_services'] ?? [];
        $servCatalog = json_decode($item['services_json'] ?? '[]', true) ?: [];
        $servMap = [];
        foreach ((is_array($servCatalog) ? $servCatalog : []) as $s) { if (is_array($s) && isset($s['name'])) { $servMap[$s['name']] = (float)($s['price'] ?? 0); } elseif (is_string($s)) { $servMap[$s] = 0.0; } }
        $servNames = [];
        $servTotalUsd = 0.0;
        foreach ($chosenServs as $sName) {
            if (isset($servMap[$sName])) {
                $servNames[] = $sName . ' ($' . number_format($servMap[$sName], 2) . ')';
                $servTotalUsd += ($servMap[$sName] * $durationDays);
            }
        }

        // Calculate optional Tour Vehicle
        $vehName = 'None / Own Transport';
        $vehUnitUsd = 0.0;
        $vehTotalUsd = 0.0;
        if ($vehicleId > 0) {
            $vStmt = $pdo->prepare("SELECT name, price_day_usd, max_group_limit FROM booking_catalog_items WHERE item_id = ? AND category = 'vehicle'");
            $vStmt->execute([$vehicleId]);
            $veh = $vStmt->fetch();
            if ($veh) {
                $vehName = $veh['name'];
                $vehUnitUsd = (float)$veh['price_day_usd'];
                $vehiclesNeeded = max(1, (int)ceil($numGuests / max(1, (int)$veh['max_group_limit'])));
                $vehTotalUsd = $vehUnitUsd * $durationDays * $vehiclesNeeded;
                if ($vehiclesNeeded > 1) {
                    $vehName .= " (x{$vehiclesNeeded} vehicles for {$numGuests} guests)";
                }
            }
        }

        $actServTotalUsd = $actTotalUsd + $servTotalUsd;
        $subTotalUsd     = $siteStayTotalUsd + $actServTotalUsd + $vehTotalUsd;
        $vatAmountUsd    = round($subTotalUsd * 0.18, 2);
        $grandTotalUsd   = round($subTotalUsd + $vatAmountUsd, 2);
        $toDestLabel     = $item['name'] . ' — ' . $item['location_details'] . ' (' . $item['district_city'] . ')';

        $insBook = $pdo->prepare("
            INSERT INTO custom_bookings
            (user_id, sub_menu, primary_item_id, primary_item_name, from_location, to_destination, distance_km, travel_time_hours, duration_days, stay_mode, num_guests, max_group_limit, selected_activities, selected_services, vehicle_type, vehicle_unit_price_usd, vehicle_total_usd, site_stay_total_usd, activities_services_total_usd, grand_total_usd, travel_date, special_notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insBook->execute([
            (int)$_SESSION['user_id'],
            $item['category'],
            (int)$item['item_id'],
            $item['name'],
            $fromLoc,
            $toDestLabel,
            (int)$item['distance_from_kampala_km'],
            (float)$item['travel_time_hours'],
            $durationDays,
            $stayMode,
            $numGuests,
            (int)$item['max_group_limit'],
            !empty($actNames) ? implode(', ', $actNames) : 'Standard Entry',
            !empty($servNames) ? implode(', ', $servNames) : 'Standard Included Services',
            $vehName,
            $vehUnitUsd,
            $vehTotalUsd,
            $siteStayTotalUsd,
            $actServTotalUsd,
            $grandTotalUsd,
            $travelDate,
            $specialNotes
        ]);

        // Sync into main tour_packages & bookings so it appears in My Bookings, Records Manager, Finances, Payment Checkout & E-Tickets
        $pkgTitle = $item['name'] . ' [' . strtoupper(str_replace('_', ' ', $item['category'])) . ' • ' . $stayMode . ']';
        $pkgDest  = $item['district_city'] . ' — ' . $item['location_details'];
        $pkgDesc  = "From: $fromLoc | Distance: {$item['distance_from_kampala_km']} km (~{$item['travel_time_hours']} hrs) | Vehicle: $vehName";

        $findPkg = $pdo->prepare("SELECT package_id FROM tour_packages WHERE title = ? AND destination = ? LIMIT 1");
        $findPkg->execute([$pkgTitle, $pkgDest]);
        $linkedPkgId = (int)$findPkg->fetchColumn();

        if ($linkedPkgId <= 0) {
            $insPkg = $pdo->prepare("INSERT INTO tour_packages (title, destination, duration_days, price_usd, max_capacity, description) VALUES (?, ?, ?, ?, ?, ?)");
            $insPkg->execute([$pkgTitle, $pkgDest, $durationDays, $unitStayUsd, (int)$item['max_group_limit'], $pkgDesc]);
            $linkedPkgId = (int)$pdo->lastInsertId();
        }

        $actSummary  = !empty($actNames) ? implode(', ', $actNames) : 'Standard Entry';
        $servSummary = !empty($servNames) ? implode(', ', $servNames) : 'Standard Included Services';
        $fullReason  = "From: $fromLoc -> {$item['district_city']} ({$item['distance_from_kampala_km']}km, ~{$item['travel_time_hours']}h) | {$durationDays}d ($stayMode) | Activities: $actSummary | Services: $servSummary | Vehicle: $vehName (Unit: $" . number_format($vehUnitUsd, 2) . ", Total: $" . number_format($vehTotalUsd, 2) . ")" . (" | Sub-Total: $" . number_format($subTotalUsd, 2) . " + VAT (18%): $" . number_format($vatAmountUsd, 2)) . ($specialNotes !== '' ? " | Note: $specialNotes" : "");

        [$origLat, $origLng] = getUgandaDistrictCoordinates($fromLoc);
        [$destLat, $destLng] = getUgandaDistrictCoordinates($item['name'] . ' ' . $item['district_city'] . ' ' . $item['location_details']);
        $routePinsArr = [
            ['name' => $fromLoc . ' (Origin)', 'lat' => round($origLat, 5), 'lng' => round($origLng, 5)],
            ['name' => $item['name'] . ' (' . $item['district_city'] . ')', 'lat' => round($destLat, 5), 'lng' => round($destLng, 5)]
        ];
        $savedRouteJson  = json_encode($routePinsArr);
        $routeSummaryStr = $fromLoc . ' -> ' . $item['name'] . ' (' . $item['district_city'] . ')';
        $distKmVal       = max(1, (float)$item['distance_from_kampala_km']);
        $hrsVal          = max(0.5, (float)$item['travel_time_hours']);
        $ratePerKm       = $distKmVal > 0 ? round($vehTotalUsd / $distKmVal, 2) : 0.00;

        try {
            $insMainBook = $pdo->prepare("
                INSERT INTO bookings (
                    user_id, package_id, travel_date, num_guests, total_cost, status, status_reason,
                    route_summary, total_distance_km, total_travel_hours, field_days, hire_rate_per_km_usd, saved_route_json
                ) VALUES (?, ?, ?, ?, ?, 'Pending', ?, ?, ?, ?, ?, ?, ?)
            ");
            $insMainBook->execute([
                (int)$_SESSION['user_id'],
                $linkedPkgId,
                $travelDate,
                $numGuests,
                $grandTotalUsd,
                $fullReason,
                $routeSummaryStr,
                $distKmVal,
                $hrsVal,
                $durationDays,
                $ratePerKm,
                $savedRouteJson
            ]);
        } catch (Throwable $e) {
            $insMainBook = $pdo->prepare("INSERT INTO bookings (user_id, package_id, travel_date, num_guests, total_cost, status, status_reason) VALUES (?, ?, ?, ?, ?, 'Pending', ?)");
            $insMainBook->execute([(int)$_SESSION['user_id'], $linkedPkgId, $travelDate, $numGuests, $grandTotalUsd, $fullReason]);
        }
        $newMainBookingId = (int)$pdo->lastInsertId();

        // Mark custom_bookings row as synced so helper never duplicates it
        $lastCustomId = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE custom_bookings SET special_notes = CONCAT(COALESCE(special_notes,''), ' [SYNCED_MAIN]') WHERE user_id = ? AND primary_item_id = ? ORDER BY custom_booking_id DESC LIMIT 1")
            ->execute([(int)$_SESSION['user_id'], (int)$item['item_id']]);

        if (function_exists('triggerAdminAlert')) {
            $uName = $_SESSION['full_name'] ?? ('User #' . $_SESSION['user_id']);
            triggerAdminAlert(
                $pdo,
                'NEW_CUSTOM_BOOKING',
                'INFO',
                '📅 New Custom Booking #' . $newMainBookingId,
                "$uName booked {$item['name']} ({$item['district_city']}) from $fromLoc for {$durationDays} day(s), {$numGuests} guest(s). Grand Total: $" . number_format($grandTotalUsd, 2),
                'booking.php'
            );
        }

        header("Location: booking.php?choose_payment=1&booking_id=" . $newMainBookingId);
        exit;
    }
}

// Fetch Catalog Items for Current Tab
$selectedDistrict = trim($_GET['district'] ?? '');
if ($subMenu === 'destination') {
    if ($selectedDistrict !== '') {
        $stmt = $pdo->prepare("SELECT * FROM booking_catalog_items WHERE district_city LIKE ? AND category IN ('accommodation','heritage','other_site') ORDER BY star_rating DESC, name ASC");
        $stmt->execute(['%' . $selectedDistrict . '%']);
    } else {
        $stmt = $pdo->query("SELECT * FROM booking_catalog_items WHERE category IN ('accommodation','heritage','other_site') ORDER BY district_city ASC, star_rating DESC");
    }
} elseif ($subMenu === 'visa') {
    $stmt = $pdo->query("SELECT * FROM booking_catalog_items WHERE category IN ('visa','permit') ORDER BY FIELD(category,'visa','permit'), star_rating DESC, item_id ASC");
} else {
    $stmt = $pdo->prepare("SELECT * FROM booking_catalog_items WHERE category = ? ORDER BY star_rating DESC, item_id ASC");
    $stmt->execute([$subMenu]);
}
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
$visaItems   = array_values(array_filter($items, fn($r) => $r['category'] === 'visa'));
$permitItems = array_values(array_filter($items, fn($r) => $r['category'] === 'permit'));

// Fetch all Tour Vehicles so user can attach a vehicle to any booking
$allVehicles = $pdo->query("SELECT * FROM booking_catalog_items WHERE category = 'vehicle' ORDER BY price_day_usd ASC")->fetchAll(PDO::FETCH_ASSOC);
$ugDistricts = getUgandaDistrictsAndCities();
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Custom Safari, Hotel &amp; Heritage Booking - Pearl Discovery and Tourism Uganda</title>
    <link rel="stylesheet" href="style.css?v=2026">
    <style>\n                html, body { max-width: 100%; overflow-x: hidden; overflow-y: auto !important; height: auto !important; }
        .container { height: auto !important; max-height: none !important; overflow: visible !important; }
        .catalog-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: 18px; margin-top: 16px; height: auto !important; max-height: none !important; overflow: visible !important; }
        .sub-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin: 14px 0 18px; }
        .sub-tabs .btn { margin: 0; font-size: 13px; padding: 8px 13px; transition: transform 0.18s ease, box-shadow 0.18s ease; }
        .sub-tabs .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,245,155,0.22); }
        .catalog-card {
            background: #13201b;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 18px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s ease, border-color 0.2s ease;
        }
        .catalog-card:hover { transform: translateY(-3px); border-color: var(--accent-neon); }
        .star-badge { color: #ffb703; font-size: 14px; font-weight: 700; letter-spacing: 1px; }
        .meta-pill {
            display: inline-block;
            background: #0b1310;
            border: 1px solid var(--border-color);
            color: var(--accent-neon);
            font-size: 12px;
            padding: 4px 9px;
            border-radius: 6px;
            margin: 3px 4px 3px 0;
        }
        .tag-list { margin: 8px 0; padding-left: 18px; font-size: 13px; color: #e2f1ec; }
        .tag-list li { margin-bottom: 3px; }
        .admin-editor-box {
            background: #13201b;
            border: 1px solid var(--accent-neon);
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 20px;
        }
        .booking-modal-bg {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(11, 19, 16, 0.88);
            z-index: 10000;
            align-items: center;
            justify-content: center;
            padding: 14px;
            overflow-y: auto;
        }
        .booking-modal-card {
            background: #13201b;
            border: 1.5px solid var(--accent-neon);
            border-radius: 12px;
            width: 100%;
            max-width: 720px;
            max-height: 92vh;
            overflow-y: auto;
            padding: 22px;
        }
    </style>
<style>
.catalog-grid { display: grid !important; opacity: 1 !important; visibility: visible !important; height: auto !important; max-height: none !important; overflow: visible !important; }
.catalog-card { display: flex !important; opacity: 1 !important; visibility: visible !important; }
</style>
<style>
.sub-tabs {
    display: flex !important;
    flex-wrap: nowrap !important;
    align-items: stretch !important;
    gap: 6px !important;
    width: 100% !important;
    margin: 12px 0 16px !important;
    overflow-x: auto;
}
.sub-tabs a.btn {
    flex: 1 1 0 !important;
    min-width: 0 !important;
    margin: 0 !important;
    padding: 10px 6px !important; min-height: 46px !important;
    font-size: 11px !important;
    font-weight: 700 !important;
    line-height: 1.25 !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    text-align: center !important;
    white-space: normal !important;
    border-radius: 7px !important;
    box-sizing: border-box !important;
}
@media (max-width: 900px) {
    .sub-tabs { flex-wrap: wrap !important; }
    .sub-tabs a.btn { flex: 1 1 calc(33.33% - 6px) !important; }
}
</style>
<style>
:root { --bg-dark: #0b1310; --card-dark: #13201b; --border-color: #1e332b; --accent-neon: #00f59b; --accent-neon-soft: rgba(0,245,155,0.12); --text-muted: #9eb3aa; }
html, body { background: #0b1310 !important; color: #f0fdf4 !important; font-family: 'Segoe UI', system-ui, sans-serif; margin: 0; padding: 0; }
.sub-tabs a.btn { background: #00f59b !important; color: #05140e !important; text-decoration: none !important; border: 1px solid #00f59b !important; }
.sub-tabs a.btn.btn-edit { background: #ffb703 !important; color: #0b1310 !important; border: 1px solid #ffb703 !important; }
</style>
</head>
<body>
<?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} include 'navbar.php'; ?>

<div class="container">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; width:100%;">
        <h2 style="margin:0;">🌍 Uganda Custom Discovery &amp; Safari Booking Center</h2>
        <span style="font-size:13px; font-weight:700; color:var(--accent-neon); background:var(--accent-neon-soft); border:1px solid rgba(0,245,155,0.35); padding:6px 14px; border-radius:20px; white-space:nowrap; flex-shrink:0; margin-left:auto;">
            1 USD = <?= number_format($currentRate, 2) ?> <?= htmlspecialchars($activeCurrency) ?>
        </span>
    </div>
    <p style="margin:6px 0 0; color:#e2f1ec; font-size:17.5px; line-height:1.55; width:100%; max-width:none;">
        Book Hotels &amp; Safari Lodges, Uganda Heritage Sites, Vehicles, Destinations by District/City, Visa and Permit Processing &amp; Specialist Guides.
    </p>

    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if ($feedback !== ''): ?>
        <div class="alert <?= str_starts_with($feedback, 'Error:') ? 'error' : '' ?>" style="margin-top:12px;">
            <?= htmlspecialchars($feedback) ?>
        </div>
    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>

    <!-- 7 Sub-Menu Tabs -->
    <div class="sub-tabs">
        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if (isset($_SESSION['user_id'])): ?>
            <a href="index.php" class="btn btn-edit" style="border-color:var(--accent-neon);">📦 Safari Packages</a>
            <a href="index.php?offers=1" class="btn btn-edit" style="border-color:#ffb703; color:#ffb703;">🔥 Special Offers</a>
        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} foreach ($validTabs as $key => $label): ?>
            <a href="booking.php?tab=<?= urlencode($key) ?>" class="btn <?= $subMenu === $key ? '' : 'btn-edit' ?>">
                <?= htmlspecialchars($label) ?>
            </a>
        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endforeach; ?>
    </div>

    <!-- Destination Filter Bar (All Uganda Districts & Cities Linked to Tourism Sites) -->
    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if ($subMenu === 'destination'): ?>
        <div style="background:#13201b; border:1px solid var(--border-color); border-left:4px solid #ffb703; border-radius:10px; padding:14px 16px; margin-bottom:16px;">
            <form method="GET" style="display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin:0;">
                <input type="hidden" name="tab" value="destination">
                <label style="margin:0; color:#ffb703; font-weight:700;">📍 Choose Uganda District or City:</label>
                <select name="district" onchange="this.form.submit()" style="margin:0; width:100%; max-width:520px; flex:1;">
                    <option value="">-- All Uganda Districts &amp; Cities (Show All Linked Sites) --</option>
                    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} foreach ($ugDistricts as $distKey => $distDesc): ?>
                        <option value="<?= htmlspecialchars($distKey) ?>" <?= $selectedDistrict === $distKey ? 'selected' : '' ?>>
                            <?= htmlspecialchars($distDesc) ?>
                        </option>
                    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endforeach; ?>
                </select>
                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if ($selectedDistrict !== ''): ?>
                    <a href="booking.php?tab=destination" class="btn btn-edit" style="margin:0;">Show All Districts</a>
                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
            </form>
        </div>
    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>

    <!-- ADMIN PANEL: Add or Edit Hotels, Heritage Sites, Activities, Services, Vehicles, Guides -->
    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if ($isAdmin): ?>
        <details class="admin-editor-box" id="adminCatalogDrawer">
            <summary style="cursor:pointer; font-weight:700; color:var(--accent-neon); font-size:15px;">
                🛠️ Admin Catalog Manager: Add or Update Hotels, Heritage Sites, Activities, Services &amp; Prices
            </summary>
            <form method="POST" style="margin-top:14px;">
                <input type="hidden" name="save_catalog_item" value="1">
                <input type="hidden" name="item_id" id="admItemId" value="0">
                <input type="hidden" name="return_tab" value="<?= htmlspecialchars($subMenu) ?>">

                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
                    <div>
                        <label>Category / Sub-Menu *</label>
                        <select name="category" id="admCategory">
                            <option value="accommodation" <?= $subMenu === 'accommodation' ? 'selected' : '' ?>>Accommodation (Hotel / Safari Lodge)</option>
                            <option value="heritage" <?= $subMenu === 'heritage' ? 'selected' : '' ?>>UG Heritage Site</option>
                            <option value="other_site" <?= $subMenu === 'other_site' ? 'selected' : '' ?>>Other Tourism Site</option>
                            <option value="vehicle" <?= $subMenu === 'vehicle' ? 'selected' : '' ?>>Tour Vehicle</option>
                            <option value="visa" <?= $subMenu === 'visa' ? 'selected' : '' ?>>A. Visa Processing</option>
                            <option value="permit">B. Permit Processing (Tour &amp; Park Permits)</option>
                            <option value="guide" <?= $subMenu === 'guide' ? 'selected' : '' ?>>Tour Guide</option>
                        </select>
                    </div>
                    <div>
                        <label>Hotel / Heritage Site / Vehicle Name *</label>
                        <input type="text" name="name" id="admName" placeholder="e.g., Chobe Safari Lodge" required>
                    </div>
                    <div>
                        <label>Uganda District / City *</label>
                        <input type="text" name="district_city" id="admDistrict" placeholder="e.g., Nwoya / Masindi" required>
                    </div>
                    <div>
                        <label>Exact Location Details *</label>
                        <input type="text" name="location_details" id="admLocation" placeholder="e.g., North Bank River Nile, Murchison" required>
                    </div>
                    <div>
                        <label>Star Ranking (1–5 Stars)</label>
                        <select name="star_rating" id="admStars">
                            <option value="5">★★★★★ (5 Star)</option>
                            <option value="4" selected>★★★★☆ (4 Star)</option>
                            <option value="3">★★★☆☆ (3 Star)</option>
                            <option value="2">★★☆☆☆ (2 Star)</option>
                            <option value="1">★☆☆☆☆ (1 Star)</option>
                        </select>
                    </div>
                    <div>
                        <label>Distance from Kampala (km)</label>
                        <input type="number" name="distance_from_kampala_km" id="admDistKm" value="100" min="0">
                    </div>
                    <div>
                        <label>Est. Travel Time (Hours)</label>
                        <input type="number" step="0.1" name="travel_time_hours" id="admTimeHrs" value="2.0" min="0.2">
                    </div>
                    <div>
                        <label>Group Limit (Max Guests)</label>
                        <input type="number" name="max_group_limit" id="admMaxGroup" value="12" min="1">
                    </div>
                    <div>
                        <label>Price Per Day (USD) *</label>
                        <input type="number" step="0.01" name="price_day_usd" id="admPriceDay" value="50.00" min="0" required>
                    </div>
                    <div>
                        <label>Price Per Day &amp; Night (USD) *</label>
                        <input type="number" step="0.01" name="price_day_night_usd" id="admPriceDN" value="120.00" min="0" required>
                    </div>
                </div>

                <label>Introduction &amp; Historical / Site Background</label>
                <textarea name="intro_background" id="admIntro" rows="2" placeholder="Write introduction, history, and highlights..."></textarea>

                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:12px;">
                    <div>
                        <label>Site Activities &amp; Prices (One per line: Activity Name:USD Price)</label>
                        <textarea name="activities_lines" id="admActivities" rows="3" placeholder="Gorilla Tracking:800&#10;Nature Walk:35"></textarea>
                    </div>
                    <div>
                        <label>Site Services &amp; Prices (One per line: Service Name:USD Price)</label>
                        <textarea name="services_lines" id="admServices" rows="3" placeholder="Full Board Meals:55&#10;Armed Ranger Escort:30"></textarea>
                    </div>
                </div>

                <div style="margin-top:12px; display:flex; gap:10px;">
                    <button type="submit" class="btn" style="margin:0;">💾 Save Catalog Entry</button>
                    <button type="button" class="btn btn-edit" onclick="resetAdminCatalogForm()" style="margin:0;">Clear / New Entry</button>
                </div>
            </form>
        </details>
    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>

    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if ($subMenu === 'visa'): ?>
        <div style="background:#13201b; border-left:4px solid var(--accent-neon); padding:10px 16px; border-radius:8px; margin:16px 0 8px;">
            <h3 style="margin:0; color:var(--accent-neon); font-size:17px;">A. Visa Processing (Uganda &amp; East Africa Tourist Visas)</h3>
            <small style="color:var(--text-muted);">DCIC e-Visa filing, invitation letters, Yellow Fever verification &amp; Entebbe Airport immigration meet-and-assist.</small>
        </div>
    <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
    <!-- Catalog Items Grid -->
    <div class="catalog-grid">
        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if (empty($items)): ?>
            <p style="color:var(--text-muted);">No sites or entries found for this filter yet.</p>
        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} else: ?>
            <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} $shownPermitBanner = false; ?>
            <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} foreach ((is_array($items) ? $items : []) as $it): $it = (array)$it; if (empty($it['name'])) continue; ?>
                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if ($subMenu === 'visa' && $it['category'] === 'permit' && !$shownPermitBanner): $shownPermitBanner = true; ?>
                    </div>
                    <div style="background:#13201b; border-left:4px solid #ffb703; padding:10px 16px; border-radius:8px; margin:26px 0 8px;">
                        <h3 style="margin:0; color:#ffb703; font-size:17px;">B. Permit Processing (Gorilla, Chimpanzee, Golden Monkey &amp; UWA Park Permits)</h3>
                        <small style="color:var(--text-muted);">Official Uganda Wildlife Authority (UWA) tracking permits, habituation passes &amp; national park conservation fees.</small>
                    </div>
                    <div class="catalog-grid">
                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
}
                    $rawActs  = json_decode((string)($it['activities_json'] ?? '[]'), true);
                    $rawServs = json_decode((string)($it['services_json'] ?? '[]'), true);
                    $acts  = is_array($rawActs) ? array_map(fn($x) => is_array($x) ? ['name' => (string)($x['name'] ?? ''), 'price' => (float)($x['price'] ?? 0)] : ['name' => (string)$x, 'price' => 0.0], $rawActs) : [];
                    $servs = is_array($rawServs) ? array_map(fn($x) => is_array($x) ? ['name' => (string)($x['name'] ?? ''), 'price' => (float)($x['price'] ?? 0)] : ['name' => (string)$x, 'price' => 0.0], $rawServs) : [];
                    $stars = str_repeat('★', (int)$it['star_rating']) . str_repeat('☆', max(0, 5 - (int)$it['star_rating']));
                ?>
                <div class="catalog-card">
                    <div>
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                            <h3 style="margin:0; font-size:17px; color:#f0fdf4;"><?= htmlspecialchars($it['name']) ?></h3>
                            <span class="star-badge" title="<?= (int)$it['star_rating'] ?> Star Rating"><?= $stars ?></span>
                        </div>

                        <div style="margin:6px 0;">
                            <span class="meta-pill">📍 <?= htmlspecialchars($it['district_city']) ?></span>
                            <span class="meta-pill">🛣️ <?= (int)$it['distance_from_kampala_km'] ?> km (~<?= number_format((float)$it['travel_time_hours'], 1) ?> hrs)</span>
                            <span class="meta-pill">👥 Max <?= (int)$it['max_group_limit'] ?> Guests</span>
                        </div>

                        <p style="font-size:12.5px; color:#ffb703; margin:4px 0 8px;"><?= htmlspecialchars($it['location_details']) ?></p>
                        <p style="font-size:13.5px; color:var(--text-muted); line-height:1.45; margin:0 0 10px;"><?= htmlspecialchars($it['intro_background'] ?? '') ?></p>

                        <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:10px; margin-bottom:10px; font-size:13px;">
                            <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                                <span style="color:var(--text-muted);">☀️ Per Day Rate:</span>
                                <strong style="color:var(--accent-neon);"><?= formatMoney(round((float)$it['price_day_usd'] * 1.18, 2)) ?></strong>
                            </div>
                            <div style="display:flex; justify-content:space-between;">
                                <span style="color:var(--text-muted);">🌙 Per Day &amp; Night Rate:</span>
                                <strong style="color:#ffb703;"><?= formatMoney(round((float)$it['price_day_night_usd'] * 1.18, 2)) ?></strong>
                            </div>
                        </div>

                        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if (!empty($acts)): ?>
                            <strong style="font-size:12.5px; color:var(--accent-neon);">🎯 Site Activities:</strong>
                            <ul class="tag-list">
                                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} foreach ($acts as $a): ?>
                                    <li><?= htmlspecialchars($a['name']) ?> — <strong><?= formatMoney(round((float)$a['price'] * 1.18, 2)) ?></strong></li>
                                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endforeach; ?>
                            </ul>
                        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>

                        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if (!empty($servs)): ?>
                            <strong style="font-size:12.5px; color:#ffb703;">🛎️ Services Offered:</strong>
                            <ul class="tag-list">
                                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} foreach ($servs as $s): ?>
                                    <li><?= htmlspecialchars($s['name']) ?> — <strong><?= formatMoney(round((float)$s['price'] * 1.18, 2)) ?></strong></li>
                                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endforeach; ?>
                            </ul>
                        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
                    </div>

                    <div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; padding-top:10px; border-top:1px solid var(--border-color);">
                        <button type="button" class="btn" style="flex:1; margin:0;" onclick='openCustomBookingModal(<?= json_encode($it, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>)'>
                            📅 Calculate cost &amp; Book
                        </button>
                        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if ($isAdmin): ?>
                            <button type="button" class="btn btn-edit" style="margin:0;" onclick='editAdminCatalogItem(<?= json_encode($it, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>)'>Edit</button>
                            <a href="booking.php?tab=<?= urlencode($subMenu) ?>&delete_item=<?= (int)$it['item_id'] ?>" class="btn btn-danger" style="margin:0;" onclick="return confirm('Delete this catalog item?')">Delete</a>
                        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
                    </div>
                </div>
            <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endforeach; ?>
        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
    </div>
</div>
<!-- Interactive Booking & Live Grand Cost Calculator Modal -->
<div id="customBookingModal" class="booking-modal-bg">
    <div class="booking-modal-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; border-bottom:1px solid var(--border-color); padding-bottom:10px;">
            <h3 style="margin:0; color:var(--accent-neon);" id="bkModalTitle">Book Site / Accommodation</h3>
            <button type="button" onclick="closeCustomBookingModal()" style="background:transparent; border:none; color:#94a3b8; font-size:24px; cursor:pointer;">&times;</button>
        </div>

        <form method="POST">
            <input type="hidden" name="submit_custom_booking" value="1">
            <input type="hidden" name="primary_item_id" id="bkItemId">
            <input type="hidden" name="return_tab" value="<?= htmlspecialchars($subMenu) ?>">

            <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:10px 12px; margin-bottom:12px; font-size:13px;">
                <div style="color:#ffb703; font-weight:700;" id="bkRouteSummary">Route: From Kampala -> Destination</div>
                <div style="color:var(--text-muted); margin-top:3px;" id="bkGroupLimitBanner">Group Limit: Max 12 Guests</div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:12px;">
                <div>
                    <label>From Location (Origin) *</label>
                    <input type="text" name="from_location" id="bkFromLocation" value="Kampala / Entebbe Airport" required oninput="recalcCustomGrandTotal()">
                </div>
                <div>
                    <label>Travel Start Date *</label>
                    <input type="date" name="travel_date" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                </div>
                <div>
                    <label>Duration (Number of Days) *</label>
                    <input type="number" name="duration_days" id="bkDurationDays" value="2" min="1" max="60" required oninput="recalcCustomGrandTotal()">
                </div>
                <div>
                    <label>Rate Mode (Day vs Day &amp; Night) *</label>
                    <select name="stay_mode" id="bkStayMode" onchange="recalcCustomGrandTotal()">
                        <option value="Day & Night">Day &amp; Night (Full Stay)</option>
                        <option value="Day Only">Day Only (Day Visit)</option>
                    </select>
                </div>
                <div>
                    <label>Number of Guests *</label>
                    <input type="number" name="num_guests" id="bkNumGuests" value="2" min="1" max="50" required oninput="recalcCustomGrandTotal()">
                </div>
                <div>
                    <label>Choose Tour Vehicle (Optional)</label>
                    <select name="vehicle_item_id" id="bkVehicleSelect" onchange="recalcCustomGrandTotal()">
                        <option value="0" data-price="0" data-cap="999">-- No Vehicle / Own Transport ($0/day) --</option>
                        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} foreach ($allVehicles as $v): ?>
                            <option value="<?= (int)$v['item_id'] ?>" data-price="<?= (float)$v['price_day_usd'] ?>" data-cap="<?= (int)$v['max_group_limit'] ?>">
                                <?= htmlspecialchars($v['name']) ?> (<?= formatMoney(round((float)$v['price_day_usd'] * 1.18, 2)) ?>/day • Max <?= (int)$v['max_group_limit'] ?> pax)
                            </option>
                        <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px; margin-top:12px;">
                <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:10px;">
                    <strong style="font-size:13px; color:var(--accent-neon);">🎯 Select Activities (Per Guest):</strong>
                    <div id="bkActivitiesChecklist" style="margin-top:6px; font-size:13px;"></div>
                </div>
                <div style="background:#0b1310; border:1px solid var(--border-color); border-radius:8px; padding:10px;">
                    <strong style="font-size:13px; color:#ffb703;">🛎️ Select Services (Per Day):</strong>
                    <div id="bkServicesChecklist" style="margin-top:6px; font-size:13px;"></div>
                </div>
            </div>

            <label style="margin-top:10px;">Special Itinerary / Dietary / Pickup Notes</label>
            <input type="text" name="special_notes" placeholder="e.g., Pick up at Entebbe Airport at 8:00 AM, vegetarian meals...">

            <!-- Live Cost Breakdown -->
            <div style="background:#0b1310; border:1.5px solid var(--accent-neon); border-radius:10px; padding:12px 14px; margin-top:14px; font-size:13.5px;">
                <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                    <span>Accommodation / Site Base Cost:</span>
                    <strong id="costSiteStay">$0.00</strong>
                </div>
                <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                    <span>Selected Activities &amp; Services Cost:</span>
                    <strong id="costActServ">$0.00</strong>
                </div>
                <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                    <span id="costVehLabel">Vehicle Cost (Unit x Days):</span>
                    <strong id="costVehicle">$0.00</strong>
                </div>
                <div style="display:flex; justify-content:space-between; padding-top:8px; border-top:1px solid var(--border-color); font-size:16px; color:var(--accent-neon);">
                    <strong>GRAND TOTAL COST (VAT inclusive):</strong>
                    <strong id="costGrandTotal">$0.00</strong>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; width:100%; margin-top:14px;">
                <button type="button" class="btn btn-edit" onclick="closeCustomBookingModal()" style="width:100%; height:44px; margin:0; padding:6px 12px; font-size:13.5px; font-weight:700; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">Cancel</button>
                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if (isset($_SESSION['user_id'])): ?>
                    <button type="submit" class="btn" style="width:100%; height:44px; margin:0; padding:6px 12px; font-size:13.5px; font-weight:800; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">&#9989; Confirm &amp; Submit Booking</button>
                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} else: ?>
                    <a href="login.php?redirect=booking.php%3Fresume_booking%3D1" onclick="savePendingBookingDraft()" class="btn" style="width:100%; height:44px; margin:0; padding:6px 12px; font-size:13px; font-weight:700; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">&#128272; Login to Confirm Booking</a>
                <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
            </div>
            <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if (!isset($_SESSION['user_id'])): ?>
                <div style="margin-top:8px; width:100%;">
                    <a href="register.php?redirect=booking.php%3Fresume_booking%3D1" onclick="savePendingBookingDraft()" class="btn" style="width:100%; height:40px; margin:0; padding:6px 12px; font-size:13px; font-weight:700; background:#1c3329; border:1px solid #00f59b; color:#00f59b; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">&#128221; Don't have an account? Register</a>
                </div>
            <?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
        </form>
    </div>
</div>

<script>
const BK_RATE = <?= json_encode((float)$currentRate) ?>;
const BK_SYMBOL = <?= json_encode($currencySymbol) ?>;
const BK_DECIMALS = <?= in_array($activeCurrency, ['UGX', 'TZS', 'RWF'], true) ? 0 : 2 ?>;
let activeBkItem = null;

function fmtBkMoney(usdAmount) {
    const val = usdAmount * BK_RATE;
    return BK_SYMBOL + val.toLocaleString('en-US', { minimumFractionDigits: BK_DECIMALS, maximumFractionDigits: BK_DECIMALS });
}

function openCustomBookingModal(item) {
    activeBkItem = item;
    document.getElementById('bkItemId').value = item.item_id;
    document.getElementById('bkModalTitle').textContent = 'Book: ' + item.name;
    document.getElementById('bkRouteSummary').textContent =
        'Destination: ' + item.district_city + ' (' + item.location_details + ') • Est. Distance: ' +
        item.distance_from_kampala_km + ' km • Travel Time: ~' + item.travel_time_hours + ' hrs';
    document.getElementById('bkGroupLimitBanner').textContent =
        'Group Limit: Maximum ' + item.max_group_limit + ' Guests allowed per booking';

    const guestEl = document.getElementById('bkNumGuests');
    guestEl.max = item.max_group_limit;
    if (parseInt(guestEl.value, 10) > parseInt(item.max_group_limit, 10)) {
        guestEl.value = item.max_group_limit;
    }

    const actBox = document.getElementById('bkActivitiesChecklist');
    const acts = JSON.parse(item.activities_json || '[]');
    actBox.innerHTML = acts.length ? acts.map(a => `
        <label style="display:flex; align-items:center; gap:7px; margin:5px 0; cursor:pointer; font-weight:400;">
            <input type="checkbox" name="chosen_activities[]" value="${a.name.replace(/"/g, '&quot;')}" data-price="${a.price}" onchange="recalcCustomGrandTotal()" style="width:auto; margin:0;">
            <span>${a.name} (<strong>${fmtBkMoney((parseFloat(a.price) || 0) * 1.18)}</strong>)</span>
        </label>
    `).join('') : '<span style="color:var(--text-muted);">Standard site entry included</span>';

    const servBox = document.getElementById('bkServicesChecklist');
    const servs = JSON.parse(item.services_json || '[]');
    servBox.innerHTML = servs.length ? servs.map(s => `
        <label style="display:flex; align-items:center; gap:7px; margin:5px 0; cursor:pointer; font-weight:400;">
            <input type="checkbox" name="chosen_services[]" value="${s.name.replace(/"/g, '&quot;')}" data-price="${s.price}" onchange="recalcCustomGrandTotal()" style="width:auto; margin:0;">
            <span>${s.name} (<strong>${fmtBkMoney((parseFloat(s.price) || 0) * 1.18)}</strong>/day)</span>
        </label>
    `).join('') : '<span style="color:var(--text-muted);">Standard site services included</span>';

    document.getElementById('customBookingModal').style.display = 'flex';
    recalcCustomGrandTotal();
}

function closeCustomBookingModal() {
    document.getElementById('customBookingModal').style.display = 'none';
}

function recalcCustomGrandTotal() {
    if (!activeBkItem) return;
    const days = Math.max(1, parseInt(document.getElementById('bkDurationDays').value, 10) || 1);
    const guests = Math.max(1, parseInt(document.getElementById('bkNumGuests').value, 10) || 1);
    const mode = document.getElementById('bkStayMode').value;

    const unitRate = (mode === 'Day Only') ? parseFloat(activeBkItem.price_day_usd) : parseFloat(activeBkItem.price_day_night_usd);
    const siteStayUsd = unitRate * days * guests;

    let actUsd = 0;
    document.querySelectorAll('#bkActivitiesChecklist input[type="checkbox"]:checked').forEach(cb => {
        actUsd += (parseFloat(cb.dataset.price) || 0) * guests;
    });

    let servUsd = 0;
    document.querySelectorAll('#bkServicesChecklist input[type="checkbox"]:checked').forEach(cb => {
        servUsd += (parseFloat(cb.dataset.price) || 0) * days;
    });

    const vehSel = document.getElementById('bkVehicleSelect');
    const opt = vehSel.options[vehSel.selectedIndex];
    const vehUnit = parseFloat(opt.dataset.price) || 0;
    const vehCap = Math.max(1, parseInt(opt.dataset.cap, 10) || 999);
    const vehCount = vehUnit > 0 ? Math.max(1, Math.ceil(guests / vehCap)) : 0;
    const vehTotalUsd = vehUnit * days * vehCount;

    const subTotalUsd = siteStayUsd + actUsd + servUsd + vehTotalUsd;
    const vatUsd = subTotalUsd * 0.18;
    const grandUsd = subTotalUsd + vatUsd;

    document.getElementById('costSiteStay').textContent = fmtBkMoney(siteStayUsd);
    document.getElementById('costActServ').textContent = fmtBkMoney(actUsd + servUsd);
    document.getElementById('costVehLabel').textContent = vehUnit > 0
        ? `Vehicle (${vehCount}x @ ${fmtBkMoney(vehUnit)}/day x ${days}d):`
        : 'Vehicle Cost:';
    document.getElementById('costVehicle').textContent = fmtBkMoney(vehTotalUsd);
    const vatEl = document.getElementById('costVatAmount');
    if (vatEl) vatEl.textContent = fmtBkMoney(vatUsd);
    document.getElementById('costGrandTotal').textContent = fmtBkMoney(grandUsd);
}

function editAdminCatalogItem(item) {
    const drawer = document.getElementById('adminCatalogDrawer');
    if (drawer) drawer.open = true;
    document.getElementById('admItemId').value = item.item_id;
    document.getElementById('admCategory').value = item.category;
    document.getElementById('admName').value = item.name;
    document.getElementById('admDistrict').value = item.district_city;
    document.getElementById('admLocation').value = item.location_details;
    document.getElementById('admStars').value = item.star_rating;
    document.getElementById('admDistKm').value = item.distance_from_kampala_km;
    document.getElementById('admTimeHrs').value = item.travel_time_hours;
    document.getElementById('admMaxGroup').value = item.max_group_limit;
    document.getElementById('admPriceDay').value = item.price_day_usd;
    document.getElementById('admPriceDN').value = item.price_day_night_usd;
    document.getElementById('admIntro').value = item.intro_background || '';

    const acts = JSON.parse(item.activities_json || '[]');
    document.getElementById('admActivities').value = acts.map(a => a.name + ':' + a.price).join('\n');

    const servs = JSON.parse(item.services_json || '[]');
    document.getElementById('admServices').value = servs.map(s => s.name + ':' + s.price).join('\n');
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function resetAdminCatalogForm() {
    document.getElementById('admItemId').value = '0';
    document.getElementById('admName').value = '';
    document.getElementById('admDistrict').value = '';
    document.getElementById('admLocation').value = '';
    document.getElementById('admIntro').value = '';
    document.getElementById('admActivities').value = '';
    document.getElementById('admServices').value = '';
}
</script>
<?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} if ($choosePayBooking): ?>
<?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
}
    $cpBkId  = (int)$choosePayBooking['booking_id'];
    $cpBkNum = 'PTU-BK-' . str_pad((string)$cpBkId, 5, '0', STR_PAD_LEFT);
    $cpPlace = trim((string)($choosePayBooking['title'] ?: $choosePayBooking['destination'] ?: $choosePayBooking['route_summary'] ?: 'Uganda Safari Booking'));
    $cpUsd   = (float)$choosePayBooking['total_cost'];
    $cpUgx   = (int)round($cpUsd * 3750);
?>
<div id="paymentModeSelectModal" style="display:flex; position:fixed; inset:0; background:rgba(4,12,9,0.90); z-index:24000; align-items:center; justify-content:center; padding:14px; overflow-y:auto;">
  <div style="background:#13201b; border:2px solid #00f59b; border-radius:14px; width:100%; max-width:580px; padding:20px 22px; box-shadow:0 22px 55px rgba(0,0,0,0.92);">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
      <h3 style="margin:0; color:#00f59b; font-size:18px;">&#128179; Select Payment Mode / Method</h3>
      <a href="my_bookings.php" title="Close" style="background:#2a1215; border:1px solid #ef4444; color:#fca5a5; width:32px; height:32px; padding:0; display:inline-flex; align-items:center; justify-content:center; line-height:1; border-radius:6px; text-decoration:none; font-weight:700;">X</a>
    </div>
    <div style="background:#0b1310; border:1px solid #1e332b; border-radius:9px; padding:11px 14px; margin-bottom:12px; font-size:13px;">
      <div style="display:flex; justify-content:space-between; margin-bottom:4px;"><span style="color:#9eb3aa;">Booking ID &amp; Number:</span><strong style="color:#00f59b;">#<?= $cpBkId ?> (<?= htmlspecialchars($cpBkNum) ?>)</strong></div>
      <div style="display:flex; justify-content:space-between; margin-bottom:4px;"><span style="color:#9eb3aa;">Merchant Deposit Account:</span><strong style="color:#ffb703;">0772 841 920 (Pearl Discovery &amp; Tourism Uganda)</strong></div>
      <div style="display:flex; justify-content:space-between; padding-top:5px; border-top:1px dashed #1e332b; font-size:14.5px; margin-bottom:5px;"><span style="color:#f0fdf4;">Amount to Pay (VAT inclusive):</span><strong style="color:#00f59b;"><?= formatMoney($cpUsd) ?> (UGX <?= number_format($cpUgx) ?>)</strong></div>
      <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; padding-top:5px; border-top:1px dashed #1e332b;"><span style="color:#9eb3aa; white-space:nowrap;">Reason of Payment:</span><strong style="color:#38bdf8; text-align:right;"><?= htmlspecialchars($cpPlace) ?></strong></div>
    </div>
    <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:6px; margin-bottom:10px;">
      <button type="button" onclick="pickPaymentMethodIcon('Mobile Money (MTN MoMo / Airtel Money)')" style="background:#0b1310; border:1.5px solid #ffb703; color:#ffb703; border-radius:8px; padding:7px 4px; font-size:11.5px; font-weight:700; cursor:pointer; text-align:center;">&#128241; MoMo / Airtel</button>
      <button type="button" onclick="pickPaymentMethodIcon('Visa / Mastercard Debit or Credit Card')" style="background:#0b1310; border:1.5px solid #38bdf8; color:#38bdf8; border-radius:8px; padding:7px 4px; font-size:11.5px; font-weight:700; cursor:pointer; text-align:center;">&#128179; Visa / Card</button>
      <button type="button" onclick="pickPaymentMethodIcon('Electronic Bank Transfer (EFT / RTGS)')" style="background:#0b1310; border:1.5px solid #00f59b; color:#00f59b; border-radius:8px; padding:7px 4px; font-size:11.5px; font-weight:700; cursor:pointer; text-align:center;">&#127974; Bank EFT</button>
      <button type="button" onclick="pickPaymentMethodIcon('PayPal / International Wire')" style="background:#0b1310; border:1.5px solid #a78bfa; color:#a78bfa; border-radius:8px; padding:7px 4px; font-size:11.5px; font-weight:700; cursor:pointer; text-align:center;">&#127760; PayPal / Wire</button>
    </div>
    <form method="POST">
      <input type="hidden" name="submit_payment_mode_popup" value="1">
      <input type="hidden" name="pm_booking_id" value="<?= $cpBkId ?>">
      <label style="font-size:12.5px; color:#ffb703; font-weight:700;">Payment Mode / Method *</label>
      <select name="pm_method" id="pmMethodDropdown" onchange="switchPaymentMethodFields()" style="margin-bottom:10px; border-color:#00f59b; font-weight:600;">
        <option value="Mobile Money (MTN MoMo / Airtel Money)">&#128241; Mobile Money (MTN MoMo / Airtel Money Prompt)</option>
        <option value="Visa / Mastercard Debit or Credit Card">&#128179; Visa / Mastercard (Debit or Credit Card)</option>
        <option value="Electronic Bank Transfer (EFT / RTGS)">&#127974; Electronic Bank Transfer (Stanbic / Centenary / Equity / Absa)</option>
        <option value="PayPal / International Wire">&#127760; PayPal / International SWIFT Wire</option>
      </select>
      <div id="pmMobileMoneyPanel" style="background:#0b1310; border:1px solid #ffb703; border-radius:8px; padding:11px; margin-bottom:12px; font-size:12.5px; color:#e2f1ec;">
        All details (<strong><?= htmlspecialchars($cpBkNum) ?></strong>, <strong>UGX <?= number_format($cpUgx) ?></strong>, Merchant <strong>0772 841 920</strong>, Reason: <strong><?= htmlspecialchars($cpPlace) ?></strong>) are pre-loaded. Click <strong>Proceed to Mobile Money Prompt</strong> to enter your Mobile Number &amp; PIN.
      </div>
      <div id="pmVisaCardPanel" style="display:none; background:#0b1310; border:1px solid #38bdf8; border-radius:8px; padding:11px; margin-bottom:12px;">
        <label style="font-size:12px; color:#38bdf8;">Cardholder Full Name *</label>
        <input type="text" id="pmCardHolderInput" placeholder="Name as printed on Visa / Mastercard" style="margin-bottom:7px; padding:6px 10px; font-size:12.5px;">
        <div style="display:grid; grid-template-columns:2fr 1fr 1fr; gap:8px;">
          <div><label style="font-size:11.5px;">Card Number *</label><input type="text" id="pmCardNumInput" maxlength="19" placeholder="4532 0000 0000 8890" style="margin:0; padding:6px 10px; font-size:12.5px;"></div>
          <div><label style="font-size:11.5px;">Expiry *</label><input type="text" id="pmCardExpInput" maxlength="5" placeholder="MM/YY" style="margin:0; padding:6px 10px; font-size:12.5px;"></div>
          <div><label style="font-size:11.5px;">CVV *</label><input type="password" id="pmCardCvvInput" maxlength="4" placeholder="123" style="margin:0; padding:6px 10px; font-size:12.5px;"></div>
        </div>
      </div>
      <div id="pmBankEftPanel" style="display:none; background:#0b1310; border:1px solid #00f59b; border-radius:8px; padding:11px; margin-bottom:12px;">
        <div style="font-size:11.5px; color:#00f59b; margin-bottom:6px;">Company EFT Accounts: Stanbic Bank Uganda (9030019482710) | Centenary Bank (3100084921) | Equity Bank (1004201893412)</div>
        <label style="font-size:12px;">Your Bank &amp; Account Number *</label>
        <input type="text" id="pmBankAcctInput" placeholder="e.g., Stanbic Bank - 9030011223344" style="margin-bottom:7px; padding:6px 10px; font-size:12.5px;">
        <label style="font-size:12px;">EFT / Deposit Slip Reference *</label>
        <input type="text" id="pmBankRefInput" placeholder="Enter EFT Transaction Reference..." style="margin:0; padding:6px 10px; font-size:12.5px;">
      </div>
      <div id="pmPaypalPanel" style="display:none; background:#0b1310; border:1px solid #a78bfa; border-radius:8px; padding:11px; margin-bottom:12px;">
        <div style="font-size:11.5px; color:#a78bfa; margin-bottom:6px;">Official PayPal / SWIFT Merchant: billing@pearldiscoverytourism.ug (SWIFT: SBICUGKX)</div>
        <label style="font-size:12px;">Sender PayPal Email / Wire Account *</label>
        <input type="text" id="pmPaypalSenderInput" placeholder="you@email.com or IBAN/SWIFT" style="margin-bottom:7px; padding:6px 10px; font-size:12.5px;">
        <label style="font-size:12px;">PayPal / SWIFT Transaction ID *</label>
        <input type="text" id="pmPaypalRefInput" placeholder="Enter Transaction ID..." style="margin:0; padding:6px 10px; font-size:12.5px;">
      </div>
      <input type="hidden" name="pm_sender_account" id="pmUnifiedAccountHidden" value="">
      <input type="hidden" name="pm_reference" id="pmUnifiedRefHidden" value="">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; width:100%; margin-top:4px;">
        <a href="my_bookings.php" class="btn btn-edit" style="width:100%; height:44px; margin:0; padding:6px 10px; font-size:13px; font-weight:700; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">Pay Later (My Bookings)</a>
        <button type="button" id="pmLaunchMomoBtn" class="btn" onclick='launchPrefilledMomoFromPaymentMode(<?= $cpBkId ?>, <?= $cpUgx ?>, <?= json_encode($cpPlace) ?>)' style="width:100%; height:44px; margin:0; padding:6px 10px; font-size:13px; font-weight:800; background:#ffb703; color:#0b1310; display:flex; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">Proceed to Mobile Money Prompt &rarr;</button>
        <button type="submit" id="pmSubmitBankBtn" onclick="prepareUnifiedPaymentFields()" class="btn" style="display:none; width:100%; height:44px; margin:0; padding:6px 10px; font-size:13px; font-weight:700; align-items:center; justify-content:center; text-align:center; box-sizing:border-box;">Confirm &amp; Submit Payment</button>
      </div>
    </form>
  </div>
</div>
<?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} endif; ?>
<script>
function savePendingBookingDraft() {
  try {
    if (!activeBkItem) return;
    const acts = Array.from(document.querySelectorAll('#bkActivitiesChecklist input[type=checkbox]:checked')).map(c => c.value);
    const servs = Array.from(document.querySelectorAll('#bkServicesChecklist input[type=checkbox]:checked')).map(c => c.value);
    localStorage.setItem('pt_pending_booking_draft', JSON.stringify({
      item: activeBkItem,
      from_location: document.getElementById('bkFromLocation')?.value || '',
      travel_date: document.querySelector('#customBookingModal input[name=travel_date]')?.value || '',
      duration_days: document.getElementById('bkDurationDays')?.value || '2',
      stay_mode: document.getElementById('bkStayMode')?.value || 'Day & Night',
      num_guests: document.getElementById('bkNumGuests')?.value || '2',
      vehicle_item_id: document.getElementById('bkVehicleSelect')?.value || '0',
      special_notes: document.querySelector('#customBookingModal input[name=special_notes]')?.value || '',
      chosen_activities: acts,
      chosen_services: servs
    }));
  } catch (e) {}
}

document.addEventListener('DOMContentLoaded', function () {
  try {
    const p = new URLSearchParams(window.location.search);
    const raw = localStorage.getItem('pt_pending_booking_draft');
    if (raw && (p.get('resume_booking') === '1' || window.location.pathname.endsWith('booking.php'))) {
      const d = JSON.parse(raw);
      if (d && d.item && typeof openCustomBookingModal === 'function') {
        openCustomBookingModal(d.item);
        if (d.from_location && document.getElementById('bkFromLocation')) document.getElementById('bkFromLocation').value = d.from_location;
        const td = document.querySelector('#customBookingModal input[name=travel_date]');
        if (d.travel_date && td) td.value = d.travel_date;
        if (d.duration_days && document.getElementById('bkDurationDays')) document.getElementById('bkDurationDays').value = d.duration_days;
        if (d.stay_mode && document.getElementById('bkStayMode')) document.getElementById('bkStayMode').value = d.stay_mode;
        if (d.num_guests && document.getElementById('bkNumGuests')) document.getElementById('bkNumGuests').value = d.num_guests;
        if (d.vehicle_item_id && document.getElementById('bkVehicleSelect')) document.getElementById('bkVehicleSelect').value = d.vehicle_item_id;
        const sn = document.querySelector('#customBookingModal input[name=special_notes]');
        if (d.special_notes && sn) sn.value = d.special_notes;
        if (Array.isArray(d.chosen_activities)) {
          document.querySelectorAll('#bkActivitiesChecklist input[type=checkbox]').forEach(c => { c.checked = d.chosen_activities.includes(c.value); });
        }
        if (Array.isArray(d.chosen_services)) {
          document.querySelectorAll('#bkServicesChecklist input[type=checkbox]').forEach(c => { c.checked = d.chosen_services.includes(c.value); });
        }
        if (typeof recalcCustomGrandTotal === 'function') recalcCustomGrandTotal();
        localStorage.removeItem('pt_pending_booking_draft');
      }
    }
  } catch (e) {}
});

function pickPaymentMethodIcon(val) {
  const s = document.getElementById('pmMethodDropdown');
  if (s) { s.value = val; switchPaymentMethodFields(); }
}

function switchPaymentMethodFields() {
  const s = document.getElementById('pmMethodDropdown');
  if (!s) return;
  const v = (s.value || '').toLowerCase();
  document.getElementById('pmMobileMoneyPanel').style.display = 'none';
  document.getElementById('pmVisaCardPanel').style.display = 'none';
  document.getElementById('pmBankEftPanel').style.display = 'none';
  document.getElementById('pmPaypalPanel').style.display = 'none';
  const mb = document.getElementById('pmLaunchMomoBtn');
  const bb = document.getElementById('pmSubmitBankBtn');
  if (v.includes('mobile money')) {
    document.getElementById('pmMobileMoneyPanel').style.display = 'block';
    mb.style.display = 'inline-block'; bb.style.display = 'none';
  } else if (v.includes('visa') || v.includes('card')) {
    document.getElementById('pmVisaCardPanel').style.display = 'block';
    mb.style.display = 'none'; bb.style.display = 'inline-block';
  } else if (v.includes('paypal') || v.includes('wire')) {
    document.getElementById('pmPaypalPanel').style.display = 'block';
    mb.style.display = 'none'; bb.style.display = 'inline-block';
  } else {
    document.getElementById('pmBankEftPanel').style.display = 'block';
    mb.style.display = 'none'; bb.style.display = 'inline-block';
  }
}

function prepareUnifiedPaymentFields() {
  const v = (document.getElementById('pmMethodDropdown')?.value || '').toLowerCase();
  const aH = document.getElementById('pmUnifiedAccountHidden');
  const rH = document.getElementById('pmUnifiedRefHidden');
  if (v.includes('visa') || v.includes('card')) {
    const h = document.getElementById('pmCardHolderInput')?.value || 'Cardholder';
    const n = (document.getElementById('pmCardNumInput')?.value || '').slice(-4);
    aH.value = h + ' (Card ****' + n + ')';
    rH.value = 'CARD-' + Date.now().toString().slice(-6);
  } else if (v.includes('paypal') || v.includes('wire')) {
    aH.value = document.getElementById('pmPaypalSenderInput')?.value || '';
    rH.value = document.getElementById('pmPaypalRefInput')?.value || ('WIRE-' + Date.now().toString().slice(-6));
  } else {
    aH.value = document.getElementById('pmBankAcctInput')?.value || '';
    rH.value = document.getElementById('pmBankRefInput')?.value || ('EFT-' + Date.now().toString().slice(-6));
  }
}

function launchPrefilledMomoFromPaymentMode(id, ugx, reason) {
  const m = document.getElementById('paymentModeSelectModal');
  if (m) m.style.display = 'none';
  const ov = document.getElementById('momoPayModalOverlay');
  if (typeof window.openMobileMoneyModal === 'function' && ov) {
    window.openMobileMoneyModal(id, '', ugx);
    setTimeout(function () {
      const p = document.getElementById('momoPurposeInput');
      if (p && reason) p.value = 'Safari Booking: ' + reason;
      const ph = document.getElementById('momoPhoneInput');
      if (ph) ph.focus();
    }, 350);
  } else {
    window.location.href = 'my_bookings.php?open_momo=1&booking_id=' + id;
  }
}
</script>
<?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} include_once 'mobile_money_modal.php'; ?>
<?php
// ADMIN: CONVERT CATALOG PACKAGE INTO AN ACTIVE OFFER & TRANSFER TO OFFERS MENU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_item_as_offer']) && $isAdmin) {
    $srcItemId = (int)($_POST['offer_source_item_id'] ?? 0);
    $discPct   = max(1, min(95, (int)($_POST['offer_discount_percent'] ?? 15)));
    $offLabel  = trim((string)($_POST['offer_label'] ?? 'Special Safari Offer'));
    if ($offLabel === '') { $offLabel = $discPct . '% OFF Special Offer'; }

    try { $pdo->exec("ALTER TABLE tour_packages ADD COLUMN offer_label VARCHAR(120) NULL"); } catch (Throwable $e) {}

    $stIt = $pdo->prepare("SELECT * FROM booking_items WHERE item_id = ? LIMIT 1");
    $stIt->execute([$srcItemId]);
    $srcItem = $stIt->fetch(PDO::FETCH_ASSOC);

    if ($srcItem) {
        $title      = trim((string)$srcItem['title']);
        $dest       = trim((string)($srcItem['location'] ?: ($srcItem['category'] ?: 'Uganda Safari')));
        $days       = max(1, (int)($srcItem['duration_days'] ?? 2));
        $baseUsd    = max(1, (float)($srcItem['base_price'] ?? 100));
        $desc       = trim((string)($srcItem['description'] ?? 'Customized promotional package transferred from Booking Catalog.'));
        $imgUrl     = trim((string)($srcItem['image_url'] ?? ''));

        $insOffer = $pdo->prepare("
            INSERT INTO tour_packages (title, destination, duration_days, price_usd, discount_percent, offer_label, description, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insOffer->execute([$title, $dest, $days, $baseUsd, $discPct, $offLabel, $desc, $imgUrl]);

        // Transfer: remove from booking_items location so it now resides in the Offers menu
        $pdo->prepare("DELETE FROM booking_items WHERE item_id = ?")->execute([$srcItemId]);

        header("Location: index.php?offers=1&offer_published=1");
        exit;
    }
} include 'footer.php'; ?>
<style>
body > .container,
.container {
    height: auto !important;
    min-height: 0 !important;
    max-height: none !important;
    overflow: visible !important;
    display: block !important;
}
.catalog-grid {
    display: grid !important;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)) !important;
    gap: 18px !important;
    margin-top: 16px !important;
    height: auto !important;
    max-height: none !important;
    overflow: visible !important;
    opacity: 1 !important;
    visibility: visible !important;
}
.catalog-card {
    display: flex !important;
    flex-direction: column !important;
    justify-content: space-between !important;
    height: auto !important;
    max-height: none !important;
    overflow: visible !important;
    opacity: 1 !important;
    visibility: visible !important;
}
</style>
<script>
window.addEventListener('load', function () {
    document.querySelectorAll('.container, .catalog-grid, .catalog-card').forEach(function (el) {
        el.style.removeProperty('height');
        el.style.removeProperty('max-height');
        el.style.overflow = 'visible';
        el.style.opacity = '1';
        el.style.visibility = 'visible';
        if (el.classList.contains('catalog-grid')) el.style.display = 'grid';
        if (el.classList.contains('catalog-card')) el.style.display = 'flex';
    });
});
</script>

<div id="makeOfferModalOverlay" style="display:none; position:fixed; inset:0; background:rgba(4,12,9,0.88); z-index:26500; align-items:center; justify-content:center; padding:16px;">
  <div style="background:#13201b; border:2px solid #00f59b; border-radius:14px; width:100%; max-width:520px; padding:22px; box-shadow:0 22px 55px rgba(0,0,0,0.92);">
    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #1e332b; padding-bottom:10px; margin-bottom:14px;">
      <h3 style="margin:0; color:#00f59b; font-size:18.5px;">&#127991; Customize Package into an Offer</h3>
      <button type="button" onclick="closeMakeOfferModal()" style="background:#dc2626; border:1.5px solid #fca5a5; color:#fff; width:32px; height:32px; padding:0; display:inline-flex; align-items:center; justify-content:center; border-radius:7px; font-weight:800; cursor:pointer;">X</button>
    </div>
    <form method="POST">
      <input type="hidden" name="publish_item_as_offer" value="1">
      <input type="hidden" name="offer_source_item_id" id="moSourceItemId">
      <div style="background:#0b1310; border:1px solid #1e332b; border-radius:8px; padding:10px 12px; margin-bottom:12px;">
        <div style="font-size:12px; color:#9eb3aa;">Selected Package to Transfer to Offers Menu:</div>
        <strong id="moPkgTitleDisplay" style="color:#f0fdf4; font-size:15px;">-</strong>
      </div>
      <label style="color:#ffb703; font-weight:700;">1. Add %tage Discount *</label>
      <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:6px;">
        <button type="button" class="btn btn-edit" style="padding:4px 10px; font-size:12px; margin:0;" onclick="setOfferDiscPct(10)">10%</button>
        <button type="button" class="btn btn-edit" style="padding:4px 10px; font-size:12px; margin:0;" onclick="setOfferDiscPct(15)">15%</button>
        <button type="button" class="btn btn-edit" style="padding:4px 10px; font-size:12px; margin:0;" onclick="setOfferDiscPct(20)">20%</button>
        <button type="button" class="btn btn-edit" style="padding:4px 10px; font-size:12px; margin:0;" onclick="setOfferDiscPct(30)">30%</button>
        <button type="button" class="btn btn-edit" style="padding:4px 10px; font-size:12px; margin:0;" onclick="setOfferDiscPct(50)">50%</button>
      </div>
      <input type="number" name="offer_discount_percent" id="moDiscPctInput" min="1" max="95" value="15" oninput="recalcMakeOfferPreview()" required style="margin-bottom:10px;">
      <div style="background:#0b1310; border:1px solid #ffb703; border-radius:9px; padding:11px 14px; margin-bottom:12px;">
        <div style="font-size:12px; color:#ffb703; font-weight:800; margin-bottom:6px;">2. Show Discount (Live Rate Preview)</div>
        <div style="display:flex; justify-content:space-between; font-size:13px;"><span style="color:#9eb3aa;">Original Base Rate:</span><strong id="moOrigPriceTxt" style="color:#f0fdf4;">$0.00</strong></div>
        <div style="display:flex; justify-content:space-between; font-size:13px; margin:4px 0;"><span style="color:#9eb3aa;">Discount Saved:</span><strong id="moSavedPriceTxt" style="color:#ff4d6d;">-$0.00 (15%)</strong></div>
        <div style="display:flex; justify-content:space-between; font-size:15px; border-top:1px dashed #1e332b; padding-top:6px;"><span style="color:#00f59b; font-weight:700;">New Offer Price:</span><strong id="moFinalPriceTxt" style="color:#00f59b;">$0.00</strong></div>
      </div>
      <label style="color:#ffb703; font-weight:700;">3. Add an Offer Label *</label>
      <input type="text" name="offer_label" id="moOfferLabelInput" value="Special Safari Offer" placeholder="e.g., Weekend Escape Deal, Public Holiday Promo" required style="margin-bottom:14px;">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <button type="button" class="btn btn-edit" onclick="closeMakeOfferModal()" style="width:100%; margin:0;">Cancel</button>
        <button type="submit" class="btn" style="width:100%; margin:0; font-weight:800;">&#128640; Publish &amp; Move to Offers</button>
      </div>
    </form>
  </div>
</div>
<script>
window.moCurrentBaseUsd = 0;
function openMakeOfferModal(it){window.moCurrentBaseUsd=parseFloat(it.base_price||0);document.getElementById("moSourceItemId").value=it.item_id||0;document.getElementById("moPkgTitleDisplay").textContent=(it.title||"Package")+" ("+(it.location||it.category||"Uganda")+")";document.getElementById("moDiscPctInput").value=15;document.getElementById("moOfferLabelInput").value="Special Safari Offer";recalcMakeOfferPreview();document.getElementById("makeOfferModalOverlay").style.display="flex";}
function closeMakeOfferModal(){document.getElementById("makeOfferModalOverlay").style.display="none";}
function setOfferDiscPct(p){document.getElementById("moDiscPctInput").value=p;recalcMakeOfferPreview();}
function recalcMakeOfferPreview(){var orig=window.moCurrentBaseUsd||0;var pct=Math.max(1,Math.min(95,parseFloat(document.getElementById("moDiscPctInput").value||0)));var saved=orig*(pct/100);var fin=Math.max(0,orig-saved);document.getElementById("moOrigPriceTxt").textContent="$"+orig.toFixed(2);document.getElementById("moSavedPriceTxt").textContent="-$"+saved.toFixed(2)+" ("+pct+"% OFF)";document.getElementById("moFinalPriceTxt").textContent="$"+fin.toFixed(2);}
</script>
</body>
</html>
