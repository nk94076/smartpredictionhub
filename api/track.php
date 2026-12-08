<?php
/**
 * POST /api/track.php — one page view from assets/sph-track.js.
 * Stores who (anonymous visitor id / member), when, where from (referrer, UTM, Google Ads/Facebook click),
 * IP, location, device, browser, OS and screen in site_visits (Admin → Analytics). Bots are skipped.
 * Answers {user:{name,avatar}} so the header can show the signed-in member.
 */
define('SPH_APP', true);
require __DIR__ . '/../user/includes/user_auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); echo '{}'; exit; }

$in = json_decode((string)file_get_contents('php://input', false, null, 0, 8192), true);
if (!is_array($in)) { http_response_code(400); echo '{}'; exit; }
$ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
$isBot = $ua === '' || preg_match('/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|headless|lighthouse|pingdom|uptime|monitor|curl|wget|python|scrapy|httpclient|preview/i', $ua);

$user = current_user();
$out = ['user' => $user && empty($user['impersonated_by']) ? ['name' => $user['name'], 'avatar' => $user['avatar_url'] ?? null] : null];
if ($user && !empty($user['impersonated_by'])) $out['user'] = ['name' => $user['name'], 'avatar' => null];

// visitor + session ids (cookies, no personal data)
$secure = is_https();
$newId = fn() => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
$vid = (string)($_COOKIE['sph_vid'] ?? '');
$isNew = !preg_match('/^[A-Za-z0-9_-]{22}$/', $vid);
if ($isNew) $vid = $newId();
$sid = (string)($_COOKIE['sph_sid'] ?? '');
$isEntry = !preg_match('/^[A-Za-z0-9_-]{22}$/', $sid);
if ($isEntry) $sid = $newId();
setcookie('sph_vid', $vid, ['expires' => time() + 400 * 86400, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
setcookie('sph_sid', $sid, ['expires' => time() + 1800, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);

$clean = fn($v, $n) => mb_substr(trim(strip_tags((string)$v)), 0, $n);
$path = $clean($in['p'] ?? '/', 500);
if ($path === '' || $path[0] !== '/') $path = '/';
$ref = $clean($in['r'] ?? '', 500);
$refHost = strtolower(preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', (string)parse_url($ref, PHP_URL_HOST)));
$ownHost = strtolower(preg_replace('/^www\./', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
if ($refHost === $ownHost) { $ref = ''; $refHost = ''; }

// traffic source: decided on the first page of a visit, kept for the rest of it
$src = json_decode((string)($_COOKIE['sph_src'] ?? ''), true);
if ($isEntry || !is_array($src)) {
    $us = strtolower($clean($in['us'] ?? '', 100));
    $um = strtolower($clean($in['um'] ?? '', 60));
    $known = ['google' => ['google', 'organic'], 'bing' => ['bing', 'organic'], 'yahoo' => ['yahoo', 'organic'], 'duckduckgo' => ['duckduckgo', 'organic'],
        'yandex' => ['yandex', 'organic'], 'chatgpt' => ['chatgpt', 'ai'], 'perplexity' => ['perplexity', 'ai'], 'gemini' => ['gemini', 'ai'], 'claude.ai' => ['claude', 'ai'],
        'facebook' => ['facebook', 'social'], 'instagram' => ['instagram', 'social'], 't.co' => ['twitter', 'social'], 'twitter' => ['twitter', 'social'],
        'x.com' => ['twitter', 'social'], 'youtube' => ['youtube', 'social'], 'linkedin' => ['linkedin', 'social'], 'reddit' => ['reddit', 'social'],
        'whatsapp' => ['whatsapp', 'social'], 'telegram' => ['telegram', 'social'], 't.me' => ['telegram', 'social'], 'discord' => ['discord', 'social']];
    if ($us !== '') { $s = $us; $m = $um ?: 'campaign'; }
    elseif (!empty($in['gc'])) { $s = 'google'; $m = 'cpc'; }
    elseif (!empty($in['fc'])) { $s = 'facebook'; $m = 'paid-social'; }
    elseif ($refHost !== '') {
        $s = $refHost; $m = 'referral';
        foreach ($known as $needle => [$ks, $km]) if (str_contains($refHost, $needle)) { $s = $ks; $m = $km; break; }
    } else { $s = 'direct'; $m = 'none'; }
    $src = ['s' => $s, 'm' => $m, 'c' => $clean($in['uc'] ?? '', 150), 't' => $clean($in['ut'] ?? '', 150)];
    setcookie('sph_src', json_encode($src), ['expires' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
}

echo json_encode($out, JSON_UNESCAPED_SLASHES);
if ($isBot || str_starts_with($path, '/admin')) exit;

// answer first, then do the slower part (location lookup + insert)
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); else { @ob_end_flush(); flush(); }

try {
    $ip = client_ip();
    // simple flood guard: max 120 hits per IP per minute
    $n = (int)q('SELECT COUNT(*) FROM site_visits WHERE ip = ? AND created_at > NOW() - INTERVAL 1 MINUTE', [$ip])->fetchColumn();
    if ($n >= 120) exit;
    $geo = geo_lookup($ip);
    $u = parse_ua($ua);
    $sw = (int)($in['sw'] ?? 0); $sh = (int)($in['sh'] ?? 0);
    q('INSERT INTO site_visits (visitor_id, session_id, user_id, is_new, is_entry, path, title, referrer, ref_host, source, medium, campaign, term,
                                ip, country, country_code, region, city, device, browser, os, screen, lang, user_agent)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $vid, $sid, $user && empty($user['impersonated_by']) ? (int)$user['id'] : null, $isNew ? 1 : 0, $isEntry ? 1 : 0,
        $path, $clean($in['t'] ?? '', 250) ?: null, $isEntry && $ref !== '' ? $ref : null, $isEntry && $refHost !== '' ? $refHost : null,
        mb_substr((string)$src['s'], 0, 100), mb_substr((string)$src['m'], 0, 60), ($src['c'] ?? '') ?: null, ($src['t'] ?? '') ?: null,
        $ip, $geo['country'], $geo['country_code'], $geo['region'] ?? null, $geo['city'],
        $u['device'], $u['browser'], $u['os'], ($sw && $sh) ? $sw . 'x' . $sh : null, $clean($in['l'] ?? '', 20) ?: null, $ua,
    ]);
} catch (Throwable $e) {
    error_log('track: ' . $e->getMessage());
}
