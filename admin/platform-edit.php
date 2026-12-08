<?php
/** Admin → Platforms → edit a platform's settings, or add / delete a platform that DefiLlama does not track. */
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../app/platforms.php';
require_once __DIR__ . '/../app/reviews.php';
require_perm('platforms.manage');

$key = (string)($_GET['k'] ?? '');
$isNew = $key === '';
$ov = pf_overrides();
$base = null;
if (!$isNew) {
    if (!preg_match('/^(ll:\d+|parent#[a-z0-9-]+|m:[a-z0-9-]+)$/', $key)) { flash('error', 'Platform not found.'); redirect('platforms.php'); }
    [$rows] = pf_rows($ov, true);
    foreach ($rows as $r) {
        if ($r['key'] === $key) { $base = $r; break; }
        foreach ($r['children'] as $c) if ($c['key'] === $key) { $base = $c; break 2; }
    }
    if (!$base) { flash('error', 'Platform not found — it may have been removed from DefiLlama.'); redirect('platforms.php'); }
}
$o = $ov[$key] ?? [];
$manual = $isNew || !empty($o['is_manual']);
$self = 'platform-edit.php' . ($isNew ? '' : '?k=' . rawurlencode($key));
$errors = [];
$v = [
    'name' => (string)($o['name'] ?? ''), 'logo' => (string)($o['logo'] ?? ''), 'site_url' => (string)($o['site_url'] ?? ''),
    'affiliate_url' => (string)($o['affiliate_url'] ?? ''), 'geos' => (string)($o['geos'] ?? ''),
    'sph_score' => isset($o['sph_score']) && $o['sph_score'] !== null ? (string)(float)$o['sph_score'] : '',
    'review_slug' => (string)($o['review_slug'] ?? ''), 'chains' => (string)($o['chains'] ?? ''), 'description' => (string)($o['description'] ?? ''),
    'hidden' => !empty($o['hidden']), 'pinned' => !empty($o['pinned']),
];

$cleanUrl = function (string $u): ?string {
    $u = trim($u);
    if ($u === '') return '';
    if ($u[0] === '/' && !str_starts_with($u, '//')) return mb_substr($u, 0, 500); // site path (e.g. an uploaded logo)
    return filter_var($u, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $u) ? mb_substr($u, 0, 500) : null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf($self);
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'delete' && !$isNew) {
        if ($manual) {
            q('DELETE FROM platform_directory WHERE pkey = ?', [$key]);
            audit('platforms.delete', 'platform', null, $key);
            flash('success', 'Platform deleted.');
        } else {
            q('DELETE FROM platform_directory WHERE pkey = ?', [$key]);
            audit('platforms.reset', 'platform', null, $key);
            flash('success', 'Your settings for this platform were removed — it shows DefiLlama data only.');
        }
        pf_compose();
        redirect('platforms.php');
    }

    foreach (['name', 'logo', 'site_url', 'affiliate_url', 'geos', 'sph_score', 'review_slug', 'chains', 'description'] as $f) $v[$f] = trim((string)($_POST[$f] ?? ''));
    $v['hidden'] = !empty($_POST['hidden']);
    $v['pinned'] = !empty($_POST['pinned']);
    $v['name'] = mb_substr(preg_replace('/\s+/', ' ', strip_tags($v['name'])), 0, 120);
    $v['geos'] = implode(', ', pf_split_list(strip_tags($v['geos'])));
    $v['chains'] = implode(', ', pf_split_list(strip_tags($v['chains'])));
    $v['description'] = mb_substr(strip_tags($v['description']), 0, 255);
    if (mb_strlen($v['geos']) > 255) $errors[] = 'Geos list is too long.';
    if ($manual && $v['name'] === '') $errors[] = 'Please enter the platform name.';
    foreach (['logo' => 'Logo', 'site_url' => 'Website', 'affiliate_url' => 'Affiliate link'] as $f => $label) {
        $u = $cleanUrl($v[$f]);
        if ($u === null) $errors[] = "$label must be a full link starting with https://";
        else $v[$f] = $u;
    }
    if ($manual && $v['site_url'] === '') $errors[] = 'Please enter the website address.';
    $score = null;
    if ($v['sph_score'] !== '') {
        $score = is_numeric($v['sph_score']) ? round((float)$v['sph_score'], 1) : -1;
        if ($score < 0 || $score > 10) $errors[] = 'SPH score must be a number from 0 to 10 (e.g. 8.7).';
    }
    if ($v['review_slug'] !== '' && !isset(REVIEW_PLATFORMS[$v['review_slug']])) $errors[] = 'Please choose a review page from the list.';

    if (!$errors) {
        if ($isNew) {
            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($v['name'])), '-') ?: 'platform';
            $key = 'm:' . mb_substr($slug, 0, 60);
            for ($i = 2; isset($ov[$key]); $i++) $key = 'm:' . mb_substr($slug, 0, 56) . '-' . $i;
        }
        $nul = fn($s) => $s === '' ? null : $s;
        q('INSERT INTO platform_directory (pkey, name, logo, site_url, affiliate_url, geos, sph_score, review_slug, chains, description, is_manual, hidden, pinned, updated_by, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
           ON DUPLICATE KEY UPDATE name = VALUES(name), logo = VALUES(logo), site_url = VALUES(site_url), affiliate_url = VALUES(affiliate_url), geos = VALUES(geos),
             sph_score = VALUES(sph_score), review_slug = VALUES(review_slug), chains = VALUES(chains), description = VALUES(description),
             hidden = VALUES(hidden), pinned = VALUES(pinned), updated_by = VALUES(updated_by), updated_at = NOW()',
            [$key, $nul($v['name']), $nul($v['logo']), $nul($v['site_url']), $nul($v['affiliate_url']), $nul($v['geos']), $score, $nul($v['review_slug']),
             $nul($v['chains']), $nul($v['description']), (int)$manual, (int)$v['hidden'], (int)$v['pinned'], current_admin()['id']]);
        pf_compose();
        audit($isNew ? 'platforms.create' : 'platforms.update', 'platform', null, $key . ($v['name'] !== '' ? ' — ' . $v['name'] : ''));
        flash('success', $isNew ? 'Platform added to the All Markets page.' : 'Platform saved.');
        redirect('platforms.php');
    }
}

