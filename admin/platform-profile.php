<?php
/** Admin → Platforms → Review content: the text, scores, facts, pros/cons, sections and FAQ of a platform's review page. */
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../app/reviews.php';
require_once __DIR__ . '/../app/profiles.php';
require_once __DIR__ . '/../app/platforms.php';
require_perm('platforms.manage');

$slug = (string)($_GET['slug'] ?? '');
if (!isset(REVIEW_PLATFORMS[$slug])) {
    // list of all review pages
    $rows = [];
    foreach (q('SELECT slug, data, updated_at FROM platform_profiles')->fetchAll() as $r) $rows[$r['slug']] = $r;
    layout_start('Review content', 'platforms', '<a href="platforms.php">Platforms</a> / Review content');
    ?>
    <div class="card"><div class="card-head"><h2>Review pages</h2><a class="small" href="/reviews" target="_blank" rel="noopener">View /reviews ↗</a></div>
    <div class="table-wrap"><table><thead><tr><th>Platform</th><th>Page</th><th>SPH score</th><th>Last edit</th><th></th></tr></thead><tbody>
    <?php foreach (REVIEW_PLATFORMS as $s => $p): $d = isset($rows[$s]) ? json_decode($rows[$s]['data'], true) : null; ?>
        <tr><td><strong><?= e($p[0]) ?></strong><span class="sub"><?= e($d['tagline'] ?? 'No content yet') ?></span></td>
            <td class="small"><a href="<?= e($p[1]) ?>" target="_blank" rel="noopener"><?= e($p[1]) ?></a></td>
            <td><?= isset($d['score']) ? '<strong>' . number_format((float)$d['score'], 1) . '</strong>/10' : '—' ?></td>
            <td class="small"><?= !empty($rows[$s]['updated_at']) ? e(fmt_dt($rows[$s]['updated_at'])) : '—' ?></td>
            <td><a class="btn btn-light btn-sm" href="platform-profile.php?slug=<?= e($s) ?>"><?= icon('edit', 14) ?>Edit content</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
    <?php layout_end();
    exit;
}

$row = q('SELECT data FROM platform_profiles WHERE slug = ?', [$slug])->fetch();
$d = $row ? (json_decode($row['data'], true) ?: []) : (profiles_seed_data()[$slug] ?? []);
$self = 'platform-profile.php?slug=' . rawurlencode($slug);
$name = review_platform_name($slug);
$scoreLabels = ['Legal & safety', 'Fees & pricing', 'Markets & liquidity', 'Deposits & payouts', 'App & experience'];

$lines = fn(string $s) => array_values(array_filter(array_map(fn($l) => mb_substr(trim(strip_tags($l)), 0, 300), preg_split('/\R/', $s)), fn($l) => $l !== ''));
$clean = fn(string $s, int $max) => mb_substr(trim(str_replace("\r", '', strip_tags($s))), 0, $max);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf($self);
    $n = [];
    $n['tagline'] = $clean((string)($_POST['tagline'] ?? ''), 120);
    $sc = trim((string)($_POST['score'] ?? ''));
    $n['score'] = is_numeric($sc) ? max(0, min(10, round((float)$sc, 1))) : null;
    $n['scores'] = [];
    foreach ($scoreLabels as $i => $lab) {
        $v = trim((string)($_POST['sub'][$i] ?? ''));
        if (is_numeric($v)) $n['scores'][$lab] = max(0, min(10, round((float)$v, 1)));
    }
    $n['coverage'] = $clean((string)($_POST['coverage'] ?? ''), 120);
    $n['access'] = $clean((string)($_POST['access'] ?? ''), 60);
    $n['verdict_title'] = $clean((string)($_POST['verdict_title'] ?? ''), 140);
    $n['verdict'] = $clean((string)($_POST['verdict'] ?? ''), 1200);
    $n['overview'] = $clean((string)($_POST['overview'] ?? ''), 4000);
    $n['facts'] = [];
    foreach ($lines((string)($_POST['facts'] ?? '')) as $l) {
        [$k, $v] = array_pad(array_map('trim', explode('|', $l, 2)), 2, '');
        if ($k !== '' && $v !== '') $n['facts'][] = [mb_substr($k, 0, 40), mb_substr($v, 0, 200)];
    }
    $n['pros'] = array_slice($lines((string)($_POST['pros'] ?? '')), 0, 12);
    $n['cons'] = array_slice($lines((string)($_POST['cons'] ?? '')), 0, 12);
    $n['sections'] = [];
    foreach ((array)($_POST['sec_title'] ?? []) as $i => $t) {
        $t = $clean((string)$t, 100);
        $b = $clean((string)($_POST['sec_body'][$i] ?? ''), 4000);
        if ($t !== '' && $b !== '') $n['sections'][] = [$t, $b];
    }
    $n['faq'] = [];
    foreach ((array)($_POST['faq_q'] ?? []) as $i => $qq) {
        $qq = $clean((string)$qq, 200);
        $a = $clean((string)($_POST['faq_a'][$i] ?? ''), 1500);
        if ($qq !== '' && $a !== '') $n['faq'][] = [$qq, $a];
    }
    q('INSERT INTO platform_profiles (slug, data, updated_by, updated_at) VALUES (?, ?, ?, NOW())
       ON DUPLICATE KEY UPDATE data = VALUES(data), updated_by = VALUES(updated_by), updated_at = NOW()',
        [$slug, json_encode($n, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), current_admin()['id']]);
    profiles_publish();
    pf_compose();
    audit('platforms.profile', 'platform', null, $slug . ' review content');
    flash('success', $name . ' review content saved — it is live now.');
    redirect($self);
}

