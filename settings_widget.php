<?php
// Handle Display Mode Toggle (Web vs Mobile) & Language Selection in Session
if (isset($_GET['set_display']) && in_array($_GET['set_display'], ['web', 'mobile'], true)) {
    $_SESSION['display_mode'] = $_GET['set_display'];
}
if (isset($_GET['set_lang'])) {
    $_SESSION['app_lang'] = preg_replace('/[^a-zA-Z\-]/', '', $_GET['set_lang']);
}

$displayMode = $_SESSION['display_mode'] ?? 'web';
$appLang = $_SESSION['app_lang'] ?? 'en';

// Verified High-Dependability Language Registry (Ugandan, Regional, Pan-African & International Languages)
$LANGUAGE_GROUPS = [
    '🇺🇬 Ugandan & Regional East African Languages' => [
        'en'    => 'English (Uganda Official)',
        'sw'    => 'Kiswahili (Uganda / EAC Official)',
        'lg'    => 'Luganda (Central / Buganda)',
        'nyn'   => 'Runyankore (Ankole)',
        'ach'   => 'Acholi (Lwo)',
        'teo'   => 'Ateso (Teso)',
        'lgg'   => 'Lugbara (West Nile)',
        'luo'   => 'Alur / Dhopadhola (Luo)',
        'rw'    => 'Kinyarwanda (Rwanda)',
        'rn'    => 'Kirundi (Burundi)',
        'ln'    => 'Lingala (DR Congo)',
        'so'    => 'Somali (Somalia / Horn)',
        'am'    => 'Amharic (አማርኛ - Ethiopia)',
        'om'    => 'Afaan Oromo (Ethiopia / Kenya)',
        'ti'    => 'Tigrinya (ትግርኛ - Eritrea / Ethiopia)',
        'ar-SD' => 'Sudanese & Juba Arabic (Sudan / South Sudan)',
        'mg'    => 'Malagasy (Madagascar)'
    ],
    '🦁 Pan-African Tourist & Regional Languages' => [
        'yo'    => 'Yoruba (Nigeria / Benin)',
        'ig'    => 'Igbo (Nigeria)',
        'ha'    => 'Hausa (Nigeria / Niger)',
        'zu'    => 'isiZulu (South Africa)',
        'xh'    => 'isiXhosa (South Africa)',
        'af'    => 'Afrikaans (South Africa / Namibia)',
        'sn'    => 'ChiShona (Zimbabwe)',
        'ny'    => 'Chichewa (Malawi / Zambia)',
        'ar'    => 'Arabic (العربية - North Africa & Middle East)'
    ],
    '🌐 International Tourist Languages' => [
        'fr'    => 'French (Français)',
        'de'    => 'German (Deutsch)',
        'es'    => 'Spanish (Español)',
        'pt'    => 'Portuguese (Português)',
        'it'    => 'Italian (Italiano)',
        'nl'    => 'Dutch (Nederlands)',
        'ru'    => 'Russian (Русский)',
        'zh-CN' => 'Chinese Simplified (简体中文)',
        'zh-TW' => 'Chinese Traditional (繁體中文)',
        'ja'    => 'Japanese (日本語)',
        'ko'    => 'Korean (한국어)',
        'hi'    => 'Hindi (हिन्दी)',
        'ur'    => 'Urdu (اردو)',
        'tr'    => 'Turkish (Türkçe)',
        'sv'    => 'Swedish (Svenska)',
        'no'    => 'Norwegian (Norsk)',
        'pl'    => 'Polish (Polski)'
    ]
];

$ALL_LANGUAGES = [];
foreach ($LANGUAGE_GROUPS as $_langGrp => $_langList) {
    foreach ($_langList as $_lCode => $_lLabel) {
        $ALL_LANGUAGES[$_lCode] = $_lLabel;
    }
}
?>

<style>
body.mobile-view-mode {
    max-width: 420px;
    margin: 15px auto;
    border: 8px solid #243b32;
    border-radius: 28px;
    min-height: 92vh;
    box-shadow: 0 0 40px rgba(0, 245, 155, 0.25);
    overflow-x: hidden;
}
body.mobile-view-mode header { padding: 10px 14px; }
body.mobile-view-mode header nav a { padding: 10px 8px; font-size: 12px; }
body.mobile-view-mode .container { margin: 12px; padding: 14px; }
body.mobile-view-mode .grid { grid-template-columns: 1fr; }

