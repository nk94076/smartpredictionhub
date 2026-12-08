<?php
/**
 * Member dashboard: overview, profile (bio, socials, trader level), activity (reviews, discussions, comments)
 * and security (password, email verification, recent sign-ins).
 */
require __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/../app/accounts.php';
require_once __DIR__ . '/../app/reviews.php';
send_user_headers();
user_session_start();

$user = current_user();
if (!$user) { redirect('login.php?next=' . rawurlencode('/user/account.php')); }
$uid = (int)$user['id'];
$adminView = !empty($user['impersonated_by']);
$tab = in_array($_GET['tab'] ?? '', ['profile', 'activity', 'security'], true) ? $_GET['tab'] : 'overview';
$flash = $_SESSION['acc_flash'] ?? null;
unset($_SESSION['acc_flash']);
$errors = [];
$done = function (string $msg, string $tab) {
    $_SESSION['acc_flash'] = ['success', $msg];
    redirect('account.php' . ($tab !== 'overview' ? '?tab=' . $tab : ''));
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($adminView) {
        $errors[] = 'You are viewing this account as an admin — changes are turned off.';
    } elseif (!csrf_check()) {
        $errors[] = 'Your session expired. Please refresh the page and try again.';
    } elseif ($action === 'resend') {
        [$ok, $msg] = acc_send_verification($uid);
        if ($ok) $done($msg, 'overview');
        $errors[] = $msg;
    } elseif ($action === 'profile') {
        $tab = 'profile';
        $name = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string)($_POST['name'] ?? '')))), 0, 100);
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $bio = mb_substr(trim(str_replace("\r", '', strip_tags((string)($_POST['bio'] ?? '')))), 0, 600);
        $location = mb_substr(trim(strip_tags((string)($_POST['location'] ?? ''))), 0, 100);
        $website = trim((string)($_POST['website'] ?? ''));
        $level = isset(ACC_LEVELS[$_POST['trader_level'] ?? '']) ? $_POST['trader_level'] : null;
        $plats = array_values(array_intersect((array)($_POST['platforms'] ?? []), array_keys(REVIEW_PLATFORMS)));
        $socials = [];
        foreach (ACC_SOCIALS as $k => [$label]) {
            $val = trim((string)($_POST['social'][$k] ?? ''));
            if ($val === '') continue;
            if ($k === 'discord') { if (preg_match('/^[A-Za-z0-9_.#]{2,40}$/', ltrim($val, '@'))) $socials[$k] = ltrim($val, '@'); else $errors[] = 'Discord: use your username, e.g. trader_123.'; continue; }
            $url = acc_social_url($k, $val);
            if ($url) $socials[$k] = $url; else $errors[] = $label . ': enter your @handle or the full https:// link.';
        }
        if (mb_strlen($name) < 2) $errors[] = 'Please enter your name.';
        if ($username !== '' && !preg_match('/^[a-z0-9_]{3,30}$/', $username)) $errors[] = 'Username: 3–30 letters, numbers or _ only.';
        elseif ($username !== '' && q('SELECT id FROM users WHERE username = ? AND id <> ?', [$username, $uid])->fetchColumn()) $errors[] = 'That username is taken.';
        if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $website))) $errors[] = 'Website must start with https://';
        if (!$errors) {
            q('UPDATE users SET name = ?, username = ?, bio = ?, location = ?, website = ?, trader_level = ?, platforms_used = ?, socials = ?, profile_public = ?, marketing_opt_in = ? WHERE id = ?', [
                $name, $username ?: null, $bio ?: null, $location ?: null, $website ?: null, $level, implode(',', $plats) ?: null,
                $socials ? json_encode($socials, JSON_UNESCAPED_SLASHES) : null, !empty($_POST['profile_public']) ? 1 : 0, !empty($_POST['updates']) ? 1 : 0, $uid]);
            $done('Your profile was saved.', 'profile');
        }
        // keep what they typed
        $user = array_merge($user, ['name' => $name, 'username' => $username, 'bio' => $bio, 'location' => $location, 'website' => $website,
            'trader_level' => $level, 'platforms_used' => implode(',', $plats), 'socials' => json_encode($socials)]);
    } elseif ($action === 'password') {
        $tab = 'security';
        $cur = (string)($_POST['current'] ?? '');
        $p1 = (string)($_POST['password'] ?? '');
        $p2 = (string)($_POST['password_confirm'] ?? '');
        $hash = (string)q('SELECT password_hash FROM users WHERE id = ?', [$uid])->fetchColumn();
        if (!empty($user['has_password']) && !password_verify($cur, $hash)) $errors[] = 'Your current password is not correct.';
        elseif (strlen($p1) < 8 || strlen($p1) > 256) $errors[] = 'The new password must be at least 8 characters.';
        elseif ($p1 !== $p2) $errors[] = 'The new passwords do not match.';
        else {
            q('UPDATE users SET password_hash = ?, has_password = 1 WHERE id = ?', [password_hash($p1, PASSWORD_DEFAULT), $uid]);
            $done('Your password was changed.', 'security');
        }
    }
}

