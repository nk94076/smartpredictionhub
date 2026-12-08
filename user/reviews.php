<?php
/**
 * My Reviews — signed-in users write, edit and delete their platform reviews (one per platform).
 */
require __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/../app/reviews.php';
send_user_headers();
user_session_start();

$user = current_user();
if (!$user) { redirect('login.php?next=' . rawurlencode('/user/reviews.php' . (isset($_GET['platform']) ? '?platform=' . rawurlencode((string)$_GET['platform']) : ''))); }
$adminView = !empty($user['impersonated_by']);
$uid = (int)$user['id'];

$message = '';
$msgType = 'error';
$form = ['platform' => (string)($_GET['platform'] ?? ''), 'rating' => 0, 'title' => '', 'body' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'save');
    if ($adminView) {
        $message = 'You are viewing this account as an admin, so reviews cannot be changed from here. Use Admin → Reviews instead.';
    } elseif (!csrf_check()) {
        $message = 'Your session expired. Please refresh the page and try again.';
    } elseif ($action === 'delete') {
        $slug = (string)($_POST['platform'] ?? '');
        q('DELETE FROM platform_reviews WHERE user_id = ? AND platform = ?', [$uid, $slug]);
        $_SESSION['reviews_flash'] = ['success', 'Your ' . review_platform_name($slug) . ' review was deleted.'];
        redirect('reviews.php');
    } else {
        [$form, $err] = review_validate($_POST);
        $recent = (int)q('SELECT COUNT(*) FROM platform_reviews WHERE user_id = ? AND COALESCE(updated_at, created_at) > NOW() - INTERVAL 1 HOUR', [$uid])->fetchColumn();
        if (!$err && $recent >= 10) $err = 'Too many reviews in a short time. Please try again later.';
        if ($err) {
            $message = $err;
        } else {
            $res = review_save_for_user($uid, $form);
            $_SESSION['reviews_flash'] = ['success', $res['status'] === 'published'
                ? 'Your ' . review_platform_name($form['platform']) . ' review is live.'
                : 'Thanks! Your ' . review_platform_name($form['platform']) . ' review will appear after a quick check by our team.'];
            redirect('reviews.php');
        }
    }
}
if (!empty($_SESSION['reviews_flash'])) {
    [$msgType, $message] = $_SESSION['reviews_flash'];
    unset($_SESSION['reviews_flash']);
}

$mine = q('SELECT * FROM platform_reviews WHERE user_id = ? ORDER BY COALESCE(updated_at, created_at) DESC', [$uid])->fetchAll();
$byPlatform = [];
foreach ($mine as $r) $byPlatform[$r['platform']] = $r;

// Edit: ?edit=<slug> fills the form with the saved review
$editing = false;
$editSlug = (string)($_GET['edit'] ?? '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($byPlatform[$editSlug])) {
    $r = $byPlatform[$editSlug];
    $form = ['platform' => $editSlug, 'rating' => (int)$r['rating'], 'title' => (string)$r['title'], 'body' => $r['body']];
    $editing = true;
} elseif ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($byPlatform[$form['platform']])) {
    $r = $byPlatform[$form['platform']];
    $form = ['platform' => $form['platform'], 'rating' => (int)$r['rating'], 'title' => (string)$r['title'], 'body' => $r['body']];
    $editing = true;
}

$counts = ['published' => 0, 'pending' => 0, 'revoked' => 0];
foreach ($mine as $r) $counts[$r['status']]++;
$firstName = explode(' ', trim($user['name']))[0];

$banner = '';
if ($adminView) {
    $adm = q('SELECT username FROM admin_users WHERE id = ?', [$user['impersonated_by']])->fetchColumn();
    $banner = '<div class="imp-bar"><span><i class="fa-solid fa-user-secret"></i> <strong>Admin view:</strong> You are signed in as <strong>'
        . e($user['name']) . '</strong> (by @' . e($adm ?: 'admin') . '). This session is being logged.</span>'
        . '<form method="post" action="logout.php">' . csrf_field() . '<button type="submit">Exit &amp; return to admin</button></form></div>';
}