#settingsModal {
    display: none;
    position: fixed;
    top: 72px;
    right: 20px;
    width: 340px;
    max-width: 92vw;
    background: #13201b;
    border: 2px solid var(--accent-neon);
    border-radius: 12px;
    padding: 18px;
    z-index: 2000;
    box-shadow: 0 12px 35px rgba(0, 0, 0, 0.75);
}

#signLanguageBar {
    display: none;
    position: fixed;
    bottom: 14px;
    left: 50%;
    transform: translateX(-50%);
    background: rgba(11, 19, 16, 0.96);
    border: 2px solid #ffb703;
    border-radius: 12px;
    padding: 12px 18px;
    z-index: 2100;
    max-width: 92vw;
    text-align: center;
    box-shadow: 0 0 25px rgba(255, 183, 3, 0.35);
}
.sign-gesture-row {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 8px;
    margin-top: 8px;
}
.sign-tile {
    background: #192b24;
    border: 1px solid var(--accent-neon);
    border-radius: 6px;
    padding: 6px 8px;
    min-width: 42px;
}
.sign-tile span { font-size: 22px; display: block; }
.sign-tile small { font-size: 11px; color: var(--accent-neon); font-weight: bold; }
</style>

<div id="ptAmbientDepthCanvas" aria-hidden="true"></div>

<div id="settingsModal" role="dialog" aria-label="System Settings and Accessibility">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
        <strong style="color:var(--accent-neon); font-size:16px;">⚙️ System & Accessibility Settings</strong>
        <button type="button" onclick="window.toggleSettingsModal()" style="padding:3px 9px; background:var(--danger-neon); border-color:var(--danger-neon); color:#fff;">✕</button>
    </div>

    <label style="font-size:13px; color:var(--text-muted);">🌐 System Language (<?= count($ALL_LANGUAGES) ?> Languages)</label>
    <select id="systemLangSelect" onchange="window.applySystemLanguage(this.value)" style="margin-bottom:12px;">
        <?php foreach ($LANGUAGE_GROUPS as $_gTitle => $_gItems): ?>
            <optgroup label="<?= htmlspecialchars($_gTitle) ?>">
                <?php foreach ($_gItems as $_cCode => $_cLabel): ?>
                    <option value="<?= htmlspecialchars($_cCode) ?>" <?= $appLang === $_cCode ? 'selected' : '' ?>>
                        <?= htmlspecialchars($_cLabel) ?>
                    </option>
                <?php endforeach; ?>
            </optgroup>
        <?php endforeach; ?>
    </select>

    <label style="font-size:13px; color:var(--text-muted);">📱 Display Layout Mode</label>
    <div style="display:flex; gap:8px; margin:6px 0 14px;">
        <button type="button" onclick="window.setDisplayFormat('web')" style="flex:1; padding:7px; font-size:12px;">🖥️ Web Display</button>
        <button type="button" onclick="window.setDisplayFormat('mobile')" class="btn-edit" style="flex:1; padding:7px; font-size:12px;">📱 Mobile Display</button>
    </div>

    
    <label style="font-size:13px; color:var(--text-muted); display:block; margin-top:10px;">&#127912; Floating Glass &amp; Water System Themes</label>
    <div style="display:flex; flex-direction:column; gap:6px; margin:6px 0 12px;">
        <button type="button" id="ptThemeBtn_emerald" onclick="ptApplyGlassTheme('pt-theme-emerald-glass')" style="width:100%; text-align:left; padding:8px 10px; font-size:12.5px; border-radius:8px;">&#128142; 1. Emerald Glass Mist (Floating Dark Glass)</button>
        <button type="button" id="ptThemeBtn_water" onclick="ptApplyGlassTheme('pt-theme-water-ripple')" class="btn-edit" style="width:100%; text-align:left; padding:8px 10px; font-size:12.5px; border-radius:8px;">&#127754; 2. Lake Victoria Rippling Water (Aquatic Glass)</button>
        <button type="button" id="ptThemeBtn_crystal" onclick="ptApplyGlassTheme('pt-theme-crystal-day')" class="btn-edit" style="width:100%; text-align:left; padding:8px 10px; font-size:12.5px; border-radius:8px;">&#10024; 3. Crystal Savanna Daylight (Frosted Light Glass)</button>
    </div>

    <label style="font-size:13px; color:var(--text-muted);">♿ Accessibility Support</label>
    <div style="display:flex; flex-direction:column; gap:8px; margin-top:6px;">
        <button type="button" id="voiceAssistBtn" onclick="window.toggleVoiceAssistant()" style="width:100%; text-align:left;">
            🔊 Voice Assistant (Blind Support): OFF
        </button>
        <button type="button" id="signLangBtn" onclick="window.toggleSignLanguage()" class="btn-edit" style="width:100%; text-align:left;">
            🤟 Sign Language Interpreter (Deaf): OFF
        </button>
    </div>
