<?php
/**
 * Live data for the designed homepage (index.html, also when it was edited in the CMS).
 * page.php calls home_live_apply() for "/": the hero stat cards, "Top 3 Comparisons",
 * "Top Reviewed Prediction Market Platforms" and "Blogs & Guides" are rebuilt from
 * app/cache/platforms.json, app/cache/profiles.json, published user reviews and published posts.
 * Database parts are cached in app/cache/home-live.json for 10 minutes, so the page keeps
 * working (with the last data) when MySQL is down.
 */
if (!defined('SPH_APP')) { http_response_code(404); exit; }
require_once __DIR__ . '/platform-ui.php';

const HOME_LIVE_FILE = __DIR__ . '/cache/home-live.json';
const HOME_LIVE_TTL = 600;

/** Reviewed platforms (those with a review profile), joined with live platform data. */
function home_reviewed_platforms(): array
{
    $byReview = [];
    foreach (pf_public()['platforms'] ?? [] as $p) {
        if (!empty($p['review'])) $byReview[$p['review']] ??= $p;
        foreach ($p['children'] ?? [] as $c) {
            if (!empty($c['review'])) $byReview[$c['review']] ??= $c + ['slug' => $p['slug'] ?? ''];
        }
    }
    $out = [];
    foreach (profiles_all() as $slug => $prof) {
        if (!isset(REVIEW_PLATFORMS[$slug])) continue;
        $p = $byReview[$slug] ?? [];
        $out[$slug] = [
            'slug'    => $slug,
            'name'    => REVIEW_PLATFORMS[$slug][0],
            'short'   => preg_replace('/\s+(Predictions?|Prediction Markets|Predicts)$/i', '', REVIEW_PLATFORMS[$slug][0]),
            'url'     => REVIEW_PLATFORMS[$slug][1],
            'data'    => !empty($p['slug']) ? '/prediction-markets/' . $p['slug'] : '',
            'logo'    => (REVIEW_PLATFORMS[$slug][2] ?? '') ?: ($p['logo'] ?? ''),
            'score'   => (float)($prof['score'] ?? $p['score'] ?? 0),
            'tagline' => (string)($prof['tagline'] ?? ''),
            'pros'    => array_values(array_filter(array_map('strval', (array)($prof['pros'] ?? [])))),
            'vol30'   => (float)($p['vol30'] ?? 0),
            'oi'      => (float)($p['oi'] ?? 0),
            'geos'    => (array)($p['geos'] ?? []),
        ];
    }
    return $out;
}

