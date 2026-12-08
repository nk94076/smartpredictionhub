<?php
/**
 * SPH Forum (/forum): categories, discussions (threads) and comments with emojis and GIFs.
 * Only signed-in site users can post. Pages are server-rendered so search engines index every discussion.
 * Admin: admin/forum.php (moderation) and admin/forum-categories.php (categories + settings).
 */
if (!defined('SPH_APP')) { http_response_code(404); exit; }
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/site.php';
require_once __DIR__ . '/reviews.php'; // review_display_name()

const FORUM_TITLE_MIN = 8;
const FORUM_TITLE_MAX = 150;
const FORUM_BODY_MIN = 20;
const FORUM_BODY_MAX = 10000;
const FORUM_COMMENT_MAX = 3000;
const FORUM_MAX_LINKS = 8;
const FORUM_THREADS_PER_PAGE = 20;
const FORUM_COMMENTS_PER_PAGE = 40;

const FORUM_DEFAULT_CATEGORIES = [
    ['general', 'General Discussion', 'Anything about prediction markets — news, ideas and questions.', 'fa-comments'],
    ['politics', 'Politics & Elections', 'Election odds, polls and political markets.', 'fa-landmark'],
    ['sports', 'Sports', 'Sports markets, matchups and event contracts.', 'fa-futbol'],
    ['crypto', 'Crypto', 'Bitcoin, ETH and on-chain prediction markets.', 'fa-bitcoin-sign'],
    ['economics', 'Economics & Finance', 'Fed rates, inflation, jobs and company markets.', 'fa-chart-line'],
    ['platforms', 'Platforms & Reviews', 'Kalshi, Polymarket, PredictIt and the rest — your experiences.', 'fa-layer-group'],
    ['strategies', 'Strategies & Tips', 'Trading ideas, research methods and risk management.', 'fa-chess'],
    ['help', 'Help & Questions', 'New to prediction markets? Ask here.', 'fa-circle-question'],
];

function forum_setting(string $k, string $default = ''): string
{
    $v = q('SELECT v FROM cms_settings WHERE k = ?', [$k])->fetchColumn();
    return $v === false || $v === null ? $default : (string)$v;
}

function forum_categories(bool $withCounts = true): array
{
    $sql = $withCounts
        ? "SELECT c.*, (SELECT COUNT(*) FROM forum_threads t WHERE t.category_id = c.id AND t.status = 'published') AS threads,
                  (SELECT MAX(t.last_activity_at) FROM forum_threads t WHERE t.category_id = c.id AND t.status = 'published') AS last_activity
           FROM forum_categories c WHERE c.is_active = 1 ORDER BY c.sort_order, c.name"
        : 'SELECT * FROM forum_categories WHERE is_active = 1 ORDER BY sort_order, name';
    return q($sql)->fetchAll();
}

function forum_category(string $slug): ?array
{
    return q('SELECT * FROM forum_categories WHERE slug = ? AND is_active = 1', [$slug])->fetch() ?: null;
}

function forum_slugify(string $s): string
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s), '-'));
    return substr($s, 0, 80) ?: 'discussion';
}

function forum_thread_url(array $t): string
{
    return '/forum/t/' . (int)$t['id'] . '-' . $t['slug'];
}

function forum_category_url(array $c): string
{
    return '/forum/c/' . rawurlencode($c['slug']);
}

