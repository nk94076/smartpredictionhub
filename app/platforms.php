<?php
/**
 * Prediction-market platform directory (/prediction-markets).
 *
 *  1. pf_fetch_llama()  — every hour (from app/cron/refresh-markets.php): downloads DefiLlama's public data
 *     (protocols, volume, open interest, fees) for the "Prediction Market" category into app/cache/platforms-llama.json.
 *  2. pf_compose()      — after every fetch and every admin save: merges that file with the admin settings
 *     (table platform_directory: geos, SPH score, affiliate link, hidden, manual platforms) and member review
 *     ratings into app/cache/platforms.json. The public page only reads that file, so it works without MySQL.
 */
if (!defined('SPH_APP')) { http_response_code(404); exit; }

require_once __DIR__ . '/markets/config.php';
require_once __DIR__ . '/markets/http.php';

defined('PF_REFRESH_EVERY') || define('PF_REFRESH_EVERY', 3600);
const PF_LLAMA_FILE = MK_CACHE_DIR . '/platforms-llama.json';
const PF_FILE = MK_CACHE_DIR . '/platforms.json';
const PF_LLAMA_API = 'https://api.llama.fi';
const PF_CATEGORY = 'Prediction Market';

/** Platforms that DefiLlama does not track (added once by pf_seed(); admins can edit or add more). */
const PF_MANUAL_SEED = [
    'm:predictit'  => ['PredictIt', 'https://www.predictit.org', '/assets/img/logos/predictit.png', 'US', 'predictit'],
    'm:robinhood'  => ['Robinhood Prediction Markets', 'https://robinhood.com/us/en/prediction-markets/', '', 'US', 'robinhood'],
    'm:crypto-com' => ['Crypto.com Predictions', 'https://crypto.com/us/prediction', '', 'US', 'crypto-com'],
    'm:draftkings' => ['DraftKings Predictions', 'https://predictions.draftkings.com', '', 'US', 'draftkings'],
    'm:fanduel'    => ['FanDuel Predicts', 'https://www.fanduel.com/predicts', '', 'US', 'fanduel'],
    'm:novig'      => ['Novig', 'https://novig.us', '', 'US', 'novig'],
    'm:prophetx'   => ['ProphetX', 'https://www.prophetx.co', '', 'US', 'prophetx'],
];

/** Geos and review pages for DefiLlama platforms we already cover (added once, editable in admin). */
const PF_LLAMA_SEED = [
    'll:6689'           => ['US', 'kalshi'],          // Kalshi
    'parent#polymarket' => ['Global, US', 'polymarket'],
    'll:7656'           => ['US', null],              // Polymarket US
    'll:711'            => ['Global', null],          // Polymarket International
    'll:5181'           => ['Global', 'limitless'],   // Limitless Exchange
];

// ---------------------------------------------------------------- fetch (DefiLlama)

