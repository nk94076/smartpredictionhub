<?php
/** Public member profile: /user/profile.php?id=<id> — bio, socials, reviews and discussions (if the member allows it). */
require __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/../app/accounts.php';
require_once __DIR__ . '/../app/reviews.php';
send_user_headers();
user_session_start();

$id = (int)($_GET['id'] ?? 0);
$u = q("SELECT * FROM users WHERE id = ? AND status = 'active'", [$id])->fetch();
$me = current_user();
$own = $me && (int)$me['id'] === $id;
if (!$u || (!$u['profile_public'] && !$own)) {
    http_response_code(404);
    auth_page_start('Profile not found', 'Member profile', ['label' => 'Home', 'href' => '/']);
    echo '<section class="db" style="display:block"><div class="db-card"><h2>Profile not available</h2><p class="db-empty">This member profile is private or does not exist.</p></div></section>';
    echo '<link rel="stylesheet" href="assets/dashboard.css">';
    auth_page_end();
    exit;
}
$act = acc_activity($id);
$reviews = array_values(array_filter($act['reviews'], fn($r) => $r['status'] === 'published'));
$threads = array_values(array_filter($act['threads'], fn($t) => $t['status'] === 'published'));
$comments = array_values(array_filter($act['comments'], fn($c) => $c['status'] === 'published'));
$socials = acc_socials($u);
$plats = array_filter(explode(',', (string)$u['platforms_used']));
$shown = review_display_name($u['name']);

auth_page_start($shown . ' — member profile', 'Member profile on Smart Prediction Hub.', $me ? ['label' => 'My dashboard', 'href' => 'account.php'] : ['label' => 'Sign in', 'href' => 'login.php']);
?>
<link rel="stylesheet" href="assets/dashboard.css?v=<?= @filemtime(__DIR__ . '/assets/dashboard.css') ?>">
<section class="db" style="grid-template-columns:minmax(0,1fr)">
    <div class="db-main">
        <div class="pf-hero">
            <?= acc_avatar($u, 88, 'db-avatar') ?>
            <div style="flex:1;min-width:240px">
                <h1><?= e($shown) ?></h1>
                <div class="pf-meta">
                    <?php if ($u['username']): ?><span>@<?= e($u['username']) ?></span><?php endif; ?>
                    <?php if ($u['email_verified_at']): ?><span><i class="fa-solid fa-circle-check"></i> Verified member</span><?php endif; ?>
                    <?php if ($u['trader_level'] && isset(ACC_LEVELS[$u['trader_level']])): ?><span><?= e(ACC_LEVELS[$u['trader_level']]) ?></span><?php endif; ?>
                    <?php if ($u['location']): ?><span><i class="fa-solid fa-location-dot"></i> <?= e($u['location']) ?></span><?php endif; ?>
                    <span>Member since <?= e(fmt_dt($u['created_at'], 'M Y')) ?></span>
                </div>
                <?php if ($u['bio']): ?><p><?= e($u['bio']) ?></p><?php endif; ?>
                <?php if ($socials || $u['website']): ?><div class="pf-socials">
                    <?php if ($u['website']): ?><a href="<?= e($u['website']) ?>" target="_blank" rel="nofollow ugc noopener"><i class="fa-solid fa-globe"></i> Website</a><?php endif; ?>
                    <?php foreach ($socials as $k => $v): [$label, $icon] = ACC_SOCIALS[$k]; ?>
                        <?php if ($k === 'discord'): ?><span><i class="<?= e($icon) ?>"></i> <?= e($v) ?></span>
                        <?php else: ?><a href="<?= e($v) ?>" target="_blank" rel="nofollow ugc noopener"><i class="<?= e($icon) ?>"></i> <?= e($label) ?></a><?php endif; ?>
                    <?php endforeach; ?>
                </div><?php endif; ?>
            </div>
            <?php if ($own): ?><a class="db-btn" href="account.php?tab=profile">Edit my profile</a><?php endif; ?>
        </div>
        <?php if ($plats): ?><div class="db-card"><div class="db-card-head"><h2>Platforms I use</h2></div><div class="db-chips">
            <?php foreach ($plats as $p): if (!isset(REVIEW_PLATFORMS[$p])) continue; ?><a class="db-chip" href="<?= e(review_platform_url($p)) ?>"><span><?= e(review_platform_name($p)) ?></span></a><?php endforeach; ?>
        </div></div><?php endif; ?>
        <div class="db-grid2">
            <div class="db-card"><div class="db-card-head"><h2>Reviews (<?= count($reviews) ?>)</h2></div>
                <?php if (!$reviews): ?><p class="db-empty">No reviews yet.</p><?php endif; ?>
                <?php foreach ($reviews as $r): ?>
                    <a class="db-item" href="<?= e($r['url']) ?>"><div class="db-item-top"><strong><?= e($r['name']) ?></strong><span class="db-stars"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span></div>
                        <?php if ($r['title']): ?><b><?= e($r['title']) ?></b><?php endif; ?><p><?= e(mb_strimwidth($r['body'], 0, 200, '…')) ?></p></a>
                <?php endforeach; ?>
            </div>
            <div class="db-card"><div class="db-card-head"><h2>Forum activity</h2></div>
                <?php if (!$threads && !$comments): ?><p class="db-empty">No forum posts yet.</p><?php endif; ?>
                <?php foreach (array_slice($threads, 0, 10) as $t): ?>
                    <a class="db-row" href="/forum/t/<?= (int)$t['id'] ?>-<?= e($t['slug']) ?>"><span><strong><?= e($t['title']) ?></strong><small>Started a discussion · <?= (int)$t['comment_count'] ?> comments</small></span></a>
                <?php endforeach; ?>
                <?php foreach (array_slice($comments, 0, 10) as $c): ?>
                    <a class="db-row" href="/forum/t/<?= (int)$c['tid'] ?>-<?= e($c['slug']) ?>#c<?= (int)$c['id'] ?>"><span><strong>“<?= e(mb_strimwidth($c['body'] ?: 'GIF', 0, 70, '…')) ?>”</strong><small>on <?= e(mb_strimwidth($c['title'], 0, 60, '…')) ?></small></span></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>
<?php auth_page_end();
