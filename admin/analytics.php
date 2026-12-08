<?php
/**
 * Admin → Analytics: who visits the site, from where, when, on which device — from site_visits (api/track.php).
 * Filters: date range, source, country, device, page, IP, visitor, member. CSV export of the visit log.
 */
require __DIR__ . '/includes/auth.php';
require_perm('analytics.view');

$range = (string)($_GET['range'] ?? '7d');
$today = date('Y-m-d');
$ranges = ['today' => [$today, $today], 'yesterday' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    '7d' => [date('Y-m-d', strtotime('-6 days')), $today], '30d' => [date('Y-m-d', strtotime('-29 days')), $today], '90d' => [date('Y-m-d', strtotime('-89 days')), $today]];
// dates typed in by hand (cfrom/cto) switch to a custom range
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['cfrom'] ?? '')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['cto'] ?? ''))) {
    $preset = $ranges[$range] ?? null;
    if ($range === 'custom' || !$preset || $_GET['cfrom'] !== $preset[0] || $_GET['cto'] !== $preset[1]) {
        $range = 'custom'; $_GET['range'] = 'custom'; $_GET['from'] = $_GET['cfrom']; $_GET['to'] = $_GET['cto'];
    }
}
unset($_GET['cfrom'], $_GET['cto']);
if ($range === 'custom') {
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : $ranges['7d'][0];
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : $today;
    if ($from > $to) [$from, $to] = [$to, $from];
} else {
    if (!isset($ranges[$range])) $range = '7d';
    [$from, $to] = $ranges[$range];
}
$f = ['source' => trim((string)($_GET['source'] ?? '')), 'country' => strtoupper(trim((string)($_GET['country'] ?? ''))), 'device' => trim((string)($_GET['device'] ?? '')),
    'path' => trim((string)($_GET['path'] ?? '')), 'ip' => trim((string)($_GET['ip'] ?? '')), 'visitor' => trim((string)($_GET['visitor'] ?? '')), 'user' => (int)($_GET['user'] ?? 0)];

$w = ['v.created_at >= ?', 'v.created_at < ? + INTERVAL 1 DAY'];
$p = [$from . ' 00:00:00', $to];
if ($f['source'] !== '') { $w[] = 'v.source = ?'; $p[] = $f['source']; }
if ($f['country'] !== '') { $w[] = 'v.country_code = ?'; $p[] = $f['country']; }
if ($f['device'] !== '') { $w[] = 'v.device = ?'; $p[] = $f['device']; }
if ($f['path'] !== '') { $w[] = 'v.path LIKE ?'; $p[] = '%' . addcslashes($f['path'], '%_\\') . '%'; }
if ($f['ip'] !== '') { $w[] = 'v.ip = ?'; $p[] = $f['ip']; }
if ($f['visitor'] !== '') { $w[] = 'v.visitor_id = ?'; $p[] = $f['visitor']; }
if ($f['user']) { $w[] = 'v.user_id = ?'; $p[] = $f['user']; }
$where = implode(' AND ', $w);

// CSV export of the visit log
if (($_GET['export'] ?? '') === 'csv') {
    audit('analytics.export', 'analytics', null, "$from → $to");
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="visits-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Time', 'IP', 'Country', 'Region', 'City', 'Device', 'Browser', 'OS', 'Screen', 'Language', 'Source', 'Medium', 'Campaign', 'Referrer', 'Page', 'Title', 'Visitor', 'Session', 'New visitor', 'Member ID', 'Member email']);
    $st = q("SELECT v.*, u.email FROM site_visits v LEFT JOIN users u ON u.id = v.user_id WHERE $where ORDER BY v.id DESC LIMIT 100000", $p);
    while ($r = $st->fetch()) {
        fputcsv($out, [$r['created_at'], $r['ip'], $r['country'], $r['region'], $r['city'], $r['device'], $r['browser'], $r['os'], $r['screen'], $r['lang'],
            $r['source'], $r['medium'], $r['campaign'], $r['referrer'], $r['path'], $r['title'], $r['visitor_id'], $r['session_id'], $r['is_new'] ? 'yes' : 'no', $r['user_id'], $r['email']]);
    }
    exit;
}

