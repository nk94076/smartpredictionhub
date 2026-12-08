<?php
/**
 * /reviews (all platform reviews) and /reviews/<platform>-reviews (one review), included by page.php.
 * Content: app/cache/profiles.json (Admin → Platforms → Review content). Live numbers: app/cache/platforms.json.
 * Member reviews load in the browser from /api/reviews.php (assets/review-page.js). No database needed here.
 */
if (!defined('SPH_APP')) { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/platform-ui.php';

$h = 'sph_h';
$site = sph_setting('site_name', 'Smart Prediction Hub');
$byReview = [];
foreach (pf_public()['platforms'] ?? [] as $i => $row) if (!empty($row['review'])) $byReview[$row['review']] = $row + ['rank' => $i + 1];
$assetV = fn($f) => @filemtime(dirname(__DIR__, 2) . '/assets/' . $f);
$extraHead = '<link rel="stylesheet" href="/assets/platform-page.css?v=' . $assetV('platform-page.css') . '">'
    . '<link rel="stylesheet" href="/assets/review-page.css?v=' . $assetV('review-page.css') . '">';

// one card's data for any review slug
$info = function (string $slug) use ($byReview) {
    $prof = profile_get($slug) ?? [];
    $row = $byReview[$slug] ?? null;
    return [
        'slug' => $slug, 'name' => review_platform_name($slug), 'url' => review_platform_url($slug), 'prof' => $prof, 'row' => $row,
        'score' => $row['score'] ?? ($prof['score'] ?? null), 'stars' => (float)($row['stars'] ?? 0), 'reviews' => (int)($row['reviews'] ?? 0),
        'logoRow' => $row ?? ['review' => $slug, 'logo' => REVIEW_PLATFORMS[$slug][2] ?? ''],
    ];
};

// ------------------------------------------------------------------ hub: /reviews
if ($path === '/reviews') {
    $cards = array_map($info, array_keys(REVIEW_PLATFORMS));
    usort($cards, fn($a, $b) => $b['reviews'] <=> $a['reviews'] ?: ($b['score'] ?? 0) <=> ($a['score'] ?? 0));
    $totalReviews = array_sum(array_column($cards, 'reviews'));
    $pageTitle = 'Prediction Market Reviews ' . date('Y') . ': Kalshi, Polymarket, Robinhood & More | ' . $site;
    $pageDescription = 'Honest reviews of ' . count($cards) . ' prediction market platforms — fees, regulation, deposits, markets and real member ratings. Compare Kalshi, Polymarket, Robinhood, PredictIt and more.';
    $canonical = SPH_SITE_URL . '/reviews';
    $extraScripts = '<script src="/assets/review-page.js?v=' . $assetV('review-page.js') . '" defer></script>';
    require dirname(__DIR__, 2) . '/includes/layout-top.php';
    ?>
<section class="rv-hero rv-hub-hero">
    <div class="mk-wrap">
        <div class="mk-crumbs"><a href="/">Home</a> / Reviews</div>
        <span class="rv-kicker"><i class="fa-solid fa-star"></i> Platform reviews</span>
        <h1>Prediction market <span>reviews</span></h1>
        <p>We test every platform on regulation, fees, markets, deposits and payouts — and members add their own ratings. Pick a platform to read the full review.</p>
        <div class="rv-hub-stats">
            <div><strong><?= count($cards) ?></strong><span>platforms reviewed</span></div>
            <div><strong><?= number_format($totalReviews) ?></strong><span>member reviews</span></div>
            <div><strong>5</strong><span>things we score</span></div>
        </div>
    </div>
</section>
<main class="mk-page rv-page">
    <div class="mk-wrap">
        <div class="rv-hub-bar">
            <h2>All reviews</h2>
            <div class="pp-seg" id="rv-sort" role="tablist" aria-label="Sort reviews">
                <button type="button" data-sort="reviews" class="on">Most reviewed</button>
                <button type="button" data-sort="stars">Top rated</button>
                <button type="button" data-sort="score">SPH score</button>
            </div>
        </div>
        <div class="rv-grid" id="rv-grid">
            <?php foreach ($cards as $i => $c): $pr = $c['prof']; ?>
            <article class="rv-card" data-reviews="<?= $c['reviews'] ?>" data-stars="<?= $c['stars'] ?>" data-score="<?= (float)$c['score'] ?>">
                <a class="rv-card-link" href="<?= $h($c['url']) ?>" aria-label="Read the <?= $h($c['name']) ?> review"></a>
                <div class="rv-card-top">
                    <?= pfu_logo($c['logoRow'], $c['name'], 54, 'pfu-logo') ?>
                    <div class="rv-card-id">
                        <h3><?= $h($c['name']) ?></h3>
                        <p><?= $h($pr['tagline'] ?? '') ?></p>
                    </div>
                    <?php if ($c['score'] !== null): ?><div class="rv-badge" title="SPH score"><strong><?= number_format((float)$c['score'], 1) ?></strong><small>/10</small></div><?php endif; ?>
                </div>
                <div class="rv-card-rating">
                    <span class="pp-stars"><?= pfu_stars($c['stars']) ?></span>
                    <span><?= $c['reviews'] ? '<b>' . number_format($c['stars'], 1) . '</b> · ' . $c['reviews'] . ' member review' . ($c['reviews'] === 1 ? '' : 's') : 'No member reviews yet' ?></span>
                </div>
                <ul class="rv-card-meta">
                    <?php if (!empty($pr['coverage'])): ?><li><i class="fa-solid fa-layer-group"></i> <?= $h($pr['coverage']) ?></li><?php endif; ?>
                    <?php if (!empty($c['row']['vol30'])): ?><li><i class="fa-solid fa-chart-column"></i> <?= pf_money((float)$c['row']['vol30']) ?> traded in 30 days</li><?php endif; ?>
                </ul>
                <div class="rv-card-foot">
                    <?php if (!empty($pr['access'])): ?><span class="rv-access"><?= $h($pr['access']) ?></span><?php endif; ?>
                    <span class="rv-read">Read review <i class="fa-solid fa-arrow-right"></i></span>
                </div>
            </article>
            <?php endforeach; ?>
        </div>

        <section class="rv-method" id="how">
            <h2>How we score platforms</h2>
            <div class="rv-method-grid">
                <div><i class="fa-solid fa-shield-halved"></i><h3>Legal &amp; safety</h3><p>Who regulates it, how customer money is held and where it is allowed.</p></div>
                <div><i class="fa-solid fa-receipt"></i><h3>Fees &amp; pricing</h3><p>Trading, deposit and withdrawal fees — what a typical trade really costs.</p></div>
                <div><i class="fa-solid fa-water"></i><h3>Markets &amp; liquidity</h3><p>How many markets, which topics, and how easy it is to get in and out.</p></div>
                <div><i class="fa-solid fa-money-bill-transfer"></i><h3>Deposits &amp; payouts</h3><p>Payment methods, minimums and how fast withdrawals arrive.</p></div>
                <div><i class="fa-solid fa-mobile-screen"></i><h3>App &amp; experience</h3><p>Ease of use on phone and desktop, tools and support.</p></div>
            </div>
            <p class="rv-method-note">Member star ratings come from registered readers only — one review per person per platform. See live volume and liquidity for every platform on <a href="/prediction-markets">All Markets</a>.</p>
        </section>
    </div>
</main>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Prediction market reviews',
    'itemListElement' => array_map(fn($i, $c) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => SPH_SITE_URL . $c['url'], 'name' => $c['name'] . ' review'], array_keys($cards), $cards)],
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
    <?php
    require dirname(__DIR__, 2) . '/includes/layout-bottom.php';
    return;
}

