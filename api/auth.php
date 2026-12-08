<?php
/**
 * Sign-in / sign-up for the pop-up on review and forum pages (assets/sph-auth.js).
 *  GET                      -> {signed_in, user, csrf, google}
 *  POST action=check        email                 -> {exists, password}
 *  POST action=login        email, password       -> {ok}
 *  POST action=register     name, email, password -> {ok}  (sends the "confirm your email" link)
 * Every POST needs the csrf value from the GET answer.
 */
define('SPH_APP', true);
require __DIR__ . '/../user/includes/user_auth.php';
require_once __DIR__ . '/../app/accounts.php';
user_session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$out = function (array $d, int $code = 200) { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_SLASHES); exit; };
$me = function () {
    $u = current_user(true);
    return [
        'ok' => true, 'signed_in' => (bool)$u,
        'user' => $u ? ['name' => $u['name'], 'avatar' => $u['avatar_url'] ?? null, 'verified' => !empty($u['email_verified_at']), 'admin_view' => !empty($u['impersonated_by'])] : null,
        'csrf' => csrf_token(), 'google' => acc_google_enabled(), 'verify_required' => acc_verify_required(),
    ];
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out($me());
if (!csrf_check()) $out(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.'], 400);

$action = (string)($_POST['action'] ?? '');
$email = strtolower(trim((string)($_POST['email'] ?? '')));
$ip = client_ip();

if ($action === 'check') {
    $_SESSION['auth_checks'] = array_values(array_filter($_SESSION['auth_checks'] ?? [], fn($t) => $t > time() - 600));
    if (count($_SESSION['auth_checks']) >= 30) $out(['ok' => false, 'error' => 'Too many attempts. Please wait a few minutes.'], 429);
    $_SESSION['auth_checks'][] = time();
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $out(['ok' => false, 'error' => 'Please enter a valid email address.'], 422);
    $u = q('SELECT has_password, google_id FROM users WHERE email = ?', [$email])->fetch();
    $out(['ok' => true, 'exists' => (bool)$u, 'password' => $u ? (bool)$u['has_password'] : true, 'google_only' => $u && !$u['has_password'] && $u['google_id']]);
}
if ($action === 'login') {
    [$ok, $msg] = user_password_login($email, (string)($_POST['password'] ?? ''), true);
    if (!$ok) $out(['ok' => false, 'error' => $msg], 422);
    $out($me());
}
if ($action === 'register') {
    $name = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string)($_POST['name'] ?? '')))), 0, 100);
    $pass = (string)($_POST['password'] ?? '');
    if (($_POST['website'] ?? '') !== '') $out(['ok' => false, 'error' => 'Registration failed.'], 422);
    if (registration_rate_limited($ip)) $out(['ok' => false, 'error' => 'Too many accounts were created from this network. Please try again later.'], 429);
    if (mb_strlen($name) < 2) $out(['ok' => false, 'error' => 'Please enter your name.'], 422);
    if ($p = acc_email_problem($email)) $out(['ok' => false, 'error' => $p], 422);
    if (strlen($pass) < 8 || strlen($pass) > 256) $out(['ok' => false, 'error' => 'Password must be at least 8 characters.'], 422);
    if (q('SELECT COUNT(*) FROM users WHERE email = ?', [$email])->fetchColumn()) $out(['ok' => false, 'error' => 'An account with this email already exists — please sign in.'], 422);
    $uid = user_create_account($name, $email, $pass, !empty($_POST['updates']));
    session_regenerate_id(true);
    start_user_session($uid);
    acc_send_verification($uid, true);
    $out($me() + ['created' => true]);
}
$out(['ok' => false, 'error' => 'Unknown action.'], 400);