$k = q("SELECT COUNT(*) views, COUNT(DISTINCT visitor_id) visitors, COUNT(DISTINCT session_id) sessions,
               COUNT(DISTINCT CASE WHEN is_new = 1 THEN visitor_id END) new_visitors, COUNT(DISTINCT user_id) members, COUNT(DISTINCT ip) ips
        FROM site_visits v WHERE $where", $p)->fetch();
$bounce = (int)q("SELECT COUNT(*) FROM (SELECT session_id FROM site_visits v WHERE $where GROUP BY session_id HAVING COUNT(*) = 1) x", $p)->fetchColumn();
$live = q("SELECT COUNT(DISTINCT session_id) FROM site_visits WHERE created_at > NOW() - INTERVAL 5 MINUTE")->fetchColumn();
$liveRows = q("SELECT v.session_id, MAX(v.created_at) last_at, COUNT(*) n, SUBSTRING_INDEX(GROUP_CONCAT(v.path ORDER BY v.id DESC SEPARATOR '\n'), '\n', 1) path,
                      MAX(v.city) city, MAX(v.country) country, MAX(v.country_code) cc, MAX(v.device) device, MAX(v.source) source, MAX(v.ip) ip
               FROM site_visits v WHERE v.created_at > NOW() - INTERVAL 5 MINUTE GROUP BY v.session_id ORDER BY last_at DESC LIMIT 12")->fetchAll();

$days = [];
for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) $days[date('Y-m-d', $d)] = ['v' => 0, 'p' => 0];
foreach (q("SELECT DATE(created_at) d, COUNT(DISTINCT visitor_id) v, COUNT(*) p FROM site_visits v WHERE $where GROUP BY DATE(created_at)", $p)->fetchAll() as $r) {
    if (isset($days[$r['d']])) $days[$r['d']] = ['v' => (int)$r['v'], 'p' => (int)$r['p']];
}
$byHour = $from === $to;
if ($byHour) {
    $days = [];
    for ($i = 0; $i < 24; $i++) $days[sprintf('%02d:00', $i)] = ['v' => 0, 'p' => 0];
    foreach (q("SELECT HOUR(created_at) h, COUNT(DISTINCT visitor_id) v, COUNT(*) p FROM site_visits v WHERE $where GROUP BY HOUR(created_at)", $p)->fetchAll() as $r) {
        $days[sprintf('%02d:00', $r['h'])] = ['v' => (int)$r['v'], 'p' => (int)$r['p']];
    }
}
$maxP = max(1, max(array_column($days, 'p') ?: [1]));

$top = function (string $expr, string $extraWhere = '', int $limit = 10) use ($where, $p) {
    return q("SELECT $expr AS label, COUNT(DISTINCT visitor_id) visitors, COUNT(*) views FROM site_visits v WHERE $where $extraWhere
              GROUP BY label ORDER BY visitors DESC, views DESC LIMIT $limit", $p)->fetchAll();
};
$tables = [
    'Top pages' => ['rows' => $top('v.path', '', 15), 'filter' => 'path'],
    'Sources' => ['rows' => $top("v.source", 'AND v.is_entry = 1'), 'filter' => 'source'],
    'Source / medium' => ['rows' => $top("CONCAT(v.source, ' / ', v.medium)", 'AND v.is_entry = 1')],
    'Referring sites' => ['rows' => $top('v.ref_host', 'AND v.ref_host IS NOT NULL')],
    'Campaigns (UTM)' => ['rows' => $top('v.campaign', 'AND v.campaign IS NOT NULL')],
    'Landing pages' => ['rows' => $top('v.path', 'AND v.is_entry = 1'), 'filter' => 'path'],
    'Countries' => ['rows' => $top("CONCAT(COALESCE(v.country_code, '??'), '|', COALESCE(v.country, 'Unknown'))"), 'flag' => true],
    'Cities' => ['rows' => $top("CONCAT(COALESCE(v.city, 'Unknown'), ', ', COALESCE(v.country, ''))")],
    'Devices' => ['rows' => $top('v.device'), 'filter' => 'device'],
    'Browsers' => ['rows' => $top('v.browser')],
    'Operating systems' => ['rows' => $top('v.os')],
    'Screen sizes' => ['rows' => $top('v.screen', 'AND v.screen IS NOT NULL')],
];

$pg = paginate((int)$k['views'], 50);
$log = q("SELECT v.*, u.name AS uname, u.email AS uemail FROM site_visits v LEFT JOIN users u ON u.id = v.user_id WHERE $where ORDER BY v.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p)->fetchAll();

$qs = fn(array $over) => 'analytics.php?' . http_build_query(array_filter(array_merge($_GET, $over, ['page' => null]), fn($v) => $v !== null && $v !== '' && $v !== 0));
$num = fn($n) => number_format((int)$n);

layout_start('Analytics', 'analytics', 'Visitors, traffic sources, pages, locations and devices — ' . e(date('d M Y', strtotime($from))) . ($from !== $to ? ' to ' . e(date('d M Y', strtotime($to))) : ''),
    '<a class="btn btn-light" href="' . e($qs(['export' => 'csv'])) . '">' . icon('download', 16) . 'Export CSV</a>');
?>
<style>
.an-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:16px}
.an-kpi{background:#fff;border:1px solid var(--line,#E2E8F0);border-radius:14px;padding:14px 16px}
.an-kpi small{display:block;font-size:12px;color:#64748B;font-weight:600;text-transform:uppercase;letter-spacing:.04em}
.an-kpi strong{display:block;font-size:24px;margin-top:2px}
.an-kpi span{font-size:12px;color:#64748B}
.an-live strong{color:#059669}
.an-live strong::before{content:'';display:inline-block;width:9px;height:9px;border-radius:50%;background:#10B981;margin-right:8px;vertical-align:middle;box-shadow:0 0 0 4px rgba(16,185,129,.2)}
.an-chart{display:flex;align-items:flex-end;gap:3px;height:180px;padding:10px 4px 0}
.an-col{flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;height:100%;min-width:0;position:relative}
.an-col b{display:block;width:100%;max-width:34px;background:linear-gradient(180deg,#818CF8,#6366F1);border-radius:5px 5px 0 0;min-height:2px}
.an-col i{display:block;width:100%;max-width:34px;background:#C7D2FE;border-radius:5px 5px 0 0;position:absolute;bottom:0;min-height:0}
.an-col:hover b{background:#4F46E5}
.an-col em{font-style:normal;font-size:10px;color:#94A3B8;margin-top:4px;white-space:nowrap}
.an-legend{display:flex;gap:14px;font-size:12px;color:#64748B;margin-top:8px}
.an-legend span::before{content:'';display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:6px;vertical-align:-1px;background:#C7D2FE}
.an-legend span.v::before{background:#6366F1}
.an-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px}
.an-t td.bar{position:relative}
.an-t td .barfill{position:absolute;left:0;top:6px;bottom:6px;background:#EEF2FF;border-radius:6px;z-index:0}
.an-t td .lab{position:relative;z-index:1;word-break:break-all}
.an-filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:14px 16px}
.an-filters input,.an-filters select{height:36px;padding:0 10px;border:1px solid #E2E8F0;border-radius:9px;font-size:13px;background:#fff}
.an-chip{display:inline-flex;gap:6px;align-items:center;font-size:12px;background:#EEF2FF;color:#3730A3;border-radius:999px;padding:4px 10px;margin:0 6px 6px 0}
.an-chip a{color:#3730A3;font-weight:700}
</style>

<div class="card mb">
    <form class="an-filters" method="get">
        <span style="display:inline-flex;gap:4px;flex-wrap:wrap">
        <?php foreach (['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => '7 days', '30d' => '30 days', '90d' => '90 days'] as $kk => $l): ?>
            <a class="btn btn-sm <?= $range === $kk ? 'btn-primary' : 'btn-light' ?>" href="<?= e($qs(['range' => $kk, 'from' => null, 'to' => null])) ?>"><?= $l ?></a><?php endforeach; ?>
        </span>
        <input type="hidden" name="range" value="<?= e($range) ?>">
        <?php if ($range === 'custom'): ?><input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>"><?php endif; ?>
        <input type="date" name="cfrom" value="<?= e($from) ?>" title="From"> <input type="date" name="cto" value="<?= e($to) ?>" title="To">
        <input type="text" name="path" value="<?= e($f['path']) ?>" placeholder="Page contains…">
        <input type="text" name="source" value="<?= e($f['source']) ?>" placeholder="Source (google…)" style="width:130px">
        <input type="text" name="country" value="<?= e($f['country']) ?>" placeholder="Country code" style="width:110px">
        <select name="device"><option value="">All devices</option><?php foreach (['Desktop', 'Mobile', 'Tablet'] as $dv): ?><option <?= $f['device'] === $dv ? 'selected' : '' ?>><?= $dv ?></option><?php endforeach; ?></select>
        <input type="text" name="ip" value="<?= e($f['ip']) ?>" placeholder="IP address" style="width:140px">
        <?php if ($f['visitor']): ?><input type="hidden" name="visitor" value="<?= e($f['visitor']) ?>"><?php endif; ?>
        <?php if ($f['user']): ?><input type="hidden" name="user" value="<?= (int)$f['user'] ?>"><?php endif; ?>
        <button class="btn btn-primary btn-sm"><?= icon('search', 14) ?>Apply</button>
        <a class="btn btn-light btn-sm" href="analytics.php">Reset</a>
    </form>
    <?php $active = array_filter($f); if ($active): ?><div style="padding:0 16px 10px">
        <?php foreach ($active as $kk => $vv): ?><span class="an-chip"><?= e($kk) ?>: <?= e((string)$vv) ?> <a href="<?= e($qs([$kk => null])) ?>" aria-label="Remove filter">×</a></span><?php endforeach; ?>
    </div><?php endif; ?>
</div>

<div class="an-kpis">
    <div class="an-kpi an-live"><small>On the site now</small><strong><?= $num($live) ?></strong><span>last 5 minutes</span></div>
    <div class="an-kpi"><small>Visitors</small><strong><?= $num($k['visitors']) ?></strong><span><?= $num($k['new_visitors']) ?> new · <?= $num(max(0, $k['visitors'] - $k['new_visitors'])) ?> returning</span></div>
    <div class="an-kpi"><small>Visits (sessions)</small><strong><?= $num($k['sessions']) ?></strong><span><?= $k['sessions'] ? round($bounce / $k['sessions'] * 100) : 0 ?>% left after 1 page</span></div>
    <div class="an-kpi"><small>Page views</small><strong><?= $num($k['views']) ?></strong><span><?= $k['sessions'] ? number_format($k['views'] / $k['sessions'], 1) : '0' ?> pages per visit</span></div>
    <div class="an-kpi"><small>Signed-in members</small><strong><?= $num($k['members']) ?></strong><span>visited in this period</span></div>
    <div class="an-kpi"><small>Unique IPs</small><strong><?= $num($k['ips']) ?></strong><span>different networks</span></div>
</div>

<div class="card mb"><div class="card-head"><h2><?= $byHour ? 'Visitors by hour' : 'Visitors per day' ?></h2><span class="muted small">Hover a bar for numbers</span></div>
    <div class="card-body">
        <div class="an-chart">
            <?php $n = count($days); $i = 0; foreach ($days as $label => $d): $i++; ?>
                <div class="an-col" title="<?= e($byHour ? $label : date('D, d M', strtotime($label))) ?>: <?= $d['v'] ?> visitors, <?= $d['p'] ?> page views">
                    <i style="height:<?= round($d['p'] / $maxP * 100) ?>%"></i>
                    <b style="height:<?= round($d['v'] / $maxP * 100) ?>%;position:relative;z-index:1"></b>
                    <em><?= ($n <= 31 || $i % (int)ceil($n / 15) === 1) ? e($byHour ? substr($label, 0, 2) : date($n > 31 ? 'd/m' : 'd M', strtotime($label))) : '&nbsp;' ?></em>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="an-legend"><span class="v">Visitors</span><span>Page views</span></div>
    </div>
</div>

<?php if ($liveRows): ?>
<div class="card mb"><div class="card-head"><h2>Live now</h2><span class="muted small">Active in the last 5 minutes</span></div>
    <div class="table-wrap"><table><thead><tr><th>Last seen</th><th>Page</th><th>Location</th><th>Device</th><th>Source</th><th>IP</th></tr></thead><tbody>
    <?php foreach ($liveRows as $r): ?>
        <tr><td class="small nowrap"><?= e(time_ago($r['last_at'])) ?> · <?= (int)$r['n'] ?> pages</td><td class="small"><?= e($r['path']) ?></td>
            <td class="small"><?= flag($r['cc']) ?> <?= e(location_str($r['city'], $r['country'])) ?></td><td class="small"><?= e((string)$r['device']) ?></td>
            <td class="small"><?= e((string)$r['source']) ?></td><td class="small mono"><a href="<?= e($qs(['ip' => $r['ip']])) ?>"><?= e((string)$r['ip']) ?></a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
<?php endif; ?>

<div class="an-grid mb">
<?php foreach ($tables as $title => $t): $maxV = max(1, max(array_column($t['rows'], 'visitors') ?: [1])); ?>
    <div class="card"><div class="card-head"><h2><?= e($title) ?></h2></div>
        <div class="table-wrap"><table class="an-t"><thead><tr><th>&nbsp;</th><th class="text-right">Visitors</th><th class="text-right">Views</th></tr></thead><tbody>
        <?php if (!$t['rows']): ?><tr><td colspan="3" class="muted small">No data yet.</td></tr><?php endif; ?>
        <?php foreach ($t['rows'] as $r): $label = (string)$r['label'];
            if (!empty($t['flag'])) { [$cc, $cn] = array_pad(explode('|', $label, 2), 2, ''); $show = flag($cc) . ' ' . e($cn); $fv = $cc !== '??' ? $cc : ''; $fk = 'country'; }
            else { $show = e($label !== '' ? $label : '(none)'); $fv = $label; $fk = $t['filter'] ?? null; } ?>
            <tr><td class="bar small"><span class="barfill" style="width:<?= round($r['visitors'] / $maxV * 100) ?>%"></span>
                <span class="lab"><?= $fk && $fv !== '' ? '<a href="' . e($qs([$fk => $fv])) . '">' . $show . '</a>' : $show ?></span></td>
                <td class="text-right small"><?= $num($r['visitors']) ?></td><td class="text-right small muted"><?= $num($r['views']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div></div>
<?php endforeach; ?>
</div>

<div class="card">
    <div class="card-head"><h2>Visit log</h2><span class="muted small"><?= $num($k['views']) ?> page views · click an IP, visitor or member to see only them</span></div>
    <div class="table-wrap"><table><thead><tr><th>Time</th><th>Page</th><th>Source</th><th>Location</th><th>Device</th><th>IP</th><th>Visitor</th></tr></thead><tbody>
    <?php if (!$log): ?><tr><td colspan="7" class="muted">No visits recorded for these filters yet. Data appears as soon as people open the site.</td></tr><?php endif; ?>
    <?php foreach ($log as $r): ?>
        <tr>
            <td class="small nowrap"><?= e(fmt_dt($r['created_at'], 'd M, H:i:s')) ?></td>
            <td class="small" style="max-width:280px"><a href="<?= e(SPH_SITE_URL . $r['path']) ?>" target="_blank" rel="noopener"><?= e(mb_strimwidth($r['path'], 0, 60, '…')) ?></a>
                <?= $r['is_entry'] ? '<span class="badge">entry</span>' : '' ?><?php if ($r['title']): ?><br><span class="muted"><?= e(mb_strimwidth($r['title'], 0, 60, '…')) ?></span><?php endif; ?></td>
            <td class="small"><?= e((string)$r['source']) ?><span class="muted"> / <?= e((string)$r['medium']) ?></span>
                <?php if ($r['campaign']): ?><br><span class="muted">📣 <?= e($r['campaign']) ?></span><?php endif; ?>
                <?php if ($r['referrer']): ?><br><span class="muted" title="<?= e($r['referrer']) ?>"><?= e(mb_strimwidth($r['referrer'], 0, 40, '…')) ?></span><?php endif; ?></td>
            <td class="small"><?= flag($r['country_code']) ?> <?= e(location_str($r['city'], $r['country'])) ?><?= $r['region'] ? '<br><span class="muted">' . e($r['region']) . '</span>' : '' ?></td>
            <td class="small"><?= e($r['device'] . ' · ' . $r['browser']) ?><br><span class="muted"><?= e((string)$r['os']) ?><?= $r['screen'] ? ' · ' . e($r['screen']) : '' ?><?= $r['lang'] ? ' · ' . e($r['lang']) : '' ?></span></td>
            <td class="small mono"><a href="<?= e($qs(['ip' => $r['ip']])) ?>"><?= e((string)$r['ip']) ?></a></td>
            <td class="small"><a class="mono" href="<?= e($qs(['visitor' => $r['visitor_id']])) ?>" title="All pages of this visitor"><?= e(substr($r['visitor_id'], 0, 8)) ?></a><?= $r['is_new'] ? ' <span class="badge b-green">new</span>' : '' ?>
                <?php if ($r['user_id']): ?><br><?php if (can('users.view')): ?><a href="user-view.php?id=<?= (int)$r['user_id'] ?>"><?= e((string)$r['uname']) ?></a><?php else: ?><?= e((string)$r['uname']) ?><?php endif; ?>
                    · <a href="<?= e($qs(['user' => (int)$r['user_id']])) ?>">filter</a><?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?= render_pagination($pg) ?>
</div>
<?php layout_end();