/** Download DefiLlama data. Returns the number of platforms, or throws when the main lists fail. */
function pf_fetch_llama(bool $verbose = false): int
{
    @ini_set('memory_limit', '768M');
    $q = '?excludeTotalDataChart=true&excludeTotalDataChartBreakdown=true';
    $lite = mk_get_json(PF_LLAMA_API . '/lite/protocols2?b=2', 3, 60);
    if (!$lite || empty($lite['protocols'])) throw new RuntimeException('DefiLlama protocol list unavailable');

    $items = [];
    $parentsUsed = [];
    foreach ($lite['protocols'] as $p) {
        if (($p['category'] ?? '') !== PF_CATEGORY) continue;
        $id = (string)($p['defillamaId'] ?? '');
        if ($id === '') continue;
        $items['ll:' . $id] = [
            'key' => 'll:' . $id, 'name' => (string)$p['name'], 'llslug' => pf_slugify((string)$p['name']), 'logo' => (string)($p['logo'] ?? ''),
            'url' => (string)($p['url'] ?? ''), 'chains' => array_values((array)($p['chains'] ?? [])),
            'parent' => $p['parentProtocol'] ?? null, 'listed' => (int)($p['listedAt'] ?? 0),
            'tvl' => (float)($p['tvl'] ?? 0), 'vol24' => 0.0, 'vol7' => 0.0, 'vol30' => 0.0, 'volAll' => 0.0,
            'ch1d' => null, 'ch7d' => null, 'ch30d' => null, 'oi' => 0.0, 'fees24' => 0.0, 'fees30' => 0.0, 'dc' => false,
        ];
    }
    unset($lite['chains'], $lite['protocolCategories']);
    $parentsMeta = [];
    foreach ($lite['parentProtocols'] ?? [] as $pp) $parentsMeta[$pp['id']] = $pp;
    unset($lite);

    // Volume (DefiLlama "dexs" overview also holds prediction-market volume). Required.
    $dexs = mk_get_json(PF_LLAMA_API . '/overview/dexs' . $q, 3, 90);
    if (!$dexs || !isset($dexs['protocols'])) throw new RuntimeException('DefiLlama volume data unavailable');
    foreach ($dexs['protocols'] as $d) {
        $k = 'll:' . ($d['defillamaId'] ?? $d['id'] ?? '');
        if (!isset($items[$k])) {
            if (($d['category'] ?? '') !== PF_CATEGORY) continue;
            $items[$k] = ['key' => $k, 'name' => (string)($d['displayName'] ?? $d['name']), 'llslug' => (string)($d['slug'] ?? pf_slugify((string)$d['name'])), 'logo' => (string)($d['logo'] ?? ''), 'url' => '',
                'chains' => [], 'parent' => $d['parentProtocol'] ?? null, 'listed' => 0, 'tvl' => 0.0, 'oi' => 0.0, 'fees24' => 0.0, 'fees30' => 0.0];
        }
        $it = &$items[$k];
        if (!empty($d['slug'])) $it['llslug'] = (string)$d['slug'];
        $it['vol24'] = (float)($d['total24h'] ?? 0);
        $it['vol7'] = (float)($d['total7d'] ?? 0);
        $it['vol30'] = (float)($d['total30d'] ?? 0);
        $it['volAll'] = (float)($d['totalAllTime'] ?? 0);
        $it['ch1d'] = isset($d['change_1d']) ? (float)$d['change_1d'] : null;
        $it['ch7d'] = isset($d['change_7dover7d']) ? (float)$d['change_7dover7d'] : null;
        $it['ch30d'] = isset($d['change_30dover30d']) ? (float)$d['change_30dover30d'] : null;
        $it['dc'] = !empty($d['doublecounted']);
        if (!$it['chains'] && !empty($d['chains'])) $it['chains'] = array_values($d['chains']);
        unset($it);
    }
    unset($dexs);

    // Open interest and fees are optional extras.
    $oi = mk_get_json(PF_LLAMA_API . '/overview/open-interest' . $q, 2, 60);
    foreach ($oi['protocols'] ?? [] as $d) {
        $k = 'll:' . ($d['defillamaId'] ?? $d['id'] ?? '');
        if (isset($items[$k])) $items[$k]['oi'] = (float)($d['total24h'] ?? 0);
    }
    unset($oi);
    $fees = mk_get_json(PF_LLAMA_API . '/overview/fees' . $q, 2, 90);
    foreach ($fees['protocols'] ?? [] as $d) {
        $k = 'll:' . ($d['defillamaId'] ?? $d['id'] ?? '');
        if (isset($items[$k])) {
            $items[$k]['fees24'] = (float)($d['total24h'] ?? 0);
            $items[$k]['fees30'] = (float)($d['total30d'] ?? 0);
        }
    }
    unset($fees);

    foreach ($items as $it) if ($it['parent']) $parentsUsed[$it['parent']] = true;
    $parents = [];
    foreach (array_keys($parentsUsed) as $pk) {
        $m = $parentsMeta[$pk] ?? [];
        $parents[$pk] = [
            'key' => $pk, 'name' => (string)($m['name'] ?? ucwords(str_replace('-', ' ', substr($pk, 7)))),
            'logo' => (string)($m['logo'] ?? ''), 'url' => (string)($m['url'] ?? ''), 'chains' => array_values((array)($m['chains'] ?? [])),
        ];
    }

    $out = ['updated' => time(), 'source' => 'DefiLlama', 'items' => $items, 'parents' => $parents];
    $tmp = PF_LLAMA_FILE . '.tmp';
    if (file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false || !rename($tmp, PF_LLAMA_FILE)) {
        throw new RuntimeException('Cannot write ' . PF_LLAMA_FILE);
    }
    if ($verbose) echo 'Platforms: ', count($items), ' from DefiLlama (', count($parents), " parent groups)\n";
    return count($items);
}