$title = $isNew ? 'Add platform' : 'Edit ' . ($base['name'] ?? $key);
layout_start($title, 'platforms', '<a href="platforms.php">Platforms</a> / ' . e($isNew ? 'New' : ($base['name'] ?? $key)));
?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= icon('x', 16) ?><span><?= e($er) ?></span></div><?php endforeach; ?>

<div class="grid grid-main">
    <form method="post" class="card form" action="<?= e($self) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="save">
        <div class="card-head"><h2><?= $manual ? 'Platform details' : 'Your settings' ?></h2>
            <a class="small" href="/prediction-markets" target="_blank" rel="noopener">View page ↗</a></div>
        <div class="card-body">
            <div class="form-row">
                <div class="field"><label class="lbl">Name <?= $manual ? '' : '<span class="muted">(leave empty to use “' . e($base['name'] ?? '') . '”)</span>' ?></label>
                    <input type="text" name="name" maxlength="120" value="<?= e($v['name']) ?>" <?= $manual ? 'required' : '' ?>></div>
                <div class="field"><label class="lbl">Website <?= $manual ? '' : '<span class="muted">(optional)</span>' ?></label>
                    <input type="text" inputmode="url" name="site_url" maxlength="255" value="<?= e($v['site_url']) ?>" placeholder="<?= e($base['url'] ?? 'https://') ?>"></div>
            </div>
            <div class="field"><label class="lbl">Affiliate link <span class="muted">(optional — the “Visit” button uses it)</span></label>
                <input type="text" inputmode="url" name="affiliate_url" maxlength="500" value="<?= e($v['affiliate_url']) ?>" placeholder="https://…?ref=smartpredictionhub"></div>
            <div class="form-row">
                <div class="field"><label class="lbl">Geos — where it is available</label>
                    <input type="text" name="geos" maxlength="255" value="<?= e($v['geos']) ?>" placeholder="US, Canada  or  Global">
                    <p class="hint">Comma separated. “US” enables the “Available in the US” filter.</p></div>
                <div class="field"><label class="lbl">SPH score <span class="muted">(0–10, optional)</span></label>
                    <input type="text" name="sph_score" inputmode="decimal" maxlength="4" value="<?= e($v['sph_score']) ?>" placeholder="e.g. 8.7"></div>
            </div>
            <div class="form-row">
                <div class="field"><label class="lbl">Review page <span class="muted">(member stars + link)</span></label>
                    <select name="review_slug"><option value="">— none —</option>
                        <?php foreach (REVIEW_PLATFORMS as $slug => $p): ?><option value="<?= e($slug) ?>" <?= $v['review_slug'] === $slug ? 'selected' : '' ?>><?= e($p[0]) ?> (<?= e($p[1]) ?>)</option><?php endforeach; ?>
                    </select></div>
                <div class="field"><label class="lbl">Logo <span class="muted">(link, optional)</span></label>
                    <input type="text" name="logo" maxlength="255" value="<?= e($v['logo']) ?>" placeholder="https://… or /uploads/…">
                    <p class="hint">Upload in Media, then paste the image link.</p></div>
            </div>
            <?php if ($manual): ?>
            <div class="form-row">
                <div class="field"><label class="lbl">Chains <span class="muted">(optional)</span></label>
                    <input type="text" name="chains" maxlength="255" value="<?= e($v['chains']) ?>" placeholder="Off Chain"></div>
                <div class="field"><label class="lbl">Short description <span class="muted">(optional)</span></label>
                    <input type="text" name="description" maxlength="255" value="<?= e($v['description']) ?>"></div>
            </div>
            <?php endif; ?>
            <div class="field" style="display:flex;gap:24px;flex-wrap:wrap">
                <label class="switch"><input type="checkbox" name="pinned" value="1" <?= $v['pinned'] ? 'checked' : '' ?>> Feature at the top</label>
                <label class="switch"><input type="checkbox" name="hidden" value="1" <?= $v['hidden'] ? 'checked' : '' ?>> Hide from the page</label>
            </div>
            <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?><?= $isNew ? 'Add platform' : 'Save' ?></button>
            <a href="platforms.php" class="btn btn-light">Cancel</a>
        </div>
    </form>

    <div>
        <?php if ($base): ?>
        <div class="card mb">
            <div class="card-head"><h2><?= $manual ? 'Added by hand' : 'From DefiLlama' ?></h2></div>
            <div class="card-body">
                <dl class="dl">
                    <dt>Name</dt><dd><?= e($base['name']) ?></dd>
                    <dt>24h volume</dt><dd><?= pf_money($base['vol24']) ?></dd>
                    <dt>30d volume</dt><dd><?= pf_money($base['vol30']) ?></dd>
                    <dt>Open interest</dt><dd><?= pf_money($base['oi']) ?></dd>
                    <dt>TVL</dt><dd><?= pf_money($base['tvl']) ?></dd>
                    <dt>Fees 30d</dt><dd><?= pf_money($base['fees30']) ?></dd>
                    <dt>Chains</dt><dd><?= e(implode(', ', $base['chains']) ?: '—') ?></dd>
                    <dt>Key</dt><dd class="mono"><?= e($key) ?></dd>
                </dl>
                <?php if ($manual): ?><p class="muted small" style="margin-top:10px">DefiLlama does not track this platform, so volume and liquidity show “—”.</p><?php endif; ?>
            </div>
        </div>
        <form method="post" class="card form" action="<?= e($self) ?>" data-confirm="<?= $manual ? 'Delete this platform from the list?' : 'Remove all your settings for this platform?' ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete">
            <div class="card-head"><h2><?= $manual ? 'Delete platform' : 'Reset settings' ?></h2><?= icon('trash', 18, 'muted') ?></div>
            <div class="card-body">
                <p class="muted small" style="margin-bottom:12px"><?= $manual ? 'Removes this platform from the All Markets page.' : 'Removes your geos, score, links and hide/feature settings. DefiLlama data stays.' ?></p>
                <button type="submit" class="btn btn-danger"><?= icon('trash', 16) ?><?= $manual ? 'Delete platform' : 'Reset settings' ?></button>
            </div>
        </form>
        <?php else: ?>
        <div class="card"><div class="card-head"><h2>Adding a platform</h2></div><div class="card-body small muted">
            Use this for platforms DefiLlama does not track (sportsbooks, brokers, new apps). Platforms on DefiLlama appear automatically — search the list first.
        </div></div>
        <?php endif; ?>
    </div>
</div>
<?php layout_end();