if (isset($_GET['verified'])) $flash = ['success', 'Thanks — your email is verified.'];
if (isset($_GET['pwreset'])) $flash = ['success', 'Your new password is saved and you are signed in.'];
$welcome = isset($_GET['welcome']);
$continue = user_next_url('');
if ($continue === '' && isset($_GET['continue'])) { $_GET['next'] = $_GET['continue']; $continue = user_next_url(''); }

$act = acc_activity($uid);
$socials = acc_socials($user);
$plats = array_filter(explode(',', (string)($user['platforms_used'] ?? '')));
$sessions = q('SELECT login_at, logout_at, city, country, device, browser, os FROM user_sessions WHERE user_id = ? AND impersonated_by IS NULL ORDER BY id DESC LIMIT 6', [$uid])->fetchAll();
$firstName = explode(' ', trim($user['name']))[0];
$verified = !empty($user['email_verified_at']);
$profileUrl = '/user/profile.php?id=' . $uid;
$fields = array_filter([$user['bio'] ?? '', $user['location'] ?? '', $user['username'] ?? '', $user['trader_level'] ?? '', $socials ? 'x' : '', $plats ? 'x' : '']);
$complete = (int)round(count($fields) / 6 * 100);

$banner = '';
if ($adminView) {
    $adm = q('SELECT username FROM admin_users WHERE id = ?', [$user['impersonated_by']])->fetchColumn();
    $banner = '<div class="imp-bar"><span><i class="fa-solid fa-user-secret"></i> <strong>Admin view:</strong> You are signed in as <strong>'
        . e($user['name']) . '</strong> (by @' . e($adm ?: 'admin') . '). This session is being logged.</span>'
        . '<form method="post" action="logout.php">' . csrf_field() . '<button type="submit">Exit &amp; return to admin</button></form></div>';
}
$tabs = ['overview' => ['fa-gauge-high', 'Overview'], 'profile' => ['fa-regular fa-id-card', 'My profile'], 'activity' => ['fa-regular fa-comments', 'My activity'], 'security' => ['fa-solid fa-shield-halved', 'Security']];
$statusPill = fn($s) => '<span class="pill ' . ($s === 'published' ? 'pill-on' : ($s === 'pending' ? 'pill-wait' : 'pill-bad')) . '">' . e(['published' => 'Live', 'pending' => 'Waiting', 'revoked' => 'Removed', 'hidden' => 'Hidden'][$s] ?? $s) . '</span>';

