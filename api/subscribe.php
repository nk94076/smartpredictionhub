<?php
/**
 * POST /api/subscribe.php — newsletter sign-up from the "Stay informed" forms (assets/sph-subscribe.js).
 * Body JSON {email, page, website(honeypot)}. Stored in newsletter_subscribers (Admin → Subscribers).
 */
define('SPH_APP', true);
require __DIR__ . '/../user/includes/user_auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$reply = function (int $code, array $body) { http_response_code($code); echo json_encode($body); exit; };
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $reply(405, ['ok' => false]);

$in = json_decode((string)file_get_contents('php://input', false, null, 0, 4096), true);
if (!is_array($in)) $reply(400, ['ok' => false, 'error' => 'Invalid request.']);
if (trim((string)($in['website'] ?? '')) !== '') $reply(200, ['ok' => true, 'message' => 'Thanks — you are subscribed.']); // bot

$email = mb_strtolower(trim((string)($in['email'] ?? '')));
if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) $reply(422, ['ok' => false, 'error' => 'Please enter a valid email address.']);
$page = mb_substr(trim(strip_tags((string)($in['page'] ?? ''))), 0, 255);
if ($page !== '' && $page[0] !== '/') $page = '';

try {
    $ip = client_ip();
    if (!sec_trusted_ip($ip)) {
        $n = (int)q('SELECT COUNT(*) FROM newsletter_subscribers WHERE ip = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$ip])->fetchColumn();
        if ($n >= 5) $reply(429, ['ok' => false, 'error' => 'Too many sign-ups from your network. Please try again later.']);
    }
    $row = q('SELECT id, status FROM newsletter_subscribers WHERE email = ?', [$email])->fetch();
    if ($row && $row['status'] === 'active') $reply(200, ['ok' => true, 'message' => 'You are already subscribed — thanks!']);
    if ($row) {
        q("UPDATE newsletter_subscribers SET status = 'active', source = ?, ip = ?, created_at = NOW() WHERE id = ?", [$page ?: null, $ip, $row['id']]);
    } else {
        $geo = function_exists('geo_lookup') ? geo_lookup($ip) : [];
        $user = current_user();
        q('INSERT INTO newsletter_subscribers (email, source, ip, country, user_id) VALUES (?, ?, ?, ?, ?)',
            [$email, $page ?: null, $ip, $geo['country'] ?? null, $user['id'] ?? null]);
    }
    $reply(200, ['ok' => true, 'message' => 'Thanks — you are subscribed.']);
} catch (Throwable $e) {
    $reply(500, ['ok' => false, 'error' => 'Could not subscribe right now. Please try again later.']);
}
