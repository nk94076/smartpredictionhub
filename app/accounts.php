<?php
/**
 * Member accounts: email verification, Google sign-in, profile fields and the activity shown on the dashboard.
 * Used by user/*.php and api/auth.php. Needs user/includes/user_auth.php loaded first (sessions, geo, UA).
 */
if (!defined('SPH_APP')) { http_response_code(404); exit; }
require_once __DIR__ . '/mailer.php';

/** Social profiles a member can add: key => [label, icon, URL prefix for @handles]. */
const ACC_SOCIALS = [
    'x'         => ['X (Twitter)', 'fa-brands fa-x-twitter', 'https://x.com/'],
    'telegram'  => ['Telegram', 'fa-brands fa-telegram', 'https://t.me/'],
    'instagram' => ['Instagram', 'fa-brands fa-instagram', 'https://instagram.com/'],
    'linkedin'  => ['LinkedIn', 'fa-brands fa-linkedin', 'https://www.linkedin.com/in/'],
    'youtube'   => ['YouTube', 'fa-brands fa-youtube', 'https://youtube.com/@'],
    'tiktok'    => ['TikTok', 'fa-brands fa-tiktok', 'https://www.tiktok.com/@'],
    'discord'   => ['Discord', 'fa-brands fa-discord', ''],
    'reddit'    => ['Reddit', 'fa-brands fa-reddit', 'https://www.reddit.com/user/'],
    'facebook'  => ['Facebook', 'fa-brands fa-facebook', 'https://facebook.com/'],
];
const ACC_LEVELS = ['new' => 'New to prediction markets', 'casual' => 'Casual trader', 'active' => 'Active trader', 'pro' => 'Professional / full-time'];

/** Disposable inbox domains that are refused at sign-up (short list of the common ones). */
const ACC_DISPOSABLE = ['mailinator.com', 'guerrillamail.com', 'guerrillamail.info', 'sharklasers.com', '10minutemail.com', 'tempmail.com', 'temp-mail.org',
    'yopmail.com', 'trashmail.com', 'getnada.com', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com', 'fakeinbox.com', 'mintemail.com', 'mohmal.com',
    'emailondeck.com', 'tempail.com', 'tempr.email', 'moakt.com', 'mailnesia.com', 'spamgourmet.com', 'burnermail.io', 'mail.tm', 'inboxkitten.com'];

/** null = OK, otherwise the reason the address cannot be used. */
function acc_email_problem(string $email): ?string
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) return 'Please enter a valid email address.';
    $domain = strtolower(substr(strrchr($email, '@'), 1));
    if (in_array($domain, ACC_DISPOSABLE, true)) return 'Please use your real email address — temporary inboxes are not accepted.';
    if (function_exists('checkdnsrr') && !checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A')) return 'This email domain does not exist. Please check the address.';
    return null;
}

function acc_verify_required(): bool
{
    return sph_db_setting('require_verified_post') === '1';
}

/** Send (or re-send) the "confirm your email" link. Returns [ok, message]. */
function acc_send_verification(int $userId, bool $force = false): array
{
    $u = q('SELECT id, name, email, email_verified_at, verify_sent_at FROM users WHERE id = ?', [$userId])->fetch();
    if (!$u) return [false, 'Account not found.'];
    if ($u['email_verified_at']) return [true, 'Your email is already verified.'];
    if (!$force && $u['verify_sent_at'] && strtotime($u['verify_sent_at']) > time() - 60) return [false, 'We just sent a link — please wait a minute before asking again.'];
    $token = bin2hex(random_bytes(24));
    q('UPDATE users SET verify_token_hash = ?, verify_sent_at = NOW() WHERE id = ?', [hash('sha256', $token), $userId]);
    $url = SPH_SITE_URL . '/user/verify.php?u=' . $userId . '&t=' . $token;
    $first = explode(' ', trim($u['name']))[0];
    $html = sph_mail_layout('Confirm your email',
        '<p>Hi ' . htmlspecialchars($first, ENT_QUOTES) . ',</p><p>Thanks for joining ' . htmlspecialchars(SITE_NAME, ENT_QUOTES)
        . '. Please confirm that this is your email address so your reviews and forum posts show as verified.</p>',
        $url, 'Confirm my email');
    [$ok, $err] = sph_mail($u['email'], 'Confirm your email for ' . SITE_NAME, $html);
    return $ok ? [true, 'We sent a confirmation link to ' . $u['email'] . '.'] : [false, 'The confirmation email could not be sent right now. Please try again later.'];
}