/** Fetch when the DefiLlama copy is older than PF_REFRESH_EVERY. Returns true when it fetched. */
function pf_refresh_if_stale(bool $verbose = false): bool
{
    if (is_file(PF_LLAMA_FILE) && time() - filemtime(PF_LLAMA_FILE) < PF_REFRESH_EVERY) return false;
    try {
        pf_fetch_llama($verbose);
        return true;
    } catch (Throwable $e) {
        error_log('platforms refresh: ' . $e->getMessage());
        if ($verbose) echo 'Platforms refresh failed: ', $e->getMessage(), "\n";
        @touch(PF_LLAMA_FILE); // try again in an hour, not every 5 minutes
        return false;
    }
}

// ---------------------------------------------------------------- compose (needs the database)

function pf_slugify(string $s): string
{
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s)), '-') ?: 'platform';
}

function pf_split_list(?string $s): array
{
    $out = [];
    foreach (preg_split('/\s*,\s*/', trim((string)$s)) ?: [] as $v) {
        $v = trim($v);
        if ($v !== '' && !in_array($v, $out, true)) $out[] = mb_substr($v, 0, 40);
    }
    return $out;
}

/** True when a platform only runs on its own servers (no blockchain). */
function pf_is_offchain(array $chains): bool
{
    return !$chains || $chains === ['Off Chain'];
}

/** Admin settings for every platform: [key => row]. */
function pf_overrides(): array
{
    $ov = [];
    foreach (q('SELECT * FROM platform_directory')->fetchAll() as $r) $ov[$r['pkey']] = $r;
    return $ov;
}

/** Published member review stats: [slug => [avg, count]]. */
function pf_review_stats(): array
{
    $out = [];
    foreach (q("SELECT platform, AVG(rating) a, COUNT(*) c FROM platform_reviews WHERE status = 'published' GROUP BY platform")->fetchAll() as $r) {
        $out[$r['platform']] = [round((float)$r['a'], 1), (int)$r['c']];
    }
    return $out;
}

/**
 * All platforms with admin settings applied (also the hidden ones — the admin screen needs them).
 * Returns top-level rows (parents with 'children', single platforms, manual platforms).
 */
