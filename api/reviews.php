<?php
/**
 * /api/reviews.php — user reviews shown on the platform review pages (used by /assets/reviews.js).
 *
 *   GET  ?platform=<slug>          published reviews + rating stats + the signed-in user's own review
 *   POST action=save    platform, rating (1–5), title, body, csrf    (signed-in users only)
 *   POST action=delete  platform, csrf                                (signed-in users only, own review)
 */
require_once __DIR__ . '/../user/includes/user_auth.php';
require_once __DIR__ . '/../app/reviews.php';
require_once __DIR__ . '/../app/accounts.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

function reviews_json(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

user_session_start();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$user) reviews_json(['ok' => false, 'error' => 'Please sign in to write a review.', 'login' => true], 401);
    if (!empty($user['impersonated_by'])) reviews_json(['ok' => false, 'error' => 'Admins viewing an account cannot post reviews for the user.'], 403);
    if (!csrf_check()) reviews_json(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.'], 419);

    $action = (string)($_POST['action'] ?? 'save');
    if ($action === 'save' && empty($user['email_verified_at']) && acc_verify_required()) {
        reviews_json(['ok' => false, 'error' => 'Please confirm your email first — we sent a link to ' . $user['email'] . '. You can send it again from your dashboard.'], 403);
    }
    if ($action === 'delete') {
        $slug = (string)($_POST['platform'] ?? '');
        q('DELETE FROM platform_reviews WHERE user_id = ? AND platform = ?', [$user['id'], $slug]);
        reviews_json(['ok' => true, 'message' => 'Your review was deleted.']);
    }

    // simple flood guard: max 10 saves per user per hour
    $recent = (int)q('SELECT COUNT(*) FROM platform_reviews WHERE user_id = ? AND COALESCE(updated_at, created_at) > NOW() - INTERVAL 1 HOUR', [$user['id']])->fetchColumn();
    if ($recent >= 10) reviews_json(['ok' => false, 'error' => 'Too many reviews in a short time. Please try again later.'], 429);

    [$data, $err] = review_validate($_POST);
    if ($err) reviews_json(['ok' => false, 'error' => $err], 422);
    $res = review_save_for_user((int)$user['id'], $data);
    $msg = $res['status'] === 'published'
        ? ($res['created'] ? 'Thanks! Your review is now live.' : 'Your review was updated.')
        : 'Thanks! Your review will appear after a quick check by our team.';
    reviews_json(['ok' => true, 'status' => $res['status'], 'message' => $msg]);
}

$slug = (string)($_GET['platform'] ?? '');
if (!isset(REVIEW_PLATFORMS[$slug])) reviews_json(['ok' => false, 'error' => 'Unknown platform.'], 404);

$rows = q("SELECT r.id, r.rating, r.title, r.body, r.published_at, r.updated_at, u.name
           FROM platform_reviews r JOIN users u ON u.id = r.user_id
           WHERE r.platform = ? AND r.status = 'published' AND u.status = 'active'
           ORDER BY r.published_at DESC LIMIT 30", [$slug])->fetchAll();
$reviews = array_map(function ($r) {
    $name = review_display_name($r['name']);
    return [
        'id' => (int)$r['id'],
        'name' => $name,
        'rating' => (int)$r['rating'],
        'title' => (string)$r['title'],
        'body' => (string)$r['body'],
        'date' => $r['published_at'] ? date('F j, Y', strtotime($r['published_at'])) : '',
    ];
}, $rows);

$me = ['signed_in' => (bool)$user, 'review' => null];
if ($user) {
    $me['name'] = review_display_name($user['name']);
    $me['admin_view'] = !empty($user['impersonated_by']);
    $mine = q('SELECT rating, title, body, status, revoke_reason FROM platform_reviews WHERE user_id = ? AND platform = ?', [$user['id'], $slug])->fetch();
    if ($mine) $me['review'] = ['rating' => (int)$mine['rating'], 'title' => (string)$mine['title'], 'body' => $mine['body'],
        'status' => $mine['status'], 'status_label' => review_status_label($mine['status']), 'revoke_reason' => (string)$mine['revoke_reason']];
}

$back = review_platform_url($slug) . '#write-review';
reviews_json([
    'ok' => true,
    'platform' => ['slug' => $slug, 'name' => review_platform_name($slug)],
    'stats' => review_stats($slug),
    'reviews' => $reviews,
    'me' => $me,
    'csrf' => csrf_token(),
    'require_approval' => reviews_require_approval(),
    'login_url' => USER_PATH . '/login.php?next=' . rawurlencode($back),
    'register_url' => USER_PATH . '/register.php?next=' . rawurlencode($back),
    'dashboard_url' => USER_PATH . '/reviews.php',
]);