/** Check a link from the email. Returns the user id on success. */
function acc_verify_token(int $userId, string $token): ?int
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) return null;
    $u = q('SELECT id, verify_token_hash, verify_sent_at, email_verified_at FROM users WHERE id = ?', [$userId])->fetch();
    if (!$u) return null;
    if ($u['email_verified_at']) return (int)$u['id'];
    if (!$u['verify_token_hash'] || !hash_equals($u['verify_token_hash'], hash('sha256', $token))) return null;
    if (strtotime((string)$u['verify_sent_at']) < time() - 7 * 86400) return null; // links last 7 days
    q('UPDATE users SET email_verified_at = NOW(), verify_token_hash = NULL WHERE id = ?', [$userId]);
    return (int)$u['id'];
}

// ------------------------------------------------------------------ Google sign-in (OAuth 2.0 / OpenID Connect)

function acc_google_enabled(): bool
{
    return sph_db_setting('google_login_on') === '1' && sph_db_setting('google_client_id') !== '' && sph_db_setting('secret_google_secret') !== '';
}

function acc_google_redirect_uri(): string
{
    return SPH_SITE_URL . '/user/google-callback.php';
}

/** URL of Google's consent screen. $next = where to go back to afterwards (same-site path). */
function acc_google_auth_url(string $next): string
{
    $state = bin2hex(random_bytes(16));
    $_SESSION['google_oauth'] = ['state' => $state, 'next' => $next, 'at' => time()];
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => sph_db_setting('google_client_id'), 'redirect_uri' => acc_google_redirect_uri(), 'response_type' => 'code',
        'scope' => 'openid email profile', 'state' => $state, 'prompt' => 'select_account', 'access_type' => 'online',
    ]);
}

/** POST helper for the token exchange. */
function acc_http_post_json(string $url, array $fields): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
    $body = curl_exec($ch);
    curl_close($ch);
    $j = $body ? json_decode($body, true) : null;
    return is_array($j) ? $j : null;
}

/** Finish Google sign-in. Returns [userId|null, next, error]. */
function acc_google_finish(string $code, string $state): array
{
    $saved = $_SESSION['google_oauth'] ?? null;
    unset($_SESSION['google_oauth']);
    $next = is_array($saved) ? (string)$saved['next'] : '/user/account.php';
    if (!$saved || !hash_equals((string)$saved['state'], $state) || time() - (int)$saved['at'] > 900) return [null, $next, 'Google sign-in expired. Please try again.'];
    $tok = acc_http_post_json('https://oauth2.googleapis.com/token', [
        'code' => $code, 'client_id' => sph_db_setting('google_client_id'), 'client_secret' => sph_db_setting('secret_google_secret'),
        'redirect_uri' => acc_google_redirect_uri(), 'grant_type' => 'authorization_code',
    ]);
    if (empty($tok['access_token'])) return [null, $next, 'Google did not accept the sign-in. Please try again.'];
    $ch = curl_init('https://openidconnect.googleapis.com/v1/userinfo');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok['access_token']]]);
    $info = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    if (empty($info['sub']) || empty($info['email'])) return [null, $next, 'Google did not share your email address.'];
    if (empty($info['email_verified'])) return [null, $next, 'Your Google email is not verified.'];

    $email = strtolower((string)$info['email']);
    $gid = (string)$info['sub'];
    $name = mb_substr(trim((string)($info['name'] ?? '')) ?: explode('@', $email)[0], 0, 100);
    $pic = preg_match('~^https://[a-z0-9.-]+\.googleusercontent\.com/~', (string)($info['picture'] ?? '')) ? (string)$info['picture'] : null;

    $u = q('SELECT id, status FROM users WHERE google_id = ?', [$gid])->fetch() ?: q('SELECT id, status FROM users WHERE email = ?', [$email])->fetch();
    if ($u) {
        if ($u['status'] !== 'active') return [null, $next, 'This account is suspended.'];
        q('UPDATE users SET google_id = ?, email_verified_at = COALESCE(email_verified_at, NOW()), avatar_url = COALESCE(avatar_url, ?) WHERE id = ?', [$gid, $pic, $u['id']]);
        return [(int)$u['id'], $next, ''];
    }
    if (registration_rate_limited(client_ip())) return [null, $next, 'Too many accounts were created from this network. Please try again later.'];
    $id = user_create_account($name, $email, bin2hex(random_bytes(24)));
    q('UPDATE users SET google_id = ?, email_verified_at = NOW(), avatar_url = ?, has_password = 0 WHERE id = ?', [$gid, $pic, $id]);
    return [$id, $next, ''];
}

