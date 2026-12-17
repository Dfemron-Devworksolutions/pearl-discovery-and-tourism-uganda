<?php
// translate_api.php — Fast Batched Server-Side Translation Engine for All 112 Languages
header('Content-Type: application/json; charset=utf-8');

$raw = file_get_contents('php://input');
$payload = json_decode((string)$raw, true);
$target = trim((string)($payload['target'] ?? ''));
$texts  = is_array($payload['texts'] ?? null) ? $payload['texts'] : [];

if ($target === '' || $target === 'en' || empty($texts)) {
    echo json_encode(['ok' => true, 'translations' => new stdClass()]);
    exit;
}

$cacheDir = sys_get_temp_dir() . '/pt_trans_cache_v1';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0777, true);
$cacheFile = $cacheDir . '/lang_' . preg_replace('/[^a-zA-Z0-9\-]/', '_', $target) . '.json';
$cache = file_exists($cacheFile) ? (json_decode((string)@file_get_contents($cacheFile), true) ?: []) : [];

$out = [];
$toFetch = [];
foreach ($texts as $txt) {
    $clean = trim((string)$txt);
    if ($clean === '') continue;
    if (isset($cache[$clean]) && $cache[$clean] !== '') {
        $out[$clean] = $cache[$clean];
    } else {
        $toFetch[$clean] = true;
    }
}

$missingList = array_keys($toFetch);
if (!empty($missingList)) {
    // Batch up to 35 strings per Google Translate request using newline separator
    $chunks = array_chunk($missingList, 35);
    $dirty = false;
    foreach ($chunks as $chunk) {
        $joined = implode("\n", array_map(fn($s) => str_replace(["\r", "\n"], ' ', $s), $chunk));
        $url = 'https://googleapis.com' . urlencode($target) . '&dt=t&q=' . urlencode($joined);

        $resp = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 4,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'Mozilla/5.0'
            ]);
            $resp = curl_exec($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => true]]);
            $resp = @file_get_contents($url, false, $ctx);
        }

        $decoded = $resp ? json_decode($resp, true) : null;
        if (is_array($decoded) && isset($decoded[0]) && is_array($decoded[0])) {
            $fullTranslated = '';
            foreach ($decoded[0] as $seg) {
                if (isset($seg[0])) $fullTranslated .= $seg[0];
            }
            $lines = explode("\n", $fullTranslated);
            foreach ($chunk as $idx => $origStr) {
                $tr = trim((string)($lines[$idx] ?? ''));
                if ($tr !== '') {
                    $out[$origStr] = $tr;
                    $cache[$origStr] = $tr;
                    $dirty = true;
                }
            }
        }
    }
    if ($dirty) {
        @file_put_contents($cacheFile, json_encode($cache, JSON_UNESCAPED_UNICODE));
    }
}

echo json_encode(['ok' => true, 'translations' => $out], JSON_UNESCAPED_UNICODE);