</div>

<div id="signLanguageBar">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:15px;">
        <strong style="color:#ffb703; font-size:13px;">🤟 Sign Language Visual Interpreter (Hover any text/button)</strong>
        <button type="button" onclick="window.toggleSignLanguage()" style="padding:2px 8px; font-size:11px;">Hide</button>
    </div>
    <div id="signWordLabel" style="color:var(--accent-neon); font-weight:bold; margin-top:4px; font-size:14px;">Ready — Point at any package or menu item</div>
    <div id="signGesturesContainer" class="sign-gesture-row"></div>
</div>

<script src="translations_dict.js"></script>
<script>
(function () {
    var voiceEnabled = false;
    var signEnabled = false;
    var aslHandMap = {
        'A':'✊','B':'✋','C':'🤏','D':'☝️','E':'✊','F':'👌','G':'👉','H':'✌️','I':'🤙','J':'🤙',
        'K':'✌️','L':'👆','M':'✊','N':'✊','O':'👌','P':'👇','Q':'👇','R':'🤞','S':'✊','T':'✊',
        'U':'✌️','V':'✌️','W':'🤟','X':'☝️','Y':'🤙','Z':'☝️',' ':'👑'
    };

    window.toggleSettingsModal = function () {
        var modal = document.getElementById('settingsModal');
        if (!modal) return;
        var isOpen = (modal.style.display === 'block');
        modal.style.display = isOpen ? 'none' : 'block';
    };

    window.speakText = function (text) {
        if (!voiceEnabled || !('speechSynthesis' in window) || !text) return;
        try {
            window.speechSynthesis.cancel();
            var u = new SpeechSynthesisUtterance(text.trim());
            u.rate = 1.0;
            window.speechSynthesis.speak(u);
        } catch (e) {}
    };

            window.ptApplyGlassTheme = window.ptSetSystemTheme = function (themeName) {
        var valid = ['pt-theme-emerald-glass', 'pt-theme-water-ripple', 'pt-theme-crystal-day'];
        var chosen = valid.indexOf(themeName) !== -1 ? themeName : 'pt-theme-emerald-glass';
        valid.forEach(function (c) { document.body.classList.remove(c); });
        document.body.classList.add(chosen);
        try { localStorage.setItem('pt_system_theme', chosen); } catch (e) {}

        var map = {
            'pt-theme-emerald-glass': 'ptThemeBtn_emerald',
            'pt-theme-water-ripple':  'ptThemeBtn_water',
            'pt-theme-crystal-day':   'ptThemeBtn_crystal'
        };
        Object.keys(map).forEach(function (k) {
            var b = document.getElementById(map[k]);
            if (!b) return;
            if (k === chosen) {
                b.className = 'btn';
                b.style.background = '#00f59b';
                b.style.color = '#06110d';
                b.style.fontWeight = '800';
            } else {
                b.className = 'btn-edit';
                b.style.background = '';
                b.style.color = '';
                b.style.fontWeight = '600';
            }
        });
    };

    window.setDisplayFormat = function (mode) {
        try { localStorage.setItem('pt_display_mode', mode); } catch (e) {}
        if (mode === 'mobile') {
            document.body.classList.add('mobile-view-mode');
            window.speakText('Switched to mobile display format.');
        } else {
            document.body.classList.remove('mobile-view-mode');
            window.speakText('Switched to wide web display format.');
        }
    };

    window.enableVoiceAssist = function (state) {
        voiceEnabled = !!state;
        try { localStorage.setItem('pt_voice_assist', voiceEnabled ? 'on' : 'off'); } catch (e) {}
        var btn = document.getElementById('voiceAssistBtn');
        if (btn) {
            btn.textContent = voiceEnabled
                ? '🔊 Voice Assistant (Blind Support): ON'
                : '🔊 Voice Assistant (Blind Support): OFF';
        }
        if (voiceEnabled) {
            window.speakText('Voice assistant enabled.');
        } else if ('speechSynthesis' in window) {
            try { window.speechSynthesis.cancel(); } catch (e) {}
        }
    };

    window.toggleVoiceAssistant = function () {
        window.enableVoiceAssist(!voiceEnabled);
    };

    window.enableSignLanguage = function (state) {
        signEnabled = !!state;
        try { localStorage.setItem('pt_sign_lang', signEnabled ? 'on' : 'off'); } catch (e) {}
        var bar = document.getElementById('signLanguageBar');
        var btn = document.getElementById('signLangBtn');
        if (bar) bar.style.display = signEnabled ? 'block' : 'none';
        if (btn) {
            btn.textContent = signEnabled
                ? '🤟 Sign Language Interpreter (Deaf): ON'
                : '🤟 Sign Language Interpreter (Deaf): OFF';
        }
    };

    window.toggleSignLanguage = function () {
        window.enableSignLanguage(!signEnabled);
    };

    window.renderSignGestures = function (text) {
        var container = document.getElementById('signGesturesContainer');
        var label = document.getElementById('signWordLabel');
        if (!container || !text) return;
        var clean = text.trim().toUpperCase().slice(0, 24);
        if (label) label.textContent = 'Signing: ' + clean;
        container.innerHTML = '';
        for (var i = 0; i < clean.length; i++) {
            var ch = clean[i];
            var tile = document.createElement('div');
            tile.className = 'sign-tile';
            var iconSpan = document.createElement('span');
            iconSpan.textContent = aslHandMap[ch] || '🖐️';
            var charSmall = document.createElement('small');
            charSmall.textContent = (ch === ' ') ? 'SPACE' : ch;
            tile.appendChild(iconSpan);
            tile.appendChild(charSmall);
            container.appendChild(tile);
        }
    };

    window.applySystemLanguage = function (langCode) {
        if (!langCode) return;
        try {
            document.cookie = "googtrans=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/";
            localStorage.setItem('pt_selected_lang', langCode);
            document.cookie = "pt_selected_lang=" + encodeURIComponent(langCode) + ";path=/;max-age=31536000";
        } catch (e) {}

        var dd = document.getElementById('systemLangSelect');
        if (dd && dd.value !== langCode) dd.value = langCode;

        var modal = document.getElementById('settingsModal');
        if (modal) modal.style.display = 'none';

        if (langCode === 'en') {
            if (typeof window.restoreEnglishSystem === 'function') {
                window.restoreEnglishSystem();
            }
            return;
        }

        if (typeof window.translateWholeSystem === 'function') {
            setTimeout(function () { window.translateWholeSystem(langCode); }, 10);
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        window.ptApplyGlassTheme(localStorage.getItem('pt_system_theme') || 'pt-theme-emerald-glass');
        if (localStorage.getItem('pt_display_mode') === 'mobile' || '<?= $displayMode ?>' === 'mobile') {
            document.body.classList.add('mobile-view-mode');
        }
        if (localStorage.getItem('pt_voice_assist') === 'on') {
            window.enableVoiceAssist(true);
        }
        if (localStorage.getItem('pt_sign_lang') === 'on') {
            window.enableSignLanguage(true);
        }

        var cm = document.cookie.match(/(?:^|; )pt_selected_lang=([^;]+)/);
        var savedLang = localStorage.getItem('pt_selected_lang') || (cm ? decodeURIComponent(cm[1]) : '<?= $appLang ?>');
        var dd = document.getElementById('systemLangSelect');
        if (dd && savedLang) dd.value = savedLang;

        if (savedLang && savedLang !== 'en' && typeof window.translateWholeSystem === 'function') {
            setTimeout(function () { window.translateWholeSystem(savedLang); }, 40);
        }
    });

    document.addEventListener('mouseover', function (e) {
        if (voiceEnabled) {
            var vTarget = e.target.closest('a, button, h2, h3, .price, td, th, label');
            if (vTarget && vTarget.innerText) window.speakText(vTarget.innerText);
        }
        if (signEnabled) {
            var sTarget = e.target.closest('a, button, h2, h3, th');
            if (sTarget && sTarget.innerText) window.renderSignGestures(sTarget.innerText);
        }
    });
})();
</script>
<script id="pt-live-theme-runner">
function ptRunGlassTheme(themeName) {
  var valid = ["pt-theme-emerald-glass", "pt-theme-water-ripple", "pt-theme-crystal-day"];
  var chosen = valid.indexOf(themeName) !== -1 ? themeName : "pt-theme-emerald-glass";
  valid.forEach(function (c) { document.body.classList.remove(c); document.documentElement.classList.remove(c); });
  document.body.classList.add(chosen);
  document.documentElement.classList.add(chosen);
  try { localStorage.setItem("pt_system_theme", chosen); } catch (e) {}
  var map = { "pt-theme-emerald-glass": "ptThemeBtn_emerald", "pt-theme-water-ripple": "ptThemeBtn_water", "pt-theme-crystal-day": "ptThemeBtn_crystal" };
  Object.keys(map).forEach(function (k) {
    var b = document.getElementById(map[k]);
    if (!b) return;
    if (k === chosen) {
      b.style.setProperty("background", "#00f59b", "important");
      b.style.setProperty("color", "#06110d", "important");
      b.style.setProperty("border-color", "#00f59b", "important");
      b.style.setProperty("font-weight", "800", "important");
    } else {
      b.style.setProperty("background", "#162620", "important");
      b.style.setProperty("color", "#f0fdf4", "important");
      b.style.setProperty("border-color", "#2b473d", "important");
      b.style.setProperty("font-weight", "600", "important");
    }
  });
}
window.ptApplyGlassTheme = ptRunGlassTheme;
document.addEventListener("DOMContentLoaded", function () {
  var b1 = document.getElementById("ptThemeBtn_emerald"); if (b1) b1.addEventListener("click", function () { ptRunGlassTheme("pt-theme-emerald-glass"); });
  var b2 = document.getElementById("ptThemeBtn_water");   if (b2) b2.addEventListener("click", function () { ptRunGlassTheme("pt-theme-water-ripple"); });
  var b3 = document.getElementById("ptThemeBtn_crystal"); if (b3) b3.addEventListener("click", function () { ptRunGlassTheme("pt-theme-crystal-day"); });
  var saved = "pt-theme-emerald-glass"; try { saved = localStorage.getItem("pt_system_theme") || "pt-theme-emerald-glass"; } catch (e) {}
  ptRunGlassTheme(saved);
});
</script>