/** Threads for a list page. $sort: latest | new | top. Returns [rows, total]. */
function forum_threads(?int $catId, string $sort, int $page, int $per = FORUM_THREADS_PER_PAGE, string $search = ''): array
{
    $where = "t.status = 'published' AND c.is_active = 1";
    $p = [];
    if ($catId) { $where .= ' AND t.category_id = ?'; $p[] = $catId; }
    if ($search !== '') { $where .= ' AND (t.title LIKE ? OR t.body LIKE ?)'; $like = '%' . addcslashes($search, '%_\\') . '%'; $p[] = $like; $p[] = $like; }
    $order = ['new' => 't.created_at DESC', 'top' => 't.comment_count DESC, t.view_count DESC, t.last_activity_at DESC'][$sort] ?? 't.last_activity_at DESC';
    if ($catId) $order = 't.is_pinned DESC, ' . $order;
    $total = (int)q("SELECT COUNT(*) FROM forum_threads t JOIN forum_categories c ON c.id = t.category_id WHERE $where", $p)->fetchColumn();
    $rows = q("SELECT t.id, t.slug, t.title, t.body, t.is_pinned, t.is_locked, t.comment_count, t.view_count, t.created_at, t.last_activity_at,
                      c.slug AS cat_slug, c.name AS cat_name, c.icon AS cat_icon, u.name AS author
               FROM forum_threads t JOIN forum_categories c ON c.id = t.category_id JOIN users u ON u.id = t.user_id
               WHERE $where ORDER BY $order LIMIT " . (int)$per . ' OFFSET ' . (int)(($page - 1) * $per), $p)->fetchAll();
    return [$rows, $total];
}

function forum_thread(int $id): ?array
{
    return q("SELECT t.*, c.slug AS cat_slug, c.name AS cat_name, c.icon AS cat_icon, c.is_active AS cat_active, u.name AS author, u.created_at AS author_since
              FROM forum_threads t JOIN forum_categories c ON c.id = t.category_id JOIN users u ON u.id = t.user_id WHERE t.id = ?", [$id])->fetch() ?: null;
}

function forum_comments(int $threadId, int $page, int $per = FORUM_COMMENTS_PER_PAGE): array
{
    return q("SELECT m.*, u.name AS author FROM forum_comments m JOIN users u ON u.id = m.user_id
              WHERE m.thread_id = ? AND m.status = 'published' ORDER BY m.id ASC LIMIT " . (int)$per . ' OFFSET ' . (int)(($page - 1) * $per), [$threadId])->fetchAll();
}

/** "Rahul S." — first name and last initial only. */
function forum_author(string $name): string
{
    return review_display_name($name);
}

function forum_initials(string $name): string
{
    $w = preg_split('/\s+/', trim($name)) ?: [''];
    return mb_strtoupper(mb_substr($w[0], 0, 1) . (count($w) > 1 ? mb_substr(end($w), 0, 1) : ''));
}

function forum_ago(string $dt): string
{
    $d = time() - strtotime($dt);
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . ' min ago';
    if ($d < 86400) return floor($d / 3600) . ' h ago';
    if ($d < 86400 * 30) return floor($d / 86400) . ' d ago';
    return date('j M Y', strtotime($dt));
}

/** Clean user text: no HTML, normalised line breaks, trimmed. */
function forum_clean(string $s, int $max): string
{
    $s = str_replace(["\r\n", "\r"], "\n", strip_tags($s));
    $s = preg_replace("/[ \t]+\n/", "\n", $s);
    $s = preg_replace("/\n{3,}/", "\n\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    return mb_substr(trim($s), 0, $max);
}

function forum_link_count(string $s): int
{
    return preg_match_all('~https?://~i', $s);
}

/** Text → safe HTML: paragraphs, line breaks and clickable links (nofollow ugc). */
function forum_format(string $text): string
{
    $out = '';
    foreach (preg_split("/\n{2,}/", trim($text)) as $para) {
        $h = sph_h($para);
        $h = preg_replace_callback('~\bhttps?://[^\s<>"\']+~i', function ($m) {
            $url = rtrim(html_entity_decode($m[0], ENT_QUOTES), '.,;:!?)');
            $tail = substr(html_entity_decode($m[0], ENT_QUOTES), strlen($url));
            $label = preg_replace('~^https?://(www\.)?~i', '', $url);
            if (mb_strlen($label) > 60) $label = mb_substr($label, 0, 57) . '…';
            return '<a href="' . sph_h($url) . '" target="_blank" rel="nofollow ugc noopener">' . sph_h($label) . '</a>' . sph_h($tail);
        }, $h);
        $out .= '<p>' . nl2br($h, false) . '</p>';
    }
    return $out;
}

function forum_excerpt(string $text, int $len = 160): string
{
    $t = preg_replace_callback('~https?://(?:www\.)?([^/\s]+)\S*~i', fn($m) => $m[1], $text);
    $t = trim(preg_replace('/\s+/', ' ', $t));
    return mb_strlen($t) > $len ? mb_substr($t, 0, $len - 1) . '…' : $t;
}

/**
 * A GIF link from GIPHY or Tenor → direct image URL, or null when it is not an allowed GIF link.
 * Accepts giphy.com/gifs/name-ID share links and direct media links ("Copy image address").
 */
function forum_gif_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '') return null;
    if (preg_match('~^https://(?:www\.)?giphy\.com/(?:gifs|stickers)/(?:[a-z0-9-]*-)?([A-Za-z0-9]{6,40})/?(?:\?.*)?$~i', $url, $m)) {
        return 'https://media.giphy.com/media/' . $m[1] . '/giphy.gif';
    }
    if (preg_match('~^https://(?:media\d*|i)\.giphy\.com/(?:media/(?:v1\.[A-Za-z0-9_.=-]+/)?)?[A-Za-z0-9]{6,40}/[A-Za-z0-9_.-]+\.(?:gif|webp)(?:\?[A-Za-z0-9_=&.-]*)?$~', $url)) {
        return preg_replace('~\?.*$~', '', $url);
    }
    if (preg_match('~^https://(?:media|c|media1)\.tenor\.com/[A-Za-z0-9_-]{6,80}/[A-Za-z0-9_.-]+\.(?:gif|webp)$~', $url)) {
        return $url;
    }
    return null;
}

/** Posts in the last hour by this user (spam limit). */
function forum_recent_count(int $userId, string $table): int
{
    $t = $table === 'threads' ? 'forum_threads' : 'forum_comments';
    return (int)q("SELECT COUNT(*) FROM $t WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR", [$userId])->fetchColumn();
}

function forum_requires_approval(): bool
{
    return forum_setting('forum_require_approval') === '1';
}

/** Validate a new discussion. Returns [cleanData, error|null]. */
function forum_validate_thread(array $in): array
{
    $title = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string)($in['title'] ?? '')))), 0, FORUM_TITLE_MAX + 1);
    $body = forum_clean((string)($in['body'] ?? ''), FORUM_BODY_MAX + 1);
    $cat = q('SELECT id, slug, name FROM forum_categories WHERE slug = ? AND is_active = 1', [(string)($in['category'] ?? '')])->fetch();
    $d = ['title' => $title, 'body' => $body, 'category' => (string)($in['category'] ?? ''), 'cat' => $cat];
    if (!$cat) return [$d, 'Please choose a category.'];
    if (mb_strlen($title) < FORUM_TITLE_MIN) return [$d, 'Please write a title of at least ' . FORUM_TITLE_MIN . ' characters.'];
    if (mb_strlen($title) > FORUM_TITLE_MAX) return [$d, 'The title can be at most ' . FORUM_TITLE_MAX . ' characters.'];
    if (mb_strlen($body) < FORUM_BODY_MIN) return [$d, 'Please write at least ' . FORUM_BODY_MIN . ' characters.'];
    if (mb_strlen($body) > FORUM_BODY_MAX) return [$d, 'Your post can be at most ' . number_format(FORUM_BODY_MAX) . ' characters.'];
    if (forum_link_count($title . ' ' . $body) > FORUM_MAX_LINKS) return [$d, 'Please use at most ' . FORUM_MAX_LINKS . ' links in one post.'];
    return [$d, null];
}