auth_page_start('My Dashboard', 'Your Smart Prediction Hub dashboard.', ['label' => 'Log out', 'logout' => true], $banner);
?>
<link rel="stylesheet" href="assets/dashboard.css?v=<?= @filemtime(__DIR__ . '/assets/dashboard.css') ?>">
<section class="db">
    <aside class="db-side">
        <div class="db-me">
            <?= acc_avatar($user, 64, 'db-avatar') ?>
            <div><strong><?= e($user['name']) ?></strong><span><?= $user['username'] ? '@' . e($user['username']) : e($user['email']) ?></span>
                <?= $verified ? '<em class="db-ok"><i class="fa-solid fa-circle-check"></i> Verified</em>' : '<em class="db-warn"><i class="fa-solid fa-circle-exclamation"></i> Email not verified</em>' ?></div>
        </div>
        <nav class="db-nav">
            <?php foreach ($tabs as $k => [$ic, $label]): ?>
                <a href="account.php<?= $k !== 'overview' ? '?tab=' . $k : '' ?>" class="<?= $tab === $k ? 'on' : '' ?>"><i class="<?= str_contains($ic, ' ') ? $ic : 'fa-solid ' . $ic ?>"></i> <?= $label ?></a>
            <?php endforeach; ?>
            <a href="reviews.php"><i class="fa-regular fa-star"></i> Write a review</a>
            <a href="/forum/new"><i class="fa-regular fa-pen-to-square"></i> Start a discussion</a>
            <a href="<?= e($profileUrl) ?>"><i class="fa-regular fa-eye"></i> View public profile</a>
        </nav>
    </aside>

    <div class="db-main">
        <?php foreach ($errors as $er): ?><div class="auth-message error"><?= e($er) ?></div><?php endforeach; ?>
        <?php if ($flash): ?><div class="auth-message <?= $flash[0] === 'success' ? 'success' : 'error' ?>"><?= e($flash[1]) ?></div><?php endif; ?>
        <?php if (!$verified): ?>
            <div class="db-verify"><i class="fa-regular fa-envelope"></i>
                <div><strong>Please confirm your email</strong><p>We sent a link to <b><?= e($user['email']) ?></b>. Click it to verify your account<?= acc_verify_required() ? ' — you need a verified email to post reviews and comments' : '' ?>.</p></div>
                <form method="post" action="account.php"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><button type="submit" class="db-btn light">Send the link again</button></form>
            </div>
        <?php endif; ?>

        <?php if ($tab === 'overview'): ?>
            <div class="db-hello">
                <div><h1><?= $welcome ? 'Welcome to SPH, ' : 'Hi, ' ?><?= e($firstName) ?> 👋</h1>
                    <p><?= $welcome ? 'Your account is ready. Complete your profile and join the conversation.' : 'Here is everything you have shared on Smart Prediction Hub.' ?></p></div>
                <?php if ($continue !== ''): ?><a class="db-btn" href="<?= e($continue) ?>">Continue where you left off <i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
            </div>
            <div class="db-stats">
                <a href="account.php?tab=activity#reviews"><i class="fa-regular fa-star"></i><strong><?= count($act['reviews']) ?></strong><span>Reviews</span></a>
                <a href="account.php?tab=activity#discussions"><i class="fa-regular fa-comments"></i><strong><?= count($act['threads']) ?></strong><span>Discussions</span></a>
                <a href="account.php?tab=activity#comments"><i class="fa-regular fa-comment-dots"></i><strong><?= count($act['comments']) ?></strong><span>Comments</span></a>
                <div><i class="fa-regular fa-calendar"></i><strong><?= e(fmt_dt($user['created_at'], 'M Y')) ?></strong><span>Member since</span></div>
            </div>
            <div class="db-card db-complete">
                <div class="db-card-head"><h2>Profile <?= $complete ?>% complete</h2><a href="account.php?tab=profile">Edit profile →</a></div>
                <div class="db-progress"><b style="width:<?= max(4, $complete) ?>%"></b></div>
                <p>Add a short bio, your trader level, the platforms you use and your social handles so other members know who they are talking to.</p>
            </div>
            <div class="db-grid2">
                <div class="db-card"><div class="db-card-head"><h2>Latest reviews</h2><a href="account.php?tab=activity#reviews">All →</a></div>
                    <?php if (!$act['reviews']): ?><p class="db-empty">No reviews yet. <a href="/reviews">Review a platform you use</a>.</p><?php endif; ?>
                    <?php foreach (array_slice($act['reviews'], 0, 4) as $r): ?>
                        <a class="db-row" href="<?= e($r['url']) ?>"><span><strong><?= e($r['name']) ?></strong><small><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?> · <?= e(fmt_dt($r['updated_at'] ?: $r['created_at'], 'd M Y')) ?></small></span><?= $statusPill($r['status']) ?></a>
                    <?php endforeach; ?>
                </div>
                <div class="db-card"><div class="db-card-head"><h2>Latest discussions</h2><a href="account.php?tab=activity#discussions">All →</a></div>
                    <?php if (!$act['threads'] && !$act['comments']): ?><p class="db-empty">Nothing yet. <a href="/forum">Join the forum</a>.</p><?php endif; ?>
                    <?php foreach (array_slice($act['threads'], 0, 3) as $t): ?>
                        <a class="db-row" href="/forum/t/<?= (int)$t['id'] ?>-<?= e($t['slug']) ?>"><span><strong><?= e($t['title']) ?></strong><small><?= e($t['cat_name']) ?> · <?= (int)$t['comment_count'] ?> comments</small></span><?= $statusPill($t['status']) ?></a>
                    <?php endforeach; ?>
                    <?php foreach (array_slice($act['comments'], 0, 3) as $c): ?>
                        <a class="db-row" href="/forum/t/<?= (int)$c['tid'] ?>-<?= e($c['slug']) ?>#c<?= (int)$c['id'] ?>"><span><strong>Comment on “<?= e(mb_strimwidth($c['title'], 0, 60, '…')) ?>”</strong><small><?= e(mb_strimwidth($c['body'] ?: 'GIF', 0, 70, '…')) ?></small></span><?= $statusPill($c['status']) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>

        <?php elseif ($tab === 'profile'): ?>
            <form method="post" action="account.php?tab=profile" class="db-card db-form" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="profile">
                <div class="db-card-head"><h2>My profile</h2><a href="<?= e($profileUrl) ?>" target="_blank" rel="noopener">View public profile ↗</a></div>
                <div class="db-fgrid">
                    <label><span>Full name</span><input type="text" name="name" maxlength="100" required value="<?= e($user['name']) ?>"></label>
                    <label><span>Username <small>optional</small></span><div class="db-prefix"><b>@</b><input type="text" name="username" maxlength="30" pattern="[a-z0-9_]{3,30}" value="<?= e((string)$user['username']) ?>" placeholder="trader_123"></div></label>
                    <label><span>Location <small>optional</small></span><input type="text" name="location" maxlength="100" value="<?= e((string)$user['location']) ?>" placeholder="e.g. Mumbai, India"></label>
                    <label><span>Website <small>optional</small></span><input type="text" inputmode="url" name="website" maxlength="255" value="<?= e((string)$user['website']) ?>" placeholder="https://"></label>
                </div>
                <label class="db-full"><span>About me <small>up to 600 characters</small></span><textarea name="bio" rows="4" maxlength="600" placeholder="What markets do you follow? How long have you been trading?"><?= e((string)$user['bio']) ?></textarea></label>
                <label class="db-full"><span>Trader level</span><select name="trader_level"><option value="">Choose…</option>
                    <?php foreach (ACC_LEVELS as $k => $l): ?><option value="<?= $k ?>" <?= ($user['trader_level'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                <div class="db-full"><span class="db-lbl">Platforms I use</span><div class="db-chips">
                    <?php foreach (REVIEW_PLATFORMS as $k => $p): ?><label class="db-chip"><input type="checkbox" name="platforms[]" value="<?= e($k) ?>" <?= in_array($k, $plats, true) ? 'checked' : '' ?>><span><?= e($p[0]) ?></span></label><?php endforeach; ?>
                </div></div>
                <h3 class="db-sub">Social profiles</h3>
                <div class="db-fgrid">
                    <?php foreach (ACC_SOCIALS as $k => [$label, $icon]): ?>
                        <label><span><i class="<?= e($icon) ?>"></i> <?= e($label) ?></span><input type="text" name="social[<?= $k ?>]" maxlength="255" value="<?= e((string)($_POST['social'][$k] ?? $socials[$k] ?? '')) ?>" placeholder="<?= $k === 'discord' ? 'username' : '@handle or https:// link' ?>"></label>
                    <?php endforeach; ?>
                </div>
                <label class="db-check"><input type="checkbox" name="profile_public" value="1" <?= !empty($user['profile_public']) ? 'checked' : '' ?>> Show my profile (bio, socials, reviews and posts) to other members</label>
                <label class="db-check"><input type="checkbox" name="updates" value="1" <?= !empty($user['marketing_opt_in']) ? 'checked' : '' ?>> Send me occasional platform and market research updates</label>
                <div><button type="submit" class="db-btn" <?= $adminView ? 'disabled' : '' ?>>Save profile</button></div>
            </form>

        <?php elseif ($tab === 'activity'): ?>
            <div class="db-card" id="reviews"><div class="db-card-head"><h2>My reviews (<?= count($act['reviews']) ?>)</h2><a href="reviews.php">Manage reviews →</a></div>
                <?php if (!$act['reviews']): ?><p class="db-empty">You have not reviewed a platform yet. <a href="/reviews">See all reviews</a>.</p><?php endif; ?>
                <?php foreach ($act['reviews'] as $r): ?>
                    <a class="db-item" href="<?= e($r['url']) ?>">
                        <div class="db-item-top"><strong><?= e($r['name']) ?></strong><span class="db-stars"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span><?= $statusPill($r['status']) ?></div>
                        <?php if ($r['title']): ?><b><?= e($r['title']) ?></b><?php endif; ?>
                        <p><?= e(mb_strimwidth($r['body'], 0, 220, '…')) ?></p>
                        <small><?= e(fmt_dt($r['updated_at'] ?: $r['created_at'], 'd M Y')) ?> · Open review page →</small>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="db-card" id="discussions"><div class="db-card-head"><h2>My discussions (<?= count($act['threads']) ?>)</h2><a href="/forum/new">Start a discussion →</a></div>
                <?php if (!$act['threads']): ?><p class="db-empty">You have not started a discussion yet.</p><?php endif; ?>
                <?php foreach ($act['threads'] as $t): ?>
                    <a class="db-item" href="/forum/t/<?= (int)$t['id'] ?>-<?= e($t['slug']) ?>">
                        <div class="db-item-top"><strong><?= e($t['title']) ?></strong><?= $statusPill($t['status']) ?></div>
                        <small><?= e($t['cat_name']) ?> · <?= (int)$t['comment_count'] ?> comments · <?= number_format((int)$t['view_count']) ?> views · <?= e(fmt_dt($t['created_at'], 'd M Y')) ?></small>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="db-card" id="comments"><div class="db-card-head"><h2>My comments (<?= count($act['comments']) ?>)</h2></div>
                <?php if (!$act['comments']): ?><p class="db-empty">No comments yet.</p><?php endif; ?>
                <?php foreach ($act['comments'] as $c): ?>
                    <a class="db-item" href="/forum/t/<?= (int)$c['tid'] ?>-<?= e($c['slug']) ?>#c<?= (int)$c['id'] ?>">
                        <div class="db-item-top"><strong>On “<?= e($c['title']) ?>”</strong><?= $statusPill($c['status']) ?></div>
                        <p><?= e(mb_strimwidth($c['body'] ?: '(GIF)', 0, 220, '…')) ?></p>
                        <small><?= e(fmt_dt($c['created_at'], 'd M Y, h:i A')) ?> · Go to comment →</small>
                    </a>
                <?php endforeach; ?>
            </div>

        <?php else: ?>
            <form method="post" action="account.php?tab=security" class="db-card db-form" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="password">
                <div class="db-card-head"><h2><?= !empty($user['has_password']) ? 'Change password' : 'Set a password' ?></h2></div>
                <?php if (empty($user['has_password'])): ?><p class="db-empty">You sign in with Google. Set a password if you also want to sign in with email.</p><?php endif; ?>
                <div class="db-fgrid">
                    <?php if (!empty($user['has_password'])): ?><label><span>Current password</span><input type="password" name="current" autocomplete="current-password"></label><?php endif; ?>
                    <label><span>New password</span><input type="password" name="password" minlength="8" autocomplete="new-password"></label>
                    <label><span>Repeat new password</span><input type="password" name="password_confirm" minlength="8" autocomplete="new-password"></label>
                </div>
                <div><button type="submit" class="db-btn" <?= $adminView ? 'disabled' : '' ?>>Save password</button></div>
            </form>
            <div class="db-card"><div class="db-card-head"><h2>Account</h2></div>
                <div class="db-kv"><span>Email</span><strong><?= e($user['email']) ?> <?= $verified ? '<em class="db-ok"><i class="fa-solid fa-circle-check"></i> Verified</em>' : '<em class="db-warn">Not verified</em>' ?></strong></div>
                <div class="db-kv"><span>Google sign-in</span><strong><?= !empty($user['google_id']) ? 'Connected' : 'Not connected' ?></strong></div>
                <div class="db-kv"><span>Total sign-ins</span><strong><?= (int)$user['login_count'] ?></strong></div>
            </div>
            <div class="db-card"><div class="db-card-head"><h2>Recent sign-ins</h2></div>
                <?php foreach ($sessions as $s): ?>
                    <div class="db-kv"><span><?= e(fmt_dt($s['login_at'])) ?></span><strong><?= e(location_str($s['city'], $s['country'])) ?> · <?= e($s['browser'] . ' on ' . $s['os']) ?> <?= $s['logout_at'] ? '' : '<span class="pill pill-on">Active</span>' ?></strong></div>
                <?php endforeach; ?>
                <p class="db-empty">Not you? Change your password above and use Log out.</p>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php auth_page_end();