// ------------------------------------------------------------------ one review
$slug = review_platform_for_path($path);
$c = $info($slug);
$canonPath = review_platform_url($slug);
if ($path !== $canonPath) { header('Location: ' . $canonPath, true, 301); exit; }
$pr = $c['prof'];
$row = $c['row'];
$name = $c['name'];
$facts = $pr['facts'] ?? [];
$fact = function (array $labels) use ($facts) {
    foreach ($facts as [$k, $v]) foreach ($labels as $l) if (stripos($k, $l) !== false) return $v;
    return null;
};
$go = $row['go'] ?? ($row['site'] ?? null);
$rel = 'nofollow noopener' . ($row && $row['go'] !== $row['site'] ? ' sponsored' : '');
$keys = $row ? pfu_market_keys($row) : [];
$events = $keys ? pfu_events($keys, 6) : ['trending' => [], 'total' => 0];
$others = array_values(array_filter(array_map($info, array_keys(REVIEW_PLATFORMS)), fn($o) => $o['slug'] !== $slug));
usort($others, fn($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));

$sections = $pr['sections'] ?? [];
$toc = [];
if (!empty($pr['overview'])) $toc['overview'] = 'Overview';
if (!empty($pr['scores'])) $toc['scores'] = 'Our scores';
if (!empty($pr['pros']) || !empty($pr['cons'])) $toc['pros-cons'] = 'Pros & cons';
foreach ($sections as $i => [$t]) $toc['s' . ($i + 1)] = $t;
if ($events['trending']) $toc['markets'] = 'Live markets';
if (!empty($pr['faq'])) $toc['faq'] = 'FAQ';
$toc['member-reviews'] = 'Member reviews';

