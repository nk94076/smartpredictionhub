<?php
/** All Markets — every prediction-market platform with volume, liquidity, rating and where it is available. */
define('SPH_APP', true);
if (is_file(__DIR__ . '/app/config.php')) require_once __DIR__ . '/app/config.php';
require_once __DIR__ . '/app/site.php';
require_once __DIR__ . '/app/platforms.php';

$data = pf_public();
$list = $data['platforms'] ?? [];
$updated = (int)($data['updated'] ?? 0);

$total30 = $totalOi = 0.0;
$active = $inUs = 0;
foreach ($list as $p) {
    $total30 += $p['dc'] ? 0 : $p['vol30'];
    $totalOi += pf_liquidity($p);
    if ($p['vol30'] > 0 || pf_liquidity($p) > 1000 || $p['manual']) $active++;
    if (in_array('US', $p['geos'], true)) $inUs++;
}

$pageTitle = 'All Prediction Markets: Volume, Liquidity & Ratings | Smart Prediction Hub';
$pageDescription = 'Every prediction market platform in one list — Kalshi, Polymarket, PredictIt, Limitless and ' . max(0, count($list) - 4)
    . ' more. Compare 24h, 7d and 30d trading volume, liquidity, fees, ratings and the countries where each one is available.';
$canonical = 'https://smartpredictionhub.com/prediction-markets';
$extraHead = '<link rel="stylesheet" href="/assets/platforms.css?v=' . @filemtime(__DIR__ . '/assets/platforms.css') . '">';
$extraScripts = '<script src="/assets/platforms.js?v=' . @filemtime(__DIR__ . '/assets/platforms.js') . '" defer></script>';

$h = 'sph_h';
$pct = function (?float $v): string {
    if ($v === null || abs($v) > 5000) return '';
    $cls = $v >= 0 ? 'up' : 'down';
    return '<span class="pf-chg ' . $cls . '">' . ($v >= 0 ? '+' : '') . number_format($v, 1) . '%</span>';
};
$initials = function (string $name): string {
    $w = preg_split('/\s+/', trim($name)) ?: [''];
    return mb_strtoupper(mb_substr($w[0], 0, 1) . (isset($w[1]) ? mb_substr($w[1], 0, 1) : ''));
};
$logo = function (array $p) use ($h, $initials): string {
    $fallback = '<span class="pf-logo ph" aria-hidden="true">' . $h($initials($p['name'])) . '</span>';
    if (($p['logo'] ?? '') === '') return $fallback;
    return '<img class="pf-logo" src="' . $h($p['logo']) . '" alt="" width="28" height="28" loading="lazy" referrerpolicy="no-referrer" data-initials="' . $h($initials($p['name'])) . '">';
};
$isActive = fn(array $p) => $p['vol30'] > 0 || pf_liquidity($p) > 1000 || $p['manual'];
$geoKeys = fn(array $p) => implode(' ', array_map(fn($g) => strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $g)), $p['geos']));