auth_page_start('My Reviews', 'Write and manage your platform reviews.', ['label' => 'Log out', 'logout' => true], $banner);
?>
<section class="auth-section">
    <div class="auth-wrap">
        <div class="auth-panel">
            <span class="auth-kicker"><i class="fa-solid fa-star"></i> MY REVIEWS</span>
            <h1>Share what you know, <?= e($firstName) ?>.</h1>
            <p>Pick a platform you have used, rate it and tell other readers what it is really like. You can edit or delete your review at any time.</p>
            <div class="acc-stats">
                <div class="acc-stat"><small>Published</small><strong><?= $counts['published'] ?></strong></div>
                <div class="acc-stat"><small>Waiting</small><strong><?= $counts['pending'] ?></strong></div>
                <div class="acc-stat"><small>Revoked</small><strong><?= $counts['revoked'] ?></strong></div>
            </div>
            <div class="acc-nav">
                <a href="account.php"><i class="fa-regular fa-user"></i> My account</a>
                <a href="reviews.php" class="active"><i class="fa-regular fa-star"></i> My reviews</a>
                <a href="/forum"><i class="fa-regular fa-comments"></i> Forum</a>
                <a href="/platform"><i class="fa-solid fa-ranking-star"></i> All platforms</a>
            </div>
        </div>

        <div class="auth-form-card">
            <div class="auth-form-head">
                <div>
                    <h2><?= $editing ? 'Edit your review' : 'Write a review' ?></h2>
                    <p>One review per platform. Saving again updates your review.</p>
                </div>
                <?php if ($editing): ?><a class="auth-switch" href="reviews.php">+ New review</a><?php endif; ?>
            </div>

            <?= auth_message($message, $msgType) ?>

            <form method="post" action="reviews.php" novalidate class="review-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <div class="form-group">
                    <label for="rvPlatform">Platform</label>
                    <div class="input-wrap"><i class="fa-solid fa-layer-group"></i>
                        <select id="rvPlatform" name="platform" required>
                            <option value="">Choose a platform…</option>
                            <?php foreach (REVIEW_PLATFORMS as $slug => $p): ?>
                                <option value="<?= e($slug) ?>" <?= $form['platform'] === $slug ? 'selected' : '' ?>>
                                    <?= e($p[0]) ?><?= isset($byPlatform[$slug]) ? ' — you reviewed this' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Your rating</label>
                    <div class="star-input" role="radiogroup" aria-label="Your rating">
                        <?php for ($i = 5; $i >= 1; $i--): ?>
                            <input type="radio" id="rvStar<?= $i ?>" name="rating" value="<?= $i ?>" <?= (int)$form['rating'] === $i ? 'checked' : '' ?>>
                            <label for="rvStar<?= $i ?>" title="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>"><i class="fa-solid fa-star"></i></label>
                        <?php endfor; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="rvTitle"><span>Review title</span><small class="muted-note">optional</small></label>
                    <div class="input-wrap"><i class="fa-solid fa-heading"></i>
                        <input id="rvTitle" name="title" type="text" maxlength="<?= REVIEW_TITLE_MAX ?>" placeholder="Sum up your experience" value="<?= e($form['title']) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="rvBody"><span>Your review</span><small class="muted-note"><?= REVIEW_BODY_MIN ?>–<?= REVIEW_BODY_MAX ?> characters</small></label>
                    <textarea id="rvBody" name="body" rows="6" minlength="<?= REVIEW_BODY_MIN ?>" maxlength="<?= REVIEW_BODY_MAX ?>" required
                              placeholder="What did you like? What could be better? Fees, deposits, withdrawals, support…"><?= e($form['body']) ?></textarea>
                </div>

                <button class="auth-submit" type="submit" <?= $adminView ? 'disabled' : '' ?>><?= $editing ? 'Update review' : 'Publish review' ?> <i class="fa-solid fa-arrow-right"></i></button>
            </form>

            <h3 class="acc-title">Your reviews</h3>
            <div class="acc-list">
                <?php if (!$mine): ?><div class="acc-row"><span>You have not written any reviews yet.</span></div><?php endif; ?>
                <?php foreach ($mine as $r): ?>
                    <div class="my-review">
                        <div class="my-review-top">
                            <a href="<?= e(review_platform_url($r['platform'])) ?>" class="my-review-platform"><?= e(review_platform_name($r['platform'])) ?></a>
                            <span class="pill <?= $r['status'] === 'published' ? 'pill-on' : ($r['status'] === 'revoked' ? 'pill-bad' : 'pill-wait') ?>"><?= e(review_status_label($r['status'])) ?></span>
                        </div>
                        <div class="my-review-stars" aria-label="<?= (int)$r['rating'] ?> out of 5">
                            <?php for ($i = 1; $i <= 5; $i++): ?><i class="fa-<?= $i <= $r['rating'] ? 'solid' : 'regular' ?> fa-star"></i><?php endfor; ?>
                        </div>
                        <?php if ($r['title']): ?><strong class="my-review-title"><?= e($r['title']) ?></strong><?php endif; ?>
                        <p class="my-review-body"><?= nl2br(e($r['body'])) ?></p>
                        <?php if ($r['status'] === 'revoked' && $r['revoke_reason']): ?>
                            <p class="my-review-reason"><i class="fa-solid fa-circle-info"></i> Removed by our team: <?= e($r['revoke_reason']) ?> — edit the review to send it for another check.</p>
                        <?php elseif ($r['status'] === 'revoked'): ?>
                            <p class="my-review-reason"><i class="fa-solid fa-circle-info"></i> Removed by our team. Edit the review to send it for another check.</p>
                        <?php endif; ?>
                        <div class="my-review-actions">
                            <span><?= e(fmt_dt($r['updated_at'] ?: $r['created_at'], 'd M Y')) ?><?= $r['edited_by_admin'] ? ' · edited by our team' : '' ?></span>
                            <span>
                                <a href="reviews.php?edit=<?= e(rawurlencode($r['platform'])) ?>">Edit</a>
                                <form method="post" action="reviews.php" class="inline-form" data-confirm="Delete your <?= e(review_platform_name($r['platform'])) ?> review?">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="platform" value="<?= e($r['platform']) ?>">
                                    <button type="submit" class="link-danger" <?= $adminView ? 'disabled' : '' ?>>Delete</button>
                                </form>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="form-note">Reviews show your first name and last initial only. Your email is never displayed.</div>
        </div>
    </div>
</section>
<?php auth_page_end();
