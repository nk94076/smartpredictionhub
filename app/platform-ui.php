<?php
/** Small view helpers shared by the platform page (/prediction-markets/<slug>), the review pages and /reviews. */
if (!defined('SPH_APP')) { http_response_code(404); exit; }
require_once __DIR__ . '/platforms.php';
require_once __DIR__ . '/reviews.php';
require_once __DIR__ . '/profiles.php';

function pfu_initials(string $name): string
{
    $w = preg_split('/\s+/', trim($name)) ?: [''];
    return mb_strtoupper(mb_substr($w[0], 0, 1) . (isset($w[1]) ? mb_substr($w[1], 0, 1) : ''));
}

function pfu_logo(?array $p, string $name, int $size = 48, string $cls = 'pfu-logo'): string
{
    $logo = $p['logo'] ?? '';
    if ($logo === '' && ($slug = $p['review'] ?? null)) $logo = REVIEW_PLATFORMS[$slug][2] ?? '';
    $ph = '<span class="' . $cls . ' ph" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . round($size * .36) . 'px" aria-hidden="true">' . sph_h(pfu_initials($name)) . '</span>';
    if ($logo === '') return $ph;
    return '<img class="' . $cls . '" src="' . sph_h($logo) . '" alt="' . sph_h($name) . ' logo" width="' . $size . '" height="' . $size . '" loading="lazy" referrerpolicy="no-referrer" data-initials="' . sph_h(pfu_initials($name)) . '">';
}

function pfu_stars(float $avg): string
{
    $o = '';
    for ($i = 1; $i <= 5; $i++) {
        $o .= '<i class="' . ($avg >= $i ? 'fa-solid fa-star' : ($avg >= $i - .5 ? 'fa-solid fa-star-half-stroke' : 'fa-regular fa-star')) . '"></i>';
    }
    return $o;
}

function pfu_pct(?float $v): string
{
    if ($v === null || abs($v) > 5000) return '';
    return '<span class="pfu-chg ' . ($v >= 0 ? 'up' : 'down') . '"><i class="fa-solid fa-caret-' . ($v >= 0 ? 'up' : 'down') . '"></i> ' . number_format(abs($v), 1) . '%</span>';
}

/** Live-market platform keys (Admin → Markets data) that belong to a directory platform. */
function pfu_market_keys(array $p): array
{
    $map = ['kalshi' => 'kalshi', 'polymarket' => 'polymarket', 'limitless' => 'limitless', 'predictit' => 'predictit'];
    $keys = [];
    if (isset($map[$p['review'] ?? ''])) $keys[] = $map[$p['review']];
    foreach ($p['llslugs'] ?? [] as $s) {
        if (str_starts_with($s, 'polymarket')) $keys[] = 'polymarket';
        if ($s === 'kalshi') $keys[] = 'kalshi';
        if ($s === 'limitless-exchange') $keys[] = 'limitless';
    }
    return array_values(array_unique($keys));
}

/** Events from the live markets cache on these platforms: ['trending' => [...], 'ending' => [...], 'total' => n]. */
function pfu_events(array $keys, int $n = 9): array
{
    if (!$keys) return ['trending' => [], 'ending' => [], 'total' => 0];
    require_once __DIR__ . '/markets/store.php';
    $d = mk_load();
    $ev = array_values(array_filter($d['events'] ?? [], fn($e) => array_intersect($keys, array_keys($e['platforms']))));
    $vol24 = fn($e) => array_sum(array_map(fn($k) => (float)($e['platforms'][$k]['volume24'] ?? 0), $keys));
    $trending = $ev;
    usort($trending, fn($a, $b) => $vol24($b) <=> $vol24($a) ?: $b['volume'] <=> $a['volume']);
    $now = time();
    $ending = array_values(array_filter($ev, fn($e) => $e['end'] && strtotime($e['end']) > $now && strtotime($e['end']) - $now < 30 * 86400));
    usort($ending, fn($a, $b) => strtotime($a['end']) <=> strtotime($b['end']));
    return ['trending' => array_slice($trending, 0, $n), 'ending' => array_slice($ending, 0, $n), 'total' => count($ev)];
}

/** One event card. $keys = this platform's market keys (price and link shown for the first one listed on the event). */
function pfu_event_card(array $e, array $keys): string
{
    $k = null;
    foreach ($keys as $kk) if (isset($e['platforms'][$kk])) { $k = $kk; break; }
    $pl = $k ? $e['platforms'][$k] : null;
    $top = array_slice($e['outcomes'] ?? [], 0, 2);
    $rows = '';
    foreach ($top as $o) {
        $price = $k && isset($o['quotes'][$k]) ? (float)$o['quotes'][$k] : (float)$o['prob'];
        $name = $e['binary'] ? ($o['name'] ?: 'Yes') : $o['name'];
        $rows .= '<div class="pfu-ev-out"><span>' . sph_h(mb_strimwidth((string)$name, 0, 34, '…')) . '</span><b>' . round($price * 100) . '%</b>'
            . '<i style="width:' . max(2, min(100, round($price * 100))) . '%"></i></div>';
    }
    $end = $e['end'] ? date('j M Y', strtotime($e['end'])) : 'Open';
    return '<article class="pfu-ev">'
        . '<a class="pfu-ev-main" href="/event/' . rawurlencode($e['id']) . '">'
        . ($e['image'] ? '<img src="' . sph_h($e['image']) . '" alt="" loading="lazy" referrerpolicy="no-referrer">' : '<span class="pfu-ev-img"></span>')
        . '<h3>' . sph_h($e['title']) . '</h3></a>'
        . '<div class="pfu-ev-outs">' . $rows . '</div>'
        . '<div class="pfu-ev-foot"><span><i class="fa-solid fa-chart-simple"></i> ' . pf_money((float)($pl['volume24'] ?? 0)) . ' 24h</span>'
        . '<span><i class="fa-regular fa-calendar"></i> ' . sph_h($end) . '</span>'
        . ($pl && !empty($pl['url']) ? '<a href="' . sph_h($pl['url']) . '" target="_blank" rel="nofollow noopener">Trade <i class="fa-solid fa-arrow-up-right-from-square"></i></a>' : '')
        . '</div></article>';
}

/** Rich text from the CMS: plain text, paragraphs on empty lines, links clickable. */
function pfu_text(string $s): string
{
    $out = '';
    foreach (preg_split("/\n{2,}/", trim($s)) as $para) {
        if ($para === '') continue;
        $h = sph_h($para);
        $h = preg_replace('~\bhttps?://[^\s<]+~i', '<a href="$0" target="_blank" rel="noopener nofollow">$0</a>', $h);
        $out .= '<p>' . nl2br($h, false) . '</p>';
    }
    return $out;
}
