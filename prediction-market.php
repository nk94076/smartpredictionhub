<?php
/** One platform: /prediction-markets/<slug> — live stats, interactive history chart, live events, facts and reviews. */
define('SPH_APP', true);
if (is_file(__DIR__ . '/app/config.php')) require_once __DIR__ . '/app/config.php';
require_once __DIR__ . '/app/site.php';
require_once __DIR__ . '/app/platform-ui.php';

$slug = strtolower((string)($_GET['slug'] ?? ''));
$p = preg_match('/^[a-z0-9-]{1,80}$/', $slug) ? pf_find($slug) : null;
if (!$p) {
    http_response_code(404);
    $pageTitle = 'Platform not found | Smart Prediction Hub';
    $pageDescription = '';
    $extraHead = '<meta name="robots" content="noindex">';
    require __DIR__ . '/includes/layout-top.php';
    echo '<section class="mk-hero"><div class="mk-wrap"><div class="mk-crumbs"><a href="/">Home</a> / <a href="/prediction-markets">All prediction markets</a></div>'
        . '<h1>Platform <span>not found</span></h1><p>This platform is not in our list any more.</p></div></section>'
        . '<main class="mk-page"><div class="mk-wrap"><a class="mk-btn" href="/prediction-markets">See all prediction markets</a></div></main>';
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

$h = 'sph_h';
$all = pf_public();
$list = $all['platforms'] ?? [];
$total30 = array_sum(array_map(fn($x) => $x['dc'] ? 0 : $x['vol30'], $list));
$share = $total30 > 0 && $p['vol30'] > 0 ? $p['vol30'] / $total30 * 100 : null;
$prof = $p['review'] ? profile_get($p['review']) : null;
$name = $p['name'];
$liq = pf_liquidity($p);
$keys = pfu_market_keys($p);
$events = pfu_events($keys);
$hasHistory = !empty($p['llslugs']);
$offchain = pf_is_offchain($p['chains'] ?? []);
$rel = 'nofollow noopener' . ($p['go'] !== $p['site'] ? ' sponsored' : '');
$similar = array_values(array_filter($list, fn($x) => $x['slug'] !== $p['slug'] && ($x['vol30'] > 0 || $x['manual'])));
usort($similar, fn($a, $b) => abs($a['vol30'] - $p['vol30']) <=> abs($b['vol30'] - $p['vol30']));
$similar = array_slice($similar, 0, 4);

$pageTitle = $name . ' Volume, Open Interest & Live Markets | Smart Prediction Hub';
$pageDescription = $name . ($p['vol30'] > 0 ? ' traded ' . pf_money($p['vol30']) . ' in the last 30 days' : ' prediction market')
    . '. Live volume and open-interest charts, current markets, fees, where it is available and member reviews.';
$canonical = SPH_SITE_URL . '/prediction-markets/' . $p['slug'];
$extraHead = '<link rel="stylesheet" href="/assets/platforms.css?v=' . @filemtime(__DIR__ . '/assets/platforms.css') . '">'
    . '<link rel="stylesheet" href="/assets/platform-page.css?v=' . @filemtime(__DIR__ . '/assets/platform-page.css') . '">';
$extraScripts = '<script src="/assets/platform-page.js?v=' . @filemtime(__DIR__ . '/assets/platform-page.js') . '" defer></script>'
    . ($p['review'] ? '<script src="/assets/sph-auth.js?v=' . @filemtime(__DIR__ . '/assets/sph-auth.js') . '" defer></script><script src="/assets/review-page.js?v=' . @filemtime(__DIR__ . '/assets/review-page.js') . '" defer></script>'
        . '<link rel="stylesheet" href="/assets/review-page.css?v=' . @filemtime(__DIR__ . '/assets/review-page.css') . '">' : '');

$facts = $prof['facts'] ?? [];
if (!$facts) {
    $facts[] = ['Type', $offchain ? 'Off-chain exchange / app' : 'On-chain prediction market'];
    if (!$offchain) $facts[] = ['Blockchains', implode(', ', $p['chains'])];
    if ($p['geos']) $facts[] = ['Available in', implode(', ', $p['geos']) . ($p['geoAuto'] ? ' (on-chain; some regions blocked)' : '')];
    if ($p['site']) $facts[] = ['Website', preg_replace('~^https?://(www\.)?~', '', rtrim($p['site'], '/'))];
}

$stat = function (string $label, string $value, string $sub = '', string $icon = 'fa-chart-simple') use ($h) {
    return '<div class="pp-stat"><span class="pp-stat-ic"><i class="fa-solid ' . $icon . '"></i></span><div><small>' . $h($label) . '</small><strong>' . $value . '</strong>'
        . ($sub !== '' ? '<span>' . $sub . '</span>' : '') . '</div></div>';
};

require __DIR__ . '/includes/layout-top.php';
?>
<section class="pp-hero">
    <div class="mk-wrap">
        <div class="mk-crumbs"><a href="/">Home</a> / <a href="/prediction-markets">All prediction markets</a> / <?= $h($name) ?></div>
        <div class="pp-head">
            <div class="pp-id">
                <?= pfu_logo($p, $name, 72, 'pp-logo') ?>
                <div>
                    <h1><?= $h($name) ?></h1>
                    <div class="pp-tags">
                        <span class="pp-rank">#<?= (int)$p['rank'] ?> by 30d volume</span>
                        <span><i class="fa-solid <?= $offchain ? 'fa-building-columns' : 'fa-link' ?>"></i> <?= $offchain ? 'Off-chain' : $h(implode(', ', array_slice($p['chains'], 0, 3))) ?></span>
                        <?php foreach ($p['geos'] as $g): ?><span><i class="fa-solid fa-earth-americas"></i> <?= $h($g) ?></span><?php endforeach; ?>
                        <?php if (!empty($prof['access'])): ?><span class="ok"><i class="fa-solid fa-shield-halved"></i> <?= $h($prof['access']) ?></span><?php endif; ?>
                    </div>
                    <?php if (!empty($prof['tagline'])): ?><p class="pp-tagline"><?= $h($prof['tagline']) ?></p><?php endif; ?>
                </div>
            </div>
            <div class="pp-cta">
                <?php if ($p['score'] !== null || ($p['stars'] && $p['reviews'])): ?>
                <div class="pp-score">
                    <?php if ($p['score'] !== null): ?><div><small>SPH score</small><strong><?= number_format($p['score'], 1) ?><em>/10</em></strong></div><?php endif; ?>
                    <?php if ($p['stars'] && $p['reviews']): ?><div><small>Members</small><strong class="stars"><?= number_format($p['stars'], 1) ?> <i class="fa-solid fa-star"></i></strong><span><?= (int)$p['reviews'] ?> reviews</span></div><?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="pp-btns">
                    <?php if ($p['go']): ?><a class="pp-btn primary" href="<?= $h($p['go']) ?>" target="_blank" rel="<?= $rel ?>">Visit <?= $h($name) ?> <i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endif; ?>
                    <?php if ($p['reviewUrl']): ?><a class="pp-btn" href="<?= $h($p['reviewUrl']) ?>"><i class="fa-regular fa-star"></i> Read review</a><?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<main class="mk-page pp-page">
    <div class="mk-wrap">
        <div class="pp-stats">
            <?= $stat('24h volume', pf_money($p['vol24']), pfu_pct($p['vol24'] > 0 ? $p['ch1d'] : null) ?: 'last full day', 'fa-bolt') ?>
            <?= $stat('7d volume', pf_money($p['vol7']), pfu_pct($p['vol7'] > 0 ? $p['ch7d'] : null) ?: 'vs previous 7 days', 'fa-calendar-week') ?>
            <?= $stat('30d volume', pf_money($p['vol30']), ($share !== null ? number_format($share, $share < 1 ? 2 : 1) . '% market share ' : '') . pfu_pct($p['vol30'] > 0 ? $p['ch30d'] : null), 'fa-chart-column') ?>
            <?= $stat($p['oi'] > 0 ? 'Open interest' : 'Liquidity (TVL)', pf_money($liq), $p['oi'] > 0 && $p['tvl'] > 0 ? 'TVL ' . pf_money($p['tvl']) : 'money in open positions', 'fa-water') ?>
            <?= $stat('Fees 30d', pf_money($p['fees30']), $p['fees30'] > 0 ? ($p['fees24'] > 0 ? pf_money($p['fees24']) . ' yesterday' : 'paid by traders') : 'not reported', 'fa-receipt') ?>
            <?= $stat('All-time volume', pf_money($p['volAll']), $p['volAll'] > 0 ? 'since tracking began' : 'not reported', 'fa-infinity') ?>
        </div>

        <?php if ($hasHistory): ?>
        <section class="pp-card pp-chart-card" id="pp-chart" data-slug="<?= $h($p['slug']) ?>">
            <div class="pp-chart-head">
                <div>
                    <h2><?= $h($name) ?> history</h2>
                    <p class="pp-chart-sum" id="pp-chart-sum">Loading data…</p>
                </div>
                <div class="pp-toggles">
                    <div class="pp-seg" id="pp-metric" role="tablist" aria-label="Metric">
                        <button type="button" data-m="volume" class="on">Volume</button>
                        <button type="button" data-m="oi">Open interest</button>
                        <button type="button" data-m="fees">Fees</button>
                    </div>
                    <div class="pp-seg" id="pp-range" role="tablist" aria-label="Range">
                        <button type="button" data-r="30">30D</button>
                        <button type="button" data-r="90" class="on">90D</button>
                        <button type="button" data-r="365">1Y</button>
                        <button type="button" data-r="0">All</button>
                    </div>
                </div>
            </div>
            <div class="pp-chart" id="pp-chart-box"><div class="pp-chart-skel"></div></div>
            <p class="pp-chart-src">Daily data from DefiLlama · hover or tap the chart to see each day</p>
        </section>
        <?php endif; ?>

        <div class="pp-grid">
            <div class="pp-main">
                <?php if ($events['total']): ?>
                <section class="pp-card">
                    <div class="pp-sec-head">
                        <h2>Live markets on <?= $h($name) ?></h2>
                        <div class="pp-seg pp-ev-tabs" role="tablist">
                            <button type="button" data-tab="trending" class="on">Trending</button>
                            <?php if ($events['ending']): ?><button type="button" data-tab="ending">Ending soon</button><?php endif; ?>
                        </div>
                    </div>
                    <div class="pp-ev-grid" data-panel="trending"><?php foreach ($events['trending'] as $e) echo pfu_event_card($e, $keys); ?></div>
                    <?php if ($events['ending']): ?><div class="pp-ev-grid" data-panel="ending" hidden><?php foreach ($events['ending'] as $e) echo pfu_event_card($e, $keys); ?></div><?php endif; ?>
                    <a class="pp-more" href="/markets?platform=<?= $h(implode(',', $keys)) ?>">See all <?= number_format($events['total']) ?> <?= $h($name) ?> markets we track <i class="fa-solid fa-arrow-right"></i></a>
                </section>
                <?php endif; ?>

                <?php if (!empty($p['children'])): ?>
                <section class="pp-card">
                    <h2>Products</h2>
                    <div class="pp-table-wrap"><table class="pp-table">
                        <thead><tr><th>Product</th><th class="num">24h volume</th><th class="num">30d volume</th><th class="num">Open interest</th><th class="num">Fees 30d</th></tr></thead>
                        <tbody><?php foreach ($p['children'] as $c): ?>
                            <tr><td><div class="pp-prod"><?= pfu_logo($c, $c['name'], 26, 'pfu-logo sm') ?> <?= $h($c['name']) ?></div></td>
                                <td class="num"><?= pf_money($c['vol24']) ?></td><td class="num"><?= pf_money($c['vol30']) ?></td>
                                <td class="num"><?= pf_money(pf_liquidity($c)) ?></td><td class="num"><?= pf_money($c['fees30']) ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                </section>
                <?php endif; ?>

                <?php if ($prof): ?>
                <section class="pp-card">
                    <h2>About <?= $h($name) ?></h2>
                    <div class="pp-prose"><?= pfu_text($prof['overview'] ?? '') ?></div>
                    <?php if (!empty($prof['pros']) || !empty($prof['cons'])): ?>
                    <div class="pp-pc">
                        <div class="pros"><h3><i class="fa-solid fa-circle-check"></i> What we like</h3><ul><?php foreach (array_slice($prof['pros'] ?? [], 0, 4) as $x): ?><li><?= $h($x) ?></li><?php endforeach; ?></ul></div>
                        <div class="cons"><h3><i class="fa-solid fa-circle-minus"></i> Watch out for</h3><ul><?php foreach (array_slice($prof['cons'] ?? [], 0, 4) as $x): ?><li><?= $h($x) ?></li><?php endforeach; ?></ul></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($p['reviewUrl']): ?><a class="pp-more" href="<?= $h($p['reviewUrl']) ?>">Read the full <?= $h($name) ?> review <i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
                </section>
                <?php endif; ?>
            </div>

            <aside class="pp-side">
                <section class="pp-card">
                    <h2>Key facts</h2>
                    <dl class="pp-facts"><?php foreach ($facts as [$k, $v]): ?><div><dt><?= $h($k) ?></dt><dd><?= $h($v) ?></dd></div><?php endforeach; ?></dl>
                    <?php if ($p['go']): ?><a class="pp-btn primary block" href="<?= $h($p['go']) ?>" target="_blank" rel="<?= $rel ?>">Open <?= $h($name) ?> <i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endif; ?>
                </section>
                <?php if ($p['reviewUrl']): ?>
                <section class="pp-card rv-top" id="rv-top" data-platform="<?= $h($p['review']) ?>" data-name="<?= $h($name) ?>">
                    <div class="rv-top-head"><h2>Top member reviews</h2><small data-top-count></small></div>
                    <div data-top-list><p class="muted">Loading…</p></div>
                    <div class="rv-top-btns">
                        <button type="button" class="pp-btn" data-all-reviews hidden>All reviews</button>
                        <button type="button" class="pp-btn primary" data-write-review><i class="fa-regular fa-pen-to-square"></i> <span data-write-label>Write a review</span></button>
                    </div>
                </section>
                <?php endif; ?>
                <?php if ($similar): ?>
                <section class="pp-card">
                    <h2>Similar platforms</h2>
                    <ul class="pp-sim"><?php foreach ($similar as $s): ?>
                        <li><a href="/prediction-markets/<?= $h($s['slug']) ?>"><?= pfu_logo($s, $s['name'], 30, 'pfu-logo sm') ?><span><strong><?= $h($s['name']) ?></strong><small><?= pf_money($s['vol30']) ?> 30d</small></span><i class="fa-solid fa-chevron-right"></i></a></li>
                    <?php endforeach; ?></ul>
                </section>
                <?php endif; ?>
            </aside>
        </div>
    </div>
</main>
<script type="application/ld+json"><?= json_encode(array_filter([
    '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $name, 'url' => $p['site'] ?: null, 'logo' => $p['logo'] ?: null,
    'aggregateRating' => $p['reviews'] > 0 ? ['@type' => 'AggregateRating', 'ratingValue' => $p['stars'], 'reviewCount' => $p['reviews'], 'bestRating' => 5] : null,
]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php require __DIR__ . '/includes/layout-bottom.php';
