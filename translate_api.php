<?php
header('Content-Type: application/json; charset=utf-8');
$payload = json_decode((string)file_get_contents('php://input'), true);
$target  = trim((string)($payload['target'] ?? ''));
$texts   = is_array($payload['texts'] ?? null) ? $payload['texts'] : [];

if ($target === '' || $target === 'en' || empty($texts)) {
    echo json_encode(['ok' => true, 'translations' => new stdClass()]);
    exit;
}

// Normalize regional codes to verified cloud translation ISO codes
$isoFallback = [
    'nyn'=>'lg','cgg'=>'lg','ttj'=>'lg','nyo'=>'lg','xog'=>'lg','myx'=>'lg','gwr'=>'lg','nyd'=>'lg','lsm'=>'lg','ruu'=>'lg','nrg'=>'lg','rny'=>'lg',
    'laj'=>'ach','kdi'=>'luo','kdj'=>'teo','ikx'=>'teo','teu'=>'teo','pok'=>'sw','mhi'=>'lgg','kbo'=>'lgg','led'=>'lgg','nbl-ug'=>'lgg',
    'koo'=>'rw','tlj'=>'rw','fmb'=>'rw','kpz'=>'sw','ug-sgn'=>'sw','ki'=>'sw','kam'=>'sw','luo-ke'=>'luo','luy'=>'sw','mer'=>'sw','mas'=>'sw',
    'suk'=>'sw','nyy'=>'sw','chg'=>'sw','aa'=>'am','ar-SD'=>'ar','din'=>'sw','nus'=>'sw','bari'=>'sw','afr'=>'sw','kg'=>'ln','lua'=>'ln',
    'tw'=>'ak','nd'=>'zu','ber'=>'ar','he'=>'iw'
];
$iso = $isoFallback[$target] ?? $target;

$cacheDir = sys_get_temp_dir() . '/pt_trans_v7';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0777, true);
$cacheFile = $cacheDir . '/lang_' . preg_replace('/[^a-zA-Z0-9\-]/', '_', $iso) . '.json';
$cache = file_exists($cacheFile) ? (json_decode((string)@file_get_contents($cacheFile), true) ?: []) : [];

function httpGetQuick(string $url): ?string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        return is_string($res) ? $res : null;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => true]]);
    $res = @file_get_contents($url, false, $ctx);
    return is_string($res) ? $res : null;
}

$out = [];
$missing = [];
foreach ($texts as $rawTxt) {
    $clean = trim((string)$rawTxt);
    if ($clean === '') continue;
    if (isset($cache[$clean]) && $cache[$clean] !== '' && strcasecmp($cache[$clean], $clean) !== 0) {
        $out[$clean] = $cache[$clean];
    } else {
        $missing[$clean] = true;
    }
}

$missingList = array_keys($missing);
if (!empty($missingList)) {
    $dirty = false;
    foreach (array_chunk($missingList, 25) as $chunk) {
        $joined = implode("\n", array_map(fn($s) => str_replace(["\r", "\n"], ' ', $s), $chunk));
        $gUrl = 'https://googleapis.com' . urlencode($iso) . '&dt=t&q=' . urlencode($joined);
        $rawG = httpGetQuick($gUrl);
        $decG = $rawG ? json_decode($rawG, true) : null;

        $lines = [];
        if (is_array($decG) && isset($decG[0]) && is_array($decG[0])) {
            $full = '';
            foreach ($decG[0] as $seg) { if (isset($seg[0])) $full .= $seg[0]; }
            $lines = explode("\n", $full);
        }

        foreach ($chunk as $i => $orig) {
            $tr = trim((string)($lines[$i] ?? ''));
            // Engine 2 Fallback (MyMemory API) if Engine 1 echoed English or failed
            if ($tr === '' || strcasecmp($tr, $orig) === 0) {
                $mmUrl = 'https://translated.net' . urlencode($orig) . '&langpair=en|' . urlencode($iso);
                $rawMm = httpGetQuick($mmUrl);
                $decMm = $rawMm ? json_decode($rawMm, true) : null;
                $mmTr  = trim((string)($decMm['responseData']['translatedText'] ?? ''));
                if ($mmTr !== '' && stripos($mmTr, 'MYMEMORY WARNING') === false && strcasecmp($mmTr, $orig) !== 0) {
                    $tr = $mmTr;
                }
            }
            if ($tr !== '' && strcasecmp($tr, $orig) !== 0) {
                $out[$orig] = $tr;
                $cache[$orig] = $tr;
                $dirty = true;
            }
        }
    }
    if ($dirty) @file_put_contents($cacheFile, json_encode($cache, JSON_UNESCAPED_UNICODE));
}

echo json_encode(['ok' => true, 'translations' => $out], JSON_UNESCAPED_UNICODE);