<?php
header('Content-Type: application/json; charset=utf-8');
$payload = json_decode((string)file_get_contents('php://input'), true);
$target  = trim((string)($payload['target'] ?? ''));
$texts   = is_array($payload['texts'] ?? null) ? $payload['texts'] : [];

if ($target === '' || $target === 'en' || empty($texts)) {
    echo json_encode(['ok' => true, 'translations' => new stdClass()]);
    exit;
}

$isoMap = [
    'nyn'=>'lg','cgg'=>'lg','ttj'=>'lg','nyo'=>'lg','xog'=>'lg','myx'=>'lg','gwr'=>'lg','nyd'=>'lg','lsm'=>'lg','ruu'=>'lg','nrg'=>'lg','rny'=>'lg',
    'laj'=>'ach','kdi'=>'luo','kdj'=>'teo','ikx'=>'teo','teu'=>'teo','pok'=>'sw','mhi'=>'lgg','kbo'=>'lgg','led'=>'lgg','nbl-ug'=>'lgg',
    'koo'=>'rw','tlj'=>'rw','fmb'=>'rw','kpz'=>'sw','ug-sgn'=>'sw','ki'=>'sw','kam'=>'sw','luo-ke'=>'luo','luy'=>'sw','mer'=>'sw','mas'=>'sw',
    'suk'=>'sw','nyy'=>'sw','chg'=>'sw','aa'=>'am','ar-SD'=>'ar','din'=>'sw','nus'=>'sw','bari'=>'sw','afr'=>'sw','kg'=>'ln','lua'=>'ln',
    'tw'=>'ak','nd'=>'zu','ber'=>'ar','he'=>'iw'
];
$iso = $isoMap[$target] ?? $target;

$cacheDir = sys_get_temp_dir() . '/pt_trans_v8';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0777, true);
$cacheFile = $cacheDir . '/lang_' . preg_replace('/[^a-zA-Z0-9\-]/', '_', $iso) . '.json';
$cache = file_exists($cacheFile) ? (json_decode((string)@file_get_contents($cacheFile), true) ?: []) : [];

$out = [];
$missing = [];
foreach ($texts as $t) {
    $clean = trim((string)$t);
    if ($clean === '') continue;
    if (isset($cache[$clean]) && $cache[$clean] !== '' && strcasecmp($cache[$clean], $clean) !== 0) {
        $out[$clean] = $cache[$clean];
    } else {
        $missing[$clean] = true;
    }
}

$missingList = array_keys($missing);
if (!empty($missingList)) {
    $chunks = array_chunk($missingList, 45);
    $gHost  = 'translate.' . 'googleapis.com';
    $dirty  = false;

    if (function_exists('curl_multi_init')) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($chunks as $idx => $chunk) {
            $joined = implode("\n", array_map(fn($s) => str_replace(["\r", "\n"], ' ', $s), $chunk));
            $url = 'https://' . $gHost . '/translate_a/single?client=gtx&sl=en&tl=' . urlencode($iso) . '&dt=t&q=' . urlencode($joined);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 2,
                CURLOPT_CONNECTTIMEOUT => 1,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT => 'Mozilla/5.0'
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = $ch;
        }
        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 0.05);
        } while ($running > 0);

        foreach ($handles as $idx => $ch) {
            $rawG = curl_multi_getcontent($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            $decG = $rawG ? json_decode($rawG, true) : null;
            if (is_array($decG) && isset($decG[0]) && is_array($decG[0])) {
                $full = '';
                foreach ($decG[0] as $seg) { if (isset($seg[0])) $full .= $seg[0]; }
                $lines = explode("\n", $full);
                foreach ($chunks[$idx] as $i => $orig) {
                    $tr = trim((string)($lines[$i] ?? ''));
                    if ($tr !== '' && strcasecmp($tr, $orig) !== 0) {
                        $out[$orig] = $tr;
                        $cache[$orig] = $tr;
                        $dirty = true;
                    }
                }
            }
        }
        curl_multi_close($mh);
    }
    if ($dirty) @file_put_contents($cacheFile, json_encode($cache, JSON_UNESCAPED_UNICODE));
}

echo json_encode(['ok' => true, 'translations' => $out], JSON_UNESCAPED_UNICODE);