<style id="pt-final-theme-overrides">
/* Base Floating Glass Architecture */
html.pt-theme-emerald-glass, html.pt-theme-water-ripple, html.pt-theme-crystal-day { min-height: 100%; }
body.pt-theme-emerald-glass, body.pt-theme-water-ripple, body.pt-theme-crystal-day { background: transparent !important; position: relative; }
body > *:not(#ptAmbientDepthCanvas):not(#settingsModal):not(#signLanguageBar):not(#mailContextMenu):not([id*="Overlay"]):not([id*="Modal"]) { position: relative; z-index: 2; }
#ptAmbientDepthCanvas { display: block !important; position: fixed !important; inset: 0 !important; z-index: 0 !important; pointer-events: none !important; overflow: hidden !important; }
#ptAmbientDepthCanvas::before, #ptAmbientDepthCanvas::after { content: ""; position: absolute; border-radius: 50%; filter: blur(70px); transition: all 0.5s ease; }
/* 1. EMERALD GLASS MIST (Floating Dark Frosted Glass over Luminous Emerald & Gold Orbs) */
html.pt-theme-emerald-glass { background: radial-gradient(circle at 20% 20%, #134e3a 0%, #071913 55%, #030b08 100%) fixed !important; }
body.pt-theme-emerald-glass #ptAmbientDepthCanvas::before { width: 520px; height: 520px; top: 5%; left: 4%; background: radial-gradient(circle, rgba(0, 245, 155, 0.36), transparent 68%); animation: ptOrbFloatA 14s ease-in-out infinite alternate; }
body.pt-theme-emerald-glass #ptAmbientDepthCanvas::after  { width: 560px; height: 560px; bottom: 4%; right: 4%; background: radial-gradient(circle, rgba(255, 183, 3, 0.26), transparent 68%); animation: ptOrbFloatB 18s ease-in-out infinite alternate; }
body.pt-theme-emerald-glass .container, body.pt-theme-emerald-glass .card, body.pt-theme-emerald-glass .kpi-card, body.pt-theme-emerald-glass table, body.pt-theme-emerald-glass header {
  background: linear-gradient(135deg, rgba(20, 46, 36, 0.46), rgba(8, 22, 17, 0.34)) !important;
  backdrop-filter: blur(18px) saturate(150%) !important; -webkit-backdrop-filter: blur(18px) saturate(150%) !important;
  border: 1px solid rgba(0, 245, 155, 0.35) !important; border-top: 1.5px solid rgba(110, 255, 195, 0.65) !important;
  box-shadow: 0 18px 45px rgba(0, 0, 0, 0.55), inset 0 1px 1px rgba(255, 255, 255, 0.14) !important;
}
body.pt-theme-emerald-glass td, body.pt-theme-emerald-glass tr { background: rgba(12, 30, 24, 0.25) !important; }
/* 2. LAKE VICTORIA RIPPLING WATER (Translucent Cyan/Teal Aquatic Glass over Animated Water Waves) */
html.pt-theme-water-ripple { background: radial-gradient(circle at 25% 15%, #0c5978 0%, #062f42 50%, #021622 100%) fixed !important; }
body.pt-theme-water-ripple #ptAmbientDepthCanvas {
  background: repeating-radial-gradient(circle at 28% 24%, rgba(56, 189, 248, 0.16) 0px, rgba(56, 189, 248, 0.16) 2px, transparent 3px, transparent 32px),
              repeating-radial-gradient(circle at 72% 68%, rgba(45, 212, 191, 0.14) 0px, rgba(45, 212, 191, 0.14) 2px, transparent 3px, transparent 40px) !important;
  animation: ptWaterDrift 16s linear infinite !important;
}
body.pt-theme-water-ripple #ptAmbientDepthCanvas::before { width: 580px; height: 580px; top: 2%; right: 6%; background: radial-gradient(circle, rgba(56, 189, 248, 0.42), transparent 68%); animation: ptOrbFloatA 13s ease-in-out infinite alternate; }
body.pt-theme-water-ripple #ptAmbientDepthCanvas::after  { width: 540px; height: 540px; bottom: 2%; left: 6%; background: radial-gradient(circle, rgba(20, 184, 166, 0.38), transparent 68%); animation: ptOrbFloatB 16s ease-in-out infinite alternate; }
body.pt-theme-water-ripple .container, body.pt-theme-water-ripple .card, body.pt-theme-water-ripple .kpi-card, body.pt-theme-water-ripple table, body.pt-theme-water-ripple header {
  background: linear-gradient(145deg, rgba(12, 62, 84, 0.42), rgba(5, 28, 42, 0.30)) !important;
  backdrop-filter: blur(20px) saturate(165%) !important; -webkit-backdrop-filter: blur(20px) saturate(165%) !important;
  border: 1px solid rgba(56, 189, 248, 0.48) !important; border-top: 1.5px solid rgba(186, 230, 253, 0.78) !important;
  box-shadow: 0 20px 50px rgba(2, 14, 24, 0.62), inset 0 1px 1px rgba(186, 230, 253, 0.28) !important;
}
body.pt-theme-water-ripple td, body.pt-theme-water-ripple tr { background: rgba(8, 42, 58, 0.24) !important; }
body.pt-theme-water-ripple th { background: rgba(14, 116, 144, 0.65) !important; color: #ffffff !important; }
/* 3. CRYSTAL SAVANNA DAYLIGHT (Airy Frosted White Daylight Glass over Sunlit Mint & Gold) */
html.pt-theme-crystal-day { background: linear-gradient(135deg, #bfead7 0%, #e7f6ef 50%, #bce4d6 100%) fixed !important; }
body.pt-theme-crystal-day #ptAmbientDepthCanvas::before { width: 560px; height: 560px; top: 4%; left: 8%; background: radial-gradient(circle, rgba(16, 185, 129, 0.34), transparent 68%); animation: ptOrbFloatA 15s ease-in-out infinite alternate; }
body.pt-theme-crystal-day #ptAmbientDepthCanvas::after  { width: 560px; height: 560px; bottom: 4%; right: 8%; background: radial-gradient(circle, rgba(245, 158, 11, 0.28), transparent 68%); animation: ptOrbFloatB 19s ease-in-out infinite alternate; }
body.pt-theme-crystal-day .container, body.pt-theme-crystal-day .card, body.pt-theme-crystal-day .kpi-card, body.pt-theme-crystal-day table, body.pt-theme-crystal-day header {
  background: rgba(255, 255, 255, 0.64) !important; color: #0f291e !important;
  backdrop-filter: blur(20px) saturate(150%) !important; -webkit-backdrop-filter: blur(20px) saturate(150%) !important;
  border: 1.5px solid rgba(255, 255, 255, 0.92) !important; border-bottom: 2px solid rgba(20, 83, 45, 0.22) !important;
  box-shadow: 0 16px 40px rgba(15, 41, 30, 0.14), inset 0 1px 1px #ffffff !important;
}
body.pt-theme-crystal-day td, body.pt-theme-crystal-day tr { background: rgba(255, 255, 255, 0.35) !important; color: #0f291e !important; }
body.pt-theme-crystal-day h1, body.pt-theme-crystal-day h2, body.pt-theme-crystal-day h3, body.pt-theme-crystal-day label, body.pt-theme-crystal-day p, body.pt-theme-crystal-day strong { color: #0f291e !important; }
body.pt-theme-crystal-day th { background: #14532d !important; color: #ffffff !important; }
body.pt-theme-crystal-day input, body.pt-theme-crystal-day select, body.pt-theme-crystal-day textarea { background: rgba(255, 255, 255, 0.88) !important; color: #0f291e !important; border-color: #059669 !important; }
body.pt-theme-crystal-day #settingsModal { background: rgba(255, 255, 255, 0.92) !important; color: #0f291e !important; }
@keyframes ptOrbFloatA { 0% { transform: translate(0, 0) scale(1); } 100% { transform: translate(60px, 45px) scale(1.15); } }
@keyframes ptOrbFloatB { 0% { transform: translate(0, 0) scale(1); } 100% { transform: translate(-55px, -40px) scale(1.12); } }
@keyframes ptWaterDrift { 0% { background-position: 0 0, 0 0; } 100% { background-position: 160px 120px, -140px 100px; } }
@media print { #ptAmbientDepthCanvas { display: none !important; } html, body, .container, .card, .kpi-card, table, header, td, tr { backdrop-filter: none !important; background: #ffffff !important; color: #000000 !important; box-shadow: none !important; } }
</style>


<script>
document.addEventListener("click", function(e) {
  var btn = e.target.closest("#ptThemeBtn_emerald, #ptThemeBtn_water, #ptThemeBtn_crystal");
  if (!btn) return;
  e.preventDefault(); e.stopPropagation();
  if (btn.id === "ptThemeBtn_emerald") ptRunGlassTheme("pt-theme-emerald-glass");
  if (btn.id === "ptThemeBtn_water")   ptRunGlassTheme("pt-theme-water-ripple");
  if (btn.id === "ptThemeBtn_crystal") ptRunGlassTheme("pt-theme-crystal-day");
});
</script>

<script id="pt-self-contained-theme-engine">
(function() {
  var THEMES = {
    "pt-theme-emerald-glass": `
      html, body { background: radial-gradient(circle at 18% 18%, #134e3a 0%, #071913 55%, #030b08 100%) fixed !important; color: #f0fdf4 !important; }
      .container, .card, .kpi-card, table, header { background: linear-gradient(135deg, rgba(20, 48, 37, 0.52), rgba(8, 22, 17, 0.38)) !important; backdrop-filter: blur(18px) saturate(150%) !important; -webkit-backdrop-filter: blur(18px) saturate(150%) !important; border: 1px solid rgba(0, 245, 155, 0.38) !important; border-top: 1.5px solid rgba(110, 255, 195, 0.70) !important; box-shadow: 0 18px 45px rgba(0, 0, 0, 0.55), inset 0 1px 1px rgba(255, 255, 255, 0.14) !important; }
      td, tr { background: rgba(12, 30, 24, 0.28) !important; }
    `,
    "pt-theme-water-ripple": `
      html, body { background: radial-gradient(circle at 25% 15%, #0e6688 0%, #06354a 48%, #021826 100%) fixed !important; color: #e0f2fe !important; }
      body::before { content: ""; position: fixed; inset: 0; pointer-events: none; z-index: 0; background: repeating-radial-gradient(circle at 28% 24%, rgba(56, 189, 248, 0.18) 0px, rgba(56, 189, 248, 0.18) 2px, transparent 3px, transparent 30px), repeating-radial-gradient(circle at 72% 68%, rgba(45, 212, 191, 0.16) 0px, rgba(45, 212, 191, 0.16) 2px, transparent 3px, transparent 38px); animation: ptWaterWaveMove 14s linear infinite; }
      .container, .card, .kpi-card, table, header { position: relative; z-index: 2; background: linear-gradient(145deg, rgba(14, 68, 92, 0.46), rgba(5, 32, 48, 0.34)) !important; backdrop-filter: blur(20px) saturate(165%) !important; -webkit-backdrop-filter: blur(20px) saturate(165%) !important; border: 1px solid rgba(56, 189, 248, 0.55) !important; border-top: 1.5px solid rgba(186, 230, 253, 0.85) !important; box-shadow: 0 20px 50px rgba(2, 14, 24, 0.62), inset 0 1px 1px rgba(186, 230, 253, 0.30) !important; }
      td, tr { background: rgba(8, 46, 64, 0.25) !important; } th { background: rgba(14, 116, 144, 0.72) !important; color: #ffffff !important; }
      @keyframes ptWaterWaveMove { 0% { background-position: 0 0, 0 0; } 100% { background-position: 150px 110px, -130px 90px; } }
    `,
    "pt-theme-crystal-day": `
      html, body { background: linear-gradient(135deg, #bcebd6 0%, #eaf6f1 50%, #b8e3d4 100%) fixed !important; color: #0f291e !important; }
      .container, .card, .kpi-card, table, header { background: rgba(255, 255, 255, 0.68) !important; color: #0f291e !important; backdrop-filter: blur(20px) saturate(150%) !important; -webkit-backdrop-filter: blur(20px) saturate(150%) !important; border: 1.5px solid rgba(255, 255, 255, 0.95) !important; border-bottom: 2px solid rgba(20, 83, 45, 0.24) !important; box-shadow: 0 16px 40px rgba(15, 41, 30, 0.15), inset 0 1px 1px #ffffff !important; }
      td, tr { background: rgba(255, 255, 255, 0.38) !important; color: #0f291e !important; } th { background: #14532d !important; color: #ffffff !important; }
      h1, h2, h3, label, p, strong { color: #0f291e !important; }
      input, select, textarea { background: rgba(255, 255, 255, 0.94) !important; color: #0f291e !important; border-color: #059669 !important; }
      #settingsModal { background: rgba(255, 255, 255, 0.95) !important; color: #0f291e !important; }
    `
  };
  window.ptActivateThemeNow = function(chosen) {
    if (!THEMES[chosen]) chosen = "pt-theme-emerald-glass";
    var sheet = document.getElementById("pt-active-head-theme-sheet");
    if (!sheet) { sheet = document.createElement("style"); sheet.id = "pt-active-head-theme-sheet"; document.head.appendChild(sheet); }
    sheet.textContent = "@media screen { " + THEMES[chosen] + " }";
    try { localStorage.setItem("pt_system_theme", chosen); } catch (e) {}
    var map = { "pt-theme-emerald-glass": "ptThemeBtn_emerald", "pt-theme-water-ripple": "ptThemeBtn_water", "pt-theme-crystal-day": "ptThemeBtn_crystal" };
    Object.keys(map).forEach(function(k) {
      var b = document.getElementById(map[k]); if (!b) return;
      if (k === chosen) { b.style.setProperty("background", "#00f59b", "important"); b.style.setProperty("color", "#06110d", "important"); b.style.setProperty("font-weight", "800", "important"); }
      else { b.style.setProperty("background", "#162620", "important"); b.style.setProperty("color", "#f0fdf4", "important"); b.style.setProperty("font-weight", "600", "important"); }
    });
  };
  document.addEventListener("click", function(e) {
    var btn = e.target.closest("#ptThemeBtn_emerald, #ptThemeBtn_water, #ptThemeBtn_crystal");
    if (!btn) return;
    e.preventDefault(); e.stopPropagation();
    if (btn.id === "ptThemeBtn_emerald") window.ptActivateThemeNow("pt-theme-emerald-glass");
    if (btn.id === "ptThemeBtn_water")   window.ptActivateThemeNow("pt-theme-water-ripple");
    if (btn.id === "ptThemeBtn_crystal") window.ptActivateThemeNow("pt-theme-crystal-day");
  }, true);
  var initTh = "pt-theme-emerald-glass"; try { initTh = localStorage.getItem("pt_system_theme") || "pt-theme-emerald-glass"; } catch (e) {}
  window.ptActivateThemeNow(initTh);
})();
</script>
