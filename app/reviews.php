<?php
/**
 * User reviews of platforms (Kalshi, Polymarket …).
 * Only signed-in site users can write them: one review per user per platform, which they can edit or delete.
 * Admins see who wrote what and can edit, approve, revoke (hide) or delete reviews (admin/reviews.php).
 *
 * Status: published = visible on the review page, pending = waiting for an admin (when approval is switched on,
 * or after the author edits a revoked review), revoked = hidden by an admin (the author sees the reason).
 */
if (!defined('SPH_APP')) { http_response_code(404); exit; }

/** slug => [name, review page path, logo] — the review pages that exist under /reviews. */
const REVIEW_PLATFORMS = [
    'kalshi'      => ['Kalshi', '/reviews/kalshi-reviews', '/assets/img/logos/kalshi.png'],
    'polymarket'  => ['Polymarket', '/reviews/polymarket-reviews', '/assets/img/logos/polymarket.png'],
    'robinhood'   => ['Robinhood Prediction Markets', '/reviews/robinhood-prediction-markets-reviews', '/assets/img/logos/robinhood.png'],
    'predictit'   => ['PredictIt', '/reviews/predictit-reviews', '/assets/img/logos/predictit.png'],
    'crypto-com'  => ['Crypto.com Predictions', '/reviews/crypto-predictions-reviews', '/assets/img/logos/crypto-com.png'],
    'draftkings'  => ['DraftKings Predictions', '/reviews/draftkings-predictions-reviews', '/assets/img/logos/draftkings.png'],
    'fanduel'     => ['FanDuel Predicts', '/reviews/fanduel-predicts-reviews', '/assets/img/logos/fanduel.png'],
    'prophetx'    => ['ProphetX', '/reviews/prophetx-reviews', '/assets/img/logos/prophetx.png'],
    'novig'       => ['Novig', '/reviews/novig-reviews', '/assets/img/logos/novig.png'],
    'limitless'   => ['Limitless', '/reviews/limitless-reviews', '/assets/img/logos/limitless.png'],
];

/** Extra page paths that show an existing platform (duplicate designed pages). */
const REVIEW_PAGE_ALIASES = [
    '/reviews/kalshi' => 'kalshi',
    '/reviews/platform-review-prophetx' => 'prophetx',
    '/reviews/platform-review-robinhood-prediction-markets' => 'robinhood',
];

const REVIEW_TITLE_MAX = 120;
const REVIEW_BODY_MIN = 20;
const REVIEW_BODY_MAX = 800;

function review_platform_name(string $slug): string
{
    return REVIEW_PLATFORMS[$slug][0] ?? $slug;
}

function review_platform_url(string $slug): string
{
    return REVIEW_PLATFORMS[$slug][1] ?? '/platform';
}

/** Platform slug for a page path like /reviews/polymarket-reviews, or null. */
function review_platform_for_path(string $path): ?string
{
    $path = rtrim($path, '/') ?: '/';
    if (isset(REVIEW_PAGE_ALIASES[$path])) return REVIEW_PAGE_ALIASES[$path];
    foreach (REVIEW_PLATFORMS as $slug => $p) {
        if ($p[1] === $path) return $slug;
    }
    return null;
}

function reviews_require_approval(): bool
{
    return q("SELECT v FROM cms_settings WHERE k = 'reviews_require_approval'")->fetchColumn() === '1';
}

/** ['avg' => 4.3, 'count' => 12, 'dist' => [5 => n, …, 1 => n]] for published reviews of a platform. */
function review_stats(string $slug): array
{
    $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    foreach (q("SELECT rating, COUNT(*) c FROM platform_reviews WHERE platform = ? AND status = 'published' GROUP BY rating", [$slug])->fetchAll() as $r) {
        $dist[(int)$r['rating']] = (int)$r['c'];
    }
    $count = array_sum($dist);
    $sum = 0;
    foreach ($dist as $star => $n) $sum += $star * $n;
    return ['avg' => $count ? round($sum / $count, 1) : 0, 'count' => $count, 'dist' => $dist];
}

/** Public name: "Rahul S." (first name + last initial) — emails are never shown. */
function review_display_name(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = $parts[0] ?? 'Reader';
    $last = count($parts) > 1 ? mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : '';
    return trim(mb_convert_case($first, MB_CASE_TITLE) . ' ' . $last);
}

/**
 * Validate a review submitted by a user. Returns [cleanData, errorMessage|null].
 */
function review_validate(array $in): array
{
    $slug = (string)($in['platform'] ?? '');
    $rating = (int)($in['rating'] ?? 0);
    $title = trim(preg_replace('/\s+/', ' ', strip_tags((string)($in['title'] ?? ''))));
    $body = trim(preg_replace("/[ \t]+/", ' ', str_replace("\r", '', strip_tags((string)($in['body'] ?? '')))));
    $body = preg_replace("/\n{3,}/", "\n\n", $body);
    $clean = ['platform' => $slug, 'rating' => $rating, 'title' => $title, 'body' => $body];

    if (!isset(REVIEW_PLATFORMS[$slug])) return [$clean, 'Please choose a platform.'];
    if ($rating < 1 || $rating > 5) return [$clean, 'Please choose a rating from 1 to 5 stars.'];
    if (mb_strlen($title) > REVIEW_TITLE_MAX) return [$clean, 'The title can be at most ' . REVIEW_TITLE_MAX . ' characters.'];
    if (mb_strlen($body) < REVIEW_BODY_MIN) return [$clean, 'Please write at least ' . REVIEW_BODY_MIN . ' characters about your experience.'];
    if (mb_strlen($body) > REVIEW_BODY_MAX) return [$clean, 'Your review can be at most ' . REVIEW_BODY_MAX . ' characters.'];
    return [$clean, null];
}

/**
 * Create or update the signed-in user's review for a platform (one per user per platform).
 * Returns ['status' => …, 'created' => bool].
 */
function review_save_for_user(int $userId, array $data): array
{
    $existing = q('SELECT id, status FROM platform_reviews WHERE user_id = ? AND platform = ?', [$userId, $data['platform']])->fetch();
    $needsCheck = reviews_require_approval() || ($existing && $existing['status'] !== 'published');
    $status = $needsCheck ? 'pending' : 'published';
    $ip = function_exists('client_ip') ? client_ip() : ($_SERVER['REMOTE_ADDR'] ?? null);

    if ($existing) {
        q('UPDATE platform_reviews SET rating = ?, title = ?, body = ?, status = ?, revoke_reason = NULL, edited_by_admin = NULL, ip = ?, updated_at = NOW(),
                  published_at = IF(? = \'published\', COALESCE(published_at, NOW()), published_at)
           WHERE id = ?', [$data['rating'], $data['title'] ?: null, $data['body'], $status, $ip, $status, $existing['id']]);
        return ['status' => $status, 'created' => false];
    }
    q('INSERT INTO platform_reviews (user_id, platform, rating, title, body, status, ip, published_at) VALUES (?, ?, ?, ?, ?, ?, ?, IF(? = \'published\', NOW(), NULL))',
        [$userId, $data['platform'], $data['rating'], $data['title'] ?: null, $data['body'], $status, $ip, $status]);
    return ['status' => $status, 'created' => true];
}

function review_status_label(string $status): string
{
    return ['published' => 'Published', 'pending' => 'Waiting for approval', 'revoked' => 'Revoked'][$status] ?? ucfirst($status);
}
