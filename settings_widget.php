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

// Comprehensive Language Registry: Ugandan Indigenous, East African, Pan-African & International World Languages
$LANGUAGE_GROUPS = [
    '🇺🇬 Ugandan Indigenous & National Languages' => [
        'en'      => 'English (Uganda Official)',
        'sw'      => 'Kiswahili (Uganda / EAC Official)',
        'lg'      => 'Luganda (Central / Buganda)',
        'nyn'     => 'Runyankore (Ankole)',
        'cgg'     => 'Rukiga (Kigezi)',
        'ttj'     => 'Rutooro (Tooro)',
        'nyo'     => 'Runyoro (Bunyoro)',
        'xog'     => 'Lusoga (Busoga)',
        'myx'     => 'Lugisu / Lumasaba (Bugisu)',
        'ach'     => 'Acholi (Lwo)',
        'laj'     => 'Langi (Lango)',
        'teo'     => 'Ateso (Teso)',
        'kdj'     => 'Ngakarimojong (Karamoja)',
        'luo'     => 'Alur / Dhopadhola (Lwo)',
        'kdi'     => 'Japadhola (Budama)',
        'lgg'     => 'Lugbara (West Nile)',
        'mhi'     => 'Ma’di (West Nile)',
        'kbo'     => 'Kakwa (Koboko / West Nile)',
        'led'     => 'Lendu (West Nile)',
        'nbl-ug'  => 'Aringa (Yumbe / West Nile)',
        'koo'     => 'Lukonzo (Rwenzori)',
        'tlj'     => 'Lubwisi / Kwamba (Bundibugyo)',
        'kpz'     => 'Kupsabiny / Sabiny (Sebei)',
        'gwr'     => 'Lugwere (Budaka / Pallisa)',
        'nyd'     => 'Lunyole (Butaleja)',
        'lsm'     => 'Lusamia-Lugwe (Busia)',
        'ruu'     => 'Lulamoogi / Lukenyi (Buliisa / Kayunga)',
        'fmb'     => 'Rufumbira (Kisoro)',
        'nrg'     => 'Runyaruguru (Rubirizi)',
        'rny'     => 'Runyambo (Isingiro Border)',
        'ikx'     => 'Ik / Teuso (Kaabong)',
        'teu'     => 'Soo / Tepeth (Moroto)',
        'pok'     => 'Pokot (Amudat)',
        'ug-sgn'  => 'Ugandan Sign Language (USL)'
    ],
    '🌍 East & Horn of Africa Languages' => [
        'rw'      => 'Kinyarwanda (Rwanda)',
        'rn'      => 'Kirundi (Burundi)',
        'ki'      => 'Gikuyu / Kikuyu (Kenya)',
        'kam'     => 'Kikamba (Kenya)',
        'luo-ke'  => 'Dholuo (Kenya)',
        'luy'     => 'Luhya (Kenya)',
        'mer'     => 'Kimeru (Kenya)',
        'mas'     => 'Maa / Maasai (Kenya & Tanzania)',
        'suk'     => 'Kisukuma (Tanzania)',
        'nyy'     => 'Kinyakyusa (Tanzania)',
        'chg'     => 'Kichagga (Kilimanjaro)',
        'so'      => 'Somali (Somalia / Horn)',
        'am'      => 'Amharic (አማርኛ - Ethiopia)',
        'om'      => 'Afaan Oromo (Ethiopia / Kenya)',
        'ti'      => 'Tigrinya (ትግርኛ - Eritrea / Ethiopia)',
        'aa'      => 'Afar (Djibouti / Eritrea)',
        'ar-SD'   => 'Sudanese & Juba Arabic (Sudan / South Sudan)',
        'din'     => 'Dinka / Thuɔŋjäŋ (South Sudan)',
        'nus'     => 'Nuer / Thok Naath (South Sudan)',
        'bari'    => 'Bari (Equatoria / South Sudan)',
        'mg'      => 'Malagasy (Madagascar)'
    ],
    '🦁 Pan-African Continental Languages' => [
        'afr'     => 'Africana (Pan-African)',
        'ln'      => 'Lingala (DR Congo / Congo)',
        'kg'      => 'Kikongo (DR Congo / Angola)',
        'lua'     => 'Tshiluba (DR Congo)',
        'yo'      => 'Yoruba (Nigeria / Benin)',
        'ig'      => 'Igbo (Nigeria)',
        'ha'      => 'Hausa (Nigeria / Niger / West Africa)',
        'ff'      => 'Fulfulde / Pulaar (West & Central Africa)',
        'tw'      => 'Twi / Akan (Ghana)',
        'ee'      => 'Ewe (Ghana / Togo)',
        'wo'      => 'Wolof (Senegal / Gambia)',
        'bm'      => 'Bambara (Mali)',
        'zu'      => 'isiZulu (South Africa)',
        'xh'      => 'isiXhosa (South Africa)',
        'af'      => 'Afrikaans (South Africa / Namibia)',
        'st'      => 'Sesotho (Lesotho / South Africa)',
        'tn'      => 'Setswana (Botswana / South Africa)',
        'sn'      => 'ChiShona (Zimbabwe)',
        'nd'      => 'isiNdebele (Zimbabwe)',
        'ny'      => 'Chichewa / Nyanja (Malawi / Zambia)',
        'bem'     => 'Ichibemba (Zambia)',
        'ar'      => 'Arabic (العربية - North Africa & Middle East)',
        'ber'     => 'Tamazight / Berber (North Africa)'
    ],
    '🌐 International World Languages' => [
        'fr'      => 'French (Français)',
        'de'      => 'German (Deutsch)',
        'es'      => 'Spanish (Español)',
        'pt'      => 'Portuguese (Português)',
        'it'      => 'Italian (Italiano)',
        'nl'      => 'Dutch (Nederlands)',
        'ru'      => 'Russian (Русский)',
        'uk'      => 'Ukrainian (Українська)',
        'pl'      => 'Polish (Polski)',
        'sv'      => 'Swedish (Svenska)',
        'no'      => 'Norwegian (Norsk)',
        'da'      => 'Danish (Dansk)',
        'fi'      => 'Finnish (Suomi)',
        'el'      => 'Greek (Ελληνικά)',
        'cs'      => 'Czech (Čeština)',
        'ro'      => 'Romanian (Română)',
        'hu'      => 'Hungarian (Magyar)',
        'tr'      => 'Turkish (Türkçe)',
        'he'      => 'Hebrew (עברית)',
        'fa'      => 'Persian / Farsi (فارسی)',
        'hi'      => 'Hindi (हिन्दी)',
        'ur'      => 'Urdu (اردو)',
        'bn'      => 'Bengali (বাংলা)',
        'pa'      => 'Punjabi (ਪੰਜਾਬੀ)',
        'ta'      => 'Tamil (தமிழ்)',
        'zh-CN'   => 'Chinese Simplified (简体中文)',
        'zh-TW'   => 'Chinese Traditional (繁體中文)',
        'ja'      => 'Japanese (日本語)',
        'ko'      => 'Korean (한국어)',
        'vi'      => 'Vietnamese (Tiếng Việt)',
        'th'      => 'Thai (ไทย)',
        'id'      => 'Indonesian (Bahasa Indonesia)',
        'ms'      => 'Malay (Bahasa Melayu)',
        'tl'      => 'Filipino / Tagalog'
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

<div id="settingsModal" role="dialog" aria-label="System Settings and Accessibility">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
        <strong style="color:var(--accent-neon); font-size:16px;">⚙️ System & Accessibility Settings</strong>
        <button type="button" onclick="window.toggleSettingsModal()" style="padding:3px 9px; background:var(--danger-neon); border-color:var(--danger-neon); color:#fff;">✕</button>
    </div>

    <label style="font-size:13px; color:var(--text-muted);">🌐 System Language (29 Languages)</label>
    <select id="systemLangSelect" onchange="window.applySystemLanguage(this.value)" style="margin-bottom:12px;">
        <?php foreach ($ALL_LANGUAGES as $code => $label): ?>
            <option value="<?= htmlspecialchars($code) ?>" <?= $appLang === $code ? 'selected' : '' ?>>
                <?= htmlspecialchars($label) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label style="font-size:13px; color:var(--text-muted);">📱 Display Layout Mode</label>
    <div style="display:flex; gap:8px; margin:6px 0 14px;">
        <button type="button" onclick="window.setDisplayFormat('web')" style="flex:1; padding:7px; font-size:12px;">🖥️ Web Display</button>
        <button type="button" onclick="window.setDisplayFormat('mobile')" class="btn-edit" style="flex:1; padding:7px; font-size:12px;">📱 Mobile Display</button>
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