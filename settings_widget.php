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

<div id="google_translate_element" style="display:none;"></div>
<style>
.goog-te-banner-frame.skiptranslate, .goog-te-gadget-icon, #goog-gt-tt, .goog-te-balloon-frame { display: none !important; }
body { top: 0 !important; position: static !important; }
.goog-text-highlight { background: none !important; box-shadow: none !important; }
</style>
<script>
function googleTranslateElementInit() {
    new google.translate.TranslateElement({
        pageLanguage: 'en',
        autoDisplay: false
    }, 'google_translate_element');
}
</script>
<script src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>
<script src="translations_dict.js"></script>
<script>
window.toggleSettingsModal = function() {
    var modal = document.getElementById('settingsModal');
    if (!modal) return;
    modal.style.display = (modal.style.display === 'block') ? 'none' : 'block';
};

window.setDisplayFormat = function(mode) {
    localStorage.setItem('pt_display_mode', mode);
    if (mode === 'mobile') {
        document.body.classList.add('mobile-view-mode');
        window.speakText('Switched to mobile display format.');
    } else {
        document.body.classList.remove('mobile-view-mode');
        window.speakText('Switched to wide web display format.');
    }
};

var voiceEnabled = false;

window.speakText = function(text) {
    if (!voiceEnabled || !('speechSynthesis' in window) || !text) return;
    window.speechSynthesis.cancel();
    var utterance = new SpeechSynthesisUtterance(text.trim());
    utterance.rate = 1.0;
    window.speechSynthesis.speak(utterance);
};

window.enableVoiceAssist = function(state) {
    voiceEnabled = state;
    localStorage.setItem('pt_voice_assist', state ? 'on' : 'off');
    var btn = document.getElementById('voiceAssistBtn');
    if (btn) {
        btn.textContent = state ? '🔊 Voice Assistant (Blind Support): ON' : '🔊 Voice Assistant (Blind Support): OFF';
    }
    if (state) {
        window.speakText('Voice assistant enabled.');
    } else if ('speechSynthesis' in window) {
        window.speechSynthesis.cancel();
    }
};

window.toggleVoiceAssistant = function() {
    window.enableVoiceAssist(!voiceEnabled);
};

var signEnabled = false;
var aslHandMap = {
    'A':'✊','B':'✋','C':'🤏','D':'☝️','E':'✊','F':'👌','G':'👉','H':'✌️','I':'🤙','J':'🤙',
    'K':'✌️','L':'👆','M':'✊','N':'✊','O':'👌','P':'👇','Q':'👇','R':'🤞','S':'✊','T':'✊',
    'U':'✌️','V':'✌️','W':'🤟','X':'☝️','Y':'🤙','Z':'☝️',' ':'👐'
};

window.enableSignLanguage = function(state) {
    signEnabled = state;
    localStorage.setItem('pt_sign_lang', state ? 'on' : 'off');
    var bar = document.getElementById('signLanguageBar');
    var btn = document.getElementById('signLangBtn');
    if (bar) bar.style.display = state ? 'block' : 'none';
    if (btn) btn.textContent = state ? '🤟 Sign Language Interpreter (Deaf): ON' : '🤟 Sign Language Interpreter (Deaf): OFF';
};

window.toggleSignLanguage = function() {
    window.enableSignLanguage(!signEnabled);
};

window.renderSignGestures = function(phrase) {
    if (!signEnabled || !phrase) return;
    var clean = phrase.replace(/[^a-zA-Z ]/g, '').trim().slice(0, 18);
    if (!clean) return;
    var label = document.getElementById('signWordLabel');
    var container = document.getElementById('signGesturesContainer');
    if (!label || !container) return;

    label.textContent = 'Signing: "' + clean.toUpperCase() + '"';
    container.innerHTML = '';

    var upper = clean.toUpperCase();
    for (var i = 0; i < upper.length; i++) {
        var ch = upper.charAt(i);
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

window.setGoogTransCookie = function(isoCode) {
    var val = (!isoCode || isoCode === 'en') ? '' : ('/en/' + isoCode);
    var host = window.location.hostname;
    document.cookie = "googtrans=" + val + ";path=/";
    document.cookie = "googtrans=" + val + ";path=/;domain=" + host;
    var parts = host.split('.');
    if (parts.length >= 2) {
        document.cookie = "googtrans=" + val + ";path=/;domain=." + parts.slice(-2).join('.');
    }
};

window.triggerGoogleWidgetLang = function(isoCode, forceReloadIfAlreadyTranslated) {
    var alreadyTranslated = document.documentElement.classList.contains('translated-ltr') || document.documentElement.classList.contains('translated-rtl');
    window.setGoogTransCookie(isoCode);

    if (forceReloadIfAlreadyTranslated && alreadyTranslated) {
        window.location.reload();
        return;
    }

    var tries = 0;
    var timer = setInterval(function() {
        var combo = document.querySelector('.goog-te-combo');
        if (combo) {
            clearInterval(timer);
            combo.value = (isoCode === 'en') ? '' : isoCode;
            combo.dispatchEvent(new Event('change'));
        } else if (++tries > 25) {
            clearInterval(timer);
            if (isoCode !== 'en') window.location.reload();
        }
    }, 100);
};

window.applySystemLanguage = function(langCode) {
    if (!langCode) return;
    try {
        localStorage.setItem('pt_selected_lang', langCode);
        document.cookie = "pt_selected_lang=" + encodeURIComponent(langCode) + ";path=/;max-age=31536000";
    } catch (e) {}

    var dd = document.getElementById('systemLangSelect');
    if (dd && dd.value !== langCode) dd.value = langCode;

    var isoMap = window.CLOUD_ISO_MAP || {};
    var targetIso = (langCode === 'en') ? 'en' : (isoMap[langCode] || langCode);
    window.triggerGoogleWidgetLang(targetIso, true);
};

document.addEventListener('DOMContentLoaded', function() {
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
    var langDropdown = document.getElementById('systemLangSelect');
    if (langDropdown && savedLang) {
        langDropdown.value = savedLang;
    }
    if (savedLang && savedLang !== 'en') { var m = window.CLOUD_ISO_MAP || {}; window.triggerGoogleWidgetLang(m[savedLang] || savedLang); }
});

document.addEventListener('mouseover', function(e) {
    if (voiceEnabled) {
        var vTarget = e.target.closest('a, button, h2, h3, .price, td, th, label');
        if (vTarget && vTarget.innerText) {
            window.speakText(vTarget.innerText);
        }
    }
    if (signEnabled) {
        var sTarget = e.target.closest('a, button, h2, h3, th');
        if (sTarget && sTarget.innerText) {
            window.renderSignGestures(sTarget.innerText);
        }
    }
});
</script>