function forum_create_thread(int $userId, array $d): array
{
    $status = forum_requires_approval() ? 'pending' : 'published';
    q('INSERT INTO forum_threads (category_id, user_id, title, slug, body, status, ip, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
        [$d['cat']['id'], $userId, $d['title'], forum_slugify($d['title']), $d['body'], $status, client_ip()]);
    return ['id' => (int)db()->lastInsertId(), 'slug' => forum_slugify($d['title']), 'status' => $status];
}

/** Recount comments + last activity after a comment is added, hidden or deleted. */
function forum_thread_touch(int $threadId): void
{
    q("UPDATE forum_threads t SET comment_count = (SELECT COUNT(*) FROM forum_comments m WHERE m.thread_id = t.id AND m.status = 'published'),
            last_activity_at = GREATEST(t.created_at, COALESCE((SELECT MAX(m.created_at) FROM forum_comments m WHERE m.thread_id = t.id AND m.status = 'published'), t.created_at))
       WHERE t.id = ?", [$threadId]);
}

function forum_status_label(string $s): string
{
    return ['published' => 'Published', 'pending' => 'Waiting for approval', 'hidden' => 'Hidden'][$s] ?? ucfirst($s);
}

/** Categories + a welcome discussion are created once (setting forum_v1). */
function forum_seed(): array
{
    if (q("SELECT v FROM cms_settings WHERE k = 'forum_v1'")->fetchColumn() === '1') return [];
    $i = 0;
    foreach (FORUM_DEFAULT_CATEGORIES as [$slug, $name, $desc, $icon]) {
        q('INSERT IGNORE INTO forum_categories (slug, name, description, icon, sort_order) VALUES (?, ?, ?, ?, ?)', [$slug, $name, $desc, $icon, ($i++) * 10]);
    }
    $mid = q("SELECT id FROM admin_roles WHERE name = 'Manager'")->fetchColumn();
    if ($mid) {
        foreach (['forum.moderate', 'forum.manage'] as $perm) q('INSERT IGNORE INTO admin_role_permissions (role_id, perm) VALUES (?, ?)', [$mid, $perm]);
    }
    q("INSERT INTO cms_settings (k, v) VALUES ('forum_v1', '1') ON DUPLICATE KEY UPDATE v = '1'");
    $log = ['Forum: ' . count(FORUM_DEFAULT_CATEGORIES) . ' categories created'];

    // A header edited in Admin → Header & Footer does not get index.html's new "Forum" link — add it there too.
    $hdr = function_exists('cms_setting_get') ? (string)cms_setting_get('chrome_header', '') : '';
    if ($hdr !== '' && strpos($hdr, 'href="/forum"') === false) {
        $done = 0;
        if (($nav = strpos($hdr, '<nav class="hidden xl:flex')) !== false && ($ul = strpos($hdr, '</ul>', $nav)) !== false) {
            $hdr = substr_replace($hdr, '<li><a href="/forum" class="flex items-center gap-2 h-18 text-white font-medium hover:text-primary transition">Forum</a></li>' . "\n", $ul, 0);
            $done++;
        }
        if (($aside = strpos($hdr, '<aside id="mobileMenu"')) !== false && ($end = strpos($hdr, '</nav>', $aside)) !== false) {
            $hdr = substr_replace($hdr, '<a href="/forum" class="flex items-center w-full h-14 px-4 rounded-xl text-white hover:bg-[#161233]">Forum</a>' . "\n", $end, 0);
            $done++;
        }
        if ($done) {
            cms_setting_set('chrome_header', $hdr);
            cms_publish_cache();
            $log[] = 'Forum link added to the edited header';
        } else {
            $log[] = 'Note: the header was edited in Admin — add a menu link to /forum in Admin → Header & Footer.';
        }
    }
    return $log;
}