/** Database part (user reviews, posts), cached. */
function home_live_db(): array
{
    $cached = is_file(HOME_LIVE_FILE) ? json_decode((string)@file_get_contents(HOME_LIVE_FILE), true) : null;
    if (is_array($cached) && ($cached['t'] ?? 0) > time() - HOME_LIVE_TTL) return $cached;
    try {
        require_once __DIR__ . '/db.php';
        require_once __DIR__ . '/blog.php';
        $stats = [];
        foreach (q("SELECT platform, AVG(rating) a, COUNT(*) c FROM platform_reviews WHERE status = 'published' GROUP BY platform")->fetchAll() as $r) {
            $stats[$r['platform']] = [round((float)$r['a'], 1), (int)$r['c']];
        }
        $quotes = [];
        $rows = q("SELECT r.platform, r.rating, r.title, r.body, u.name, u.avatar_url FROM platform_reviews r JOIN users u ON u.id = r.user_id
                   WHERE r.status = 'published' AND CHAR_LENGTH(r.body) >= 20 ORDER BY r.rating DESC, COALESCE(r.published_at, r.created_at) DESC")->fetchAll();
        foreach ($rows as $r) {
            if (isset($quotes[$r['platform']])) continue;
            $body = trim(preg_replace('/\s+/', ' ', (string)$r['body']));
            $quotes[$r['platform']] = [
                'text'   => mb_strlen($body) > 150 ? rtrim(mb_substr($body, 0, 149)) . '…' : $body,
                'name'   => review_display_name((string)$r['name']),
                'avatar' => preg_match('~^https://~', (string)$r['avatar_url']) ? $r['avatar_url'] : '',
                'rating' => (int)$r['rating'],
            ];
        }
        $posts = [];
        foreach (['blog', 'news'] as $type) {
            [$list] = blog_list($type, null, '', 1, 3);
            foreach ($list as $p) {
                $posts[] = [
                    'title' => $p['title'], 'url' => blog_url($p), 'summary' => blog_summary($p, 120),
                    'label' => $p['cat_name'] ?: ($type === 'news' ? 'News' : 'Guide'),
                    'image' => (string)$p['cover_image'], 'alt' => (string)($p['cover_alt'] ?: $p['title']),
                    'date'  => (string)$p['published_at'],
                ];
            }
        }
        usort($posts, fn($a, $b) => strcmp($b['date'], $a['date']));
        $data = ['t' => time(), 'stats' => $stats, 'quotes' => $quotes, 'posts' => array_slice($posts, 0, 3)];
        @file_put_contents(HOME_LIVE_FILE, json_encode($data), LOCK_EX);
        return $data;
    } catch (Throwable $e) {
        return is_array($cached) ? $cached : ['stats' => [], 'quotes' => [], 'posts' => []];
    }
}

/** Replaces the element that starts at the first match of $startRe (and its matching closing tag) with $new. */
function home_replace_block(string $html, string $startRe, string $tag, string $new): string
{
    if (!preg_match($startRe, $html, $m, PREG_OFFSET_CAPTURE)) return $html;
    $start = $m[0][1];
    $pos = $start + strlen($m[0][0]);
    $depth = 1;
    while ($depth > 0 && preg_match('~<(/?)' . $tag . '\b[^>]*>~i', $html, $t, PREG_OFFSET_CAPTURE, $pos)) {
        $depth += $t[1][0] === '/' ? -1 : 1;
        $pos = $t[0][1] + strlen($t[0][0]);
    }
    if ($depth !== 0) return $html;
    return substr($html, 0, $start) . $new . substr($html, $pos);
}

function home_logo(array $p, string $cls): string
{
    $name = sph_h($p['short']);
    if ($p['logo'] === '') return '<span class="home-logo-ph ' . $cls . '" aria-hidden="true">' . sph_h(pfu_initials($p['short'])) . '</span>';
    return '<img src="' . sph_h($p['logo']) . '" alt="' . $name . ' logo" class="' . $cls . '" loading="lazy" referrerpolicy="no-referrer">';
}

function home_stars(float $avg): string
{
    $full = (int)round($avg);
    return str_repeat('★', $full) . '<span style="opacity:.3">' . str_repeat('★', 5 - $full) . '</span>';
}

function home_hero_cards(array $all, int $reviewed): string
{
    $vol = $prev = 0.0;
    foreach ($all as $p) {
        $v = (float)($p['vol30'] ?? 0);
        $vol += $v;
        $ch = (float)($p['ch30d'] ?? 0);
        $prev += $ch > -100 ? $v / (1 + $ch / 100) : $v;
    }
    $chg = $prev > 0 ? ($vol / $prev - 1) * 100 : 0;
    $up = $chg >= 0;
    $badge = $up ? 'bg-emerald-500/15 text-emerald-400' : 'bg-rose-500/15 text-rose-400';
    $tracked = count($all);
    return '<div id="heroFloatingCards">
    <div class="hero-floating-card absolute left-[-30px] top-14 w-[290px] rounded-3xl border border-white/10 bg-[#17142F]/80 backdrop-blur-2xl p-6 shadow-[0_30px_80px_rgba(0,0,0,.45)] z-40">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-primary to-secondary flex items-center justify-center"><i class="fa-solid fa-chart-line text-white text-2xl"></i></div>
            <div><span class="text-[#AAA4CC] text-sm">Volume Tracked</span>
                <h3 class="text-white text-4xl font-black mt-1">' . sph_h(pf_money($vol)) . '</h3></div>
        </div>
        <div class="h-px bg-white/10 my-5"></div>
        <div class="flex justify-between items-center">
            <span class="text-[#C4BFDF] text-sm">Last 30 days</span>
            <span class="inline-flex items-center gap-2 rounded-full ' . $badge . ' px-3 py-2 text-xs font-semibold"><i class="fa-solid fa-arrow-trend-' . ($up ? 'up' : 'down') . '"></i>' . ($up ? '+' : '') . number_format($chg, 1) . '%</span>
        </div>
    </div>
    <div class="hero-floating-card hero-delay absolute right-[-20px] bottom-20 w-[280px] rounded-3xl border border-white/10 bg-[#17142F]/80 backdrop-blur-2xl p-6 shadow-[0_30px_80px_rgba(0,0,0,.45)] z-40">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-[#F59E08] to-[#FB923C] flex items-center justify-center"><i class="fa-solid fa-building-columns text-white text-2xl"></i></div>
            <div><span class="text-[#AAA4CC] text-sm">Platforms Reviewed</span>
                <h3 class="text-white text-4xl font-black mt-1">' . $reviewed . '</h3></div>
        </div>
        <div class="h-px bg-white/10 my-5"></div>
        <div class="flex justify-between items-center">
            <span class="text-[#C4BFDF] text-sm">' . number_format($tracked) . ' platforms tracked</span>
            <a href="/prediction-markets" class="rounded-full bg-primary/20 text-primary text-xs font-semibold px-3 py-2">Live data</a>
        </div>
    </div>
</div>';
}

function home_comparisons(array $plats, array $db): string
{
    $pool = array_values(array_filter($plats, fn($p) => $p['vol30'] > 0));
    usort($pool, fn($a, $b) => $b['vol30'] <=> $a['vol30']);
    if (count($pool) < 3) {
        $rest = array_values(array_filter($plats, fn($p) => $p['vol30'] <= 0));
        usort($rest, fn($a, $b) => $b['score'] <=> $a['score']);
        $pool = array_merge($pool, $rest);
    }
    $pool = array_slice($pool, 0, 3);
    if (count($pool) < 2) return '';
    $pairs = count($pool) === 3 ? [[0, 1], [0, 2], [1, 2]] : [[0, 1]];
    $cards = '';
    foreach ($pairs as [$i, $j]) {
        $a = $pool[$i]; $b = $pool[$j];
        $ua = $db['stats'][$a['slug']] ?? null; $ub = $db['stats'][$b['slug']] ?? null;
        $brand = fn($p) => '<a class="hc-brand" href="' . sph_h($p['url']) . '">' . home_logo($p, 'hc-logo') . '<strong>' . sph_h($p['short']) . '</strong></a>';
        // one row: left value | label | right value; the better value is highlighted
        $row = function (string $label, ?float $x, ?float $y, string $sx, string $sy): string {
            $wa = $x !== null && ($y === null || $x > $y) ? ' win' : '';
            $wb = $y !== null && ($x === null || $y > $x) ? ' win' : '';
            return '<span class="hc-val' . $wa . '">' . $sx . '</span><span class="hc-lbl">' . $label . '</span><span class="hc-val' . $wb . '">' . $sy . '</span>';
        };
        $va = $a['vol30'] > 0 ? $a['vol30'] : null; $vb = $b['vol30'] > 0 ? $b['vol30'] : null;
        $share = ($va || $vb) ? round(100 * (float)$va / ((float)$va + (float)$vb)) : null;
        $rate = fn($u) => $u ? '★ ' . number_format($u[0], 1) . ' <small>(' . $u[1] . ')</small>' : '<small class="hc-none">No reviews</small>';
        $cards .= '<article class="content-card comparison-card hc-card">
            <div class="hc-grid">
                ' . $brand($a) . '<span class="hc-vs">VS</span>' . $brand($b)
            . $row('30-day volume', $va, $vb, sph_h(pf_money($va)), sph_h(pf_money($vb)))
            . ($share !== null ? '<div class="hc-bar" title="Share of combined 30-day volume"><i style="width:' . max(3, min(97, $share)) . '%"></i><b>' . ($share >= 100 && $vb ? '&gt;99' : $share) . '%</b><b>' . ($share >= 100 && $vb ? '&lt;1' : 100 - $share) . '%</b></div>' : '')
            . $row('Our score', $a['score'] ?: null, $b['score'] ?: null, $a['score'] ? number_format($a['score'], 1) . '<small>/10</small>' : '—', $b['score'] ? number_format($b['score'], 1) . '<small>/10</small>' : '—')
            . $row('User rating', $ua ? $ua[0] : null, $ub ? $ub[0] : null, $rate($ua), $rate($ub))
            . '<a class="hc-link" href="' . sph_h($a['url']) . '">Read review</a><span></span><a class="hc-link" href="' . sph_h($b['url']) . '">Read review</a>
            </div>
        </article>';
    }
    return '<section class="content-section comparison-section">
            <div class="content-heading"><h2>Top ' . count($pairs) . ' Comparisons</h2><a href="/prediction-markets">View More →</a></div>
            <div class="content-cards comparison-cards">' . $cards . '</div>
        </section>';
}

function home_review_card(array $p, array $db): string
{
    $u = $db['stats'][$p['slug']] ?? null;
    $q = $db['quotes'][$p['slug']] ?? null;
    $pros = '';
    foreach (array_slice($p['pros'], 0, 3) as $pro) {
        $pro = mb_strlen($pro) > 60 ? rtrim(mb_substr($pro, 0, 59)) . '…' : $pro;
        $pros .= '<li><i class="fa-solid fa-circle-check"></i><span>' . sph_h($pro) . '</span></li>';
    }
    $sub = $u ? 'Our score · users rate it ★ ' . number_format($u[0], 1) . ' (' . $u[1] . ' review' . ($u[1] === 1 ? '' : 's') . ')' : 'Our score · no user reviews yet';
    if ($q) {
        $avatar = $q['avatar'] ?: 'https://ui-avatars.com/api/?name=' . rawurlencode($q['name']) . '&background=F3EEFF&color=4F46E5';
        $float = '<div class="review-float-card"><p>' . sph_h($q['text']) . '</p>
                <div class="review-float-meta"><div class="review-user">
                    <img class="review-avatar" src="' . sph_h($avatar) . '" alt="' . sph_h($q['name']) . '" referrerpolicy="no-referrer">
                    <div><strong>' . sph_h($q['name']) . '</strong><span>' . sph_h($p['short']) . ' user</span></div></div>
                <div class="review-stars">' . home_stars($q['rating']) . '</div></div></div>';
    } else {
        $float = '<div class="review-float-card"><p>Used ' . sph_h($p['short']) . '? Share your experience to help other traders.</p>
                <div class="review-float-meta"><a class="card-link" href="' . sph_h($p['url']) . '#member-reviews">Write the first review →</a></div></div>';
    }
    return '<article class="content-card">
            <div class="review-title"><h3 class="hr-name">' . home_logo($p, 'hr-logo') . sph_h($p['short']) . '</h3><b>' . ($p['score'] ? number_format($p['score'], 1) : '—') . '<small>/10</small></b></div>
            <small>' . sph_h($sub) . '</small>
            <p>' . sph_h($p['tagline']) . '</p>
            <ul class="platform-benefits">' . $pros . '</ul>
            <a href="' . sph_h($p['url']) . '" class="card-link">Read Review →</a>
            ' . $float . '
        </article>';
}

function home_top_reviewed(array $plats, array $db): string
{
    $list = array_values($plats);
    usort($list, fn($a, $b) => [$b['score'], $b['vol30']] <=> [$a['score'], $a['vol30']]);
    $list = array_slice($list, 0, 3);
    if (!$list) return '';
    $desk = $slides = '';
    foreach ($list as $p) {
        $card = home_review_card($p, $db);
        $desk .= $card;
        $slides .= '<div class="swiper-slide">' . $card . '</div>';
    }
    return '<section class="content-section reviewed-platforms-section">
    <div class="content-heading"><h2>Top Reviewed Prediction Market Platforms</h2><a href="/reviews">View More →</a></div>
    <div class="content-cards reviewed-platforms-desktop">' . $desk . '</div>
    <div class="swiper reviewedPlatformsSwiper"><div class="swiper-wrapper">' . $slides . '</div><div class="swiper-pagination"></div></div>
</section>';
}

function home_blog(array $db): string
{
    $posts = $db['posts'] ?? [];
    if (!$posts) return '';
    $imgs = ['photo-1611974789855-9c2a0a7236a3', 'photo-1551288049-bebda4e38f71', 'photo-1460925895917-afdab827c52f'];
    $cards = '';
    foreach ($posts as $i => $p) {
        $img = $p['image'] ?: 'https://images.unsplash.com/' . $imgs[$i % 3] . '?auto=format&fit=crop&w=900&q=80';
        $cards .= '<article class="content-card blog-card">
                    <div class="blog-thumb"><img src="' . sph_h($img) . '" alt="' . sph_h($p['alt']) . '" loading="lazy"></div>
                    <div class="blog-card-body"><span class="label">' . sph_h(mb_strtoupper($p['label'])) . '</span>
                        <h3>' . sph_h($p['title']) . '</h3>
                        <p>' . sph_h($p['summary']) . '</p><a href="' . sph_h($p['url']) . '">Read More →</a>
                    </div>
                </article>';
    }
    return '<section class="content-section blog-section">
            <div class="content-heading"><h2>Blogs &amp; Guides</h2><a href="/blog">View More →</a></div>
            <div class="content-cards blog-cards">' . $cards . '</div>
        </section>';
}

function home_live_css(): string
{
    return '<style id="home-live-css">
.hc-card{padding:20px !important;min-height:0 !important}
.hc-grid{width:100%;display:grid;grid-template-columns:1fr auto 1fr;align-items:center;column-gap:10px;row-gap:12px;text-align:center}
.hc-brand{display:flex;flex-direction:column;align-items:center;gap:8px;color:#0F172A;text-decoration:none;min-width:0}
.hc-brand strong{font-size:15px;font-weight:700;line-height:1.2;overflow-wrap:anywhere}
.hc-brand:hover strong{color:#4F46E5}
.hc-logo{width:48px;height:48px;border-radius:14px;object-fit:cover;background:#fff;box-shadow:0 0 0 1px #E7E3F2,0 6px 16px rgba(41,33,75,.08)}
span.hc-logo{display:inline-flex;align-items:center;justify-content:center;background:#EEE9FF;color:#5B3FD9;font-weight:800;font-size:15px}
.hc-vs{width:34px;height:34px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;background:#EEEAFE;color:#4F46E5;font-size:10px;font-weight:800;letter-spacing:.04em;align-self:start;margin-top:7px}
.hc-val{font-size:15px;font-weight:700;color:#1F1B3A;padding:7px 4px;border-radius:10px;background:#F7F6FC;white-space:nowrap}
.hc-val small{font-weight:500;color:#8A86A6;font-size:11px}
.hc-val.win{background:#ECFDF5;color:#047857}
.hc-val .hc-none{font-size:12px}
.hc-lbl{font-size:10px;color:#8A86A6;text-transform:uppercase;letter-spacing:.06em;white-space:nowrap}
.hc-bar{grid-column:1/-1;position:relative;height:18px;border-radius:999px;background:#F59E08;overflow:hidden;display:flex;justify-content:space-between;align-items:center;padding:0 8px;margin-top:-4px}
.hc-bar i{position:absolute;left:0;top:0;bottom:0;background:#6D4AFF}
.hc-bar b{position:relative;font-size:10px;font-weight:700;color:#fff}
.hc-link{font-size:12px;font-weight:600;color:#6D4AFF;padding-top:4px;border-top:1px solid #F1EFF8}
.hc-grid>span:empty{border-top:1px solid #F1EFF8;align-self:stretch}
.hr-name{display:flex;align-items:center;gap:10px}
.hr-logo{width:34px;height:34px;border-radius:10px;object-fit:cover;flex:none;box-shadow:0 0 0 1px #E7E3F2}
span.hr-logo{display:inline-flex;align-items:center;justify-content:center;background:#EEE9FF;color:#5B3FD9;font-weight:800;font-size:12px}
.home-logo-ph{display:inline-flex;align-items:center;justify-content:center;border-radius:8px;background:#EEE9FF;color:#5B3FD9;font-weight:800;font-size:11px}
</style>';
}

/** Rebuild the live parts of the homepage HTML. */
function home_live_apply(string $html): string
{
    try {
        $plats = home_reviewed_platforms();
        $db = home_live_db();
        $all = pf_public()['platforms'] ?? [];
        if ($all) $html = home_replace_block($html, '~<div\b[^>]*\bid="heroFloatingCards"[^>]*>~i', 'div', home_hero_cards($all, count($plats)));
        if ($plats) {
            if ($s = home_comparisons($plats, $db)) $html = home_replace_block($html, '~<section\b[^>]*\bcomparison-section\b[^>]*>~i', 'section', $s);
            if ($s = home_top_reviewed($plats, $db)) $html = home_replace_block($html, '~<section\b[^>]*\breviewed-platforms-section\b[^>]*>~i', 'section', $s);
        }
        if ($s = home_blog($db)) $html = home_replace_block($html, '~<section\b[^>]*\bblog-section\b[^>]*>~i', 'section', $s);
        $pos = stripos($html, '</head>');
        if ($pos !== false) $html = substr($html, 0, $pos) . home_live_css() . "\n" . substr($html, $pos);
    } catch (Throwable $e) {
        // keep the designed page as it is
    }
    return $html;
}
