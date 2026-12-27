<?php
declare(strict_types=1);
// This library may be requested directly. It exposes no data or actions.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404); exit;
}
const ANALYTICS_PAGES = [
    '/' => 'home',
    '/glaire/' => 'about',
    '/strizhki-volos-perm/' => 'haircuts',
    '/okrashivaniya-perm/' => 'color',
    '/esteticheskaya-trihologiya-perm/' => 'trichology',
    '/rekonstruktsii-i-uhody-perm/' => 'care',
    '/modifikatsii-volos-perm/' => 'modifications',
    '/halloween/' => 'halloween',
    '/halloween-bonus/' => 'halloween_bonus',
    '/halloween-surprise/' => 'halloween_surprise',
];
function analytics_directory(string $dir): bool {
    return (is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir);
}
function analytics_increment(string $dir, string $day, string $metric, string $page): bool {
    $file = @fopen("$dir/$day.json", 'c+');
    if (!$file) return false;
    if (!flock($file, LOCK_EX)) { fclose($file); return false; }
    $raw = stream_get_contents($file);
    $data = $raw === '' ? [] : json_decode($raw, true);
    if (!is_array($data) || isset($data['sent'])) { flock($file, LOCK_UN); fclose($file); return false; }
    $key = $metric . '_' . $page;
    $data[$key] = ($data[$key] ?? 0) + 1;
    $json = json_encode($data);
    rewind($file);
    $ok = ftruncate($file, 0) && fwrite($file, $json) === strlen($json) && fflush($file);
    flock($file, LOCK_UN); fclose($file);
    return $ok;
}
function analytics_send(string $day, array $counts): bool {
    $token = require __DIR__ . '/project.php';
    $views = $clicks = 0;
    $properties = [];
    foreach ($counts as $key => $value) {
        if (!is_int($value) || $value < 0 || !preg_match('/^(pageview|booking)_[a-z_]+$/D', $key)) continue;
        $properties[$key] = $value;
        if (strpos($key, 'pageview_') === 0) $views += $value;
        if (strpos($key, 'booking_') === 0) $clicks += $value;
    }
    $properties += [
        'day' => $day, 'pageviews_total' => $views, 'booking_clicks_total' => $clicks,
        '$process_person_profile' => false, '$geoip_disable' => true,
        '$insert_id' => 'glaire-daily-' . $day,
    ];
    $payload = [
        'api_key' => $token, 'event' => 'glaire_daily_analytics',
        'distinct_id' => 'glaire-aggregate', 'timestamp' => $day . 'T23:59:59Z',
        'properties' => $properties,
    ];
    if (!function_exists('curl_init')) return false;
    $curl = curl_init('https://us.i.posthog.com/i/v0/e/');
    curl_setopt_array($curl, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $result = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    return $result !== false && $status >= 200 && $status < 300;
}
function analytics_flush(string $dir, string $today, ?callable $send = null): void {
    $lock = @fopen("$dir/flush.lock", 'c+');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { if ($lock) fclose($lock); return; }
    $last = (int) stream_get_contents($lock);
    if (time() - $last < 300) { flock($lock, LOCK_UN); fclose($lock); return; }
    $send = $send ?? 'analytics_send';
    $pending = false;
    foreach (glob("$dir/????-??-??.json") ?: [] as $path) {
        $day = basename($path, '.json');
        if ($day >= $today) continue;
        $file = @fopen($path, 'r+');
        if (!$file || !flock($file, LOCK_EX | LOCK_NB)) { if ($file) fclose($file); continue; }
        $data = json_decode(stream_get_contents($file), true);
        if (is_array($data) && !isset($data['sent']) && count($data)) {
            $pending = true;
            if ($send($day, $data)) {
                rewind($file); ftruncate($file, 0);
                fwrite($file, json_encode(['sent' => true])); fflush($file);
            }
        }
        flock($file, LOCK_UN); fclose($file);
    }
    if ($pending) { rewind($lock); ftruncate($lock, 0); fwrite($lock, (string) time()); fflush($lock); }
    flock($lock, LOCK_UN); fclose($lock);
}
