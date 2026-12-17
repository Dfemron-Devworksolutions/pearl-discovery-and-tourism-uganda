<?php
// booking_data_helper.php — Auto-creates & seeds Uganda Tourism Booking Catalog + Admin CRUD

if (!function_exists('initBookingCatalogSystem')) {
    function initBookingCatalogSystem(PDO $pdo): void {
        static $done = false;
        if ($done) return;
        $done = true;

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS booking_catalog_items (
                item_id INT AUTO_INCREMENT PRIMARY KEY,
                category ENUM('accommodation','heritage','other_site','vehicle','visa','permit','guide') NOT NULL,
                name VARCHAR(160) NOT NULL,
                district_city VARCHAR(100) NOT NULL,
                location_details VARCHAR(255) NOT NULL,
                star_rating TINYINT DEFAULT 4,
                distance_from_kampala_km INT DEFAULT 0,
                travel_time_hours DECIMAL(4,1) DEFAULT 1.0,
                max_group_limit INT DEFAULT 12,
                price_day_usd DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                price_day_night_usd DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                intro_background TEXT NULL,
                activities_json TEXT NULL,
                services_json TEXT NULL,
                is_active TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS custom_bookings (
                custom_booking_id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                sub_menu VARCHAR(50) NOT NULL,
                primary_item_id INT NULL,
                primary_item_name VARCHAR(180) NOT NULL,
                from_location VARCHAR(120) NOT NULL,
                to_destination VARCHAR(150) NOT NULL,
                distance_km INT NOT NULL DEFAULT 0,
                travel_time_hours DECIMAL(4,1) NOT NULL DEFAULT 1.0,
                duration_days INT NOT NULL DEFAULT 1,
                stay_mode VARCHAR(30) DEFAULT 'Day & Night',
                num_guests INT NOT NULL DEFAULT 1,
                max_group_limit INT NOT NULL DEFAULT 12,
                selected_activities TEXT NULL,
                selected_services TEXT NULL,
                vehicle_type VARCHAR(120) NULL,
                vehicle_unit_price_usd DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                vehicle_total_usd DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                site_stay_total_usd DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                activities_services_total_usd DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                grand_total_usd DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                travel_date DATE NOT NULL,
                special_notes TEXT NULL,
                status VARCHAR(30) DEFAULT 'Pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

                        try {
            $pdo->exec("ALTER TABLE bookings MODIFY COLUMN status_reason TEXT NULL");
        } catch (Throwable $e) {}

        // Automatically migrate any un-synced custom_bookings into main bookings table
        try { $unsynced = $pdo->query("SELECT * FROM custom_bookings WHERE special_notes IS NULL OR special_notes NOT LIKE '%[SYNCED_MAIN]%'")->fetchAll();
        foreach ($unsynced as $lr) {
            $pTitle = $lr['primary_item_name'] . ' [' . strtoupper(str_replace('_', ' ', $lr['sub_menu'])) . ' • ' . $lr['stay_mode'] . ']';
            $pDest  = $lr['to_destination'];
            $chkP = $pdo->prepare("SELECT package_id FROM tour_packages WHERE title = ? LIMIT 1");
            $chkP->execute([$pTitle]);
            $pId = (int)$chkP->fetchColumn();
            if ($pId <= 0) {
                $insP = $pdo->prepare("INSERT INTO tour_packages (title, destination, duration_days, price_usd, max_capacity, description) VALUES (?, ?, ?, ?, ?, ?)");
                $insP->execute([$pTitle, $pDest, (int)$lr['duration_days'], (float)$lr['site_stay_total_usd'], (int)$lr['max_group_limit'], "From: {$lr['from_location']}"]);
                $pId = (int)$pdo->lastInsertId();
            }
            $reason = "From: {$lr['from_location']} -> {$lr['to_destination']} ({$lr['distance_km']}km, ~{$lr['travel_time_hours']}h) | {$lr['duration_days']}d ({$lr['stay_mode']}) | Activities: {$lr['selected_activities']} | Services: {$lr['selected_services']} | Vehicle: {$lr['vehicle_type']} (Total: $" . number_format((float)$lr['vehicle_total_usd'], 2) . ")";
            $insB = $pdo->prepare("INSERT INTO bookings (user_id, package_id, travel_date, num_guests, total_cost, status, status_reason) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $insB->execute([(int)$lr['user_id'], $pId, $lr['travel_date'], (int)$lr['num_guests'], (float)$lr['grand_total_usd'], $lr['status'] ?: 'Pending', mb_substr($reason, 0, 950)]);
            $pdo->prepare("UPDATE custom_bookings SET special_notes = CONCAT(COALESCE(special_notes,''), ' [SYNCED_MAIN]') WHERE custom_booking_id = ?")->execute([(int)$lr['custom_booking_id']]);
        }

                        try {
            $pdo->exec("ALTER TABLE booking_catalog_items MODIFY COLUMN category ENUM('accommodation','heritage','other_site','vehicle','visa','permit','guide') NOT NULL");
            $pdo->exec("UPDATE booking_catalog_items SET category = 'permit' WHERE category = 'visa' AND (name LIKE '%Permit%' OR name LIKE '%UWA%')");
        } catch (Throwable $e) {}

        } catch (Throwable $migErr) {}
        // Ensure official Uganda Tour Permits exist under 'permit'
        $chkPermit = (int)$pdo->query("SELECT COUNT(*) FROM booking_catalog_items WHERE category = 'permit'")->fetchColumn();
        if ($chkPermit === 0) {
            $permits = [
                [
                    'permit', 'Bwindi & Mgahinga Mountain Gorilla Trekking Permit (UWA)', 'Kanungu / Kisoro', 'Uganda Wildlife Authority (UWA) — Bwindi & Mgahinga NP', 5,
                    480, 8.5, 8, 800.00, 800.00,
                    'Official Uganda Wildlife Authority (UWA) Mountain Gorilla tracking permit granting 1 full hour with a habituated gorilla family plus park entry and armed ranger escort.',
                    json_encode([['name'=>'Standard Foreign Non-Resident Gorilla Permit','price'=>800],['name'=>'Foreign Resident Gorilla Permit','price'=>700],['name'=>'East African Citizen Gorilla Permit (UGX 300,000 eq.)','price'=>82]]),
                    json_encode([['name'=>'UWA Official Permit Reservation & Booking Fee','price'=>25],['name'=>'Armed UWA Ranger & Tracker Escort','price'=>0],['name'=>'Official Gorilla Trekking Certificate','price'=>0]])
                ],
                [
                    'permit', 'Bwindi Mountain Gorilla Habituation Experience Permit (4 Hours)', 'Kisoro', 'Rushaga / Nkuringo Sector, Southern Bwindi NP', 5,
                    515, 9.0, 4, 1500.00, 1500.00,
                    'Exclusive 4-hour research & habituation encounter alongside UWA scientists and trackers in southern Bwindi Impenetrable Forest.',
                    json_encode([['name'=>'4-Hour Gorilla Habituation Permit (FNR)','price'=>1500],['name'=>'Foreign Resident Habituation Permit','price'=>1000]]),
                    json_encode([['name'=>'UWA Research Team & Ranger Escort','price'=>0],['name'=>'Priority Permit Procurement Handling','price'=>30]])
                ],
                [
                    'permit', 'Kibale & Budongo Chimpanzee Tracking Permit', 'Kabarole / Fort Portal', 'Kibale National Park & Budongo Forest Reserve', 5,
                    305, 5.0, 12, 250.00, 250.00,
                    'Official primate tracking permit for Kibale Forest (1,500+ chimpanzees) or Budongo Forest in Murchison Falls, including park entrance and primate tracker.',
                    json_encode([['name'=>'Kibale Chimpanzee Tracking Permit (FNR)','price'=>250],['name'=>'Full-Day Chimpanzee Habituation Permit','price'=>300],['name'=>'Budongo Forest Chimp Permit','price'=>130]]),
                    json_encode([['name'=>'Certified UWA Primate Guide','price'=>0],['name'=>'Permit Booking & Issuance Service','price'=>15]])
                ],
                [
                    'permit', 'UWA National Park Entry, Golden Monkey & Boat Safari Permits', 'Kampala / Nationwide', 'Murchison Falls, Queen Elizabeth, Kidepo, Lake Mburo & Mgahinga', 5,
                    0, 0.5, 30, 45.00, 90.00,
                    'Pre-arranged Uganda Wildlife Authority 24-hour park conservation entry passes, Mgahinga Golden Monkey permits, and Kazinga/Nile launch cruise permits.',
                    json_encode([['name'=>'24-Hour Savannah Park Entry Pass (FNR)','price'=>45],['name'=>'Mgahinga Golden Monkey Tracking Permit','price'=>100],['name'=>'Kazinga Channel / Victoria Nile Boat Permit','price'=>35]]),
                    json_encode([['name'=>'UWA Gate Fast-Track Digital Clearance','price'=>10],['name'=>'Vehicle Park Entry Registration','price'=>15]])
                ]
            ];
            $insPerm = $pdo->prepare("
                INSERT INTO booking_catalog_items
                (category, name, district_city, location_details, star_rating, distance_from_kampala_km, travel_time_hours, max_group_limit, price_day_usd, price_day_night_usd, intro_background, activities_json, services_json)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($permits as $pm) {
                $insPerm->execute($pm);
            }
        }

        try { if (function_exists("syncBookingCatalogToWaypoints")) syncBookingCatalogToWaypoints($pdo); } catch (Throwable $e) {}

        $pdo->exec("DELETE FROM booking_catalog_items WHERE category = '' OR category IS NULL");
        $catCounts = $pdo->query("SELECT category, COUNT(*) FROM booking_catalog_items GROUP BY category")->fetchAll(PDO::FETCH_KEY_PAIR);
        $hasAllCats = !empty($catCounts['accommodation']) && !empty($catCounts['heritage']) && !empty($catCounts['other_site']) && !empty($catCounts['vehicle']) && !empty($catCounts['visa']) && !empty($catCounts['permit']) && !empty($catCounts['guide']);
        if ($hasAllCats) return;

        $seedItems = [
            // 1. ACCOMMODATION: Prominent Hotels & Safari Lodges (Day rate & Day+Night rate)
            [
                'accommodation', 'Kampala Serena Hotel', 'Kampala', 'Kintu Road, Nakasero Hill, Kampala City', 5,
                0, 0.5, 50, 140.00, 290.00,
                'Flagship 5-star luxury sanctuary in central Kampala set amid 17 acres of landscaped water gardens.',
                json_encode([['name'=>'Swimming Pool & Spa Day Pass','price'=>35],['name'=>'Kampala City Cultural Walk','price'=>40]]),
                json_encode([['name'=>'Airport Shuttle (Entebbe-Kampala)','price'=>45],['name'=>'Full Board Gourmet Dining','price'=>55],['name'=>'Executive Conference Suite','price'=>80]])
            ],
            [
                'accommodation', 'Speke Resort & Conference Centre Munyonyo', 'Kampala', 'Wavamunno Road, Munyonyo, Lake Victoria Shore', 5,
                14, 0.8, 60, 120.00, 240.00,
                'Iconic lakeside resort on the shores of Lake Victoria offering marina cruises, equestrian stables, and presidential suites.',
                json_encode([['name'=>'Lake Victoria Sunset Boat Cruise','price'=>50],['name'=>'Horseback Riding Along the Shore','price'=>45],['name'=>'Kayaking & Jet Ski Session','price'=>60]]),
                json_encode([['name'=>'All-Inclusive Buffet Meals','price'=>50],['name'=>'Marina Docking & Lounge Access','price'=>30],['name'=>'VIP Airport Transfer','price'=>45]])
            ],
            [
                'accommodation', 'Paraa Safari Lodge', 'Nwoya / Masindi', 'North Bank of River Nile, Murchison Falls National Park', 5,
                305, 5.0, 24, 160.00, 340.00,
                'Historic luxury safari lodge overlooking the Victoria Nile with direct access to Big Five game drives and delta cruises.',
                json_encode([['name'=>'Morning Big Five Game Drive','price'=>65],['name'=>'Victoria Nile Launch Cruise to Falls','price'=>55],['name'=>'Nile Delta Shoebill Boat Safari','price'=>70]]),
                json_encode([['name'=>'Full Board Bush Dining','price'=>60],['name'=>'Park Ranger Escort','price'=>30],['name'=>'Airstrip Transfer (Pakuba)','price'=>35]])
            ],
            [
                'accommodation', 'Mweya Safari Lodge', 'Kasese', 'Mweya Peninsula, Queen Elizabeth National Park', 5,
                410, 6.5, 24, 155.00, 330.00,
                'Panoramic lodge perched on a peninsula surrounded by the Rwenzori Mountains, Lake Edward, and Kazinga Channel.',
                json_encode([['name'=>'Kazinga Channel Wildlife Boat Cruise','price'=>50],['name'=>'Kasenyi Plains Lion & Kob Tracking','price'=>60],['name'=>'Kyambura Gorge Chimpanzee Trek','price'=>75]]),
                json_encode([['name'=>'Full Board Safari Cuisine','price'=>55],['name'=>'Sunset Bush Sundowner Setup','price'=>40],['name'=>'Laundry & Valet Service','price'=>15]])
            ],
            [
                'accommodation', 'Clouds Mountain Gorilla Lodge', 'Kisoro', 'Nkuringo Sector, Southern Bwindi Impenetrable Forest', 5,
                515, 9.0, 12, 240.00, 520.00,
                'Uganda’s highest-elevation luxury eco-lodge built from volcanic stone with private butler service and Virunga volcano views.',
                json_encode([['name'=>'Bwindi Mountain Gorilla Trekking','price'=>800],['name'=>'Batwa Forest Heritage Experience','price'=>45],['name'=>'Guided Cloud Forest Birding','price'=>50]]),
                json_encode([['name'=>'Personal Butler & Fireplace Service','price'=>45],['name'=>'Full Board Organic Chef Menu','price'=>65],['name'=>'Kisoro Airstrip 4x4 Pickup','price'=>40]])
            ],
            [
                'accommodation', 'Buhoma Lodge', 'Kanungu', 'Buhoma Gate, Northern Bwindi Impenetrable National Park', 4,
                480, 8.5, 16, 175.00, 380.00,
                'Intimate eco-friendly forest chalets situated just meters from the Bwindi gorilla trekking briefing point.',
                json_encode([['name'=>'Gorilla Tracking Briefing & Trek','price'=>800],['name'=>'Munyanga Waterfall Forest Walk','price'=>35],['name'=>'Community Tea & Coffee Tour','price'=>30]]),
                json_encode([['name'=>'Full Board Meals & Packed Trail Lunch','price'=>50],['name'=>'Complimentary Massage Session','price'=>35],['name'=>'Porter & Walking Stick Kit','price'=>20]])
            ],
            [
                'accommodation', 'Apoka Safari Lodge', 'Kaabong', 'Narus Valley, Kidepo Valley National Park', 5,
                575, 10.5, 14, 230.00, 490.00,
                'Remote wilderness luxury in Karamoja featuring hand-hewn rock pools, open-air canvas suites, and cheetah-rich savannah.',
                json_encode([['name'=>'Narus Valley Big Game Drive','price'=>70],['name'=>'Kidepo Kanangorok Hot Springs Safari','price'=>65],['name'=>'Karamojong Manyatta Cultural Visit','price'=>40]]),
                json_encode([['name'=>'All-Inclusive Bush Meals & Drinks','price'=>70],['name'=>'Private Tracker & Spotter','price'=>35],['name'=>'Apoka Airstrip Transfer','price'=>30]])
            ],
            [
                'accommodation', 'Mihingo Lodge', 'Kiruhura', 'Adjacent to Lake Mburo National Park', 4,
                240, 3.8, 18, 145.00, 310.00,
                'Family-owned rocky kopje eco-lodge with an infinity pool overlooking waterholes frequented by eland, zebra, and warthogs.',
                json_encode([['name'=>'Horseback Safari Inside Lake Mburo','price'=>75],['name'=>'Night Game Drive (Leopard & Bushbaby)','price'=>55],['name'=>'Guided Savanna Walking Safari','price'=>40]]),
                json_encode([['name'=>'Full Board Dining','price'=>50],['name'=>'Infinity Pool & Bush Breakfast','price'=>30],['name'=>'Mountain Bike Rental','price'=>25]])
            ],
            [
                'accommodation', 'Wildwaters Lodge', 'Kayunga / Jinja', 'Private Kalagala Island, River Nile', 5,
                95, 2.2, 16, 185.00, 395.00,
                'Dramatic stilted timber suites perched over roaring Grade-5 Nile rapids accessible only by private boat.',
                json_encode([['name'=>'Grade-5 White-Water Rafting','price'=>140],['name'=>'Source of the Nile Boat Excursion','price'=>45],['name'=>'Nile Sunset Kayaking & Tubing','price'=>55]]),
                json_encode([['name'=>'Private Island Boat Transfer','price'=>25],['name'=>'Full Board Riverside Dining','price'=>60],['name'=>'Riverside Spa & Plunge Pool','price'=>40]])
            ],

            // 2. UGANDA HERITAGE SITES
            [
                'heritage', 'Kasubi Royal Tombs (UNESCO World Heritage Site)', 'Kampala', 'Kasubi Hill, Rubaga Division, Kampala', 5,
                6, 0.4, 30, 25.00, 55.00,
                'Sacred burial grounds of four Buganda Kabakas (Mutesa I, Mwanga II, Daudi Chwa II, Mutesa II) and masterpiece of Ganda organic bark-cloth & thatched architecture.',
                json_encode([['name'=>'Royal Ganda History Guided Tour','price'=>15],['name'=>'Traditional Bark-Cloth Making Demo','price'=>20],['name'=>'Buganda Royal Drumming & Storytelling','price'=>25]]),
                json_encode([['name'=>'Certified Heritage Site Guide','price'=>15],['name'=>'Cultural Research & Archive Access','price'=>10],['name'=>'Photography Permit','price'=>10]])
            ],
            [
                'heritage', 'Bwindi Impenetrable National Park (UNESCO World Heritage)', 'Kanungu / Kisoro', 'Southwestern Uganda, Albertine Rift Edge', 5,
                480, 8.5, 8, 80.00, 180.00,
                'Ancient 25,000-year-old montane & lowland rainforest sheltering nearly half of the world’s remaining endangered Mountain Gorillas and 350+ bird species.',
                json_encode([['name'=>'Mountain Gorilla Tracking Permit','price'=>800],['name'=>'Gorilla Habituation Experience (4 Hrs)','price'=>1500],['name'=>'Batwa Pygmy Forest Trail','price'=>45],['name'=>'Waterfall & Albertine Birding Hike','price'=>40]]),
                json_encode([['name'=>'UWA Armed Ranger Escort','price'=>30],['name'=>'Community Porter Support','price'=>20],['name'=>'Conservation Certificate','price'=>10]])
            ],
            [
                'heritage', 'Rwenzori Mountains National Park (UNESCO World Heritage)', 'Kasese', 'Mountains of the Moon, Western Uganda Border', 5,
                430, 7.0, 12, 70.00, 160.00,
                'Fabled snow-capped "Mountains of the Moon" rising to Margherita Peak (5,109m) with giant lobelias, glacial lakes, and Bakonzo mountain culture.',
                json_encode([['name'=>'Margherita Peak Multi-Day Summit Trek','price'=>450],['name'=>'Mahooma Loop 2-Day Cloud Forest Hike','price'=>140],['name'=>'Bakonzo Village & Blacksmith Cultural Tour','price'=>35]]),
                json_encode([['name'=>'High-Altitude Mountain Guides & Porters','price'=>65],['name'=>'Mountain Hut Accommodation Gear','price'=>45],['name'=>'Park Rescue & Radio Telemetry','price'=>20]])
            ],
            [
                'heritage', 'Nyero Rock Paintings (Teso Ancient Heritage)', 'Kumi', 'Nyero Parish, Kumi District, Eastern Uganda', 4,
                250, 4.5, 25, 20.00, 45.00,
                'Prehistoric geometric red-and-white rock art shelters dating back before 1250 AD, sacred to the Iteso people for rainmaking and ancestral blessings.',
                json_encode([['name'=>'6-Shelter Rock Art Archaeological Walk','price'=>15],['name'=>'Iteso Traditional Dance & Folklore','price'=>25],['name'=>'Granite Kopje Sunrise Photography','price'=>15]]),
                json_encode([['name'=>'Resident Archaeologist / Site Curator','price'=>15],['name'=>'Local Craft & Souvenir Exhibition','price'=>10]])
            ],
            [
                'heritage', 'Bigo bya Mugenyi (Ancient Chwezi Earthworks)', 'Sembabule', 'Ntusi / Katonga River Basin, Sembabule District', 4,
                215, 4.0, 20, 25.00, 50.00,
                'Monumental 14th–16th century fortified trenches and royal mounds linked to the semi-mythical Bachwezi dynasty of the Empire of Kitara.',
                json_encode([['name'=>'Chwezi Royal Trenches Expedition','price'=>20],['name'=>'Ankole Long-Horned Cattle Homestead Visit','price'=>30],['name'=>'Savanna Birdwatching Walk','price'=>20]]),
                json_encode([['name'=>'Cultural Custodian & Historian Guide','price'=>20],['name'=>'4x4 Off-Road Trail Access','price'=>15]])
            ],
            [
                'heritage', 'Mparo Royal Tombs (Bunyoro-Kitara Kingdom)', 'Hoima', 'Hoima-Masindi Road, Hoima City', 4,
                200, 3.5, 25, 20.00, 45.00,
                'Royal mausoleum of Omukama Kabalega—legendary Bunyoro resistance hero against colonial rule—and Omukama Sir Tito Winyi IV.',
                json_encode([['name'=>'Omukama Kabalega Royal History Tour','price'=>15],['name'=>'Empaako Naming Ceremony Experience','price'=>30],['name'=>'Bunyoro Royal Regalia Exhibition','price'=>15]]),
                json_encode([['name'=>'Kingdom Heritage Docent','price'=>15],['name'=>'Cultural Documentation Booklet','price'=>10]])
            ],
            [
                'heritage', 'Uganda Martyrs Shrine Namugongo', 'Wakiso', 'Namugongo, Kira Municipality, Wakiso District', 5,
                16, 0.6, 50, 15.00, 40.00,
                'World-renowned pilgrimage basilica built on the site where 22 Catholic and 23 Anglican Uganda Martyrs were executed between 1885 and 1887.',
                json_encode([['name'=>'Basilica & Martyrs Lake Guided Pilgrimage','price'=>10],['name'=>'Martyrs Museum & Diorama Tour','price'=>15]]),
                json_encode([['name'=>'Shrine Chaplain / Historian Guide','price'=>15],['name'=>'Group Pilgrimage Coordination','price'=>10]])
            ],
            [
                'heritage', 'Sezibwa Falls Cultural & Spiritual Heritage Site', 'Mukono', 'Kayanja, Mukono District (Along Kampala-Jinja Hwy)', 4,
                35, 1.0, 30, 20.00, 50.00,
                'Twin-river waterfall revered in Buganda oral tradition as born of human twins, surrounded by sacred shrines, bamboo groves, and rock-climbing cliffs.',
                json_encode([['name'=>'Waterfall Hike & Baganda Shrine Folklore','price'=>15],['name'=>'Rock Climbing & Top-of-Falls Viewpoint','price'=>25],['name'=>'Forest Monkey & Bird Trail','price'=>15]]),
                json_encode([['name'=>'Local Cultural Guide','price'=>12],['name'=>'Picnic Grounds & Gazebo Hire','price'=>15]])
            ],
            [
                'heritage', 'Baker’s Fort Patiko (Anti-Slavery Heritage)', 'Gulu', 'Ajulu Hill, Patiko, Gulu District, Northern Uganda', 4,
                365, 5.5, 25, 20.00, 45.00,
                '1872 stone fortress built by Sir Samuel Baker on a granite hill to end slave raiding in Acholiland, offering sweeping views across northern Uganda.',
                json_encode([['name'=>'Stone Fortress & Abolition History Tour','price'=>15],['name'=>'Acholi Bwola Royal Dance Performance','price'=>30],['name'=>'Granite Kopje Sunset Climb','price'=>15]]),
                json_encode([['name'=>'Acholi Heritage Guide','price'=>15],['name'=>'Community Craft Market Visit','price'=>10]])
            ],

            // 3. OTHER SITES (Parks, Waterfalls, Islands & Adventure Hubs)
            [
                'other_site', 'Source of the River Nile & Jinja Adventure Hub', 'Jinja', 'Jinja City, Eastern Uganda', 5,
                82, 2.0, 30, 30.00, 75.00,
                'Where the world’s longest river begins its 6,650 km journey from Lake Victoria toward the Mediterranean Sea.',
                json_encode([['name'=>'Boat Cruise to Exact Source of the Nile','price'=>35],['name'=>'Grade-5 White-Water Rafting','price'=>140],['name'=>'Bungee Jumping Over the Nile','price'=>115],['name'=>'Quad Biking Along Nile Trails','price'=>75]]),
                json_encode([['name'=>'Life Jackets & Safety Kayakers','price'=>15],['name'=>'GoPro Action Video Package','price'=>25]])
            ],
            [
                'other_site', 'Sipi Falls & Mount Elgon Coffee Trails', 'Kapchorwa', 'Foothills of Mount Elgon, Kapchorwa District', 4,
                275, 5.0, 20, 35.00, 85.00,
                'Three dramatic waterfalls cascading down Mount Elgon’s basalt cliffs amidst lush Arabica coffee farms and Sabiny villages.',
                json_encode([['name'=>'3-Waterfalls Guided Ridge Hike','price'=>30],['name'=>'100m Sipi Abseiling Adventure','price'=>65],['name'=>'Seed-to-Cup Bugisu Arabica Coffee Tour','price'=>25]]),
                json_encode([['name'=>'Certified Climbing & Hiking Guide','price'=>20],['name'=>'Safety Harness & Abseil Gear','price'=>20]])
            ],
            [
                'other_site', 'Kibale Forest National Park (Primate Capital)', 'Kabarole / Fort Portal', 'Fort Portal Tourism City, Western Uganda', 5,
                305, 5.0, 12, 60.00, 140.00,
                'Home to 1,500+ wild chimpanzees and 13 primate species including red colobus and L’Hoest’s monkeys, plus Bigodi Wetland Sanctuary.',
                json_encode([['name'=>'Chimpanzee Tracking Permit','price'=>250],['name'=>'Full-Day Chimpanzee Habituation','price'=>300],['name'=>'Bigodi Wetland & Crater Lakes Hike','price'=>35]]),
                json_encode([['name'=>'UWA Primate Tracker Guide','price'=>25],['name'=>'Amabere Caves & Crater Walk Escort','price'=>15]])
            ],
            [
                'other_site', 'Ssese Islands (Bugala & Kalangala Archipelago)', 'Kalangala', '84 Islands on Lake Victoria, Kalangala District', 4,
                110, 3.5, 30, 40.00, 95.00,
                'Tropical white-sand beaches, palm forests, and tranquil island resorts accessible by ferry from Entebbe or Bukakata.',
                json_encode([['name'=>'Island-Hopping & Virgin Forest Walk','price'=>35],['name'=>'Sport Fishing (Nile Perch & Tilapia)','price'=>90],['name'=>'Beach Bonfire & Sunset Canoeing','price'=>25]]),
                json_encode([['name'=>'MV Kalangala Ferry / Speedboat Ticket','price'=>30],['name'=>'Beach Lounger & Towels','price'=>10]])
            ],
            [
                'other_site', 'Ziwa Rhino & Wildlife Sanctuary', 'Nakasongola', 'Gulu Highway, Nakasongola District', 4,
                176, 2.8, 18, 50.00, 110.00,
                'The only place in Uganda to track endangered Southern White Rhinos on foot in the wild en route to Murchison Falls.',
                json_encode([['name'=>'On-Foot White Rhino Tracking','price'=>50],['name'=>'Lugogo Swamp Shoebill Canoe Trek','price'=>40],['name'=>'Guided Night Wildlife Walk','price'=>35]]),
                json_encode([['name'=>'Dedicated Sanctuary Ranger','price'=>20],['name'=>'Gumboots & Rain Poncho Rental','price'=>10]])
            ],

            // 4. TOUR VEHICLES
            [
                'vehicle', '4x4 Extended Safari Land Cruiser (Pop-Up Roof)', 'Kampala / Nationwide', '7-Seater Custom Safari Rig with Fridge & Inverter', 5,
                0, 0.5, 7, 150.00, 180.00,
                'Custom 4WD Toyota Land Cruiser with 360-degree pop-up roof, cool-box, charging ports, and heavy-duty suspension.',
                json_encode([['name'=>'Unlimited Park Game-Drive Mileage','price'=>0],['name'=>'240V Camera & Laptop Charging Inverter','price'=>0]]),
                json_encode([['name'=>'Professional English/Multilingual Driver-Guide','price'=>35],['name'=>'Comprehensive Safari Fleet Insurance','price'=>0],['name'=>'Onboard Cool-Box & Bottled Water','price'=>10]])
            ],
            [
                'vehicle', '4x4 Safari Super Custom Van (Pop-Up Roof)', 'Kampala / Nationwide', '8-Seater Mid-Range Tourist Van', 4,
                0, 0.5, 8, 100.00, 125.00,
                'Comfortable 4WD safari van with pop-up game-viewing roof, air conditioning, and luggage rack for family safaris.',
                json_encode([['name'=>'Pop-Up Roof Wildlife Viewing','price'=>0]]),
                json_encode([['name'=>'Licensed Tourist Driver-Guide','price'=>30],['name'=>'Roof Luggage Carrier & Cooler','price'=>10]])
            ],
            [
                'vehicle', 'VIP Toyota Land Cruiser V8 / Prado TX', 'Kampala / Entebbe', '5-Seater Executive Diplomat & Airport SUV', 5,
                0, 0.5, 4, 130.00, 160.00,
                'Executive air-conditioned 4x4 SUV ideal for VIP airport transfers, Kampala city meetings, and luxury lodge transfers.',
                json_encode([['name'=>'VIP Meet-and-Greet Airport Pickup','price'=>0]]),
                json_encode([['name'=>'Uniformed Executive Chauffeur','price'=>30],['name'=>'Onboard Wi-Fi & Refreshments','price'=>15]])
            ],
            [
                'vehicle', '28-Seater Coaster Safari & Conference Bus', 'Kampala / Nationwide', '28-Seater High-Roof Group Coach', 4,
                0, 0.5, 28, 170.00, 210.00,
                'Spacious air-conditioned group coach with PA system, reclining seats, and luggage bay for school and group expeditions.',
                json_encode([['name'=>'Group PA Commentary System','price'=>0]]),
                json_encode([['name'=>'Senior Coach Driver + Co-Driver','price'=>45],['name'=>'First-Aid & Emergency Kit','price'=>0]])
            ],

            // 5. VISA PROCESSING
            [
                'visa', 'Uganda Single-Entry Tourist Visa Assistance', 'Entebbe / Online e-Visa', 'Directorate of Citizenship & Immigration Control (DCIC)', 5,
                0, 0.5, 20, 50.00, 65.00,
                'End-to-end digital e-Visa filing, Yellow Fever verification, invitation letter issuance, and Entebbe immigration clearance.',
                json_encode([['name'=>'Official Invitation & Itinerary Letter','price'=>15],['name'=>'Express 24-Hour Priority Filing','price'=>25]]),
                json_encode([['name'=>'DCIC Portal Application Handling','price'=>15],['name'=>'Entebbe Airport Meet & Assist','price'=>25]])
            ],
            [
                'visa', 'East Africa Tourist Visa (Uganda, Kenya & Rwanda)', 'Entebbe / Regional Borders', '90-Day Multiple-Entry Regional Visa', 5,
                0, 0.5, 20, 100.00, 120.00,
                '90-day multi-entry regional visa allowing seamless movement across Uganda, Kenya, and Rwanda.',
                json_encode([['name'=>'Cross-Border Cyanika / Katuna Fast-Track','price'=>20]]),
                json_encode([['name'=>'Multi-Country Itinerary Documentation','price'=>20],['name'=>'24/7 Immigration Desk Support','price'=>15]])
            ],

            // 6. TOUR GUIDES
            [
                'guide', 'Senior Wildlife & Gorilla Tracker Guide (USAGA)', 'Kampala / Nationwide', '10+ Years Experience • English, French & German', 5,
                0, 0.5, 16, 45.00, 60.00,
                'Certified senior naturalist and defensive 4x4 safari specialist with expertise in primate behavior and Big Five tracking.',
                json_encode([['name'=>'Specialized Ornithology / Birding Commentary','price'=>15],['name'=>'Photography Positioning & Lighting Assistance','price'=>10]]),
                json_encode([['name'=>'Park Gate & Permit Check-In Handling','price'=>0],['name'=>'Binoculars & Field Guidebooks Provided','price'=>10]])
            ],
            [
                'guide', 'Specialist Birding & Botany Expedition Guide', 'Entebbe / Mabamba / Bwindi', 'Albertine Endemics & Shoebill Specialist', 5,
                0, 0.5, 10, 55.00, 75.00,
                'Expert ornithologist familiar with Uganda’s 1,090+ bird species including the Shoebill Stork and Rwenzori Turaco.',
                json_encode([['name'=>'Mabamba Swamp Shoebill Canoe Guiding','price'=>25],['name'=>'Albertine Rift Endemic Checklist Session','price'=>15]]),
                json_encode([['name'=>'Spotting Scope & Audio Playback Kit','price'=>15],['name'=>'Custom Birding Checklist Logbook','price'=>10]])
            ],
            [
                'guide', 'Cultural Heritage & Mountaineering Guide', 'Kampala / Rwenzori / Elgon', 'Multilingual Historian & Alpine Trek Leader', 5,
                0, 0.5, 15, 40.00, 55.00,
                'Certified cultural historian and mountain trek leader fluent in English, Luganda, Runyakitara, Kiswahili, and Luo.',
                json_encode([['name'=>'Kingdom Palaces & Rock Art Interpretation','price'=>15],['name'=>'Community Homestay & Culinary Immersion','price'=>20]]),
                json_encode([['name'=>'Local Community Translator & Liaison','price'=>10],['name'=>'First-Aid & Altitude Safety Certified','price'=>0]])
            ]
        ];

        $ins = $pdo->prepare("
            INSERT INTO booking_catalog_items
            (category, name, district_city, location_details, star_rating, distance_from_kampala_km, travel_time_hours, max_group_limit, price_day_usd, price_day_night_usd, intro_background, activities_json, services_json)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($seedItems as $row) {
            $ins->execute($row);
        }
    }
}

if (!function_exists('getUgandaDistrictCoordinates')) {
    function getUgandaDistrictCoordinates(string $districtOrPlace): array {
        $map = [
            'kampala'     => [0.3476, 32.5825],
            'munyonyo'    => [0.2392, 32.6214],
            'kasubi'      => [0.3292, 32.5533],
            'wakiso'      => [0.0647, 32.4467],
            'entebbe'     => [0.0512, 32.4637],
            'namugongo'   => [0.3822, 32.6589],
            'mukono'      => [0.3533, 32.7553],
            'sezibwa'     => [0.3711, 32.8556],
            'nagojje'     => [0.4321, 32.8794],
            'jinja'       => [0.4479, 33.2026],
            'kayunga'     => [0.7025, 32.8886],
            'wildwaters'  => [0.5836, 33.1539],
            'kanungu'     => [-0.9850, 29.6150],
            'buhoma'      => [-0.9850, 29.6150],
            'kisoro'      => [-1.2854, 29.6850],
            'clouds'      => [-1.0919, 29.6625],
            'kasese'      => [0.1833, 30.0833],
            'mweya'       => [-0.1889, 29.8986],
            'rwenzori'    => [0.3833, 29.8719],
            'kabarole'    => [0.6546, 30.2746],
            'fort portal' => [0.6546, 30.2746],
            'kibale'      => [0.4867, 30.3894],
            'nwoya'       => [2.2750, 31.5650],
            'masindi'     => [1.6836, 31.7222],
            'paraa'       => [2.2833, 31.5667],
            'kaabong'     => [3.5167, 34.1333],
            'apoka'       => [3.7333, 33.7833],
            'kidepo'      => [3.7333, 33.7833],
            'kiruhura'    => [-0.6000, 30.9500],
            'mihingo'     => [-0.6250, 30.9167],
            'kapchorwa'   => [1.3350, 34.4480],
            'sipi'        => [1.3350, 34.4480],
            'kalangala'   => [-0.3200, 32.2930],
            'ssese'       => [-0.3200, 32.2930],
            'nakasongola' => [1.4719, 32.0847],
            'ziwa'        => [1.4719, 32.0847],
            'kumi'        => [1.4711, 33.8489],
            'nyero'       => [1.4711, 33.8489],
            'sembabule'   => [-0.0750, 31.4567],
            'bigo'        => [0.1583, 31.2611],
            'hoima'       => [1.4331, 31.3524],
            'mparo'       => [1.4547, 31.3758],
            'gulu'        => [2.7724, 32.2881],
            'patiko'      => [3.0167, 32.3167],
            'kabale'      => [-1.2486, 29.9899],
            'mbale'       => [1.0784, 34.1750],
            'moroto'      => [2.5345, 34.6666],
            'mbarara'     => [-0.6072, 30.6545]
        ];
        $needle = strtolower($districtOrPlace);
        foreach ($map as $key => $coords) {
            if (str_contains($needle, $key)) {
                return $coords;
            }
        }
        return [0.3476, 32.5825];
    }
}

if (!function_exists('syncBookingCatalogToWaypoints')) {
    function syncBookingCatalogToWaypoints(PDO $pdo): void {
        try {
            $rows = $pdo->query("SELECT * FROM booking_catalog_items WHERE category IN ('accommodation','heritage','other_site')")->fetchAll();
            $chk = $pdo->prepare("SELECT waypoint_id FROM tour_waypoints WHERE place_name = ? LIMIT 1");
            $ins = $pdo->prepare("INSERT INTO tour_waypoints (place_name, category, district_or_park, latitude, longitude, notes) VALUES (?, ?, ?, ?, ?, ?)");

            foreach ($rows as $r) {
                $chk->execute([$r['name']]);
                if ($chk->fetchColumn()) continue;

                $wpCat = match ($r['category']) {
                    'accommodation' => 'Hotel / Lodge',
                    'heritage'      => 'Heritage Site',
                    default         => 'Tour Site'
                };
                [$lat, $lng] = getUgandaDistrictCoordinates($r['name'] . ' ' . $r['district_city'] . ' ' . $r['location_details']);
                $offset = (($r['item_id'] % 9) - 4) * 0.0045;
                $ins->execute([
                    $r['name'],
                    $wpCat,
                    $r['district_city'],
                    round($lat + $offset, 6),
                    round($lng + $offset, 6),
                    $r['location_details']
                ]);
            }
        } catch (Throwable $e) {}
    }
}

if (!function_exists('getUgandaDistrictsAndCities')) {
    function getUgandaDistrictsAndCities(): array {
        return [
            'Kampala' => 'Kampala City (Capital — Kasubi Tombs, Serena, Munyonyo, Uganda Museum)',
            'Wakiso' => 'Wakiso / Entebbe (UWEC Zoo, Botanical Gardens, Mabamba Swamp, Namugongo)',
            'Mukono' => 'Mukono District (Sezibwa Falls, Mabira Rainforest Canopy, Nagojje)',
            'Jinja' => 'Jinja City (Source of the River Nile, Bujagali & Itanda Grade-5 Rapids)',
            'Kayunga' => 'Kayunga District (Kalagala Falls, Wildwaters Island)',
            'Kanungu' => 'Kanungu District (Bwindi Impenetrable NP — Buhoma & Ruhija Gorilla Sectors)',
            'Kisoro' => 'Kisoro District (Bwindi Nkuringo/Rushaga, Mgahinga Gorillas, Lake Mutanda)',
            'Kasese' => 'Kasese District (Queen Elizabeth NP, Kazinga Channel, Rwenzori Mountains NP)',
            'Kabarole / Fort Portal' => 'Fort Portal Tourism City & Kabarole (Kibale Chimpanzees, Crater Lakes)',
            'Nwoya / Masindi' => 'Nwoya & Masindi Districts (Murchison Falls NP, Paraa, Budongo Chimps)',
            'Kaabong' => 'Kaabong District (Kidepo Valley National Park, Narus Valley, Karamojong Culture)',
            'Kiruhura' => 'Kiruhura District (Lake Mburo National Park, Mihingo Kopjes)',
            'Kapchorwa' => 'Kapchorwa District (Sipi Falls, Mount Elgon National Park, Sabiny Caves)',
            'Kalangala' => 'Kalangala District (Ssese Islands — 84 Tropical Islands on Lake Victoria)',
            'Nakasongola' => 'Nakasongola District (Ziwa Rhino & Wildlife Sanctuary)',
            'Kumi' => 'Kumi District (Nyero Ancient Rock Paintings)',
            'Sembabule' => 'Sembabule District (Bigo bya Mugenyi Chwezi Earthworks)',
            'Hoima' => 'Hoima City (Mparo Royal Tombs, Lake Albert Escarpment)',
            'Gulu' => 'Gulu City (Baker’s Fort Patiko, Aruu Falls Gateway)',
            'Kabale' => 'Kabale District (Lake Bunyonyi — 29 Terraced Islands & Bakiga Heritage)',
            'Mbale' => 'Mbale City (Wanale Ridge, Imbalu Cultural Heritage, Mount Elgon)',
            'Moroto' => 'Moroto District (Mount Moroto Tepeth Hike, Karamoja Museum)',
            'Bundibugyo' => 'Bundibugyo District (Semuliki Hot Springs — Sempaya)',
            'Rukungiri' => 'Rukungiri District (Ishasha Tree-Climbing Lions Southern Sector)',
            'Rubirizi' => 'Rubirizi District (Kyambura Gorge, Twin Crater Lakes)',
            'Mbarara' => 'Mbarara City (Igongo Cultural Centre & Eclipse Monument)',
            'Buikwe' => 'Buikwe District (Mabira Central Forest Reserve, Griffin Falls Zip-Lining)',
            'Tororo' => 'Tororo District (Tororo Volcanic Rock Climb)',
            'Soroti' => 'Soroti City (Soroti Rock & Lake Kyoga Wetlands)',
            'Lira' => 'Lira City (Lake Kyoga & Lango Cultural Heritage)',
            'Arua' => 'Arua City (Ajai Wildlife Reserve & West Nile Highlands)',
            'Adjumani' => 'Adjumani District (Dufile Emin Pasha Fort & White Nile)',
            'Bushenyi' => 'Bushenyi District (Kalinzu Forest Chimpanzee Tracking)',
            'Kamwenge' => 'Kamwenge District (Bigodi Wetland Sanctuary)',
            'Kyenjojo' => 'Kyenjojo District (Tea Estates & Toro Cultural Trail)',
            'Mityana' => 'Mityana District (Lake Wamala & Tanda Pits)',
            'Masaka' => 'Masaka City (Nabugabo Sand Beaches & Equator Kayabwe)',
            'Mpigi' => 'Mpigi District (Uganda Equator Line at Kayabwe & Mpanga Forest)',
            'Luweero' => 'Luweero District (Ndejje & Historic Triangle Heritage)',
            'Iganga' => 'Iganga District (Busoga Kingdom Cultural Sites)',
            'Kamuli' => 'Kamuli District (Kagulu Rock Climb & Victoria Nile)',
            'Busia' => 'Busia District (Sio Port Lake Victoria Gateway)',
            'Pallisa' => 'Pallisa District (Gogonyo Rock & Lake Lemwa)',
            'Kotido' => 'Kotido District (Jie Pastoralist Heritage & Kidepo Corridor)',
            'Kitgum' => 'Kitgum District (Kidepo Southern Approach & Acholi Culture)',
            'Pader' => 'Pader District (Aruu Falls Cascades)',
            'Nebbi' => 'Nebbi District (Pakwach Albert Nile Bridge & Wang Lei)',
            'Zombo' => 'Zombo District (Paidha & Nyagak Falls)',
            'Kibaale' => 'Kibaale District (Semliki-Toro Wildlife Corridor)',
            'Ntungamo' => 'Ntungamo District (Kagera River & Ntungamo Hills)'
        ];
    }
}
?>
