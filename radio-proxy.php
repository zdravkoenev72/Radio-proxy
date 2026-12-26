<?php
// Ultra Pristis Radio proxy v6.003
// Fixed station allowlist.

$stations = [
    'http://77.78.37.5:8000/stream',
    'http://stream.metacast.eu/radio1.ogg',
    'http://stream.metacast.eu/radio1rock.ogg',
    'http://stream-bg-01.radiotangra.com:8000/Tangra-high',
    'http://stream.radioreklama.bg/bgradio128',
    'http://stream.metacast.eu/veronika.ogg',
    'http://listen.rusongs.ru/ru-mp3-128',
    'http://icecast.vgtrk.cdnvideo.ru/vestifm_mp3_192kbps',
    'http://shoutcast2.radio24.it:8000/;',
    'http://zet-net-01.cdn.eurozet.pl:8400/zet.mp3',
    'http://195.95.206.17/HitFM',
    'http://89.238.227.6:8006/;',
];

if (isset($_GET['check'])) {
    header('Content-Type: text/plain; charset=UTF-8');
    echo function_exists('curl_init')
        ? 'PHP OK; cURL OK; v6.003'
        : 'PHP OK; cURL missing';
    exit;
}

$id = $_GET['station'] ?? '';

if (!is_string($id) || !ctype_digit($id) || !isset($stations[(int)$id])) {
    http_response_code(404);
    exit;
}

if (!function_exists('curl_init')) {
    http_response_code(503);
    exit('cURL unavailable');
}

@set_time_limit(0);
@ini_set('zlib.output_compression', '0');

while (ob_get_level() > 0) {
    if (!@ob_end_clean()) break;
}

header('Cache-Control: no-store, no-transform');
header('X-Accel-Buffering: no');
header('X-Content-Type-Options: nosniff');

$started = false;
$outputType = '';
$failures = 0;

for ($attempt = 1; $attempt <= 12 && $failures < 3 && !connection_aborted(); $attempt++) {

    $status = 0;
    $type = '';
    $bytes = 0;
    $begin = microtime(true);

    $ch = curl_init($stations[(int)$id]);

    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_LOW_SPEED_LIMIT => 1,
        CURLOPT_LOW_SPEED_TIME => 15,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_0,
        CURLOPT_HTTP200ALIASES => ['ICY 200 OK'],
        CURLOPT_PROXY => '',

        CURLOPT_HTTPHEADER => [
            'Icy-MetaData: 0',
            'Accept: */*',
            'Accept-Encoding: identity',
            'Connection: close'
        ],

        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; UltraPristisRadio/6.003)',

        CURLOPT_HEADERFUNCTION => function($ch, $line) use (&$status, &$type) {

            if (preg_match('~^(?:HTTP/\S+|ICY)\s+(\d+)~i', $line, $m)) {
                $status = (int)$m[1];
                $type = '';
            }

            if (stripos($line, 'Content-Type:') === 0) {
                $type = trim(substr($line, 13));
            }

            return strlen($line);
        },

        CURLOPT_WRITEFUNCTION => function($ch, $data) use (&$status, &$type, &$started, &$outputType, &$bytes) {

            if (connection_aborted() || $status !== 200) {
                return 0;
            }

            if (!preg_match('~^(audio/[a-z0-9.+-]+|application/ogg)(?:\s*;.*)?$~i', $type)) {
                return 0;
            }

            $mime = strtolower(trim(explode(';', $type, 2)[0]));

            if ($started && $mime !== $outputType) {
                return 0;
            }

            if (!$started) {
                header('Content-Type: ' . $mime);
                $outputType = $mime;
                $started = true;
            }

            echo $data;
            flush();

            $bytes += strlen($data);

            return strlen($data);
        }
    ]);

    curl_exec($ch);

    error_log(sprintf(
        'Radio proxy v6.003: station=%s attempt=%d HTTP=%d cURL=%d bytes=%d duration=%.1fs type=%s error=%s',
        $id,
        $attempt,
        curl_getinfo($ch, CURLINFO_HTTP_CODE),
        curl_errno($ch),
        $bytes,
        microtime(true) - $begin,
        $type,
        curl_error($ch)
    ));

    curl_close($ch);

    if (connection_aborted()) {
        break;
    }

    // Ogg streams may require a fresh player connection.
    if ($started && !in_array($outputType, [
        'audio/mpeg',
        'audio/mp3',
        'audio/aac',
        'audio/aacp'
    ], true)) {
        break;
    }

    $failures = $bytes >= 65536 ? 0 : $failures + 1;

    if ($failures < 3 && $attempt < 12) {
        sleep(1);
    }
}

if (!$started && !headers_sent()) {
    http_response_code(502);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Radio stream unavailable';
}
