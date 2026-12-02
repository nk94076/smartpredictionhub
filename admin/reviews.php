<?php
/**
 * Admin → Reviews: every review written by site members, who wrote it and for which platform.
 * Approve, revoke (hide, with a reason the author sees), restore, edit and delete.
 */
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../app/reviews.php';
require_perm('reviews.view');

$back = 'reviews.php' . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('reviews.php');
    $action = (string)($_POST['action'] ?? '');
    $back = (string)($_POST['back'] ?? 'reviews.php');
    if (!preg_match('~^reviews\.php(\?[A-Za-z0-9_=&%.\-+]*)?$~', $back)) $back = 'reviews.php';

    if ($action === 'approval') {
        if (!can('reviews.manage')) deny_page();
        $on = !empty($_POST['require_approval']) ? '1' : '0';
        q("INSERT INTO cms_settings (k, v) VALUES ('reviews_require_approval', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [$on]);
        audit('reviews.setting', 'setting', 'reviews_require_approval', $on === '1' ? 'Approval required' : 'Publish immediately');
        flash('success', $on === '1' ? 'New reviews now wait for approval before they appear.' : 'New reviews now go live immediately.');
        redirect($back);
    }

    $id = (int)($_POST['id'] ?? 0);
    $rev = q('SELECT r.*, u.email FROM platform_reviews r JOIN users u ON u.id = r.user_id WHERE r.id = ?', [$id])->fetch();
    if (!$rev) { flash('error', 'Review not found.'); redirect($back); }
    $label = review_platform_name($rev['platform']) . ' review by ' . $rev['email'];

    switch ($action) {
        case 'approve':
        case 'restore':
            if (!can('reviews.manage')) deny_page();
            q("UPDATE platform_reviews SET status = 'published', revoke_reason = NULL, published_at = COALESCE(published_at, NOW()) WHERE id = ?", [$id]);
            audit('review.' . $action, 'review', $id, $label);
            flash('success', ($action === 'approve' ? 'Approved: ' : 'Restored: ') . $label);
            break;
        case 'revoke':
            if (!can('reviews.manage')) deny_page();
            $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 255);
            q("UPDATE platform_reviews SET status = 'revoked', revoke_reason = ? WHERE id = ?", [$reason ?: null, $id]);
            audit('review.revoke', 'review', $id, $label . ($reason ? " — $reason" : ''));
            flash('success', 'Revoked (hidden from the site): ' . $label);
            break;
        case 'delete':
            if (!can('reviews.delete')) deny_page();
            q('DELETE FROM platform_reviews WHERE id = ?', [$id]);
            audit('review.delete', 'review', $id, $label . ' — ' . mb_substr($rev['body'], 0, 120));
            flash('success', 'Deleted: ' . $label);
            break;
    }
    redirect($back);
}

