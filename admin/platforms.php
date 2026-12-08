<?php
/** Admin → Platforms: the All Markets list (/prediction-markets) — geos, SPH score, affiliate links, hide/feature, manual platforms. */
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../app/platforms.php';
require_perm('platforms.manage');

$back = 'platforms.php?' . http_build_query(array_intersect_key($_GET, array_flip(['q', 'show', 'page'])));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf($back);
    $action = (string)($_POST['action'] ?? '');
    $key = (string)($_POST['key'] ?? '');
    $me = current_admin()['id'];
    if ($action === 'refresh') {
        try {
            $n = pf_fetch_llama();
            pf_compose();
            audit('platforms.refresh', 'platforms', null, $n . ' platforms from DefiLlama');
            flash('success', "Data refreshed — $n platforms from DefiLlama.");
        } catch (Throwable $e) {
            flash('error', 'DefiLlama did not answer (' . $e->getMessage() . '). The old data stays on the site; try again later.');
        }
        redirect($back);
    }
    if (in_array($action, ['hide', 'show', 'pin', 'unpin'], true) && preg_match('/^(ll:\d+|parent#[a-z0-9-]+|m:[a-z0-9-]+)$/', $key)) {
        q('INSERT IGNORE INTO platform_directory (pkey) VALUES (?)', [$key]);
        $col = in_array($action, ['hide', 'show'], true) ? 'hidden' : 'pinned';
        q("UPDATE platform_directory SET $col = ?, updated_by = ?, updated_at = NOW() WHERE pkey = ?", [(int)in_array($action, ['hide', 'pin'], true), $me, $key]);
        pf_compose();
        audit('platforms.' . $action, 'platform', null, $key);
        flash('success', ['hide' => 'Hidden from the All Markets page.', 'show' => 'Visible again.', 'pin' => 'Featured at the top of the list.', 'unpin' => 'No longer featured.'][$action]);
    }
    redirect($back);
}

$ov = pf_overrides();
[$rows, $updated] = pf_rows($ov, true);
$search = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$show = (string)($_GET['show'] ?? '');

// flatten: groups followed by their products
$flat = [];
foreach ($rows as $r) {
    $flat[] = $r + ['_child' => false];
    foreach ($r['children'] as $c) $flat[] = $c + ['_child' => true, 'children' => []];
}
$flat = array_values(array_filter($flat, function ($r) use ($search, $show) {
    if ($search !== '' && mb_strpos(mb_strtolower($r['name'] . ' ' . $r['key']), $search) === false) return false;
    if ($show === 'hidden') return $r['hidden'];
    if ($show === 'pinned') return $r['pinned'];
    if ($show === 'manual') return $r['manual'];
    if ($show === 'edited') return $r['edited'];
    if ($show === 'nogeo') return !$r['geos'] || $r['geoAuto'];
    if ($show === 'active') return $r['vol30'] > 0 || pf_liquidity($r) > 1000 || $r['manual'];
    return true;
}));
$pg = paginate(count($flat), 50);
$pageRows = array_slice($flat, $pg['offset'], $pg['per']);
$age = $updated ? time() - $updated : null;

layout_start('Platforms', 'platforms', 'The All Markets list — data from DefiLlama plus your geos, scores and links',
    '<a class="btn btn-light" href="/prediction-markets" target="_blank" rel="noopener">' . icon('globe', 16) . 'View page</a>'
    . ' <a class="btn btn-light" href="platform-profile.php">' . icon('edit', 16) . 'Review content</a>'
    . ' <a class="btn btn-primary" href="platform-edit.php">' . icon('plus', 16) . 'Add platform</a>');
?>
<div class="grid grid-2 mb">
    <div class="card"><div class="card-head"><h2>Data status</h2>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="refresh"><button class="btn btn-light btn-sm"><?= icon('refresh', 14) ?>Refresh now</button></form></div>
        <div class="card-body"><div class="kv">
            <div><span class="muted small">Last DefiLlama update</span><br><strong><?= $age === null ? 'never' : ($age < 120 ? 'just now' : e(time_ago(date('Y-m-d H:i:s', time() - $age)))) ?></strong>
                <?= $age === null || $age > 3 * 3600 ? '<span class="badge b-red">Check the cron job</span>' : '' ?></div>
            <div><span class="muted small">Platforms on the page</span><br><strong><?= count(array_filter($rows, fn($r) => !$r['hidden'])) ?></strong>
                <span class="muted small">(<?= count(array_filter($rows, fn($r) => $r['manual'])) ?> added by hand)</span></div>
        </div>
        <p class="muted small" style="margin-top:12px">Volume, open interest, TVL and fees update automatically every hour (same cron job as the live markets).
            Geos, SPH score, affiliate link and review page are yours — set them with <strong>Edit</strong>.</p></div>
    </div>
    <div class="card"><div class="card-head"><h2>How the list works</h2></div><div class="card-body small">
        <ul class="plain-list" style="margin:0;padding-left:18px;line-height:1.7">
            <li><strong>Geos</strong> — countries/regions, comma separated (e.g. <code>US, Canada</code> or <code>Global</code>). On-chain platforms without geos show “Global*”.</li>
            <li><strong>SPH score</strong> — your rating out of 10. Member stars come from the linked review page.</li>
            <li><strong>Affiliate link</strong> — used for the “Visit” button instead of the normal website.</li>
            <li><strong>Featured</strong> platforms stay at the top. <strong>Hidden</strong> ones disappear from the page.</li>
        </ul>
    </div></div>