$pageTitle = $name . ' Review ' . date('Y') . ': Fees, Legality & Member Ratings | ' . $site;
$pageDescription = mb_strimwidth($pr['verdict'] ?? ($name . ' review: fees, regulation, markets, deposits and withdrawals, plus ratings from members.'), 0, 158, '…');
$canonical = SPH_SITE_URL . $canonPath;
$extraScripts = '<script src="/assets/platform-page.js?v=' . $assetV('platform-page.js') . '" defer></script>'
    . '<script src="/assets/sph-auth.js?v=' . $assetV('sph-auth.js') . '" defer></script>'
    . '<script src="/assets/review-page.js?v=' . $assetV('review-page.js') . '" defer></script>';
require dirname(__DIR__, 2) . '/includes/layout-top.php';
$strip = [
    ['fa-shield-halved', 'Regulation', $fact(['Regulation']) ?? '—'],
    ['fa-earth-americas', 'Available in', $fact(['Available']) ?? ($row ? implode(', ', $row['geos']) : '—')],
    ['fa-chart-column', '30-day volume', $row && $row['vol30'] > 0 ? pf_money((float)$row['vol30']) : 'Not reported'],
    ['fa-money-bill-transfer', 'Withdrawals', $fact(['Withdrawal time']) ?? '—'],
];
?>
<section class="rv-hero">
    <div class="mk-wrap">
        <div class="mk-crumbs"><a href="/">Home</a> / <a href="/reviews">Reviews</a> / <?= $h($name) ?></div>
        <div class="rv-head">
            <div class="rv-id">
                <?= pfu_logo($c['logoRow'], $name, 84, 'pp-logo') ?>
                <div>
                    <span class="rv-kicker"><i class="fa-solid fa-star"></i> SPH review · updated <?= date('M Y') ?></span>
                    <h1><?= $h($name) ?> review</h1>
                    <?php if (!empty($pr['tagline'])): ?><p class="rv-tagline"><?= $h($pr['tagline']) ?></p><?php endif; ?>
                    <div class="rv-hero-rating" id="rv-hero-rating">
                        <span class="pp-stars"><?= pfu_stars($c['stars']) ?></span>
                        <b><?= $c['reviews'] ? number_format($c['stars'], 1) : '–' ?></b>
                        <a href="#member-reviews"><?= $c['reviews'] ? $c['reviews'] . ' member review' . ($c['reviews'] === 1 ? '' : 's') : 'No member reviews yet' ?></a>
                    </div>
                </div>
            </div>
            <div class="rv-scorebox">
                <?php if ($c['score'] !== null): $sc = (float)$c['score']; ?>
                <div class="rv-ring" style="--p:<?= $sc * 10 ?>"><div><strong><?= number_format($sc, 1) ?></strong><small>SPH score</small></div></div>
                <?php endif; ?>
                <div class="rv-score-side">
                    <?php foreach (array_slice($pr['scores'] ?? [], 0, 5, true) as $lab => $v): ?>
                        <div class="rv-mini"><span><?= $h($lab) ?></span><i><b style="width:<?= max(0, min(100, $v * 10)) ?>%"></b></i><em><?= number_format((float)$v, 1) ?></em></div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="rv-hero-btns">
            <?php if ($go): ?><a class="pp-btn primary" href="<?= $h($go) ?>" target="_blank" rel="<?= $rel ?>">Visit <?= $h($name) ?> <i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endif; ?>
            <?php if ($row): ?><a class="pp-btn" href="/prediction-markets/<?= $h($row['slug']) ?>"><i class="fa-solid fa-chart-line"></i> Live data &amp; markets</a><?php endif; ?>
            <a class="pp-btn" href="#write-review" data-write-review><i class="fa-regular fa-pen-to-square"></i> <span data-write-label>Write a review</span></a>
        </div>
    </div>