/** One <tr> for a platform (top-level or a child of a group). */
$row = function (array $p, int $rank, bool $child = false) use ($h, $pct, $logo, $isActive): string {
    $liq = pf_liquidity($p);
    $chains = $p['chains'] ?? [];
    $type = pf_is_offchain($chains) ? 'Off-chain' : implode(', ', array_slice($chains, 0, 3)) . (count($chains) > 3 ? ' +' . (count($chains) - 3) : '');
    $rating = '';
    if ($p['score'] !== null) $rating .= '<span class="pf-score" title="SPH score">' . number_format($p['score'], 1) . '<small>/10</small></span>';
    if ($p['stars'] !== null && $p['reviews'] > 0) {
        $rating .= '<a class="pf-stars" href="' . $h($p['reviewUrl']) . '" title="Member reviews"><i class="fa-solid fa-star"></i> '
            . number_format($p['stars'], 1) . ' <small>(' . (int)$p['reviews'] . ')</small></a>';
    } elseif (!$rating && $p['reviewUrl']) {
        $rating = '<a class="pf-rate" href="' . $h($p['reviewUrl']) . '">Rate it</a>';
    }
    $geos = '';
    foreach ($p['geos'] as $g) $geos .= '<span class="pf-geo' . ($g === 'US' ? ' us' : '') . '">' . $h($g) . ($p['geoAuto'] ? '<sup>*</sup>' : '') . '</span>';
    $hasKids = !$child && !empty($p['children']);
    $rel = 'nofollow noopener' . ($p['go'] !== $p['site'] ? ' sponsored' : '');
    $name = $p['reviewUrl'] && !$child
        ? '<a class="pf-name" href="' . $h($p['reviewUrl']) . '">' . $h($p['name']) . '</a>'
        : '<span class="pf-name">' . $h($p['name']) . '</span>';

    return '<tr class="pf-row' . ($child ? ' pf-child' : '') . (!$isActive($p) ? ' pf-idle' : '') . '"' . ($child ? ' hidden' : '') . '>'
        . '<td class="pf-rank">' . ($child ? '' : $rank) . '</td>'
        . '<td><div class="pf-plat">'
        . ($hasKids ? '<button type="button" class="pf-exp" aria-expanded="false" aria-label="Show ' . count($p['children']) . ' products"><i class="fa-solid fa-chevron-right"></i></button>' : ($child ? '<span class="pf-indent"></span>' : ''))
        . $logo($p) . '<div class="pf-meta">' . $name
        . ($p['pinned'] && !$child ? ' <span class="pf-tag">Featured</span>' : '')
        . '<span class="pf-sub">' . $h($type) . ($hasKids ? ' · ' . count($p['children']) . ' products' : '') . '</span></div></div></td>'
        . '<td class="pf-rating">' . ($rating ?: '<span class="pf-na">—</span>') . '</td>'
        . '<td class="num">' . pf_money($p['vol24']) . '</td>'
        . '<td class="num">' . pf_money($p['vol7']) . $pct($p['vol7'] > 0 ? $p['ch7d'] : null) . '</td>'
        . '<td class="num">' . pf_money($p['vol30']) . $pct($p['vol30'] > 0 ? $p['ch30d'] : null) . '</td>'
        . '<td class="num" title="' . ($p['oi'] > 0 ? 'Open interest' : 'Total value locked') . '">' . pf_money($liq)
        . ($p['oi'] > 0 && $p['tvl'] > 0 ? '<span class="pf-sub">TVL ' . pf_money($p['tvl']) . '</span>' : '') . '</td>'
        . '<td class="num">' . pf_money($p['fees30']) . '</td>'
        . '<td class="pf-geos">' . ($geos ?: '<span class="pf-na">—</span>') . '</td>'
        . '<td class="pf-go">' . ($p['go'] ? '<a class="pf-btn" href="' . $h($p['go']) . '" target="_blank" rel="' . $rel . '">Visit <i class="fa-solid fa-arrow-up-right-from-square"></i></a>' : '') . '</td>'
        . '</tr>';
};

require __DIR__ . '/includes/layout-top.php';
?>
<section class="mk-hero">
    <div class="mk-wrap">
        <div class="mk-crumbs"><a href="/">Home</a> / <a href="/markets">Markets</a> / All prediction markets</div>
        <h1>All prediction markets <span>in one list</span></h1>
        <p>Every prediction market platform we track — from regulated US exchanges like Kalshi and PredictIt to on-chain markets
            like Polymarket and Limitless. Compare trading volume, liquidity, fees, ratings and where each platform is available.</p>
    </div>