</div>

<div class="card">
    <form class="filters" method="get">
        <div class="search"><?= icon('search', 16) ?><input type="text" name="q" value="<?= e($search) ?>" placeholder="Search platforms…"></div>
        <select name="show"><option value="">All platforms</option>
            <?php foreach (['active' => 'Active only', 'pinned' => 'Featured', 'hidden' => 'Hidden', 'manual' => 'Added by hand', 'edited' => 'Edited', 'nogeo' => 'Geos not set'] as $k => $v): ?>
                <option value="<?= $k ?>" <?= $show === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
        <button class="btn btn-light">Filter</button>
    </form>
    <div class="table-wrap"><table>
        <thead><tr><th>Platform</th><th class="text-right">30d volume</th><th class="text-right">Liquidity</th><th>Geos</th><th>Rating</th><th>Visit link</th><th></th></tr></thead>
        <tbody>
        <?php if (!$pageRows): ?><tr><td colspan="7" class="muted">No platforms match. <?= !$updated ? 'Press “Refresh now” to load DefiLlama data.' : '' ?></td></tr><?php endif; ?>
        <?php foreach ($pageRows as $r): ?>
            <tr <?= $r['hidden'] ? 'style="opacity:.55"' : '' ?>>
                <td style="<?= $r['_child'] ? 'padding-left:34px' : '' ?>">
                    <div class="u-cell"><?php if ($r['logo']): ?><img src="<?= e($r['logo']) ?>" alt="" width="26" height="26" style="border-radius:50%;object-fit:cover" referrerpolicy="no-referrer"><?php else: ?><span class="avatar" style="width:26px;height:26px;font-size:11px"><?= e(initials($r['name'])) ?></span><?php endif; ?>
                        <span><strong><?= e($r['name']) ?></strong>
                            <?= $r['pinned'] ? '<span class="badge b-amber">Featured</span>' : '' ?><?= $r['hidden'] ? '<span class="badge b-red">Hidden</span>' : '' ?><?= $r['manual'] ? '<span class="badge">Manual</span>' : '' ?>
                            <small><?= $r['_child'] ? 'product of a group · ' : '' ?><?= !empty($r['children']) ? count($r['children']) . ' products · ' : '' ?><?= e(pf_is_offchain($r['chains']) ? 'Off-chain' : implode(', ', array_slice($r['chains'], 0, 3))) ?></small></span></div></td>
                <td class="text-right nowrap"><?= pf_money($r['vol30']) ?></td>
                <td class="text-right nowrap"><?= pf_money(pf_liquidity($r)) ?></td>
                <td class="small"><?= $r['geos'] ? e(implode(', ', $r['geos'])) . ($r['geoAuto'] ? ' <span class="muted">(auto)</span>' : '') : '<span class="muted">—</span>' ?></td>
                <td class="small nowrap"><?= $r['score'] !== null ? '<strong>' . number_format($r['score'], 1) . '</strong>/10' : '<span class="muted">no score</span>' ?>
                    <?= $r['reviews'] ? ' · ★ ' . number_format((float)$r['stars'], 1) . ' (' . (int)$r['reviews'] . ')' : '' ?></td>
                <td class="small" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $r['go'] ? ($r['go'] !== $r['site'] ? '<span class="badge b-green">Affiliate</span> ' : '') . e(preg_replace('#^https?://(www\.)?#', '', $r['go'])) : '<span class="muted">—</span>' ?></td>
                <td><div class="actions">
                    <a class="btn btn-light btn-icon" href="platform-edit.php?k=<?= e(rawurlencode($r['key'])) ?>" title="Edit"><?= icon('edit', 15) ?></a>
                    <?php if ($r['review']): ?><a class="btn btn-light btn-icon" href="platform-profile.php?slug=<?= e($r['review']) ?>" title="Review page content"><?= icon('file', 15) ?></a><?php endif; ?>
                    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($r['key']) ?>"><input type="hidden" name="action" value="<?= $r['pinned'] ? 'unpin' : 'pin' ?>">
                        <button class="btn btn-light btn-icon" title="<?= $r['pinned'] ? 'Stop featuring' : 'Feature at the top' ?>"><?= icon('pin', 15) ?></button></form>
                    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($r['key']) ?>"><input type="hidden" name="action" value="<?= $r['hidden'] ? 'show' : 'hide' ?>">
                        <button class="btn btn-light btn-icon" title="<?= $r['hidden'] ? 'Show on the page' : 'Hide from the page' ?>"><?= icon($r['hidden'] ? 'eye' : 'eye-off', 15) ?></button></form>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= render_pagination($pg) ?>
</div>
<?php layout_end();