function pf_rows(?array $ov = null, bool $withHidden = true): array
{
    require_once __DIR__ . '/reviews.php';
    require_once __DIR__ . '/profiles.php';
    $ov = $ov ?? pf_overrides();
    $ll = is_file(PF_LLAMA_FILE) ? json_decode((string)file_get_contents(PF_LLAMA_FILE), true) : null;
    $items = $ll['items'] ?? [];
    $parents = $ll['parents'] ?? [];
    $stars = pf_review_stats();

    $apply = function (array $r) use ($ov, $stars): array {
        $o = $ov[$r['key']] ?? null;
        $r['site'] = $r['url'];
        if ($o) {
            if ($o['name'] !== null && $o['name'] !== '') $r['name'] = $o['name'];
            if ($o['logo'] !== null && $o['logo'] !== '') $r['logo'] = $o['logo'];
            if ($o['site_url'] !== null && $o['site_url'] !== '') $r['site'] = $o['site_url'];
            if ($o['chains'] !== null && $o['chains'] !== '') $r['chains'] = pf_split_list($o['chains']);
        }
        $r['go'] = ($o['affiliate_url'] ?? '') ?: $r['site'];
        $r['geos'] = pf_split_list($o['geos'] ?? '');
        $r['geoAuto'] = false;
        if (!$r['geos'] && !pf_is_offchain($r['chains'] ?? [])) { $r['geos'] = ['Global']; $r['geoAuto'] = true; }
        $r['score'] = isset($o['sph_score']) && $o['sph_score'] !== null ? (float)$o['sph_score'] : null;
        $slug = $o['review_slug'] ?? null;
        $r['review'] = $slug && isset(REVIEW_PLATFORMS[$slug]) ? $slug : null;
        $r['reviewUrl'] = $r['review'] ? review_platform_url($r['review']) : null;
        if ($r['score'] === null && $r['review'] && ($prof = profile_get($r['review'])) && isset($prof['score'])) $r['score'] = (float)$prof['score'];
        [$r['stars'], $r['reviews']] = $r['review'] ? ($stars[$r['review']] ?? [null, 0]) : [null, 0];
        $r['desc'] = (string)($o['description'] ?? '');
        $r['hidden'] = !empty($o['hidden']);
        $r['pinned'] = !empty($o['pinned']);
        $r['edited'] = (bool)$o;
        return $r;
    };

    $rows = [];
    $kids = [];
    foreach ($items as $k => $it) {
        $it = $apply($it + ['manual' => false]);
        if (!$withHidden && $it['hidden']) continue;
        if (!empty($it['parent']) && isset($parents[$it['parent']])) $kids[$it['parent']][] = $it;
        else $rows[$k] = $it;
    }
    foreach ($kids as $pk => $list) {
        if (count($list) === 1) { $rows[$list[0]['key']] = $list[0]; continue; } // a group of one is just that platform
        usort($list, fn($a, $b) => $b['vol30'] <=> $a['vol30']);
        $p = $parents[$pk] + ['manual' => false, 'parent' => null, 'listed' => 0, 'dc' => false];
        foreach (['tvl', 'vol24', 'vol7', 'vol30', 'volAll', 'oi', 'fees24', 'fees30'] as $f) {
            $p[$f] = array_sum(array_map(fn($c) => $c['dc'] && in_array($f, ['vol24', 'vol7', 'vol30', 'volAll'], true) ? 0 : (float)$c[$f], $list));
        }
        // change = weighted by each child's volume
        foreach (['ch1d' => 'vol24', 'ch7d' => 'vol7', 'ch30d' => 'vol30'] as $ch => $vol) {
            $w = 0; $s = 0;
            foreach ($list as $c) if ($c[$ch] !== null && $c[$vol] > 0) { $w += $c[$vol]; $s += $c[$ch] * $c[$vol]; }
            $p[$ch] = $w > 0 ? round($s / $w, 2) : null;
        }
        if (!$p['chains']) $p['chains'] = array_values(array_unique(array_merge(...array_map(fn($c) => $c['chains'], $list))));
        $p = $apply($p);
        if (!$withHidden && $p['hidden']) continue;
        if (empty($ov[$pk]['geos'])) {
            $g = array_values(array_unique(array_merge(...array_map(fn($c) => $c['geos'], $list))));
            if ($g) { $p['geos'] = $g; $p['geoAuto'] = !array_filter($list, fn($c) => !$c['geoAuto']); }
        }
        $p['children'] = $list;
        $rows[$pk] = $p;
    }
    foreach ($ov as $k => $o) {
        if (!$o['is_manual']) continue;
        $m = $apply(['key' => $k, 'name' => (string)$o['name'], 'logo' => (string)$o['logo'], 'url' => (string)$o['site_url'],
            'chains' => pf_split_list($o['chains'] ?: 'Off Chain'), 'parent' => null, 'listed' => 0, 'tvl' => 0.0, 'vol24' => 0.0, 'vol7' => 0.0,
            'vol30' => 0.0, 'volAll' => 0.0, 'ch1d' => null, 'ch7d' => null, 'ch30d' => null, 'oi' => 0.0, 'fees24' => 0.0, 'fees30' => 0.0,
            'dc' => false, 'manual' => true]);
        if (!$withHidden && $m['hidden']) continue;
        $rows[$k] = $m;
    }
    foreach ($rows as &$r) $r['children'] = $r['children'] ?? [];
    unset($r);
    uasort($rows, fn($a, $b) => (int)$b['pinned'] <=> (int)$a['pinned'] ?: $b['vol30'] <=> $a['vol30'] ?: max($b['oi'], $b['tvl']) <=> max($a['oi'], $a['tvl']) ?: strcasecmp($a['name'], $b['name']));
    return [$rows, (int)($ll['updated'] ?? 0)];
}

