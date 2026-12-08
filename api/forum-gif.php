<?php
/**
 * GET /api/forum-gif.php?q=<search> — GIF search for forum comments (GIPHY), used by assets/forum.js.
 * Works only when an admin saved a GIPHY API key (Admin → Forum → Settings); the key never reaches the browser.
 * Empty q = trending GIFs. Results are cached for an hour.
 */
define('SPH_APP', true);
require __DIR__ . '/../app/forum.php';
require_once __DIR__ . '/../app/markets/http.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$out = function (array $d, int $code = 200) {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_SLASHES);
    exit;
};

$key = forum_setting('forum_giphy_key');
if ($key === '') $out(['error' => 'GIF search is not set up.', 'gifs' => []], 404);

$q = mb_strtolower(mb_substr(trim(preg_replace('/\s+/', ' ', (string)($_GET['q'] ?? ''))), 0, 50));
$dir = dirname(__DIR__) . '/app/cache/gif';
if (!is_dir($dir)) @mkdir($dir, 0775, true);
$file = $dir . '/' . md5($q) . '.json';
if (is_file($file) && time() - filemtime($file) < 3600) {
    header('Cache-Control: public, max-age=600');
    echo file_get_contents($file);
    exit;
}

// simple limit per IP: 60 uncached searches per 10 minutes
$ip = preg_replace('/[^0-9a-f:.]/i', '', client_ip());
$lim = $dir . '/rl-' . md5($ip . floor(time() / 600));
$n = (int)@file_get_contents($lim);
if ($n >= 60) $out(['error' => 'Too many searches. Please wait a minute.', 'gifs' => []], 429);
@file_put_contents($lim, (string)($n + 1));

$params = ['api_key' => $key, 'limit' => 24, 'rating' => 'pg-13'];
$url = 'https://api.giphy.com/v1/gifs/' . ($q === '' ? 'trending' : 'search') . '?' . http_build_query($q === '' ? $params : $params + ['q' => $q, 'lang' => 'en']);
$res = mk_get_json($url, 2, 10);
if (!$res || !isset($res['data'])) $out(['error' => 'GIF search is not available right now.', 'gifs' => []], 502);

$gifs = [];
foreach ($res['data'] as $g) {
    $full = $g['images']['downsized_medium']['url'] ?? $g['images']['original']['url'] ?? '';
    $thumb = $g['images']['fixed_width_small']['url'] ?? $g['images']['fixed_width']['url'] ?? $full;
    $full = forum_gif_url(preg_replace('~\?.*$~', '', $full) ?? '');
    if (!$full) continue;
    $gifs[] = ['url' => $full, 'thumb' => forum_gif_url(preg_replace('~\?.*$~', '', $thumb) ?? '') ?: $full, 'title' => mb_substr((string)($g['title'] ?? ''), 0, 80)];
}
$json = json_encode(['gifs' => $gifs, 'attribution' => 'Powered by GIPHY'], JSON_UNESCAPED_SLASHES);
@file_put_contents($file, $json);
// keep the cache folder small
if (mt_rand(1, 50) === 1) foreach (glob($dir . '/*') ?: [] as $f) if (time() - filemtime($f) > 7200) @unlink($f);
header('Cache-Control: public, max-age=600');
echo $json;