$factsText = implode("\n", array_map(fn($f) => $f[0] . ' | ' . $f[1], $d['facts'] ?? []));
$sections = $d['sections'] ?? [];
$target = max(6, count($sections) + 2);
while (count($sections) < $target) $sections[] = ['', ''];
$faq = $d['faq'] ?? [];
$target = max(5, count($faq) + 2);
while (count($faq) < $target) $faq[] = ['', ''];

layout_start($name . ' review content', 'platforms', '<a href="platforms.php">Platforms</a> / <a href="platform-profile.php">Review content</a> / ' . e($name),
    '<a class="btn btn-light" href="' . e(review_platform_url($slug)) . '" target="_blank" rel="noopener">' . icon('globe', 16) . 'View review page</a>');
?>
<form method="post" class="form" action="<?= e($self) ?>"><?= csrf_field() ?>
<div class="grid grid-main">
    <div>
        <div class="card mb"><div class="card-head"><h2>Summary</h2></div><div class="card-body">
            <div class="form-row">
                <div class="field"><label class="lbl">Best for <span class="muted">(short tagline)</span></label><input type="text" name="tagline" maxlength="120" value="<?= e($d['tagline'] ?? '') ?>" placeholder="Best for US-regulated event trading"></div>
                <div class="field"><label class="lbl">Access badge</label><input type="text" name="access" maxlength="60" value="<?= e($d['access'] ?? '') ?>" placeholder="CFTC regulated"></div>
            </div>
            <div class="field"><label class="lbl">Market coverage</label><input type="text" name="coverage" maxlength="120" value="<?= e($d['coverage'] ?? '') ?>" placeholder="Politics · Sports · Economy · Crypto"></div>
            <div class="field"><label class="lbl">Verdict title</label><input type="text" name="verdict_title" maxlength="140" value="<?= e($d['verdict_title'] ?? '') ?>"></div>
            <div class="field"><label class="lbl">Verdict</label><textarea name="verdict" rows="4" maxlength="1200"><?= e($d['verdict'] ?? '') ?></textarea></div>
            <div class="field"><label class="lbl">Overview <span class="muted">(empty line = new paragraph)</span></label><textarea name="overview" rows="7" maxlength="4000"><?= e($d['overview'] ?? '') ?></textarea></div>
        </div></div>

        <div class="card mb"><div class="card-head"><h2>Sections</h2><span class="muted small">How it works, fees, markets, deposits, safety… Empty rows are ignored.</span></div><div class="card-body">
            <?php foreach ($sections as $i => [$t, $b]): ?>
                <div class="field"><label class="lbl">Section <?= $i + 1 ?></label>
                    <input type="text" name="sec_title[]" maxlength="100" value="<?= e($t) ?>" placeholder="Heading" style="margin-bottom:6px">
                    <textarea name="sec_body[]" rows="4" maxlength="4000" placeholder="Text (empty line = new paragraph)"><?= e($b) ?></textarea></div>
            <?php endforeach; ?>
        </div></div>

        <div class="card mb"><div class="card-head"><h2>FAQ</h2></div><div class="card-body">
            <?php foreach ($faq as $i => [$qq, $a]): ?>
                <div class="field"><label class="lbl">Question <?= $i + 1 ?></label>
                    <input type="text" name="faq_q[]" maxlength="200" value="<?= e($qq) ?>" placeholder="Question" style="margin-bottom:6px">
                    <textarea name="faq_a[]" rows="2" maxlength="1500" placeholder="Answer"><?= e($a) ?></textarea></div>
            <?php endforeach; ?>
        </div></div>
    </div>

    <div>
        <div class="card mb"><div class="card-head"><h2>SPH score</h2></div><div class="card-body">
            <div class="field"><label class="lbl">Overall (0–10)</label><input type="text" name="score" inputmode="decimal" maxlength="4" value="<?= isset($d['score']) ? e((string)$d['score']) : '' ?>" placeholder="8.7">
                <p class="hint">Shown on /reviews, the review page and All Markets (unless a score is set in Platforms → Edit).</p></div>
            <?php foreach ($scoreLabels as $i => $lab): ?>
                <div class="field"><label class="lbl"><?= e($lab) ?></label><input type="text" name="sub[<?= $i ?>]" inputmode="decimal" maxlength="4" value="<?= isset($d['scores'][$lab]) ? e((string)$d['scores'][$lab]) : '' ?>"></div>
            <?php endforeach; ?>
        </div></div>
        <div class="card mb"><div class="card-head"><h2>Key facts</h2></div><div class="card-body">
            <div class="field"><textarea name="facts" rows="12" placeholder="Regulation | CFTC-regulated exchange"><?= e($factsText) ?></textarea>
                <p class="hint">One per line: <code>Label | Value</code></p></div>
        </div></div>
        <div class="card mb"><div class="card-head"><h2>Pros &amp; cons</h2></div><div class="card-body">
            <div class="field"><label class="lbl">Pros <span class="muted">(one per line)</span></label><textarea name="pros" rows="6"><?= e(implode("\n", $d['pros'] ?? [])) ?></textarea></div>
            <div class="field"><label class="lbl">Cons <span class="muted">(one per line)</span></label><textarea name="cons" rows="6"><?= e(implode("\n", $d['cons'] ?? [])) ?></textarea></div>
        </div></div>
        <button type="submit" class="btn btn-primary" style="width:100%"><?= icon('check', 16) ?>Save &amp; publish</button>
    </div>
</div>
</form>
<?php layout_end();
