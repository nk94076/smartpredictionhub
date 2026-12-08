<?php
/** Admin → Reviews → edit one review (text, rating, status) or revoke it with a reason. */
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../app/reviews.php';
require_perm('reviews.manage');

$id = (int)($_GET['id'] ?? 0);
$rev = q('SELECT r.*, u.name, u.email, u.status AS user_status FROM platform_reviews r JOIN users u ON u.id = r.user_id WHERE r.id = ?', [$id])->fetch();
if (!$rev) { flash('error', 'Review not found.'); redirect('reviews.php'); }
$self = 'review-edit.php?id=' . $id;
$label = review_platform_name($rev['platform']) . ' review by ' . $rev['email'];
$errors = [];
$v = ['rating' => (int)$rev['rating'], 'title' => (string)$rev['title'], 'body' => $rev['body'], 'status' => $rev['status'], 'revoke_reason' => (string)$rev['revoke_reason']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf($self);
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'revoke') {
        $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 255);
        q("UPDATE platform_reviews SET status = 'revoked', revoke_reason = ? WHERE id = ?", [$reason ?: null, $id]);
        audit('review.revoke', 'review', $id, $label . ($reason ? " — $reason" : ''));
        flash('success', 'Review revoked — it is hidden from the site and the author sees it as removed.');
        redirect('reviews.php');
    }

    [$data, $err] = review_validate(['platform' => $rev['platform']] + $_POST);
    $status = in_array($_POST['status'] ?? '', ['published', 'pending', 'revoked'], true) ? $_POST['status'] : $rev['status'];
    $reason = mb_substr(trim((string)($_POST['revoke_reason'] ?? '')), 0, 255);
    $v = ['rating' => $data['rating'], 'title' => $data['title'], 'body' => $data['body'], 'status' => $status, 'revoke_reason' => $reason];
    if ($err) {
        $errors[] = $err;
    } else {
        q("UPDATE platform_reviews SET rating = ?, title = ?, body = ?, status = ?, revoke_reason = ?, edited_by_admin = ?, updated_at = NOW(),
                  published_at = IF(? = 'published', COALESCE(published_at, NOW()), published_at)
           WHERE id = ?", [$data['rating'], $data['title'] ?: null, $data['body'], $status, $status === 'revoked' ? ($reason ?: null) : null,
            current_admin()['id'], $status, $id]);
        audit('review.update', 'review', $id, $label . ' → ' . $status . ', ' . $data['rating'] . '★');
        flash('success', 'Review saved.');
        redirect('reviews.php');
    }
}

layout_start('Edit review', 'reviews', '<a href="reviews.php">Reviews</a> / ' . e(review_platform_name($rev['platform'])) . ' · ' . e($rev['name']));
?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= icon('x', 16) ?><span><?= e($er) ?></span></div><?php endforeach; ?>

<div class="grid grid-main">
    <form method="post" class="card form" action="<?= e($self) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="save">
        <div class="card-head"><h2>Review</h2><a class="small" href="<?= e(review_platform_url($rev['platform'])) ?>" target="_blank" rel="noopener">View <?= e(review_platform_name($rev['platform'])) ?> page ↗</a></div>
        <div class="card-body">
            <div class="form-row">
                <div class="field"><label class="lbl">Rating</label>
                    <select name="rating"><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>" <?= $v['rating'] === $i ? 'selected' : '' ?>><?= str_repeat('★', $i) . str_repeat('☆', 5 - $i) ?> (<?= $i ?>)</option><?php endfor; ?></select></div>
                <div class="field"><label class="lbl">Status</label>
                    <select name="status">
                        <option value="published" <?= $v['status'] === 'published' ? 'selected' : '' ?>>Published (visible)</option>
                        <option value="pending" <?= $v['status'] === 'pending' ? 'selected' : '' ?>>Waiting for approval (hidden)</option>
                        <option value="revoked" <?= $v['status'] === 'revoked' ? 'selected' : '' ?>>Revoked (hidden)</option>
                    </select></div>
            </div>
            <div class="field"><label class="lbl">Title <span class="muted">(optional)</span></label><input type="text" name="title" maxlength="<?= REVIEW_TITLE_MAX ?>" value="<?= e($v['title']) ?>"></div>
            <div class="field"><label class="lbl">Review text</label><textarea name="body" rows="8" maxlength="<?= REVIEW_BODY_MAX ?>" required><?= e($v['body']) ?></textarea>
                <p class="hint"><?= REVIEW_BODY_MIN ?>–<?= REVIEW_BODY_MAX ?> characters. The author will see "edited by our team".</p></div>
            <div class="field"><label class="lbl">Revoke reason <span class="muted">(shown to the author when status is Revoked)</span></label>
                <input type="text" name="revoke_reason" maxlength="255" value="<?= e($v['revoke_reason']) ?>" placeholder="e.g. Contains a referral link"></div>
            <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?>Save review</button>
            <a href="reviews.php" class="btn btn-light">Cancel</a>
        </div>
    </form>

    <div>
        <div class="card mb">
            <div class="card-head"><h2>Written by</h2></div>
            <div class="card-body">
                <div class="u-cell" style="margin-bottom:14px"><span class="avatar"><?= e(initials($rev['name'])) ?></span><span><strong><?= e($rev['name']) ?></strong><small><?= e($rev['email']) ?></small></span></div>
                <dl class="dl">
                    <dt>Shown as</dt><dd><?= e(review_display_name($rev['name'])) ?></dd>
                    <dt>Platform</dt><dd><?= e(review_platform_name($rev['platform'])) ?></dd>
                    <dt>Written</dt><dd><?= e(fmt_dt($rev['created_at'])) ?></dd>
                    <dt>Last change</dt><dd><?= e(fmt_dt($rev['updated_at'])) ?></dd>
                    <dt>IP address</dt><dd class="mono"><?= e($rev['ip'] ?? '—') ?></dd>
                    <dt>Account</dt><dd><?= $rev['user_status'] === 'active' ? 'Active' : '<span class="text-red">Blocked</span>' ?></dd>
                </dl>
                <?php if (can('users.view')): ?><a class="btn btn-light btn-sm" style="margin-top:14px" href="user-view.php?id=<?= (int)$rev['user_id'] ?>"><?= icon('user', 14) ?>Open member profile</a><?php endif; ?>
            </div>
        </div>

        <?php if ($rev['status'] !== 'revoked'): ?>
        <form method="post" class="card form" id="revoke" action="<?= e($self) ?>" data-confirm="Revoke this review? It will be hidden from the site.">
            <?= csrf_field() ?><input type="hidden" name="action" value="revoke">
            <div class="card-head"><h2>Revoke review</h2><?= icon('eye-off', 18, 'muted') ?></div>
            <div class="card-body">
                <p class="muted small" style="margin-bottom:12px">Hides the review from the site right away. The author sees it as removed, with your reason, and can edit it to send it back for approval.</p>
                <div class="field"><label class="lbl">Reason <span class="muted">(optional, shown to the author)</span></label>
                    <input type="text" name="reason" maxlength="255" placeholder="e.g. Not based on own experience"></div>
                <button type="submit" class="btn btn-danger"><?= icon('eye-off', 16) ?>Revoke review</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php layout_end();