</section>
<main class="mk-page">
    <div class="mk-wrap">
        <?php if (!$list): ?>
            <div class="mk-empty">Platform data is loading. Please check back in a few minutes.</div>
        <?php else: ?>
        <div class="pf-stats">
            <div class="pf-stat"><small>Platforms listed</small><strong><?= count($list) ?></strong><span><?= $active ?> with recent activity</span></div>
            <div class="pf-stat"><small>30-day volume</small><strong><?= pf_money($total30) ?></strong><span>all platforms combined</span></div>
            <div class="pf-stat"><small>Liquidity</small><strong><?= pf_money($totalOi) ?></strong><span>open interest + money locked</span></div>
            <div class="pf-stat"><small>Available in the US</small><strong><?= $inUs ?></strong><span>platforms that accept US users</span></div>
        </div>

        <div class="mk-toolbar pf-toolbar">
            <div class="mk-search"><i class="fa-solid fa-magnifying-glass"></i><input type="search" id="pf-q" placeholder="Search platforms…" aria-label="Search platforms"></div>
            <select class="mk-select" id="pf-geo" aria-label="Where it is available">
                <option value="">All regions</option>
                <option value="us">Available in the US</option>
                <option value="global">Global</option>
            </select>
            <select class="mk-select" id="pf-type" aria-label="Platform type">
                <option value="">All types</option>
                <option value="off">Off-chain (exchanges & apps)</option>
                <option value="on">On-chain (crypto)</option>
            </select>
            <label class="pf-check"><input type="checkbox" id="pf-active" checked> Hide inactive</label>
            <span class="grow"></span>
            <span class="pf-count" id="pf-count"></span>
        </div>

        <div class="mk-table-wrap"><div class="mk-scroll">
            <table class="mk-table pf-table" id="pf-table">
                <thead><tr>
                    <th class="pf-rank">#</th>
                    <th><button type="button" data-sort="name">Platform</button></th>
                    <th><button type="button" data-sort="rating">Rating</button></th>
                    <th class="num"><button type="button" data-sort="vol24">24h volume</button></th>
                    <th class="num"><button type="button" data-sort="vol7">7d volume</button></th>
                    <th class="num sorted"><button type="button" data-sort="vol30">30d volume <i class="fa-solid fa-arrow-down"></i></button></th>
                    <th class="num"><button type="button" data-sort="liq" title="Open interest, or total value locked when open interest is not reported">Liquidity</button></th>
                    <th class="num"><button type="button" data-sort="fees">Fees 30d</button></th>
                    <th>Available in</th>
                    <th></th>
                </tr></thead>
                <?php $rank = 0; foreach ($list as $p): $rank++;
                    $rating = $p['score'] !== null ? $p['score'] : ($p['stars'] !== null ? $p['stars'] * 2 : -1); ?>
                <tbody class="pf-group" data-name="<?= $h(mb_strtolower($p['name'] . ' ' . implode(' ', array_column($p['children'], 'name')))) ?>"
                       data-vol24="<?= (float)$p['vol24'] ?>" data-vol7="<?= (float)$p['vol7'] ?>" data-vol30="<?= (float)$p['vol30'] ?>"
                       data-liq="<?= pf_liquidity($p) ?>" data-fees="<?= (float)$p['fees30'] ?>" data-rating="<?= $rating ?>"
                       data-geo="<?= $h($geoKeys($p)) ?>" data-type="<?= pf_is_offchain($p['chains']) ? 'off' : 'on' ?>"
                       data-active="<?= $isActive($p) ? 1 : 0 ?>" data-pin="<?= $p['pinned'] ? 1 : 0 ?>">
                    <?= $row($p, $rank) ?>
                    <?php foreach ($p['children'] as $c) echo $row($c, 0, true); ?>
                </tbody>
                <?php endforeach; ?>
            </table>
            <div class="mk-empty" id="pf-none" hidden>No platforms match your filters.</div>
        </div></div>

        <p class="pf-note">
            Volume, liquidity and fees: <a href="https://defillama.com/protocols/prediction-market" target="_blank" rel="noopener nofollow">DefiLlama</a>,
            updated every hour<?= $updated ? ' (last update ' . gmdate('j M Y, H:i', $updated) . ' UTC)' : '' ?>.
            Platforms DefiLlama does not track show “—”. Liquidity is open interest where the platform reports it, otherwise the money locked in its markets (TVL).
            <sup>*</sup>Global = an on-chain platform open to most countries; every platform blocks some regions, so check its terms before you sign up.
            Ratings: SPH score out of 10 from our team, stars from member reviews. Some “Visit” links are affiliate links.
        </p>
        <?php endif; ?>
    </div>
</main>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Prediction market platforms',
    'itemListElement' => array_map(fn($i, $p) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $p['name']] + ($p['site'] ? ['url' => $p['site']] : []),
        array_keys(array_slice($list, 0, 50)), array_slice($list, 0, 50)),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php require __DIR__ . '/includes/layout-bottom.php';