/** Rebuild app/cache/platforms.json (what the public page reads). */
function pf_compose(): int
{
    [$rows, $updated] = pf_rows(null, false);
    $keep = ['key', 'slug', 'llslugs', 'review', 'name', 'logo', 'site', 'go', 'chains', 'geos', 'geoAuto', 'score', 'stars', 'reviews', 'reviewUrl', 'desc', 'manual',
        'pinned', 'tvl', 'vol24', 'vol7', 'vol30', 'volAll', 'ch1d', 'ch7d', 'ch30d', 'oi', 'fees24', 'fees30', 'dc'];
    $slim = function (array $r) use ($keep): array {
        $o = array_intersect_key($r, array_flip($keep));
        foreach (['tvl', 'vol24', 'vol7', 'vol30', 'volAll', 'oi', 'fees24', 'fees30'] as $f) $o[$f] = round((float)$o[$f]);
        return $o;
    };
    $list = [];
    $used = [];
    foreach ($rows as $r) {
        // page slug: the review slug (kalshi, polymarket…) or the name; unique
        $base = $r['review'] ?: pf_slugify(str_starts_with($r['key'], 'parent#') ? substr($r['key'], 7) : $r['name']);
        $slug = $base;
        for ($i = 2; isset($used[$slug]); $i++) $slug = $base . '-' . $i;
        $used[$slug] = true;
        $r['slug'] = $slug;
        $r['llslugs'] = $r['children'] ? array_values(array_filter(array_map(fn($c) => $c['llslug'] ?? null, $r['children']))) : (isset($r['llslug']) ? [$r['llslug']] : []);
        $o = $slim($r);
        $o['children'] = array_map(function ($c) use ($slim) { $c['llslugs'] = isset($c['llslug']) ? [$c['llslug']] : []; return $slim($c); }, $r['children']);
        $list[] = $o;
    }
    $out = ['updated' => $updated, 'composed' => time(), 'source' => 'DefiLlama', 'platforms' => $list];
    $tmp = PF_FILE . '.tmp';
    if (file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false) rename($tmp, PF_FILE);
    return count($list);
}

/** Default manual platforms + geos/review links for known ones. Runs once (setting platforms_v1). */
function pf_seed(): array
{
    if (q("SELECT v FROM cms_settings WHERE k = 'platforms_v1'")->fetchColumn() === '1') return [];
    foreach (PF_MANUAL_SEED as $k => [$name, $url, $logo, $geos, $slug]) {
        q("INSERT IGNORE INTO platform_directory (pkey, name, site_url, logo, geos, review_slug, chains, is_manual) VALUES (?, ?, ?, ?, ?, ?, 'Off Chain', 1)",
            [$k, $name, $url, $logo ?: null, $geos, $slug]);
    }
    foreach (PF_LLAMA_SEED as $k => [$geos, $slug]) {
        q('INSERT IGNORE INTO platform_directory (pkey, geos, review_slug) VALUES (?, ?, ?)', [$k, $geos, $slug]);
    }
    $mid = q("SELECT id FROM admin_roles WHERE name = 'Manager'")->fetchColumn();
    if ($mid) q("INSERT IGNORE INTO admin_role_permissions (role_id, perm) VALUES (?, 'platforms.manage')", [$mid]);
    q("INSERT INTO cms_settings (k, v) VALUES ('platforms_v1', '1') ON DUPLICATE KEY UPDATE v = '1'");
    $log = ['Platform directory: ' . count(PF_MANUAL_SEED) . ' platforms not tracked by DefiLlama added'];

    // A header edited in Admin → Header & Footer does not get index.html's new "All Markets" link — add it there too.
    $hdr = function_exists('cms_setting_get') ? (string)cms_setting_get('chrome_header', '') : '';
    if ($hdr !== '' && strpos($hdr, 'href="/prediction-markets"') === false) {
        $item = '<a href="/prediction-markets" class="flex items-start gap-4 p-4 rounded-xl hover:bg-primary/10 transition">'
            . '<i class="fa-solid fa-layer-group text-primary text-xl mt-1"></i><div><h4 class="text-white font-semibold">All Markets</h4>'
            . '<p class="text-[#9A94BE] text-sm">Every platform: volume, liquidity, ratings</p></div></a>' . "\n";
        $new = preg_replace('~(<a href="/markets"\s+class="flex items-start)~', $item . '$1', $hdr, 1, $n1);
        $new = preg_replace('~(<a href="/markets" class="block[^"]*">All live markets</a>)~',
            '<a href="/prediction-markets" class="block text-[#B8B4D9] hover:text-primary">All Markets (platforms)</a>' . "\n" . '$1', $new, 1, $n2);
        if ($n1 + $n2 > 0) {
            cms_setting_set('chrome_header', $new);
            cms_publish_cache();
            $log[] = 'All Markets link added to the edited header';
        } else {
            $log[] = 'Note: the header was edited in Admin — add a menu link to /prediction-markets in Admin → Header & Footer.';
        }
    }
    return $log;
}