</section>

<main class="mk-page rv-page">
    <div class="mk-wrap">
        <div class="rv-strip">
            <?php foreach ($strip as [$ic, $lab, $val]): ?>
                <div><span class="pp-stat-ic"><i class="fa-solid <?= $ic ?>"></i></span><div><small><?= $h($lab) ?></small><strong><?= $h($val) ?></strong></div></div>
            <?php endforeach; ?>
        </div>

        <div class="rv-layout">
            <div class="rv-main">
                <?php if (!empty($pr['verdict'])): ?>
                <section class="rv-verdict">
                    <span class="rv-verdict-ic"><i class="fa-solid fa-check"></i></span>
                    <div><small>Our verdict</small><h2><?= $h($pr['verdict_title'] ?? 'Verdict') ?></h2><p><?= $h($pr['verdict']) ?></p></div>
                </section>
                <?php endif; ?>

                <nav class="rv-toc" aria-label="On this page"><strong>On this page</strong>
                    <?php foreach ($toc as $id => $t): ?><a href="#<?= $h($id) ?>"><?= $h($t) ?></a><?php endforeach; ?>
                </nav>

                <?php if (!empty($pr['overview'])): ?>
                <section class="pp-card rv-sec" id="overview"><h2>What is <?= $h($name) ?>?</h2><div class="pp-prose"><?= pfu_text($pr['overview']) ?></div></section>
                <?php endif; ?>

                <?php if (!empty($pr['scores'])): ?>
                <section class="pp-card rv-sec" id="scores">
                    <h2>Our scores</h2>
                    <div class="rv-bars">
                        <?php foreach ($pr['scores'] as $lab => $v): ?>
                            <div class="rv-bar"><div class="rv-bar-top"><span><?= $h($lab) ?></span><b><?= number_format((float)$v, 1) ?>/10</b></div><i><b style="width:<?= max(0, min(100, $v * 10)) ?>%"></b></i></div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($c['score'] !== null): ?><p class="rv-bars-note">Overall SPH score: <b><?= number_format((float)$c['score'], 1) ?>/10</b>. <a href="/reviews#how">How we score</a></p><?php endif; ?>
                </section>
                <?php endif; ?>

                <?php if (!empty($pr['pros']) || !empty($pr['cons'])): ?>
                <section class="pp-card rv-sec" id="pros-cons">
                    <h2>Pros &amp; cons</h2>
                    <div class="pp-pc">
                        <div class="pros"><h3><i class="fa-solid fa-circle-check"></i> Pros</h3><ul><?php foreach ($pr['pros'] ?? [] as $x): ?><li><?= $h($x) ?></li><?php endforeach; ?></ul></div>
                        <div class="cons"><h3><i class="fa-solid fa-circle-minus"></i> Cons</h3><ul><?php foreach ($pr['cons'] ?? [] as $x): ?><li><?= $h($x) ?></li><?php endforeach; ?></ul></div>
                    </div>
                </section>
                <?php endif; ?>

                <?php foreach ($sections as $i => [$t, $b]): ?>
                <section class="pp-card rv-sec" id="s<?= $i + 1 ?>"><h2><?= $h($t) ?></h2><div class="pp-prose"><?= pfu_text($b) ?></div></section>
                <?php endforeach; ?>

                <?php if ($row && ($row['vol30'] > 0 || pf_liquidity($row) > 0)): ?>
                <section class="pp-card rv-sec rv-live">
                    <div class="pp-sec-head"><h2><?= $h($name) ?> in numbers</h2><a class="pp-more" style="margin:0" href="/prediction-markets/<?= $h($row['slug']) ?>">Charts &amp; history <i class="fa-solid fa-arrow-right"></i></a></div>
                    <div class="rv-live-grid">
                        <div><small>24h volume</small><strong><?= pf_money((float)$row['vol24']) ?></strong></div>
                        <div><small>30d volume</small><strong><?= pf_money((float)$row['vol30']) ?></strong><?= pfu_pct($row['vol30'] > 0 ? $row['ch30d'] : null) ?></div>
                        <div><small><?= $row['oi'] > 0 ? 'Open interest' : 'Liquidity' ?></small><strong><?= pf_money(pf_liquidity($row)) ?></strong></div>
                        <div><small>Rank</small><strong>#<?= (int)$row['rank'] ?></strong><span>by 30d volume</span></div>
                    </div>
                    <p class="pp-chart-src">Data from DefiLlama, updated hourly.</p>
                </section>
                <?php endif; ?>

                <?php if ($events['trending']): ?>
                <section class="pp-card rv-sec" id="markets">
                    <h2>Popular markets on <?= $h($name) ?> right now</h2>
                    <div class="pp-ev-grid rv-ev"><?php foreach ($events['trending'] as $e) echo pfu_event_card($e, $keys); ?></div>
                    <?php if ($row): ?><a class="pp-more" href="/prediction-markets/<?= $h($row['slug']) ?>">More live markets <i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
                </section>
                <?php endif; ?>

                <?php if (!empty($pr['faq'])): ?>
                <section class="pp-card rv-sec" id="faq">
                    <h2>Frequently asked questions</h2>
                    <div class="rv-faq"><?php foreach ($pr['faq'] as $j => [$q, $a]): ?>
                        <details <?= $j === 0 ? 'open' : '' ?>><summary><?= $h($q) ?><i class="fa-solid fa-chevron-down"></i></summary><div class="pp-prose"><?= pfu_text($a) ?></div></details>
                    <?php endforeach; ?></div>
                </section>
                <?php endif; ?>

                <section class="pp-card rv-sec rv-members" id="member-reviews" data-platform="<?= $h($slug) ?>" data-name="<?= $h($name) ?>">
                    <div class="pp-sec-head"><h2>Member reviews</h2><a class="pp-btn primary" style="height:40px" href="#write-review" data-write-review><i class="fa-regular fa-pen-to-square"></i> <span data-write-label>Write a review</span></a></div>
                    <div class="rv-sum" id="rv-sum">
                        <div class="rv-sum-score"><strong><?= $c['reviews'] ? number_format($c['stars'], 1) : '–' ?></strong><span class="pp-stars"><?= pfu_stars($c['stars']) ?></span><small><?= $c['reviews'] ?> reviews</small></div>
                        <div class="rv-dist"></div>
                    </div>
                    <div class="rv-list" id="rv-list"><p class="muted">Loading reviews…</p></div>
                    <div class="rv-write" id="write-review">
                        <div><h3>Used <?= $h($name) ?>? Share your experience</h3><p>Rate it, write a few lines and help other traders. Takes a minute.</p></div>
                        <button type="button" class="pp-btn primary" data-write-review><i class="fa-regular fa-pen-to-square"></i> <span data-write-label>Write a review</span></button>
                    </div>
                </section>
            </div>

            <aside class="rv-side">
                <section class="pp-card rv-top" id="rv-top" data-platform="<?= $h($slug) ?>" data-name="<?= $h($name) ?>">
                    <div class="rv-top-head"><h2>Top member reviews</h2><small data-top-count></small></div>
                    <div data-top-list><p class="muted">Loading…</p></div>
                    <div class="rv-top-btns">
                        <button type="button" class="pp-btn" data-all-reviews hidden>All reviews</button>
                        <button type="button" class="pp-btn primary" data-write-review><i class="fa-regular fa-pen-to-square"></i> <span data-write-label>Write a review</span></button>
                    </div>
                </section>
                <section class="pp-card">
                    <h2>Key facts</h2>
                    <dl class="pp-facts"><?php foreach ($facts as [$k, $v]): ?><div><dt><?= $h($k) ?></dt><dd><?= $h($v) ?></dd></div><?php endforeach; ?></dl>
                    <?php if ($go): ?><a class="pp-btn primary block" href="<?= $h($go) ?>" target="_blank" rel="<?= $rel ?>">Visit <?= $h($name) ?> <i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endif; ?>
                    <p class="rv-risk">Event contracts carry risk. Only trade what you can afford to lose. Some links are affiliate links.</p>
                </section>
                <section class="pp-card">
                    <h2>Other reviews</h2>
                    <ul class="pp-sim"><?php foreach (array_slice($others, 0, 6) as $o): ?>
                        <li><a href="<?= $h($o['url']) ?>"><?= pfu_logo($o['logoRow'], $o['name'], 30, 'pfu-logo sm') ?><span><strong><?= $h($o['name']) ?></strong><small><?= $o['score'] !== null ? number_format((float)$o['score'], 1) . '/10' : '' ?><?= $o['reviews'] ? ' · ★ ' . number_format($o['stars'], 1) : '' ?></small></span><i class="fa-solid fa-chevron-right"></i></a></li>
                    <?php endforeach; ?></ul>
                    <a class="pp-more" href="/reviews">All reviews <i class="fa-solid fa-arrow-right"></i></a>
                </section>
            </aside>
        </div>
    </div>
</main>
<script type="application/ld+json"><?= json_encode(array_values(array_filter([
    ['@context' => 'https://schema.org', '@type' => 'Review', 'name' => $name . ' review', 'author' => ['@type' => 'Organization', 'name' => $site],
        'itemReviewed' => array_filter(['@type' => 'Organization', 'name' => $name, 'url' => $row['site'] ?? null,
            'aggregateRating' => $c['reviews'] > 0 ? ['@type' => 'AggregateRating', 'ratingValue' => $c['stars'], 'reviewCount' => $c['reviews'], 'bestRating' => 5] : null]),
        'reviewRating' => $c['score'] !== null ? ['@type' => 'Rating', 'ratingValue' => $c['score'], 'bestRating' => 10, 'worstRating' => 0] : null,
        'reviewBody' => $pr['verdict'] ?? null],
    !empty($pr['faq']) ? ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $pr['faq'])] : null,
])), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php require dirname(__DIR__, 2) . '/includes/layout-bottom.php';