// ---------- filters ----------
$f = [
    'status'   => in_array($_GET['status'] ?? '', ['published', 'pending', 'revoked'], true) ? $_GET['status'] : '',
    'platform' => isset(REVIEW_PLATFORMS[$_GET['platform'] ?? '']) ? $_GET['platform'] : '',
    'rating'   => in_array((int)($_GET['rating'] ?? 0), [1, 2, 3, 4, 5], true) ? (int)$_GET['rating'] : 0,
    'q'        => trim((string)($_GET['q'] ?? '')),
];
$where = [];
$params = [];
if ($f['status']) { $where[] = 'r.status = ?'; $params[] = $f['status']; }
if ($f['platform']) { $where[] = 'r.platform = ?'; $params[] = $f['platform']; }
if ($f['rating']) { $where[] = 'r.rating = ?'; $params[] = $f['rating']; }
if ($f['q'] !== '') {
    $like = '%' . addcslashes($f['q'], '%_\\') . '%';
    $where[] = '(u.name LIKE ? OR u.email LIKE ? OR r.title LIKE ? OR r.body LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int)q("SELECT COUNT(*) FROM platform_reviews r JOIN users u ON u.id = r.user_id $w", $params)->fetchColumn();
$pg = paginate($total, 20);
$rows = q("SELECT r.*, u.name, u.email, u.status AS user_status, a.username AS editor
           FROM platform_reviews r JOIN users u ON u.id = r.user_id LEFT JOIN admin_users a ON a.id = r.edited_by_admin
           $w ORDER BY FIELD(r.status, 'pending', 'published', 'revoked'), COALESCE(r.updated_at, r.created_at) DESC
           LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params)->fetchAll();

$counts = ['published' => 0, 'pending' => 0, 'revoked' => 0];
foreach (q('SELECT status, COUNT(*) c FROM platform_reviews GROUP BY status')->fetchAll() as $c) $counts[$c['status']] = (int)$c['c'];
$avg = (float)q("SELECT COALESCE(AVG(rating), 0) FROM platform_reviews WHERE status = 'published'")->fetchColumn();
$needApproval = reviews_require_approval();

function review_stars(int $n): string
{
    return '<span class="rv-stars" aria-label="' . $n . ' out of 5">' . str_repeat('★', $n) . '<span>' . str_repeat('★', 5 - $n) . '</span></span>';
}

layout_start('Reviews', 'reviews', 'Platform reviews written by registered members — who wrote what, and for which platform');
?>
<div class="stats">
    <div class="card stat"><div class="stat-ic si-amber"><?= icon('clock', 20) ?></div><div><div class="stat-label">Waiting for approval</div><div class="stat-value"><?= $counts['pending'] ?></div></div></div>
    <div class="card stat"><div class="stat-ic si-green"><?= icon('check', 20) ?></div><div><div class="stat-label">Published</div><div class="stat-value"><?= $counts['published'] ?></div></div></div>
    <div class="card stat"><div class="stat-ic si-red"><?= icon('eye-off', 20) ?></div><div><div class="stat-label">Revoked</div><div class="stat-value"><?= $counts['revoked'] ?></div></div></div>
    <div class="card stat"><div class="stat-ic si-purple"><?= icon('star', 20) ?></div><div><div class="stat-label">Average rating (published)</div><div class="stat-value"><?= $avg ? number_format($avg, 1) : '–' ?></div></div></div>
</div>

<?php if (can('reviews.manage')): ?>
<div class="card mb">
    <form method="post" class="card-body rv-setting">
        <?= csrf_field() ?><input type="hidden" name="action" value="approval"><input type="hidden" name="back" value="<?= e($back) ?>">
        <label class="switch"><input type="checkbox" name="require_approval" value="1" <?= $needApproval ? 'checked' : '' ?> data-autosubmit> Require approval before a review appears on the site</label>
        <span class="muted small"><?= $needApproval ? 'New and edited reviews wait in "Waiting for approval".' : 'New reviews go live immediately — you can revoke any of them.' ?></span>
        <noscript><button class="btn btn-light btn-sm" type="submit">Save</button></noscript>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <form class="filters" method="get">
        <div class="search"><?= icon('search', 16) ?><input type="text" name="q" value="<?= e($f['q']) ?>" placeholder="Search member name, email or review text…"></div>
        <select name="status">
            <option value="">All statuses</option>
            <option value="pending" <?= $f['status'] === 'pending' ? 'selected' : '' ?>>Waiting for approval</option>
            <option value="published" <?= $f['status'] === 'published' ? 'selected' : '' ?>>Published</option>
            <option value="revoked" <?= $f['status'] === 'revoked' ? 'selected' : '' ?>>Revoked</option>
        </select>
        <select name="platform">
            <option value="">All platforms</option>
            <?php foreach (REVIEW_PLATFORMS as $slug => $p): ?><option value="<?= e($slug) ?>" <?= $f['platform'] === $slug ? 'selected' : '' ?>><?= e($p[0]) ?></option><?php endforeach; ?>
        </select>
        <select name="rating">
            <option value="0">Any rating</option>
            <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>" <?= $f['rating'] === $i ? 'selected' : '' ?>><?= $i ?> star<?= $i > 1 ? 's' : '' ?></option><?php endfor; ?>
        </select>
        <button class="btn btn-primary" type="submit"><?= icon('filter', 15) ?>Filter</button>
        <?php if ($f['status'] || $f['platform'] || $f['rating'] || $f['q'] !== ''): ?><a class="btn btn-light" href="reviews.php">Reset</a><?php endif; ?>
    </form>

    <div class="table-wrap">
        <table class="rv-table">
            <thead><tr><th>Member</th><th>Platform</th><th>Review</th><th>Status</th><th>Date</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="6" class="empty">No reviews found.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td>
                        <?php if (can('users.view')): ?><a class="u-cell" href="user-view.php?id=<?= (int)$r['user_id'] ?>"><?php else: ?><div class="u-cell"><?php endif; ?>
                            <span class="avatar"><?= e(initials($r['name'])) ?></span>
                            <span><strong><?= e($r['name']) ?></strong><small><?= e($r['email']) ?></small>
                                <?php if ($r['user_status'] === 'blocked'): ?><small class="text-red">Account blocked</small><?php endif; ?></span>
                        <?= can('users.view') ? '</a>' : '</div>' ?>
                    </td>
                    <td class="nowrap"><a href="<?= e(review_platform_url($r['platform'])) ?>" target="_blank" rel="noopener"><?= e(review_platform_name($r['platform'])) ?></a></td>
                    <td class="rv-text">
                        <?= review_stars((int)$r['rating']) ?>
                        <?php if ($r['title']): ?><strong><?= e($r['title']) ?></strong><?php endif; ?>
                        <p><?= e(mb_strimwidth($r['body'], 0, 220, '…')) ?></p>
                        <?php if ($r['status'] === 'revoked' && $r['revoke_reason']): ?><small class="text-red">Reason: <?= e($r['revoke_reason']) ?></small><?php endif; ?>
                        <?php if ($r['editor']): ?><small class="muted">Edited by @<?= e($r['editor']) ?></small><?php endif; ?>
                    </td>
                    <td class="nowrap">
                        <?php if ($r['status'] === 'published'): ?><span class="badge b-green b-dot">Published</span>
                        <?php elseif ($r['status'] === 'pending'): ?><span class="badge b-amber b-dot">Waiting</span>
                        <?php else: ?><span class="badge b-red b-dot">Revoked</span><?php endif; ?>
                    </td>
                    <td class="nowrap"><?= e(fmt_dt($r['created_at'], 'd M Y')) ?><?php if ($r['updated_at']): ?><span class="sub">edited <?= e(time_ago($r['updated_at'])) ?></span><?php endif; ?></td>
                    <td>
                        <div class="actions">
                            <?php if (can('reviews.manage')): ?>
                                <?php if ($r['status'] === 'pending'): ?>
                                    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="approve">
                                        <button class="btn btn-success btn-sm" title="Approve and publish"><?= icon('check', 14) ?>Approve</button></form>
                                <?php endif; ?>
                                <?php if ($r['status'] === 'revoked'): ?>
                                    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="restore">
                                        <button class="btn btn-light btn-sm" title="Publish again"><?= icon('restore', 14) ?>Restore</button></form>
                                <?php else: ?>
                                    <a class="btn btn-light btn-sm" href="review-edit.php?id=<?= (int)$r['id'] ?>#revoke" title="Hide from the site"><?= icon('eye-off', 14) ?>Revoke</a>
                                <?php endif; ?>
                                <a class="btn btn-light btn-icon" href="review-edit.php?id=<?= (int)$r['id'] ?>" title="Edit"><?= icon('edit', 15) ?></a>
                            <?php endif; ?>
                            <?php if (can('reviews.delete')): ?>
                                <form method="post" class="inline" data-confirm="Permanently delete this review by <?= e($r['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="delete">
                                    <button class="btn btn-danger btn-icon" title="Delete"><?= icon('trash', 15) ?></button></form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= render_pagination($pg) ?>
</div>
<?php layout_end();