// ---------------------------------------------------------------- public helpers (no database)

/** The composed list for the public page. */
function pf_public(): array
{
    static $d = null;
    if ($d !== null) return $d;
    $d = is_file(PF_FILE) ? json_decode((string)file_get_contents(PF_FILE), true) : null;
    if (!is_array($d)) return $d = ['updated' => 0, 'platforms' => []];
    // reviewed platforms use their own brand logo (assets/img/logos/<review slug>.png)
    $brand = function (array &$p): void {
        $r = (string)($p['review'] ?? '');
        if ($r !== '' && preg_match('/^[a-z0-9-]+$/', $r) && is_file(dirname(__DIR__) . "/assets/img/logos/$r.png")) $p['logo'] = "/assets/img/logos/$r.png";
    };
    foreach ($d['platforms'] as &$p) {
        $brand($p);
        foreach ($p['children'] ?? [] as &$c) $brand($c);
        unset($c);
    }
    unset($p);
    return $d;
}

function pf_money(?float $v): string
{
    if ($v === null || $v <= 0) return '—';
    if ($v >= 1e9) return '$' . number_format($v / 1e9, $v >= 1e10 ? 1 : 2) . 'B';
    if ($v >= 1e6) return '$' . number_format($v / 1e6, $v >= 1e8 ? 0 : 1) . 'M';
    if ($v >= 1e3) return '$' . number_format($v / 1e3, 0) . 'K';
    return '$' . number_format($v, 0);
}

/** Liquidity shown on the page: open interest when the platform reports it, otherwise TVL (money locked in its markets). */
function pf_liquidity(array $p): float
{
    return (float)($p['oi'] > 0 ? $p['oi'] : $p['tvl']);
}

/** One platform of the public list by its page slug, with its rank (1 = biggest). */
function pf_find(string $slug): ?array
{
    foreach (pf_public()['platforms'] ?? [] as $i => $p) {
        if (($p['slug'] ?? '') === $slug) return $p + ['rank' => $i + 1];
    }
    return null;
}

/**
 * Daily history from DefiLlama for a platform (several DefiLlama slugs are summed, e.g. Polymarket US + International).
 * Returns ['volume' => [[ts, value], …], 'oi' => …, 'fees' => …, 'updated' => ts]. Cached for 3 hours.
 */
function pf_history(array $llslugs): array
{
    $llslugs = array_values(array_unique(array_filter(array_map(fn($s) => preg_replace('/[^a-z0-9.-]/', '', strtolower((string)$s)), $llslugs))));
    $empty = ['volume' => [], 'oi' => [], 'fees' => [], 'updated' => time()];
    if (!$llslugs) return $empty;
    $dir = MK_CACHE_DIR . '/history';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $file = $dir . '/' . md5(implode(',', $llslugs)) . '.json';
    if (is_file($file) && time() - filemtime($file) < 3 * 3600 && ($c = json_decode((string)file_get_contents($file), true))) return $c;

    $today = strtotime('today UTC');
    $out = $empty;
    $any = false;
    foreach (['volume' => 'dexs', 'oi' => 'open-interest', 'fees' => 'fees'] as $key => $type) {
        $sum = [];
        foreach ($llslugs as $s) {
            $d = mk_get_json(PF_LLAMA_API . '/summary/' . $type . '/' . rawurlencode($s) . '?excludeTotalDataChartBreakdown=true', 1, 20);
            foreach ($d['totalDataChart'] ?? [] as $pt) {
                $ts = (int)$pt[0];
                if ($ts >= $today) continue; // today's number is still incomplete
                $sum[$ts] = ($sum[$ts] ?? 0) + (float)$pt[1];
                $any = true;
            }
        }
        ksort($sum);
        foreach ($sum as $ts => $v) $out[$key][] = [$ts, round($v)];
    }
    if ($any || !is_file($file)) @file_put_contents($file, json_encode($out));
    elseif (is_file($file)) { @touch($file); return json_decode((string)file_get_contents($file), true) ?: $out; }
    return $out;
}
