<?php
// SkyManuals: nearby airport weather (METAR observations and TAF forecasts) for /winds/ and /winds/demo/.
// Relays aviationweather.gov (NOAA), which doesn't allow browser requests from other sites.
// Only takes a rounded location, caches 5 minutes per spot, and returns a trimmed list.
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
header('X-Content-Type-Options: nosniff');

function fail($code, $msg) { http_response_code($code); echo json_encode(['error' => $msg]); exit; }

$lat = filter_input(INPUT_GET, 'lat', FILTER_VALIDATE_FLOAT);
$lng = filter_input(INPUT_GET, 'lng', FILTER_VALIDATE_FLOAT);
if (!is_float($lat) || !is_float($lng) || abs($lat) > 85 || abs($lng) > 180) fail(400, 'Bad location');
$lat = round($lat, 1); $lng = round($lng, 1);

$dir = '/home/skymanuals/cache/metar';
if (!is_dir($dir)) @mkdir($dir, 0700, true);
$file = $dir . '/' . sprintf('%.1f_%.1f', $lat, $lng) . '.json';
if (is_file($file) && time() - filemtime($file) < 300) {
    header('Cache-Control: public, max-age=300');
    readfile($file); exit;
}

// Not cached yet: each such call costs two requests to NOAA and one file here, so cap them per visitor
// (60 an hour; an IPv6 /64 counts as one visitor). Stored as a hash, never the address.
function metar_rate_ok($dir) {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) $ip = substr(bin2hex(inet_pton($ip)), 0, 16);
    try {
        $db = new PDO('sqlite:' . $dir . '/../metar-hits.sqlite');
        $db->exec('CREATE TABLE IF NOT EXISTS hits (ip TEXT NOT NULL, ts INTEGER NOT NULL)');
        $h = hash('sha256', 'sm-metar|' . $ip); $now = time();
        if (mt_rand(1, 20) === 1) $db->prepare('DELETE FROM hits WHERE ts < ?')->execute([$now - 3600]);
        $st = $db->prepare('SELECT COUNT(*) FROM hits WHERE ip = ? AND ts > ?'); $st->execute([$h, $now - 3600]);
        if ((int)$st->fetchColumn() >= 60) return false;
        $db->prepare('INSERT INTO hits (ip, ts) VALUES (?, ?)')->execute([$h, $now]);
    } catch (Exception $e) { }   // the limiter failing never takes the weather down
    return true;
}
if (!metar_rate_ok($dir)) fail(429, 'Too many weather lookups from here. Please wait a few minutes.');

function get($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_USERAGENT => 'SkyManuals winds (https://www.skymanuals.com/winds/)']);
    $b = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code === 204) return [];
    if ($code !== 200 || $b === false || trim($b) === '') return null;
    $d = json_decode($b, true);
    return is_array($d) ? $d : null;
}
function bbox($lat, $lng, $d) {
    $dl = $d / max(0.2, cos(deg2rad($lat)));
    return sprintf('%.2f,%.2f,%.2f,%.2f', $lat - $d, $lng - $dl, $lat + $d, $lng + $dl);
}
$base = 'https://aviationweather.gov/api/data/';
$met = get($base . 'metar?format=json&bbox=' . bbox($lat, $lng, 0.75));
if ($met === null) {
    if (is_file($file)) { $old = json_decode(file_get_contents($file), true); $old['stale'] = true; echo json_encode($old); exit; }
    fail(502, 'Airport weather is not available right now');
}
$taf = get($base . 'taf?format=json&bbox=' . bbox($lat, $lng, 1.0));
$tafFailed = $taf === null;  // the feed sometimes answers empty: retry sooner instead of caching nothing
if ($tafFailed) $taf = [];

$tafs = [];
foreach ($taf as $t) if (!empty($t['icaoId']) && !empty($t['rawTAF']) && !isset($tafs[$t['icaoId']]))
    $tafs[$t['icaoId']] = ['id' => $t['icaoId'], 'name' => $t['name'] ?? '', 'lat' => $t['lat'] ?? null, 'lon' => $t['lon'] ?? null, 'raw' => $t['rawTAF']];
$out = ['stations' => [], 'tafs' => array_values($tafs), 'at' => gmdate('c')];
foreach ($met as $m) {
    if (empty($m['icaoId']) || !isset($m['lat'], $m['lon'])) continue;
    $clouds = [];
    foreach (($m['clouds'] ?? []) as $c) $clouds[] = ['cover' => (string)($c['cover'] ?? ''), 'base' => isset($c['base']) ? (int)$c['base'] : null];
    $out['stations'][] = [
        'id' => $m['icaoId'], 'name' => preg_replace('/, US$/', '', (string)($m['name'] ?? '')),
        'lat' => (float)$m['lat'], 'lon' => (float)$m['lon'], 'elev_ft' => isset($m['elev']) ? round($m['elev'] * 3.28084) : null,
        'time' => $m['reportTime'] ?? (isset($m['obsTime']) ? gmdate('c', $m['obsTime']) : null),
        'wdir' => $m['wdir'] ?? null, 'wspd' => $m['wspd'] ?? null, 'wgst' => $m['wgst'] ?? null,
        'visib' => isset($m['visib']) ? (string)$m['visib'] : null, 'clouds' => $clouds, 'cat' => $m['fltCat'] ?? null,
        'temp' => $m['temp'] ?? null, 'raw' => $m['rawOb'] ?? '',
        'taf' => isset($tafs[$m['icaoId']]),
    ];
}
$json = json_encode($out);
@file_put_contents($file, $json, LOCK_EX);
if ($tafFailed) @touch($file, time() - 240);
if (mt_rand(1, 50) === 1) foreach (glob($dir . '/*.json') ?: [] as $f) if (time() - filemtime($f) > 86400) @unlink($f);
header('Cache-Control: public, max-age=300');
echo $json;