// ------------------------------------------------------------------ profile + activity

function acc_socials(array $u): array
{
    $s = json_decode((string)($u['socials'] ?? ''), true);
    return is_array($s) ? array_intersect_key($s, ACC_SOCIALS) : [];
}

/** "@handle" or a URL → full https URL for the network, or null when it is not valid. */
function acc_social_url(string $key, string $value): ?string
{
    $v = trim($value);
    if ($v === '') return null;
    if (preg_match('~^https://~i', $v)) return filter_var($v, FILTER_VALIDATE_URL) ? mb_substr($v, 0, 255) : null;
    if ($key === 'discord') return null; // Discord has no profile URL — shown as text
    $handle = ltrim($v, '@');
    if (!preg_match('/^[A-Za-z0-9_.\-]{1,60}$/', $handle)) return null;
    return ACC_SOCIALS[$key][2] . $handle;
}

/** The member's reviews, discussions and comments with links to where they are. */
function acc_activity(int $userId): array
{
    require_once __DIR__ . '/reviews.php';
    $reviews = q('SELECT platform, rating, title, body, status, created_at, updated_at FROM platform_reviews WHERE user_id = ? ORDER BY COALESCE(updated_at, created_at) DESC', [$userId])->fetchAll();
    foreach ($reviews as &$r) { $r['name'] = review_platform_name($r['platform']); $r['url'] = review_platform_url($r['platform']) . '#member-reviews'; }
    unset($r);
    $threads = $comments = [];
    try {
        $threads = q("SELECT t.id, t.slug, t.title, t.status, t.comment_count, t.view_count, t.created_at, c.name AS cat_name
                      FROM forum_threads t JOIN forum_categories c ON c.id = t.category_id WHERE t.user_id = ? ORDER BY t.created_at DESC LIMIT 50", [$userId])->fetchAll();
        $comments = q("SELECT m.id, m.body, m.gif_url, m.status, m.created_at, t.id AS tid, t.slug, t.title
                       FROM forum_comments m JOIN forum_threads t ON t.id = m.thread_id WHERE m.user_id = ? ORDER BY m.id DESC LIMIT 50", [$userId])->fetchAll();
    } catch (Throwable $e) { /* forum tables not created yet */ }
    return ['reviews' => $reviews, 'threads' => $threads, 'comments' => $comments];
}

function acc_avatar(array $u, int $size = 40, string $cls = 'acc-avatar'): string
{
    $w = preg_split('/\s+/', trim((string)$u['name'])) ?: [''];
    $ini = mb_strtoupper(mb_substr($w[0], 0, 1) . (count($w) > 1 ? mb_substr(end($w), 0, 1) : ''));
    if (!empty($u['avatar_url'])) {
        return '<img class="' . $cls . '" src="' . htmlspecialchars($u['avatar_url'], ENT_QUOTES) . '" alt="" width="' . $size . '" height="' . $size . '" referrerpolicy="no-referrer" style="width:' . $size . 'px;height:' . $size . 'px;object-fit:cover">';
    }
    return '<span class="' . $cls . '" style="width:' . $size . 'px;height:' . $size . 'px">' . htmlspecialchars($ini, ENT_QUOTES) . '</span>';
}
