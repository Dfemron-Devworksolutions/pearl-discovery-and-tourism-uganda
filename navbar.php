<style id="pt-global-theme-css">
/* Theme Variables */
:root {
  --bg-dark: #0b1310;
  --bg-surface: #13201b;
  --bg-surface-hover: #192b24;
  --border-color: #ffffff;
  --accent-neon: #00f59b;
  --accent-neon-soft: rgba(0, 245, 155, 0.14);
  --text-light: #f0fdf4;
  --text-muted: #9eb3aa;
  --danger-neon: #ff4d6d;
  --warn-neon: #ffb703;
}

/* Base Layout with Fading Neon Radial Gradient */
body {
  font-family: "Segoe UI", Arial, sans-serif;
  margin: 0;
  background-color: var(--bg-dark);
  background-image:
    radial-gradient(
      circle at 15% 10%,
      rgba(0, 245, 155, 0.12) 0%,
      transparent 45%
    ),
    radial-gradient(
      circle at 85% 85%,
      rgba(0, 245, 155, 0.08) 0%,
      transparent 50%
    ),
    linear-gradient(180deg, #0b1310 0%, #070d0b 100%);
  background-attachment: fixed;
  color: var(--text-light);
  line-height: 1.5;
}

/* Header & Navigation Bar */
header {
  background: rgba(19, 32, 27, 0.92);
  backdrop-filter: blur(8px);
  border-bottom: 1px solid var(--border-color);
  padding: 0 30px;
  min-height: 64px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  box-shadow: 0 4px 20px rgba(0, 0, 0, 0.45);
}

header strong {
  font-size: 20px;
  letter-spacing: 0.6px;
  color: var(--accent-neon);
  text-shadow: 0 0 12px rgba(0, 245, 155, 0.35);
  padding: 14px 0;
}

header nav {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

/* Navigation Tabs with Fading Neon Accent Hover & Active Highlight */
header nav a {
  position: relative;
  color: var(--text-muted);
  text-decoration: none;
  padding: 19px 15px;
  font-weight: 600;
  font-size: 14px;
  transition:
    color 0.25s ease,
    background 0.3s ease;
}

header nav a::after {
  content: "";
  position: absolute;
  left: 0;
  bottom: 0;
  width: 100%;
  height: 3px;
  background: var(--accent-neon);
  box-shadow: 0 0 10px var(--accent-neon);
  transform: scaleX(0);
  transform-origin: center;
  transition: transform 0.25s ease;
}

header nav a:hover,
header nav a.active {
  color: var(--accent-neon);
  background: linear-gradient(
    180deg,
    transparent 0%,
    var(--accent-neon-soft) 100%
  );
}

header nav a:hover::after,
header nav a.active::after {
  transform: scaleX(1);
}

/* Main Container & Split Grids */
.container {
  max-width: 1140px;
  margin: 30px auto;
  padding: 28px;
  background: rgba(19, 32, 27, 0.85);
  border: 1px solid var(--border-color);
  border-radius: 12px;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
}

.grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
  gap: 24px;
  margin-top: 20px;
}

/* PACKAGES / TIERS & SPLIT CARDS */
.tier-card,
.card,
.kpi-card,
.review-box,
.photo-card {
  background-color: var(--bg-surface);
  border: 1px solid var(--border-color);
  border-radius: 8px;
  padding: 40px 30px;
  text-align: center;
  transition:
    transform 0.25s ease,
    border-color 0.25s ease,
    box-shadow 0.25s ease,
    background-color 0.3s ease;
}

.card,
.kpi-card,
.review-box,
.photo-card {
  padding: 20px;
  text-align: left;
}

.tier-card:hover,
.card:hover,
.kpi-card:hover,
.review-box:hover,
.photo-card:hover {
  transform: translateY(-5px);
  border-color: var(--accent-neon);
  background: linear-gradient(
    180deg,
    var(--bg-surface-hover) 0%,
    var(--bg-surface) 100%
  );
  box-shadow: 0 10px 28px rgba(0, 245, 155, 0.15);
}

.tier-card.popular {
  border-color: var(--accent-neon);
  position: relative;
  box-shadow: 0 0 22px rgba(0, 245, 155, 0.12);
}/* Replaced old bottom MOST POPULAR pill */

.price {
  font-size: 2.5rem;
  font-weight: 700;
  margin: 20px 0;
  color: var(--text-light);
}

.price span {
  font-size: 0.95rem;
  color: var(--text-muted);
  font-weight: 400;
}

.tier-features {
  list-style: none;
  padding: 0;
  margin-bottom: 30px;
  color: var(--text-muted);
  text-align: left;
}

.tier-features li {
  margin-bottom: 10px;
  display: flex;
  align-items: center;
}

.tier-features li::before {
  content: "✓";
  color: var(--accent-neon);
  margin-right: 10px;
  font-weight: bold;
}

/* Tables & Row Hover Accents */
table {
  width: 100%;
  border-collapse: collapse;
  margin-top: 15px;
  background: var(--bg-surface);
  border-radius: 8px;
  overflow: hidden;
}

th,
td {
  border: 1px solid var(--border-color);
  padding: 12px;
  text-align: left;
}

th {
  background: #192b24;
  color: var(--accent-neon);
  font-weight: 600;
}

tbody tr:hover,
table tr:not(:first-child):hover {
  background-color: var(--accent-neon-soft);
}

/* Form Inputs */
input,
select,
textarea {
  width: 100%;
  padding: 10px 12px;
  margin: 6px 0 14px;
  background: var(--bg-dark);
  color: var(--text-light);
  border: 1px solid var(--border-color);
  border-radius: 6px;
  box-sizing: border-box;
  transition:
    border-color 0.2s ease,
    box-shadow 0.2s ease;
}

input:focus,
select:focus,
textarea:focus {
  outline: none;
  border-color: var(--accent-neon);
  box-shadow: 0 0 0 3px rgba(0, 245, 155, 0.2);
}

/* Neon Accent Buttons */
button,
.btn {
  background: var(--accent-neon);
  color: var(--bg-dark);
  padding: 10px 18px;
  border: 1px solid var(--accent-neon);
  border-radius: 6px;
  cursor: pointer;
  text-decoration: none;
  display: inline-block;
  font-weight: 700;
  font-size: 14px;
  transition:
    background 0.25s ease,
    transform 0.15s ease,
    box-shadow 0.25s ease,
    color 0.25s ease;
}

button:hover,
.btn:hover {
  background: transparent;
  color: var(--accent-neon);
  transform: translateY(-2px);
  box-shadow: 0 0 16px rgba(0, 245, 155, 0.4);
}

button:active,
.btn:active {
  transform: translateY(0);
}

.btn-danger {
  background: var(--danger-neon);
  border-color: var(--danger-neon);
  color: #fff;
}

.btn-danger:hover {
  background: transparent;
  color: var(--danger-neon);
  box-shadow: 0 0 14px rgba(255, 77, 109, 0.4);
}

.btn-edit {
  background: var(--warn-neon);
  border-color: var(--warn-neon);
  color: var(--bg-dark);
}

.btn-edit:hover {
  background: transparent;
  color: var(--warn-neon);
  box-shadow: 0 0 14px rgba(255, 183, 3, 0.4);
}

/* Alerts */
.alert {
  padding: 12px 15px;
  margin-bottom: 16px;
  border-radius: 6px;
  background: var(--accent-neon-soft);
  color: var(--accent-neon);
  border-left: 4px solid var(--accent-neon);
}

.error {
  background: rgba(255, 77, 109, 0.14);
  color: var(--danger-neon);
  border-left-color: var(--danger-neon);
}
/* ANIMATED PROMOTIONAL OFFER BADGES */
.tier-card.on-offer {
  border-color: #ff4d6d;
  position: relative;
  box-shadow: 0 0 24px rgba(255, 77, 109, 0.18);
}

.offer-badge {
  position: absolute;
  top: -14px;
  right: 18px;
  background: linear-gradient(135deg, #ff4d6d 0%, #ffb703 100%);
  color: #0b1310;
  font-weight: 800;
  font-size: 0.82rem;
  padding: 6px 14px;
  border-radius: 20px;
  letter-spacing: 0.6px;
  box-shadow: 0 0 16px rgba(255, 77, 109, 0.7);
  animation: pulseOffer 1.8s infinite ease-in-out;
  z-index: 5;
}

@keyframes pulseOffer {
  0%,
  100% {
    transform: scale(1) rotate(0deg);
    box-shadow: 0 0 12px rgba(255, 77, 109, 0.6);
  }
  50% {
    transform: scale(1.09) rotate(-2deg);
    box-shadow: 0 0 24px rgba(255, 183, 3, 0.95);
  }
}

.old-price {
  text-decoration: line-through;
  color: var(--text-muted);
  font-size: 1.15rem;
  font-weight: 500;
  display: block;
  margin-bottom: 2px;
}

.nav-offer-btn {
  color: #ffb703 !important;
}
/* Site Copyright Footer - Centered */
.site-footer {
  width: 100%;
  box-sizing: border-box;
  margin-top: 40px;
  padding: 24px 20px;
  background: rgba(19, 32, 27, 0.95);
  border-top: 1px solid var(--border-color);
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: center;
  text-align: center;
  color: var(--text-muted);
  font-size: 14px;
}

.footer-content {
  max-width: 900px;
  margin: 0 auto;
  text-align: center;
}

.footer-content p {
  margin: 4px 0;
  text-align: center;
}

.site-footer strong {
  color: var(--accent-neon);
}

.site-footer .footer-sub {
  font-size: 12.5px;
}

.site-footer a {
  color: var(--accent-neon);
  text-decoration: none;
  transition: color 0.2s ease;
}

.site-footer a:hover {
  color: #ffb703;
  text-decoration: underline;
}
/* ==========================================================================
   OFFICIAL PRINT LETTERHEAD & FOOTER STYLING (Inventory, Finances & Reports)
   ========================================================================== */
@media print {
  /* 1. Keep Top Land Cruiser Banner & Company Title as Official Letterhead */
  .top-safari-header-strip {
    display: flex !important;
    background: #f8f9fa !important;
    border: 2px solid #1b4332 !important;
    border-radius: 8px !important;
    margin-bottom: 16px !important;
    padding: 10px 16px !important;
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
  }
  .brand-title-box {
    background: transparent !important;
    border-right: 2px solid #1b4332 !important;
  }
  .brand-title-box strong {
    color: #1b4332 !important;
  }
  .brand-title-box small {
    color: #8c6239 !important;
  }
  .savanna-runway {
    background: #eef6f1 !important;
    border: 1px solid #1b4332 !important;
  }
  .cruiser-hero-rig {
    animation: none !important;
    right: 24px !important;
  }

  /* 2. Keep Bottom Footer & Copyright Markers Visible */
  .site-footer {
    display: block !important;
    margin-top: 24px !important;
    padding-top: 10px !important;
    border-top: 2px solid #1b4332 !important;
    background: transparent !important;
    color: #111111 !important;
    text-align: center !important;
    font-size: 12px !important;
  }
  .site-footer p,
  .site-footer strong,
  .site-footer a {
    color: #111111 !important;
    text-decoration: none !important;
  }

  /* 3. Hide Navigation Menu, Buttons, Input Forms, Action Columns & Floating Widgets */
  header,
  nav,
  .no-print,
  button,
  .btn,
  form,
  #safariChatToggle,
  #safariChatBox,
  #settingsModal,
  #signLanguageBar,
  #adminAlertDrawer,
  #liveAlertToast {
    display: none !important;
  }

  /* 4. Clean White-Paper Table, Statement & KPI Card Styling */
  body {
    background: #ffffff !important;
    color: #000000 !important;
  }
  .container {
    width: 100% !important;
    max-width: 100% !important;
    margin: 0 !important;
    padding: 0 !important;
  }
  .card,
  .kpi-card,
  .stmt-box {
    background: #ffffff !important;
    border: 1px solid #444 !important;
    color: #000000 !important;
    box-shadow: none !important;
  }
  .kpi-card p,
  .kpi-card h4,
  .kpi-card small,
  h2,
  h3,
  h4 {
    color: #000000 !important;
  }
  table,
  th,
  td {
    border: 1px solid #444 !important;
    color: #000000 !important;
    background: #ffffff !important;
  }
  th,
  .stmt-section td {
    background: #e9ecef !important;
    font-weight: bold !important;
    color: #000000 !important;
  }
  .stmt-total td {
    background: #dce8e1 !important;
    font-weight: bold !important;
    color: #1b4332 !important;
  }
  .cat-pill,
  .badge {
    border: 1px solid #333 !important;
    background: #f8f9fa !important;
    color: #000000 !important;
  }
}

/* Uniform Edit & Delete Action Tabs */
table td .btn-edit,
table td .btn-danger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 84px;
    height: 34px;
    padding: 0 12px;
    box-sizing: border-box;
    text-align: center;
    vertical-align: middle;
}
</style>
<?php
$ugGeoEntries = [];
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS uganda_geo_banners (
            banner_id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(180) NOT NULL,
            gps_elevation VARCHAR(220) NOT NULL,
            geography_text TEXT NOT NULL,
            climate_text TEXT NOT NULL,
            sort_order INT NOT NULL DEFAULT 1,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        if ((int)$pdo->query("SELECT COUNT(*) FROM uganda_geo_banners")->fetchColumn() === 0) {
            $insG = $pdo->prepare("INSERT INTO uganda_geo_banners (title, gps_elevation, geography_text, climate_text, sort_order) VALUES (?, ?, ?, ?, ?)");
            $insG->execute([
                'Republic of Uganda (The Pearl of Africa)',
                'GPS: 1.3733° N, 32.2903° E • Elevation: 1,100m average (Lake Albert 621m to Margherita Peak 5,109m)',
                'Landlocked East African nation bordered by Kenya, Tanzania, Rwanda, DR Congo, and South Sudan. Home to Lake Victoria, the Source of the River Nile, Rwenzori Mountains, and 10 National Parks.',
                'Equatorial tropical climate moderated by altitude; two dry seasons (Dec–Feb, Jun–Aug) and two wet seasons (Mar–May, Sep–Nov).',
                1
            ]);
            $insG->execute([
                'Albertine Rift & Virunga Conservation Corridor (Southwest Uganda)',
                'GPS: 1.0450° S, 29.6200° E • Elevation: 1,160m to 4,127m (Mount Muhabura)',
                'UNESCO World Heritage biodiversity hotspot encompassing Bwindi Impenetrable Forest, Mgahinga Gorilla National Park, Queen Elizabeth National Park, and Lake Bunyonyi.',
                'Cool montane rainforest microclimate (12°C–23°C); year-round gorilla and golden monkey tracking with peak dry trails Dec–Feb and Jun–Sep.',
                2
            ]);
        }
        $ugGeoEntries = $pdo->query("SELECT * FROM uganda_geo_banners ORDER BY sort_order ASC, banner_id ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
}
if (empty($ugGeoEntries)) {
    $ugGeoEntries = [[
        'title' => 'Republic of Uganda (The Pearl of Africa)',
        'gps_elevation' => 'GPS: 1.3733° N, 32.2903° E • Elevation: 1,100m average (Lake Albert 621m to Margherita Peak 5,109m)',
        'geography_text' => 'Landlocked East African nation bordered by Kenya, Tanzania, Rwanda, DR Congo, and South Sudan. Home to Lake Victoria, the Source of the River Nile, Rwenzori Mountains, and 10 National Parks.',
        'climate_text' => 'Equatorial tropical climate moderated by altitude; two dry seasons (Dec–Feb, Jun–Aug) and two wet seasons (Mar–May, Sep–Nov).'
    ]];
}
?>
<style>
body { background-color: #0b1310; color: #f0fdf4; }
header nav a { color: #f0fdf4; text-decoration: none; }

/* Lock Real-Time System Alerts header & close button at top while scrolling notifications */
#adminAlertsDropdown, #adminAlertsPanel, .admin-alerts-dropdown {
    overflow: hidden !important;
}
#adminAlertsDropdown > div:first-child,
#adminAlertsPanel > div:first-child,
.admin-alerts-dropdown > div:first-child {
    position: sticky !important;
    top: 0 !important;
    z-index: 25 !important;
    background: #13201b !important;
    border-bottom: 1px solid #1e332b !important;
    padding-bottom: 10px !important;
}
@keyframes ptGuestMarqueeLoop {
    0%   { transform: translateX(0%); }
    100% { transform: translateX(-50%); }
}
.pt-guest-offers-banner {
    width: 100%;
    overflow: hidden;
    background: linear-gradient(90deg, #0b1813 0%, #142c22 50%, #0b1813 100%);
    border-top: 1px solid #00f59b;
    border-bottom: 1px solid #ffb703;
    padding: 7px 0;
    box-sizing: border-box;
}
.pt-guest-offers-track {
    display: inline-flex;
    width: max-content;
    white-space: nowrap;
    animation: ptGuestMarqueeLoop 28s linear infinite;
}
.pt-guest-offers-banner:hover .pt-guest-offers-track {
    animation-play-state: paused;
}
.pt-guest-offers-item {
    display: inline-block;
    padding-right: 70px;
    font-size: 13px;
    font-weight: 700;
    color: #f0fdf4;
    letter-spacing: 0.25px;
}
.pt-guest-offers-item strong.note-tag {
    color: #ffb703;
    background: rgba(255,183,3,0.16);
    border: 1px solid rgba(255,183,3,0.45);
    padding: 1px 7px;
    border-radius: 5px;
    margin-right: 6px;
}
.pt-guest-offers-item a.login-cta {
    color: #00f59b;
    text-decoration: underline;
    font-weight: 800;
}
</style>
<?php
require_once 'currency_helper.php';
require_once 'user_profile_helper.php';
require_once 'rbac_helper.php';
if (isset($pdo) && $pdo instanceof PDO) {
    ensureUserProfileColumns($pdo);
}
if (file_exists(__DIR__ . '/weather_geo_helper.php')) {
    require_once __DIR__ . '/weather_geo_helper.php';
}
if (!function_exists('fetchLiveLocationWeather')) {
    function fetchLiveLocationWeather(string $placeQuery): array {
        $name = trim($placeQuery) !== '' ? trim($placeQuery) : 'Kampala (Uganda)';
        return [
            'location' => $name,
            'temp_c' => 26.5,
            'wind_kmh' => 11.5,
            'condition' => '⛅ Partly Cloudy',
            'humidity' => 68,
            'lat' => 0.4167,
            'lon' => 32.8833,
            'elevation_m' => 1180,
            'forecast_3day' => []
        ];
    }
}

$currentPage = basename($_SERVER['PHP_SELF']);
$isOffersView = ($currentPage === 'index.php' && isset($_GET['offers']) && $_GET['offers'] === '1');
?>
<style>
body { background-color: #0b1310; color: #f0fdf4; }
header nav a { color: #f0fdf4; text-decoration: none; }

/* Top Brand & Realistic Safari Land Cruiser Animation Bar */
.top-safari-header-strip {
    width: 100%;
    box-sizing: border-box;
    background: linear-gradient(90deg, #0b1310 0%, #13201b 45%, #192b24 100%);
    border-bottom: 1px solid var(--border-color);
    padding: 8px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    overflow: hidden;
}

.brand-title-box {
    flex-shrink: 0;
    z-index: 5;
    background: rgba(11, 19, 16, 0.92);
    padding: 6px 14px 6px 0;
    border-right: 2px solid var(--accent-neon);
}

.brand-title-box strong {
    font-size: 20px;
    color: var(--accent-neon);
    letter-spacing: 0.4px;
    display: block;
    line-height: 1.2;
}

.brand-title-box small {
    font-size: 11px;
    color: #ffb703;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.savanna-runway {
    flex: 1;
    height: 76px;
    position: relative;
    overflow: hidden;
    border-radius: 10px;
    background: linear-gradient(180deg, rgba(255, 183, 3, 0.08) 0%, rgba(11, 19, 16, 0.6) 76%, #2b3a2e 76%, #192b24 100%);
    border: 1px solid rgba(0, 245, 155, 0.22);
}

.savanna-horizon {
    position: absolute;
    bottom: 14px;
    width: 200%;
    display: flex;
    justify-content: space-around;
    font-size: 18px;
    opacity: 0.55;
    animation: savannaPassRight 18s linear infinite;
    pointer-events: none;
}

.cruiser-hero-rig {
    position: absolute;
    bottom: 4px;
    right: -320px;
    animation: driveRightToLeft 13s linear infinite, cruiserBounce 0.42s ease-in-out infinite alternate;
    will-change: right, transform;
}

.hero-wheel {
    transform-origin: center;
    transform-box: fill-box;
    animation: spinReverse 0.55s linear infinite;
}

.camera-flash {
    animation: flashPulse 2.8s infinite;
}

@keyframes driveRightToLeft {
    0%   { right: -320px; }
    100% { right: 102%; }
}

@keyframes cruiserBounce {
    0%   { transform: translateY(0px); }
    100% { transform: translateY(-2.2px); }
}

@keyframes spinReverse {
    0%   { transform: rotate(360deg); }
    100% { transform: rotate(0deg); }
}

@keyframes savannaPassRight {
    0%   { transform: translateX(-50%); }
    100% { transform: translateX(0%); }
}

@keyframes flashPulse {
    0%, 88%, 100% { opacity: 0; }
    92% { opacity: 0.95; }
    96% { opacity: 0.2; }
}
@keyframes ptGuestMarqueeLoop {
    0%   { transform: translateX(0%); }
    100% { transform: translateX(-50%); }
}
.pt-guest-offers-banner {
    width: 100%;
    overflow: hidden;
    background: linear-gradient(90deg, #0b1813 0%, #142c22 50%, #0b1813 100%);
    border-top: 1px solid #00f59b;
    border-bottom: 1px solid #ffb703;
    padding: 7px 0;
    box-sizing: border-box;
}
.pt-guest-offers-track {
    display: inline-flex;
    width: max-content;
    white-space: nowrap;
    animation: ptGuestMarqueeLoop 28s linear infinite;
}
.pt-guest-offers-banner:hover .pt-guest-offers-track {
    animation-play-state: paused;
}
.pt-guest-offers-item {
    display: inline-block;
    padding-right: 70px;
    font-size: 13px;
    font-weight: 700;
    color: #f0fdf4;
    letter-spacing: 0.25px;
}
.pt-guest-offers-item strong.note-tag {
    color: #ffb703;
    background: rgba(255,183,3,0.16);
    border: 1px solid rgba(255,183,3,0.45);
    padding: 1px 7px;
    border-radius: 5px;
    margin-right: 6px;
}
.pt-guest-offers-item a.login-cta {
    color: #00f59b;
    text-decoration: underline;
    font-weight: 800;
}
</style>

<!-- TOP ROW: System Title on Left + Large Safari Land Cruiser Running Right-to-Left -->
<div class="top-safari-header-strip">
    <div class="brand-title-box">
        <strong>Pearl Discovery and Tourism Uganda</strong>
        <small>Explore the Pearl of Africa 🇺🇬</small>
    </div>

    <div class="savanna-runway" title="Pearl Discovery and Tourism Uganda — Live Savanna Expedition">
        <div class="savanna-horizon">
            <span>🌳</span><span>🦒</span><span>🌾</span><span>🐘</span><span>🌴</span><span>🦓</span>
            <span>🌳</span><span>🦒</span><span>🌾</span><span>🐘</span><span>🌴</span><span>🦓</span>
        </div>

        <div class="cruiser-hero-rig">
            <svg width="305" height="68" viewBox="0 0 305 68" xmlns="http://w3.org">
                <defs>
                    <linearGradient id="bodyGrad" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#e9d8a6"/>
                        <stop offset="55%" stop-color="#ca9e67"/>
                        <stop offset="100%" stop-color="#8c6239"/>
                    </linearGradient>
                    <linearGradient id="glassGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.55"/>
                        <stop offset="100%" stop-color="#0b1310" stop-opacity="0.95"/>
                    </linearGradient>
                </defs>

                <circle cx="286" cy="52" r="5" fill="#d4a373" opacity="0.35"/>
                <circle cx="296" cy="49" r="4" fill="#d4a373" opacity="0.25"/>
                <circle cx="302" cy="54" r="3" fill="#d4a373" opacity="0.2"/>

                <rect x="108" y="4" width="136" height="4.5" rx="2" fill="#f4a261" stroke="#5c4033" stroke-width="1"/>
                <line x1="118" y1="8.5" x2="118" y2="19" stroke="#cbd5e1" stroke-width="2"/>
                <line x1="234" y1="8.5" x2="234" y2="19" stroke="#cbd5e1" stroke-width="2"/>

                <circle cx="142" cy="13.5" r="4.5" fill="#f4a261"/>
                <path d="M136 10 Q142 6 148 10" fill="#2b2d42"/>
                <path d="M134 19 Q142 16 150 19" fill="#00f59b"/>
                <rect x="128" y="12" width="10" height="5.5" rx="1" fill="#111827"/>
                <rect x="119" y="13" width="9" height="3.5" rx="0.8" fill="#374151"/>
                <polygon class="camera-flash" points="119,14.5 103,8 103,21" fill="#fffbeb"/>

                <circle cx="196" cy="13.5" r="4.5" fill="#e9c46a"/>
                <path d="M190 10 Q196 6 202 10" fill="#8c6239"/>
                <path d="M188 19 Q196 16 204 19" fill="#38bdf8"/>
                <rect x="186" y="12.5" width="7" height="3.5" rx="1" fill="#1f2937"/>

                <rect x="268" y="23" width="9" height="24" rx="3" fill="#111827" stroke="#00f59b" stroke-width="1.2"/>

                <path d="M18 36 L10 36 L10 49 L22 49" fill="none" stroke="#cbd5e1" stroke-width="2.5"/>
                <path d="M84 19 L84 11 L89 11" fill="none" stroke="#111827" stroke-width="2.5"/>

                <path d="M22 50 L22 38 Q22 33 32 32 L78 29 L96 19 L264 19 L268 35 L268 50 Z" fill="url(#bodyGrad)" stroke="#00f59b" stroke-width="1.5"/>

                <polygon points="99,21 82,30 108,30 108,21" fill="url(#glassGrad)" stroke="#1f2937" stroke-width="1"/>
                <circle cx="96" cy="26" r="3.6" fill="#8d5524"/>

                <rect x="114" y="21" width="44" height="10" rx="2" fill="url(#glassGrad)" stroke="#1f2937" stroke-width="1"/>
                <rect x="163" y="21" width="44" height="10" rx="2" fill="url(#glassGrad)" stroke="#1f2937" stroke-width="1"/>
                <rect x="212" y="21" width="46" height="10" rx="2" fill="url(#glassGrad)" stroke="#1f2937" stroke-width="1"/>

                <rect x="44" y="34" width="216" height="11" rx="2.5" fill="#0b1310" opacity="0.9"/>
                <text x="152" y="41.8" fill="#00f59b" font-family="Arial, sans-serif" font-size="8.2" font-weight="bold" text-anchor="middle" letter-spacing="0.4">
                    PEARL DISCOVERY AND TOURISM UGANDA
                </text>

                <polygon points="20,38 0,32 0,48 20,44" fill="#ffb703" opacity="0.45"/>
                <circle cx="22" cy="41" r="3" fill="#fef08a"/>

                <g class="hero-wheel">
                    <circle cx="64" cy="52" r="11.5" fill="#0b1310" stroke="#00f59b" stroke-width="2.4"/>
                    <circle cx="64" cy="52" r="5" fill="#cbd5e1"/>
                    <line x1="64" y1="41" x2="64" y2="63" stroke="#64748b" stroke-width="1.5"/>
                    <line x1="53" y1="52" x2="75" y2="52" stroke="#64748b" stroke-width="1.5"/>
                </g>

                <g class="hero-wheel">
                    <circle cx="226" cy="52" r="11.5" fill="#0b1310" stroke="#00f59b" stroke-width="2.4"/>
                    <circle cx="226" cy="52" r="5" fill="#cbd5e1"/>
                    <line x1="226" y1="41" x2="226" y2="63" stroke="#64748b" stroke-width="1.5"/>
                    <line x1="215" y1="52" x2="237" y2="52" stroke="#64748b" stroke-width="1.5"/>
                </g>
            </svg>
        </div>
    </div>
</div>
<!-- NAVIGATION MENU BAR -->
<header style="border-top: none; padding: 10px 24px;">
    <nav style="width:100%; display:flex; flex-direction:column; gap:8px;">
        <!-- ROW 1: All Navigation Tabs + Currency Exchanger + Alerts + Settings in ONE Single Line -->
        <div style="width:100%; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:4px;">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="index.php" class="<?= ($currentPage === 'index.php' && !$isOffersView) ? 'active' : '' ?>">Packages</a>
                    <a href="index.php?offers=1" class="nav-offer-btn <?= $isOffersView ? 'active' : '' ?>">🔥 Offers</a>
                <?php endif; ?>
                <a href="booking.php" class="<?= $currentPage === 'booking.php' ? 'active' : '' ?>" style="border-color:var(--accent-neon);">📅 Booking</a>
                <a href="safari_map.php" class="<?= $currentPage === 'safari_map.php' ? 'active' : '' ?>">🗺️ Live Safari Map</a>
                <a href="gallery.php" class="<?= $currentPage === 'gallery.php' ? 'active' : '' ?>">Gallery</a>
                <a href="reviews.php" class="<?= $currentPage === 'reviews.php' ? 'active' : '' ?>">Feedback</a>
                <a href="about.php" class="<?= $currentPage === 'about.php' ? 'active' : '' ?>">About Us</a>
                <a href="weather_geography.php" class="<?= $currentPage === 'weather_geography.php' ? 'active' : '' ?>">🌦️ Weather &amp; Geo</a>
                <a href="javascript:void(0)" onclick="if(window.openMobileMoneyModal){openMobileMoneyModal();}else{window.location.href='payment_checkout.php';}" class="<?= $currentPage === 'mobile_app.html' ? 'active' : '' ?>" style="border-color: #ffb703; color: #ffb703;">📱 Pay with Mobile Money</a>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <?php if (in_array($_SESSION['role'] ?? '', ['director', 'admin', 'operations'], true)): ?>
                        <a href="admin_dashboard.php" class="<?= in_array($currentPage, ['admin_dashboard.php', 'edit_package.php']) ? 'active' : '' ?>">Records Manager</a>
                        <a href="manage_users.php" class="<?= $currentPage === 'manage_users.php' ? 'active' : '' ?>">Manage Users</a>
                        <a href="inventory.php" class="<?= $currentPage === 'inventory.php' ? 'active' : '' ?>">📦 Inventory</a>
                        <a href="finances.php" class="<?= $currentPage === 'finances.php' ? 'active' : '' ?>">📊 Finances</a>
                        <a href="reports.php" class="<?= $currentPage === 'reports.php' ? 'active' : '' ?>">Reports</a>
                        <a href="weather_report.php" class="<?= $currentPage === 'weather_report.php' ? 'active' : '' ?>">⛈️ Weather Report</a>
                        <a href="system_alerts.php" class="<?= $currentPage === 'system_alerts.php' ? 'active' : '' ?>" style="border-color:var(--accent-neon);">🔔 System Alerts (<span id="navSystemAlertCount">0</span>)</a>
                    <?php else: ?>
                        <a href="my_bookings.php" class="<?= $currentPage === 'my_bookings.php' ? 'active' : '' ?>">My Bookings</a>
                    <?php endif; ?>
                    <a href="profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>" style="display:inline-flex; align-items:center; gap:7px; padding:4px 10px; border-color:var(--accent-neon);" title="Edit Profile Photo & Username">
                        <?= renderUserAvatarHtml($_SESSION['profile_photo'] ?? null, $_SESSION['full_name'] ?? 'User', 26) ?>
                        <span>@<?= htmlspecialchars($_SESSION['username'] ?? $_SESSION['full_name']) ?></span>
                    </a>
                    <a href="mail_center.php" class="<?= $currentPage === 'mail_center.php' ? 'active' : '' ?>" style="border-color:#38bdf8; color:#38bdf8;">&#9993; Mail (<?= isset($pdo) ? getUnreadMailCount($pdo) : 0 ?>)</a> <a href="logout.php">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="<?= $currentPage === 'login.php' ? 'active' : '' ?>">Login</a>
                    <a href="register.php" class="<?= $currentPage === 'register.php' ? 'active' : '' ?>">Register</a>
                <?php endif; ?>
            </div>

            <!-- Right Controls on Same Line: USD Exchanger, Alerts & Settings -->
             

            <div style="display:flex; align-items:center; gap:6px; margin-left:auto;">
                <form method="GET" style="margin:0; display:inline-block;">
                    <?php foreach ($_GET as $k => $v): ?>
                        <?php if ($k !== 'set_currency'): ?>
                            <input type="hidden" name="<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars($v) ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <select name="set_currency" onchange="this.form.submit()" style="margin:0; padding:6px 10px; width:auto; border-color:var(--accent-neon); font-weight:bold;" title="Switch Currency">
                        <?php foreach ($SUPPORTED_CURRENCIES as $code => $info): ?>
                            <option value="<?= $code ?>" <?= $activeCurrency === $code ? 'selected' : '' ?>>
                                <?= $code ?> (<?= trim($info['symbol']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <?php if (isset($_SESSION['role']) && in_array($_SESSION['role'] ?? '', ['director', 'admin', 'operations'], true)): ?>
                    <button type="button" id="adminAlertBell" onclick="window.toggleAdminAlerts()" style="padding:6px 11px; background:#192b24; color:var(--accent-neon); border-color:var(--accent-neon);">
                        🔔 Alerts (<span id="alertBadgeCount">0</span>)
                    </button>
                <?php endif; ?>

                <button type="button" id="openSettingsBtn" style="padding:6px 11px;">⚙️ Settings</button>
            </div>
        </div>


        <!-- ROW 2 & 3 (Logged-In Only): Full End-to-End Uganda Geographical Banner + Full End-to-End Weather Ticker -->
        <?php if (isset($_SESSION['user_id'])): ?>
            <?php
                $navHubs = ['Nagojje', 'Kampala', 'Bwindi', 'Murchison', 'Queen Elizabeth', 'Jinja', 'Kidepo', 'Entebbe', 'Nairobi', 'London', 'New York', 'Dubai'];
                $navTickerParts = [];
                foreach ($navHubs as $nh) {
                    $nw = fetchLiveLocationWeather($nh);
                    $navTickerParts[] = "📍 {$nw['location']}: {$nw['temp_c']}°C ({$nw['condition']}, Wind {$nw['wind_kmh']} km/h)";
                }
                $navTickerString = implode('   &nbsp;&bull;&nbsp;   ', $navTickerParts);
            ?>
            <style>
body { background-color: #0b1310; color: #f0fdf4; }
header nav a { color: #f0fdf4; text-decoration: none; }

                .uganda-nav-geo-banner {
                    width: 100%;
                    box-sizing: border-box;
                    background: #0b1310;
                    border: 1px solid var(--border-color);
                    border-left: 4px solid #ffb703;
                    border-radius: 5px;
                    padding: 8px 14px;
                    line-height: 1.4;
                }
                .nav-full-wx-banner {
                    width: 100%;
                    box-sizing: border-box;
                    background: #0b1310;
                    border: 1.5px solid var(--accent-neon);
                    border-radius: 5px;
                    padding: 8px 14px;
                    overflow: hidden;
                    white-space: nowrap;
                    font-size: 15.5px;
                    font-weight: 500;
                    letter-spacing: 0.3px;
                    color: #f0fdf4;
                    box-shadow: inset 0 0 12px rgba(0, 245, 155, 0.14);
                }
                .nav-full-wx-track {
                    display: inline-block;
                    padding-left: 100%;
                    animation: navFullWxScroll 95s linear infinite;
                }
                .nav-full-wx-banner:hover .nav-full-wx-track {
                    animation-play-state: paused;
                    cursor: pointer;
                }
                @keyframes navFullWxScroll {
                    0%   { transform: translateX(0%); }
                    100% { transform: translateX(-100%); }
                }
            @keyframes ptGuestMarqueeLoop {
    0%   { transform: translateX(0%); }
    100% { transform: translateX(-50%); }
}
.pt-guest-offers-banner {
    width: 100%;
    overflow: hidden;
    background: linear-gradient(90deg, #0b1813 0%, #142c22 50%, #0b1813 100%);
    border-top: 1px solid #00f59b;
    border-bottom: 1px solid #ffb703;
    padding: 7px 0;
    box-sizing: border-box;
}
.pt-guest-offers-track {
    display: inline-flex;
    width: max-content;
    white-space: nowrap;
    animation: ptGuestMarqueeLoop 28s linear infinite;
}
.pt-guest-offers-banner:hover .pt-guest-offers-track {
    animation-play-state: paused;
}
.pt-guest-offers-item {
    display: inline-block;
    padding-right: 70px;
    font-size: 13px;
    font-weight: 700;
    color: #f0fdf4;
    letter-spacing: 0.25px;
}
.pt-guest-offers-item strong.note-tag {
    color: #ffb703;
    background: rgba(255,183,3,0.16);
    border: 1px solid rgba(255,183,3,0.45);
    padding: 1px 7px;
    border-radius: 5px;
    margin-right: 6px;
}
.pt-guest-offers-item a.login-cta {
    color: #00f59b;
    text-decoration: underline;
    font-weight: 800;
}
</style>

                        <!-- End-to-End Scrollable Uganda Geographical Banner (Visible Scrollbar for All Users) -->
            <style>
body { background-color: #0b1310; color: #f0fdf4; }
header nav a { color: #f0fdf4; text-decoration: none; }

                .uganda-nav-geo-scroll {
                    max-height: 112px;
                    overflow-y: scroll !important;
                    padding-right: 10px;
                    scrollbar-width: thin;
                    scrollbar-color: #00f59b #0b1310;
                }
                .uganda-nav-geo-scroll::-webkit-scrollbar { width: 9px; }
                .uganda-nav-geo-scroll::-webkit-scrollbar-track { background: #0b1310; border-radius: 6px; border: 1px solid #1e332b; }
                .uganda-nav-geo-scroll::-webkit-scrollbar-thumb { background: #00f59b; border-radius: 6px; }
                .uganda-geo-entry-item { padding-bottom: 10px; margin-bottom: 10px; border-bottom: 1px dashed rgba(0, 245, 155, 0.28); }
                .uganda-geo-entry-item:last-child { padding-bottom: 0; margin-bottom: 0; border-bottom: none; }
            @keyframes ptGuestMarqueeLoop {
    0%   { transform: translateX(0%); }
    100% { transform: translateX(-50%); }
}
.pt-guest-offers-banner {
    width: 100%;
    overflow: hidden;
    background: linear-gradient(90deg, #0b1813 0%, #142c22 50%, #0b1813 100%);
    border-top: 1px solid #00f59b;
    border-bottom: 1px solid #ffb703;
    padding: 7px 0;
    box-sizing: border-box;
}
.pt-guest-offers-track {
    display: inline-flex;
    width: max-content;
    white-space: nowrap;
    animation: ptGuestMarqueeLoop 28s linear infinite;
}
.pt-guest-offers-banner:hover .pt-guest-offers-track {
    animation-play-state: paused;
}
.pt-guest-offers-item {
    display: inline-block;
    padding-right: 70px;
    font-size: 13px;
    font-weight: 700;
    color: #f0fdf4;
    letter-spacing: 0.25px;
}
.pt-guest-offers-item strong.note-tag {
    color: #ffb703;
    background: rgba(255,183,3,0.16);
    border: 1px solid rgba(255,183,3,0.45);
    padding: 1px 7px;
    border-radius: 5px;
    margin-right: 6px;
}
.pt-guest-offers-item a.login-cta {
    color: #00f59b;
    text-decoration: underline;
    font-weight: 800;
}
</style>
            <div class="uganda-nav-geo-banner no-print" style="padding: 10px 16px; line-height: 1.55;">
                <div class="uganda-nav-geo-scroll">
                    <?php foreach ($ugGeoEntries as $ge): ?>
                        <div class="uganda-geo-entry-item">
                            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:5px;">
                                <strong style="color:var(--accent-neon); font-size:16.5px;"><?= htmlspecialchars($ge['title']) ?></strong>
                                <span style="color:#ffb703; font-size:14px; font-weight:600;"><?= htmlspecialchars($ge['gps_elevation']) ?></span>
                            </div>
                            <div style="font-size:15px; color:#f0fdf4; margin-bottom:4px;">
                                <strong style="color:var(--accent-neon);">Geography:</strong> <?= htmlspecialchars($ge['geography_text']) ?>
                            </div>
                            <div style="font-size:15px; color:#f0fdf4;">
                                <strong style="color:var(--accent-neon);">Climate &amp; Seasons:</strong> <?= htmlspecialchars($ge['climate_text']) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

<!-- End-to-End Running Live Weather Updates Banner -->
            <div class="nav-full-wx-banner no-print" title="Hover cursor here anytime to pause and read details">
                <div class="nav-full-wx-track">
                    <strong style="color:var(--accent-neon); font-size:16px;">🌦️ LIVE UGANDA &amp; WORLD WEATHER FORECAST:</strong> &nbsp;&nbsp; <?= $navTickerString ?>
                </div>
            </div>
        <?php endif; ?>
    <span id="ptLiveHqClock" style="display:inline-flex; align-items:center; gap:6px; background:rgba(0,245,155,0.12); border:1px solid rgba(0,245,155,0.4); color:#00f59b; font-size:12px; font-weight:700; padding:4px 10px; border-radius:20px; margin-left:8px;">&#128339; Syncing HQ Time...</span>
<div id="ptAmbientDepthCanvas" aria-hidden="true"></div>
<div id="ptThemeSwitcherPill" class="no-print" style="display:inline-flex; align-items:center; gap:5px; background:rgba(11,19,16,0.75); border:1px solid rgba(0,245,155,0.45); border-radius:20px; padding:3px 9px; margin-left:8px;">
  <span style="font-size:11.5px; color:#ffb703; font-weight:800;">&#127912; Theme:</span>
  <select id="ptSystemThemeSel" onchange="ptSetSystemTheme(this.value)" style="width:auto; margin:0; padding:2px 6px; font-size:11.5px; font-weight:700; background:transparent; color:#00f59b; border:none; cursor:pointer;">
    <option value="pt-theme-emerald-glass" style="background:#0b1310; color:#00f59b;">1. Emerald Glass Mist</option>
    <option value="pt-theme-water-ripple" style="background:#0b1310; color:#38bdf8;">2. Lake Water Ripple</option>
    <option value="pt-theme-crystal-day" style="background:#0b1310; color:#fde68a;">3. Crystal Daylight Glass</option>
  </select>
</div>
</nav>
</header>
<?php
require_once __DIR__ . '/rbac_helper.php';
$ptNoteCfg = isset($pdo) ? getSystemNoteBanner($pdo) : ["badge_label"=>"NOTE:","message_before"=>"Please","link_text"=>"log-in","link_url"=>"login.php","message_after"=>"to see your Offers for Classic Uganda Holidays and weekend Discounts. Don't miss out on the opportunity!!","audience"=>"guests_only","speed_seconds"=>28,"is_active"=>1];
$showPtNote = ((int)($ptNoteCfg["is_active"] ?? 1) === 1) && (($ptNoteCfg["audience"] ?? "guests_only") === "all" || !isset($_SESSION["user_id"]));
$ptNoteSpeed = max(10, min(90, (int)($ptNoteCfg["speed_seconds"] ?? 28)));
?>
<?php if ($showPtNote): ?>
<div class="pt-guest-offers-banner">
  <div class="pt-guest-offers-track" style="animation-duration: <?= $ptNoteSpeed ?>s;">
    <?php for ($nbLoop = 0; $nbLoop < 4; $nbLoop++): ?>
      <span class="pt-guest-offers-item">
        <?php if (!empty($ptNoteCfg["badge_label"])): ?><strong class="note-tag"><?= htmlspecialchars($ptNoteCfg["badge_label"]) ?></strong><?php endif; ?> 
        <?= htmlspecialchars($ptNoteCfg["message_before"]) ?> 
        <?php if (!empty($ptNoteCfg["link_text"]) && !empty($ptNoteCfg["link_url"])): ?><a href="<?= htmlspecialchars($ptNoteCfg["link_url"]) ?>" class="login-cta"><?= htmlspecialchars($ptNoteCfg["link_text"]) ?></a><?php endif; ?> 
        <?= htmlspecialchars($ptNoteCfg["message_after"]) ?>
      </span>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>
<?php if (isset($_SESSION['role']) && in_array($_SESSION['role'] ?? '', ['director', 'admin', 'operations'], true)): ?>
    <div id="adminAlertDrawer" style="display:none; position:fixed; top:128px; right:20px; width:380px; max-width:94vw; max-height:75vh; overflow-y:auto; background:#13201b; border:2px solid var(--accent-neon); border-radius:12px; padding:16px; z-index:2500; box-shadow:0 12px 35px rgba(0,0,0,0.85);">
        <div style="position:sticky; top:0; z-index:25; background:#13201b; border-bottom:1px solid #1e332b; padding-bottom:10px; display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <strong style="color:var(--accent-neon);">🔔 Real-Time System Alerts</strong>
            <div>
                <button type="button" onclick="window.markAllAlertsRead()" style="padding:3px 8px; font-size:11px;">Mark Read</button>
                <button type="button" onclick="window.toggleAdminAlerts()" style="padding:3px 8px; font-size:11px; background:var(--danger-neon); border-color:var(--danger-neon); color:#fff;">✕</button>
            </div>
        </div>
        <div id="adminAlertsList" style="max-height:360px; overflow-y:auto; padding-right:4px; display:flex; flex-direction:column; gap:8px; font-size:13px;">
            <p style="color:var(--text-muted);">Loading live alerts...</p>
        </div>
    </div>

    <div id="liveAlertToast" style="display:none; position:fixed; bottom:20px; right:20px; width:340px; max-width:90vw; background:#13201b; border:2px solid #ffb703; border-radius:10px; padding:14px; z-index:2600; box-shadow:0 8px 25px rgba(0,0,0,0.8);"></div>

    <script>
    var lastSeenAlertId = parseInt(localStorage.getItem('pt_last_alert_id') || '0', 10);

    window.toggleAdminAlerts = function() {
        var drawer = document.getElementById('adminAlertDrawer');
        if (!drawer) return;
        drawer.style.display = (drawer.style.display === 'block') ? 'none' : 'block';
    };

    window.markAllAlertsRead = function() {
        fetch('alerts_helper.php?alerts_api=mark_read').then(function() {
            var badge = document.getElementById('alertBadgeCount');
            if (badge) badge.textContent = '0';
            window.pollAdminAlerts();
        });
    };

    window.showToastPopup = function(alertObj) {
        var toast = document.getElementById('liveAlertToast');
        if (!toast) return;
        var borderCol = (alertObj.severity === 'DANGER') ? '#ff4d6d' : '#00f59b';
        toast.style.borderColor = borderCol;
        toast.innerHTML = '';

        var titleEl = document.createElement('strong');
        titleEl.style.cssText = 'color:' + borderCol + '; display:block; margin-bottom:4px;';
        titleEl.textContent = alertObj.title;

        var msgEl = document.createElement('span');
        msgEl.style.cssText = 'font-size:13px; color:#f0fdf4;';
        msgEl.textContent = alertObj.message;

        toast.appendChild(titleEl);
        toast.appendChild(msgEl);
        toast.style.display = 'block';
        setTimeout(function() { toast.style.display = 'none'; }, 6500);
    };

    window.pollAdminAlerts = function() {
        fetch('alerts_helper.php?alerts_api=poll')
            .then(function(res) { return res.json(); })
            .then(function(data) {
                var badge = document.getElementById('alertBadgeCount');
                var list = document.getElementById('adminAlertsList');
                if (badge) badge.textContent = data.unread_count; var navBadge = document.getElementById("navSystemAlertCount"); if (navBadge) navBadge.textContent = data.unread_count;

                if (data.alerts && data.alerts.length > 0) {
                    var newest = data.alerts[0];
                    if (parseInt(newest.alert_id, 10) > lastSeenAlertId) {
                        if (lastSeenAlertId !== 0) {
                            window.showToastPopup(newest);
                        }
                        lastSeenAlertId = parseInt(newest.alert_id, 10);
                        localStorage.setItem('pt_last_alert_id', String(lastSeenAlertId));
                    }

                    list.innerHTML = '';
                    data.alerts.forEach(function(item) {
                        var card = document.createElement('div');
                        var col = (item.severity === 'DANGER') ? '#ff4d6d' : ((item.severity === 'WARNING') ? '#ffb703' : '#00f59b');
                        card.style.cssText = 'padding:10px; border-radius:6px; background:#0b1310; border-left:4px solid ' + col + '; opacity:' + (item.is_read == 1 ? '0.65' : '1');

                        var t = document.createElement('strong');
                        t.style.color = col;
                        t.textContent = item.title;

                        var m = document.createElement('div');
                        m.style.margin = '4px 0';
                        m.textContent = item.message;

                        var meta = document.createElement('small');
                        meta.style.color = '#9eb3aa';
                        meta.textContent = item.source_channel + ' • ' + item.created_at;

                        card.appendChild(t);
                        card.appendChild(m);
                        card.appendChild(meta);
                        list.appendChild(card);
                    });
                } else {
                    list.innerHTML = '<p style="color:var(--text-muted);">No alerts recorded yet.</p>';
                }
            })
            .catch(function() {});
    };

    document.addEventListener('DOMContentLoaded', function() {
        window.pollAdminAlerts();
        setInterval(function(){ if (!document.hidden) window.pollAdminAlerts(); }, 15000);
    });
    </script>
<?php endif; ?>

<script>
document.addEventListener('click', function(e) {
    var btn = e.target.closest('#openSettingsBtn');
    if (btn) {
        var modal = document.getElementById('settingsModal');
        if (modal) {
            modal.style.display = (modal.style.display === 'block') ? 'none' : 'block';
        }
    }
});
</script>
<?php include 'settings_widget.php'; ?>

<script id="pt-global-dmy-script">
(function () {
  function isoToDmy(iso) {
    var m = String(iso || "").match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? (m[3] + "/" + m[2] + "/" + m[1]) : "";
  }
  function dmyToIso(dmy) {
    var m = String(dmy || "").trim().match(/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/);
    if (!m) return "";
    var d = m[1].padStart(2, "0"), mo = m[2].padStart(2, "0"), y = m[3];
    if (+mo < 1 || +mo > 12 || +d < 1 || +d > 31) return "";
    return y + "-" + mo + "-" + d;
  }
  function upgradeDateInput(nativeInp) {
    if (!nativeInp || nativeInp.dataset.ptDmyBound === "1") return;
    nativeInp.dataset.ptDmyBound = "1";

    var wrap = document.createElement("div");
    wrap.style.cssText = "position:relative; display:flex; align-items:center; width:100%;";

    var vis = document.createElement("input");
    vis.type = "text";
    vis.placeholder = "DD/MM/YYYY";
    vis.maxLength = 10;
    vis.required = nativeInp.required;
    vis.className = nativeInp.className;
    vis.style.cssText = (nativeInp.getAttribute("style") || "") + "; padding-right:38px; width:100%; box-sizing:border-box;";
    if (nativeInp.value) vis.value = isoToDmy(nativeInp.value);

    var calBtn = document.createElement("button");
    calBtn.type = "button";
    calBtn.title = "Pick Date (DD/MM/YYYY)";
    calBtn.innerHTML = "&#128197;";
    calBtn.style.cssText = "position:absolute; right:6px; top:50%; transform:translateY(-50%); background:transparent; border:none; color:#00f59b; font-size:16px; cursor:pointer; padding:4px; z-index:2;";

    nativeInp.style.cssText = "position:absolute; opacity:0; pointer-events:none; width:1px; height:1px; right:8px; bottom:0;";
    nativeInp.parentNode.insertBefore(wrap, nativeInp);
    wrap.appendChild(vis);
    wrap.appendChild(calBtn);
    wrap.appendChild(nativeInp);

    calBtn.addEventListener("click", function () {
      if (typeof nativeInp.showPicker === "function") {
        try { nativeInp.showPicker(); return; } catch (e) {}
      }
      nativeInp.focus();
      nativeInp.click();
    });

    nativeInp.addEventListener("change", function () {
      vis.value = isoToDmy(nativeInp.value);
      vis.dispatchEvent(new Event("change", { bubbles: true }));
    });

    vis.addEventListener("input", function () {
      var digits = vis.value.replace(/\D/g, "").slice(0, 8);
      if (digits.length >= 5) vis.value = digits.slice(0, 2) + "/" + digits.slice(2, 4) + "/" + digits.slice(4);
      else if (digits.length >= 3) vis.value = digits.slice(0, 2) + "/" + digits.slice(2);
      else vis.value = digits;
      var iso = dmyToIso(vis.value);
      if (iso) {
        nativeInp.value = iso;
        nativeInp.dispatchEvent(new Event("change", { bubbles: true }));
      }
    });

    vis.addEventListener("blur", function () {
      var iso = dmyToIso(vis.value);
      if (iso) {
        nativeInp.value = iso;
        vis.value = isoToDmy(iso);
      } else if (nativeInp.value) {
        vis.value = isoToDmy(nativeInp.value);
      }
    });

    var obsVal = setInterval(function () {
      if (!document.body.contains(nativeInp)) { clearInterval(obsVal); return; }
      var expected = isoToDmy(nativeInp.value);
      if (expected && document.activeElement !== vis && vis.value !== expected) {
        vis.value = expected;
      }
    }, 350);
  }

  function formatAllTextDates(root) {
    if (!root) return;
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null, false);
    var n;
    while ((n = walker.nextNode())) {
      var p = n.parentElement;
      if (!p) continue;
      var tag = p.tagName;
      if (tag === "SCRIPT" || tag === "STYLE" || tag === "TEXTAREA" || tag === "INPUT" || tag === "OPTION") continue;
      var txt = n.nodeValue;
      var next = txt.replace(/\b(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}(?::\d{2})?))?\b/g, function (_, y, m, d, hm) {
        return hm ? (d + "/" + m + "/" + y + " " + hm) : (d + "/" + m + "/" + y);
      });
      if (next !== txt) n.nodeValue = next;
    }
  }

    function harmonizeUserAndHqTimers() {
    var userTz = "Africa/Kampala";
    try { userTz = Intl.DateTimeFormat().resolvedOptions().timeZone || "Africa/Kampala"; } catch (e) {}
    var isEatZone = /^(Africa\/(Kampala|Nairobi|Dar_es_Salaam|Addis_Ababa|Mogadishu|Juba)|EAT)$/i.test(userTz);

    document.querySelectorAll(".pt-harmonized-ts[data-utc]").forEach(function (el) {
      if (el.dataset.tzDone === "1") return;
      el.dataset.tzDone = "1";
      var dt = new Date(el.getAttribute("data-utc"));
      if (isNaN(dt.getTime())) return;

      function fmtInZone(tz) {
        var parts = new Intl.DateTimeFormat("en-GB", {
          timeZone: tz, year: "numeric", month: "2-digit", day: "2-digit",
          hour: "2-digit", minute: "2-digit", second: "2-digit", hour12: false
        }).formatToParts(dt);
        var m = {};
        parts.forEach(function (p) { m[p.type] = p.value; });
        return m.day + "/" + m.month + "/" + m.year + " " + m.hour + ":" + m.minute + ":" + m.second;
      }

      var hqStr = fmtInZone("Africa/Kampala") + " EAT (HQ)";
      if (isEatZone) {
        el.textContent = hqStr;
        el.title = "Harmonized Company HQ & User Local Time: Africa/Kampala (UTC+3)";
      } else {
        var localStr = fmtInZone(userTz);
        var shortTz = userTz.split("/").pop().replace(/_/g, " ");
        el.textContent = localStr + " (" + shortTz + ") | " + hqStr;
        el.title = "User Local Time (" + userTz + ") harmonized with Company HQ (Africa/Kampala EAT)";
      }
    });
  }
    setInterval(function () {
    var clk = document.getElementById("ptLiveHqClock");
    if (!clk) return;
    var now = new Date();
    var userTz = "Africa/Kampala";
    try { userTz = Intl.DateTimeFormat().resolvedOptions().timeZone || "Africa/Kampala"; } catch (e) {}
    function fmtNow(tz) {
      var pts = new Intl.DateTimeFormat("en-GB", {
        timeZone: tz, day: "2-digit", month: "2-digit", year: "numeric",
        hour: "2-digit", minute: "2-digit", second: "2-digit", hour12: false
      }).formatToParts(now);
      var m = {}; pts.forEach(function (p) { m[p.type] = p.value; });
      return m.day + "/" + m.month + "/" + m.year + " " + m.hour + ":" + m.minute + ":" + m.second;
    }
    var hq = fmtNow("Africa/Kampala") + " EAT (HQ)";
    var isEat = /^(Africa\/(Kampala|Nairobi|Dar_es_Salaam|Addis_Ababa|Mogadishu|Juba)|EAT)$/i.test(userTz);
    clk.innerHTML = "&#128339; " + (isEat ? hq : (fmtNow(userTz) + " Local | " + hq));
  }, 1000);
  function scanWholePage() {
    harmonizeUserAndHqTimers();
    document.querySelectorAll('input[type="date"]').forEach(upgradeDateInput);
    formatAllTextDates(document.body);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", scanWholePage);
  } else {
    scanWholePage();
  }
  var mo = new MutationObserver(function () { scanWholePage(); });
  if (document.body) mo.observe(document.body, { childList: true, subtree: true });
  else document.addEventListener("DOMContentLoaded", function () { mo.observe(document.body, { childList: true, subtree: true }); });
})();
</script>



<script id="pt-global-tab-perusal">
if ("scrollRestoration" in history) { history.scrollRestoration = "manual"; }
(function () {
  var SKEY = "pt_scroll_" + window.location.pathname;
  try {
    var sy = sessionStorage.getItem(SKEY);
    if (sy !== null) {
      sessionStorage.removeItem(SKEY);
      var y = parseInt(sy, 10);
      if (!isNaN(y) && y > 0) { window.scrollTo(0, y); setTimeout(function(){ window.scrollTo(0, y); }, 40); setTimeout(function(){ window.scrollTo(0, y); }, 150); }
    }
  } catch (e) {}
  document.addEventListener("click", function (ev) {
    var a = ev.target && ev.target.closest ? ev.target.closest("a") : null;
    if (!a || !a.href) return;
    if (a.dataset.ptInstant === "1") return;
    try {
      var u = new URL(a.href, window.location.origin);
      if (u.pathname === window.location.pathname && u.search !== window.location.search) {
        sessionStorage.setItem(SKEY, String(window.scrollY));
      }
    } catch (e) {}
  }, true);
})();
</script>

<style id="pt-chrome-tabs-css">
/* Chrome-Style Connected Folder Tabs for Main Menu & Sub-Menus */
nav a, .nav-links a { position: relative; border-radius: 10px 10px 0 0 !important; transition: all 0.18s ease !important; border: 1px solid transparent !important; border-bottom: none !important; }
nav a.pt-chrome-active, .nav-links a.pt-chrome-active, a.pt-chrome-tab-active {
  background: #13201b !important; color: #00f59b !important; font-weight: 800 !important;
  border-color: #00f59b !important; border-top: 3px solid #00f59b !important; border-bottom: 2px solid #13201b !important;
  box-shadow: 0 -4px 14px rgba(0, 245, 155, 0.22) !important; transform: translateY(1px); z-index: 5;
}
nav a.pt-chrome-active::before, .nav-links a.pt-chrome-active::before, a.pt-chrome-tab-active::before {
  content: "● "; font-size: 9px; color: #00f59b; vertical-align: middle; margin-right: 3px;
}
.pt-subtab-strip { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 6px; border-bottom: 2px solid #00f59b; padding: 6px 8px 0; background: #09110e; border-radius: 10px 10px 0 0; margin-bottom: 0; }
.pt-subtab-strip a { background: #0e1915 !important; color: #9eb3aa !important; border: 1px solid #1e332b !important; border-bottom: none !important; border-radius: 10px 10px 0 0 !important; padding: 8px 15px !important; margin: 0 !important; font-weight: 700 !important; text-decoration: none !important; }
.pt-subtab-strip a:hover { background: #162620 !important; color: #f0fdf4 !important; }
.pt-subtab-strip a.pt-chrome-tab-active { background: #13201b !important; color: #00f59b !important; border: 1.5px solid #00f59b !important; border-top: 3px solid #00f59b !important; border-bottom: 2px solid #13201b !important; margin-bottom: -2px !important; }
</style>
<script id="pt-chrome-tabs-js">
document.addEventListener("DOMContentLoaded", function () {
  var curPath = window.location.pathname.split("/").pop() || "index.php";
  var curParams = new URLSearchParams(window.location.search);
  // 1. Highlight active main navigation tab like Chrome
  document.querySelectorAll("nav a, .nav-links a").forEach(function (a) {
    try {
      var u = new URL(a.href, window.location.origin);
      var aPath = u.pathname.split("/").pop() || "index.php";
      if (aPath === curPath) {
        if (curPath === "index.php") {
          var isOffUrl = curParams.get("offers") === "1";
          var isOffLink = u.searchParams.get("offers") === "1";
          if (isOffUrl === isOffLink) a.classList.add("pt-chrome-active");
        } else {
          a.classList.add("pt-chrome-active");
        }
      }
    } catch (e) {}
  });
  // 2. Style sub-menu & filter strips into connected Chrome folder tabs
  document.querySelectorAll("a[href*='tab='], a[href*='folder='], a[href*='filter='], a[href*='status_filter=']").forEach(function (lnk) {
    var bar = lnk.parentElement;
    if (!bar || bar.tagName === "NAV") return;
    bar.classList.add("pt-subtab-strip");
    try {
      var u = new URL(lnk.href, window.location.origin);
      var match = false;
      ["tab", "folder", "filter", "status_filter"].forEach(function (k) {
        if (u.searchParams.has(k)) {
          var curV = curParams.get(k) || (k === "filter" || k === "status_filter" ? "all" : (k === "tab" ? "accommodation" : "inbox"));
          if (curV.toLowerCase() === (u.searchParams.get(k) || "").toLowerCase()) match = true;
        }
      });
      if (match) lnk.classList.add("pt-chrome-tab-active");
    } catch (e) {}
  });
});
</script>






<script id="pt-smart-sorter-engine">
window.PT_ACTIVE_STATUS_TAB = (new URLSearchParams(window.location.search).get("filter") || new URLSearchParams(window.location.search).get("status_filter") || "all").toLowerCase();
function ptGetKampalaTodayIso(){var pts=new Intl.DateTimeFormat("en-CA",{timeZone:"Africa/Kampala",year:"numeric",month:"2-digit",day:"2-digit"}).formatToParts(new Date());var m={};pts.forEach(function(p){m[p.type]=p.value;});return m.year+"-"+m.month+"-"+m.day;}
function ptParseAnyDateToIso(txt){var s=String(txt||""),mIso=s.match(/\b(\d{4})-(\d{2})-(\d{2})\b/);if(mIso)return mIso[1]+"-"+mIso[2]+"-"+mIso[3];var mDmy=s.match(/\b(\d{2})\/(\d{2})\/(\d{4})\b/);if(mDmy)return mDmy[3]+"-"+mDmy[2]+"-"+mDmy[1];return "";}
function ptParseIsoLocal(iso){var p=String(iso||"").split("-");if(p.length!==3)return null;return new Date(parseInt(p[0],10),parseInt(p[1],10)-1,parseInt(p[2],10));}
function ptApplySmartPeriodFilter(){
  var sel=document.getElementById("ptPeriodPresetSel");if(!sel)return;
  var catSel=document.getElementById("ptSortCategorySel");
  var preset=sel.value||"all",yrSel=document.getElementById("ptPeriodYearSel"),calW=document.getElementById("ptPeriodCalWrap"),calInp=document.getElementById("ptPeriodCalInput");
  if(yrSel)yrSel.style.display=(preset==="year")?"inline-block":"none";
  if(calW)calW.style.display=(preset==="calendar")?"inline-block":"none";
  var stTab=(catSel?catSel.value:(window.PT_ACTIVE_STATUS_TAB||"all")).toLowerCase();
  window.PT_ACTIVE_STATUS_TAB=stTab;
  var todayIso=ptGetKampalaTodayIso(),todayDt=ptParseIsoLocal(todayIso),dow=(todayDt.getDay()+6)%7;
  var monThis=new Date(todayDt);monThis.setDate(todayDt.getDate()-dow);var sunThis=new Date(monThis);sunThis.setDate(monThis.getDate()+6);
  var monLast=new Date(monThis);monLast.setDate(monThis.getDate()-7);var sunLast=new Date(monThis);sunLast.setDate(monThis.getDate()-1);
  var yestDt=new Date(todayDt);yestDt.setDate(todayDt.getDate()-1);var selYear=yrSel?yrSel.value:String(todayDt.getFullYear()),selCal=calInp?calInp.value:"";
  function matchDate(isoStr){
    if(preset==="all")return true;if(!isoStr||isoStr.length<10)return false;var d=ptParseIsoLocal(isoStr);if(!d)return false;
    if(preset==="today")return isoStr===todayIso;if(preset==="yesterday")return d.getTime()===yestDt.getTime();
    if(preset==="this_week")return d>=monThis&&d<=sunThis;if(preset==="last_week")return d>=monLast&&d<=sunLast;
    if(preset==="this_month")return d.getFullYear()===todayDt.getFullYear()&&d.getMonth()===todayDt.getMonth();
    if(preset==="last_month"){var lm=new Date(todayDt.getFullYear(),todayDt.getMonth()-1,1);return d.getFullYear()===lm.getFullYear()&&d.getMonth()===lm.getMonth();}
    if(preset==="year")return String(d.getFullYear())===String(selYear);if(preset==="calendar")return !selCal||isoStr===selCal;return true;
  }
  function matchCat(rowLow,rSt){
    if(stTab==="all")return true;
    if(stTab==="completed")return (rSt==="completed"||rSt==="concluded"||rowLow.indexOf("completed")!==-1||rowLow.indexOf("concluded")!==-1);
    return (rSt===stTab||rowLow.indexOf(stTab)!==-1);
  }
  var primaryTbl=document.getElementById("adminBookingsTbl")||document.getElementById("finLedgerTbl");
  var shownCount=0;
  var tables=primaryTbl?[primaryTbl]:Array.from(document.querySelectorAll("table"));
  tables.forEach(function(tbl){
    var rows=tbl.querySelectorAll("tr");
    for(var i=1;i<rows.length;i++){
      var tr=rows[i];if(tr.dataset.ptEmptyRow==="1"){tr.remove();continue;}
      var rowTxt=tr.textContent||"",rowLow=rowTxt.toLowerCase(),rSt=(tr.getAttribute("data-status")||"").toLowerCase();
      if(rowLow.indexOf("no ")===0&&rowLow.indexOf("yet")!==-1)continue;
      var iso=tr.getAttribute("data-iso-date")||ptParseAnyDateToIso(rowTxt);
      var okCat=matchCat(rowLow,rSt),okDt=matchDate(iso);
      tr.style.display=(okCat&&okDt)?"":"none";
      if(okCat&&okDt)shownCount++;
    }
  });
  var sumEl=document.getElementById("ptActiveFilterSummary");
  if(sumEl){
    var pLabel=sel.selectedOptions&&sel.selectedOptions[0]?sel.selectedOptions[0].textContent:"All Time";
    if(preset==="year")pLabel="Year "+selYear;
    if(preset==="calendar"&&selCal)pLabel="Date "+selCal.split("-").reverse().join("/");
    var cLabel=catSel&&catSel.selectedOptions&&catSel.selectedOptions[0]?catSel.selectedOptions[0].textContent:stTab.toUpperCase();
    sumEl.textContent="Active View: "+cLabel+" • "+pLabel+" ("+shownCount+" Records)";
  }
}
window.ptApplyAdminPeriodFilter=ptApplySmartPeriodFilter;
document.addEventListener("DOMContentLoaded",function(){
  document.querySelectorAll("a[href*='filter='],a[href*='status_filter=']").forEach(function(lnk){
    var bar=lnk.parentElement;if(!bar)return;lnk.dataset.ptInstant="1";
    lnk.addEventListener("click",function(ev){
      var u;try{u=new URL(lnk.href,window.location.origin);}catch(e){return;}
      if(u.pathname!==window.location.pathname)return;ev.preventDefault();
      var fVal=(u.searchParams.get("filter")||u.searchParams.get("status_filter")||"all").toLowerCase();
      if(fVal==="concluded")fVal="completed";
      window.PT_ACTIVE_STATUS_TAB=fVal;
      var catSel=document.getElementById("ptSortCategorySel");if(catSel)catSel.value=fVal;
      bar.querySelectorAll("a").forEach(function(s){s.classList.remove("pt-chrome-tab-active");});lnk.classList.add("pt-chrome-tab-active");
      ptApplySmartPeriodFilter();try{window.history.replaceState(null,"",u.pathname+u.search);}catch(e){}
    });
  });
  ptApplySmartPeriodFilter();
});
</script>

<style id="pt-glass-water-themes-css">

</style>
<script id="pt-glass-water-themes-js">
function ptSetSystemTheme(themeName) {
  var valid = ["pt-theme-emerald-glass", "pt-theme-water-ripple", "pt-theme-crystal-day"];
  var chosen = valid.indexOf(themeName) !== -1 ? themeName : "pt-theme-emerald-glass";
  valid.forEach(function (c) { document.body.classList.remove(c); });
  document.body.classList.add(chosen);
  var sel = document.getElementById("ptSystemThemeSel"); if (sel) sel.value = chosen;
  try { localStorage.setItem("pt_system_theme", chosen); } catch (e) {}
}
(function () {
  var saved = "pt-theme-emerald-glass";
  try { saved = localStorage.getItem("pt_system_theme") || "pt-theme-emerald-glass"; } catch (e) {}
  if (document.body) { ptSetSystemTheme(saved); }
  document.addEventListener("DOMContentLoaded", function () { ptSetSystemTheme(saved); });
})();
</script>
