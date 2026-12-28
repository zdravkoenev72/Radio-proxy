<?php
// Ultra Pristis test proxy v6.006 — fixed station allowlist.
$stations = [
 'http://77.78.37.5:8000/stream',
 'http://stream.metacast.eu/radio1.ogg',
 'http://stream.metacast.eu/radio1rock.ogg',
 'http://stream-bg-01.radiotangra.com:8000/Tangra-high'
];
function fail($status, $message) {
 http_response_code($status); header('Content-Type: text/plain; charset=utf-8'); echo $message; exit;
}
$id = $_GET['station'] ?? '0';
if (!is_string($id) || !preg_match('/^[0-3]$/D', $id)) fail(400, 'Unknown station');
if (!function_exists('curl_init')) fail(503, 'PHP cURL unavailable');
if (isset($_GET['check'])) { header('Content-Type: text/plain'); echo 'PHP and cURL available; upstream not tested'; exit; }
@set_time_limit(0);
@ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) { if (!@ob_end_clean()) break; }
$started = false;
$ch = curl_init($stations[(int)$id]);
curl_setopt_array($ch, [
 CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 20,
 CURLOPT_TIMEOUT => 0, CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 60,
 CURLOPT_HTTP_VERSION => ((int)$id === 0 ? CURL_HTTP_VERSION_1_1 : CURL_HTTP_VERSION_1_0),
 CURLOPT_HTTPHEADER => ['Icy-MetaData: 0', 'Accept: */*'],
 CURLOPT_USERAGENT => 'UltraPristisRadio/6.006',
 CURLOPT_WRITEFUNCTION => function($ch, $data) use (&$started) {
  if (connection_aborted()) return 0;
  if (!$started) {
   $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
   $type = strtolower(trim(explode(';', (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0]));
   if ($status !== 200 || !preg_match('~^(audio/[a-z0-9.+-]+|application/ogg)$~D', $type)) return 0;
   header('Content-Type: '.$type); header('Cache-Control: no-store'); header('X-Accel-Buffering: no');
   $started = true;
  }
  echo $data; flush(); return strlen($data);
 }
]);
$result = curl_exec($ch);
$error = curl_error($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if (!$started) { error_log('Radio upstream status '.$status.' '.$error); fail(502, 'Radio stream unavailable or unsupported content type'); }
