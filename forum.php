<?php
/**
 * SPH Forum — /forum, /forum/c/<category>, /forum/t/<id>-<slug>, /forum/new
 * Signed-in users start discussions and comment (emojis + GIFs). Guests can read everything and join in one step.
 */
define('SPH_APP', true);
require __DIR__ . '/app/forum.php';
require __DIR__ . '/user/includes/user_auth.php';
require_once __DIR__ . '/app/accounts.php';
user_session_start();
capture_first_touch();

$user = current_user();
$adminView = $user && !empty($user['impersonated_by']);
$canPost = $user && !$adminView;
$canWrite = !$adminView; // guests see the forms too — they sign in from a pop-up when they press Post
$uid = $user ? (int)$user['id'] : 0;

$h = 'sph_h';
$flash = $_SESSION['forum_flash'] ?? null;
unset($_SESSION['forum_flash']);
$back = function (string $url, string $type = '', string $msg = '') {
    if ($msg !== '') $_SESSION['forum_flash'] = [$type, $msg];
    header('Location: ' . $url, true, 303);
    exit;
};

$view = isset($_GET['t']) ? 'thread' : (isset($_GET['new']) ? 'new' : (isset($_GET['c']) ? 'cat' : 'home'));
$errors = [];
$join = ['name' => '', 'email' => ''];
$form = ['category' => (string)($_GET['c'] ?? ''), 'title' => '', 'body' => ''];
$commentForm = ['body' => '', 'gif' => ''];

// ------------------------------------------------------------------ POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $return = (string)($_POST['return'] ?? '/forum');
    if (!preg_match('~^/forum(/[A-Za-z0-9/_-]*)?(\?[A-Za-z0-9=&_-]*)?(#[a-z0-9-]+)?$~', $return)) $return = '/forum';

    if (!csrf_check()) {
        $errors[] = 'Your session expired. Please try again.';
    } elseif ($action === 'join') {
        // Quick registration: name, email, password -> signed in, back to the same page
        $ip = client_ip();
        $join['name'] = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string)($_POST['name'] ?? '')))), 0, 100);
        $join['email'] = strtolower(trim((string)($_POST['email'] ?? '')));
        $pass = (string)($_POST['password'] ?? '');
        if ($user) $back($return);
        elseif (($_POST['website'] ?? '') !== '') $errors[] = 'Registration failed. Please try again.';
        elseif (registration_rate_limited($ip)) $errors[] = 'Too many accounts were created from this network. Please try again later.';
        elseif (mb_strlen($join['name']) < 2) $errors[] = 'Please enter your name.';
        elseif (!filter_var($join['email'], FILTER_VALIDATE_EMAIL) || strlen($join['email']) > 190) $errors[] = 'Please enter a valid email address.';
        elseif (strlen($pass) < 8 || strlen($pass) > 256) $errors[] = 'Password must be at least 8 characters.';
        elseif (q('SELECT COUNT(*) FROM users WHERE email = ?', [$join['email']])->fetchColumn()) $errors[] = 'An account with this email already exists — please sign in.';
        else {
            $newId = user_create_account($join['name'], $join['email'], $pass, !empty($_POST['updates']));
            session_regenerate_id(true);
            start_user_session($newId);
            $back($return, 'success', 'Welcome to the SPH Forum, ' . explode(' ', $join['name'])[0] . '! You can post now.');
        }
    } elseif (!$canPost) {
        $errors[] = $adminView ? 'You are viewing this account as an admin — posting is turned off. Use Admin → Forum instead.' : 'Please sign in to post.';
    } elseif (in_array($action, ['thread', 'comment'], true) && empty($user['email_verified_at']) && sph_db_setting('require_verified_post') === '1') {
        $errors[] = 'Please confirm your email first — we sent a link to ' . $user['email'] . '. You can send it again from your dashboard.';
    } elseif ($action === 'thread') {
        [$form, $err] = forum_validate_thread($_POST);
        if (!$err && forum_recent_count($uid, 'threads') >= 5) $err = 'You have started 5 discussions in the last hour. Please wait a little before posting again.';
        if ($err) {
            $errors[] = $err;
            $view = 'new';
        } else {
            $t = forum_create_thread($uid, $form);
            $back('/forum/t/' . $t['id'] . '-' . $t['slug'], 'success', $t['status'] === 'published'
                ? 'Your discussion is live.' : 'Thanks! Your discussion will appear after a quick check by our team.');
        }
    } elseif ($action === 'comment') {
        $tid = (int)($_POST['thread'] ?? 0);
        $t = $tid ? forum_thread($tid) : null;
        $commentForm['body'] = forum_clean((string)($_POST['body'] ?? ''), FORUM_COMMENT_MAX + 1);
        $commentForm['gif'] = trim((string)($_POST['gif'] ?? ''));
        $gif = $commentForm['gif'] !== '' ? forum_gif_url($commentForm['gif']) : null;
        if (!$t || $t['status'] !== 'published' || !$t['cat_active']) $errors[] = 'This discussion is not available.';
        elseif ($t['is_locked']) $errors[] = 'This discussion is locked — new comments are turned off.';
        elseif ($commentForm['gif'] !== '' && !$gif) $errors[] = 'Please use a GIF link from GIPHY or Tenor.';
        elseif ($commentForm['body'] === '' && !$gif) $errors[] = 'Please write a comment or add a GIF.';
        elseif (mb_strlen($commentForm['body']) > FORUM_COMMENT_MAX) $errors[] = 'Your comment can be at most ' . number_format(FORUM_COMMENT_MAX) . ' characters.';
        elseif (forum_link_count($commentForm['body']) > 5) $errors[] = 'Please use at most 5 links in one comment.';
        elseif (forum_recent_count($uid, 'comments') >= 40) $errors[] = 'You are commenting very fast. Please wait a little and try again.';
        else {
            q('INSERT INTO forum_comments (thread_id, user_id, body, gif_url, ip) VALUES (?, ?, ?, ?, ?)', [$tid, $uid, $commentForm['body'], $gif, client_ip()]);
            $cid = (int)db()->lastInsertId();
            forum_thread_touch($tid);
            $n = (int)q("SELECT COUNT(*) FROM forum_comments WHERE thread_id = ? AND status = 'published'", [$tid])->fetchColumn();
            $pg = (int)ceil($n / FORUM_COMMENTS_PER_PAGE);
            $back(forum_thread_url($t) . ($pg > 1 ? '?page=' . $pg : '') . '#c' . $cid);
        }
        if ($errors) { $view = 'thread'; $_GET['t'] = (string)$tid; }
    } elseif ($action === 'delete_comment') {
        $c = q('SELECT id, thread_id FROM forum_comments WHERE id = ? AND user_id = ?', [(int)($_POST['id'] ?? 0), $uid])->fetch();
        if ($c) { q('DELETE FROM forum_comments WHERE id = ?', [$c['id']]); q("DELETE FROM forum_reports WHERE target_type = 'comment' AND target_id = ?", [$c['id']]); forum_thread_touch((int)$c['thread_id']); }
        $back($return, 'success', 'Your comment was deleted.');
    } elseif ($action === 'delete_thread') {
        $t = q('SELECT id FROM forum_threads WHERE id = ? AND user_id = ?', [(int)($_POST['id'] ?? 0), $uid])->fetch();
        if ($t) {
            q('DELETE FROM forum_reports WHERE (target_type = \'thread\' AND target_id = ?) OR (target_type = \'comment\' AND target_id IN (SELECT id FROM forum_comments WHERE thread_id = ?))', [$t['id'], $t['id']]);
            q('DELETE FROM forum_comments WHERE thread_id = ?', [$t['id']]);
            q('DELETE FROM forum_threads WHERE id = ?', [$t['id']]);
        }
        $back('/forum', 'success', 'Your discussion was deleted.');
    } elseif ($action === 'report') {
        $type = ($_POST['type'] ?? '') === 'comment' ? 'comment' : 'thread';
        $id = (int)($_POST['id'] ?? 0);
        $reason = mb_substr(trim(strip_tags((string)($_POST['reason'] ?? ''))), 0, 255);
        $exists = q($type === 'thread' ? 'SELECT id FROM forum_threads WHERE id = ?' : 'SELECT id FROM forum_comments WHERE id = ?', [$id])->fetchColumn();
        if ($exists && q('INSERT IGNORE INTO forum_reports (target_type, target_id, user_id, reason) VALUES (?, ?, ?, ?)', [$type, $id, $uid, $reason ?: null])->rowCount()) {
            q($type === 'thread' ? 'UPDATE forum_threads SET report_count = report_count + 1 WHERE id = ?' : 'UPDATE forum_comments SET report_count = report_count + 1 WHERE id = ?', [$id]);
        }
        $back($return, 'success', 'Thanks — our team will take a look.');
    }
}

// ------------------------------------------------------------------ shared bits
$cats = forum_categories();
$avatar = fn(string $name) => '<span class="fr-av" aria-hidden="true">' . $h(forum_initials($name)) . '</span>';
$pager = function (int $page, int $pages, callable $url) use ($h): string {
    if ($pages <= 1) return '';
    $o = '<nav class="fr-pager" aria-label="Pages">';
    if ($page > 1) $o .= '<a href="' . $h($url($page - 1)) . '" rel="prev">‹ Previous</a>';
    for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) $o .= $i === $page ? '<span class="on">' . $i . '</span>' : '<a href="' . $h($url($i)) . '">' . $i . '</a>';
    if ($page < $pages) $o .= '<a href="' . $h($url($page + 1)) . '" rel="next">Next ›</a>';
    return $o . '</nav>';
};
$alerts = function () use ($errors, $flash, $h): string {
    $o = '';
    foreach ($errors as $er) $o .= '<div class="fr-alert err"><i class="fa-solid fa-circle-exclamation"></i> ' . $h($er) . '</div>';
    if ($flash) $o .= '<div class="fr-alert ' . ($flash[0] === 'success' ? 'ok' : 'err') . '"><i class="fa-solid fa-circle-check"></i> ' . $h($flash[1]) . '</div>';
    return $o;
};
$joinBox = function (string $return, string $heading) use ($h, $join): string {
    $next = rawurlencode($return);
    return '<div class="fr-join" id="join"><div class="fr-join-head"><i class="fa-solid fa-user-plus"></i><div><h3>' . $h($heading) . '</h3>'
        . '<p>Free account, ready in 10 seconds. Already a member? <a href="/user/login.php?next=' . $next . '">Sign in</a></p></div></div>'
        . '<form method="post" action="' . $h($return) . '#join" class="fr-join-form" novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="join"><input type="hidden" name="return" value="' . $h($return) . '">'
        . '<div class="fr-hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>'
        . '<label><span>Your name</span><input type="text" name="name" maxlength="100" required autocomplete="name" value="' . $h($join['name']) . '" placeholder="e.g. Rahul Sharma"></label>'
        . '<label><span>Email</span><input type="email" name="email" maxlength="190" required autocomplete="email" value="' . $h($join['email']) . '" placeholder="you@example.com"></label>'
        . '<label><span>Password</span><input type="password" name="password" minlength="8" maxlength="256" required autocomplete="new-password" placeholder="8+ characters"></label>'
        . '<button type="submit" class="fr-btn">Join &amp; continue <i class="fa-solid fa-arrow-right"></i></button>'
        . '<p class="fr-fine">Only your first name and last initial are shown. Your email stays private. By joining you agree to the forum rules.</p>'
        . '</form></div>';
};
$sidebar = function (?string $activeCat = null) use ($cats, $h, $user, $adminView): string {
    $o = '<aside class="fr-side">';
    $o .= '<a class="fr-btn fr-btn-block" href="/forum/new' . ($activeCat ? '?c=' . rawurlencode($activeCat) : '') . '"><i class="fa-solid fa-pen"></i> Start a discussion</a>';
    $o .= '<div class="fr-box"><h3>Categories</h3><ul class="fr-cats">';
    $o .= '<li><a href="/forum"' . ($activeCat === null ? ' class="on"' : '') . '><i class="fa-solid fa-border-all"></i> All discussions</a></li>';
    foreach ($cats as $c) {
        $o .= '<li><a href="' . $h(forum_category_url($c)) . '"' . ($activeCat === $c['slug'] ? ' class="on"' : '') . '><i class="fa-solid ' . $h($c['icon'] ?: 'fa-comments') . '"></i> '
            . $h($c['name']) . '<b>' . (int)$c['threads'] . '</b></a></li>';
    }
    $o .= '</ul></div>';
    $o .= '<div class="fr-box"><h3>Forum rules</h3><ol class="fr-rules"><li>Be respectful — no insults or harassment.</li><li>No spam, referral codes or paid promotion.</li>'
        . '<li>Share facts and sources, not financial advice.</li><li>One account per person.</li></ol></div>';
    if ($user) $o .= '<p class="fr-me">Signed in as <strong>' . $h(forum_author($user['name'])) . '</strong>' . ($adminView ? ' (admin view)' : '') . ' · <a href="/user/account.php">My account</a></p>';
    return $o . '</aside>';
};
$threadItem = function (array $t) use ($h, $avatar): string {
    return '<article class="fr-item">' . $avatar($t['author'])
        . '<div class="fr-item-main"><h3><a href="' . $h(forum_thread_url($t)) . '">' . $h($t['title']) . '</a>'
        . ($t['is_pinned'] ? ' <span class="fr-tag pin"><i class="fa-solid fa-thumbtack"></i> Pinned</span>' : '')
        . ($t['is_locked'] ? ' <span class="fr-tag"><i class="fa-solid fa-lock"></i> Locked</span>' : '') . '</h3>'
        . '<p>' . $h(forum_excerpt($t['body'], 150)) . '</p>'
        . '<div class="fr-item-meta"><a class="fr-cat" href="/forum/c/' . $h(rawurlencode($t['cat_slug'])) . '"><i class="fa-solid ' . $h($t['cat_icon'] ?: 'fa-comments') . '"></i> ' . $h($t['cat_name']) . '</a>'
        . '<span>' . $h(forum_author($t['author'])) . '</span><span>' . $h(forum_ago($t['last_activity_at'])) . '</span></div></div>'
        . '<div class="fr-item-stats"><span title="Comments"><i class="fa-regular fa-comment"></i> ' . (int)$t['comment_count'] . '</span>'
        . '<span title="Views"><i class="fa-regular fa-eye"></i> ' . number_format((int)$t['view_count']) . '</span></div></article>';
};

$extraHead = '<link rel="stylesheet" href="/assets/forum.css?v=' . @filemtime(__DIR__ . '/assets/forum.css') . '">';
$extraScripts = '<script src="/assets/sph-auth.js?v=' . @filemtime(__DIR__ . '/assets/sph-auth.js') . '" defer></script>'
    . '<script src="/assets/forum.js?v=' . @filemtime(__DIR__ . '/assets/forum.js') . '" defer></script>';
$site = sph_setting('site_name', 'Smart Prediction Hub');
$robots = '';
$jsonLd = null;

// ------------------------------------------------------------------ views
if ($view === 'thread') {
    $t = forum_thread((int)$_GET['t']);
    $visible = $t && $t['cat_active'] && ($t['status'] === 'published' || ($t['user_id'] == $uid && $uid));
    if (!$visible) {
        http_response_code($t && $t['status'] === 'hidden' ? 410 : 404);
        $pageTitle = 'Discussion not found | ' . $site;
        $pageDescription = '';
        $robots = 'noindex';
        $view = 'missing';
    } else {
        $canonPath = forum_thread_url($t);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && rtrim(sph_current_path(), '/') !== $canonPath) {
            $qs = isset($_GET['page']) && (int)$_GET['page'] > 1 ? '?page=' . (int)$_GET['page'] : '';
            header('Location: ' . $canonPath . $qs, true, 301);
            exit;
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $pages = max(1, (int)ceil($t['comment_count'] / FORUM_COMMENTS_PER_PAGE));
        if ($page > $pages) { $page = $pages; }
        $comments = forum_comments((int)$t['id'], $page);
        if (empty($_SESSION['forum_seen'][$t['id']]) && $t['status'] === 'published') {
            q('UPDATE forum_threads SET view_count = view_count + 1 WHERE id = ?', [$t['id']]);
            $_SESSION['forum_seen'][$t['id']] = 1;
            $t['view_count']++;
        }
        $pageTitle = $t['title'] . ($page > 1 ? " (page $page)" : '') . ' | SPH Forum';
        $pageDescription = forum_excerpt($t['body'], 158);
        $canonical = SPH_SITE_URL . $canonPath . ($page > 1 ? '?page=' . $page : '');
        if ($t['status'] !== 'published') $robots = 'noindex';
        $jsonLd = [
            '@context' => 'https://schema.org', '@type' => 'DiscussionForumPosting', 'headline' => $t['title'],
            'text' => forum_excerpt($t['body'], 500), 'url' => SPH_SITE_URL . $canonPath,
            'datePublished' => date('c', strtotime($t['created_at'])), 'dateModified' => date('c', strtotime($t['last_activity_at'])),
            'author' => ['@type' => 'Person', 'name' => forum_author($t['author'])],
            'interactionStatistic' => [
                ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => (int)$t['comment_count']],
                ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/ViewAction', 'userInteractionCount' => (int)$t['view_count']],
            ],
            'comment' => array_map(fn($c) => ['@type' => 'Comment', 'text' => forum_excerpt($c['body'] ?: 'GIF', 300),
                'datePublished' => date('c', strtotime($c['created_at'])), 'author' => ['@type' => 'Person', 'name' => forum_author($c['author'])]], array_slice($comments, 0, 20)),
        ];
    }
} elseif ($view === 'new') {
    $pageTitle = 'Start a discussion | SPH Forum';
    $pageDescription = 'Start a new discussion in the Smart Prediction Hub forum.';
    $robots = 'noindex';
} else {
    $cat = null;
    if ($view === 'cat') {
        $cat = forum_category((string)$_GET['c']);
        if (!$cat) { http_response_code(404); $robots = 'noindex'; }
    }
    $sort = in_array($_GET['sort'] ?? '', ['new', 'top'], true) ? $_GET['sort'] : 'latest';
    $search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
    $page = max(1, (int)($_GET['page'] ?? 1));
    [$threads, $total] = ($view === 'cat' && !$cat) ? [[], 0] : forum_threads($cat ? (int)$cat['id'] : null, $sort, $page, FORUM_THREADS_PER_PAGE, $search);
    $pages = (int)ceil($total / FORUM_THREADS_PER_PAGE);
    $base = $cat ? forum_category_url($cat) : '/forum';
    $listUrl = fn($n, $s = null) => $base . (($qs = http_build_query(array_filter(['q' => $search, 'sort' => ($s ?? $sort) !== 'latest' ? ($s ?? $sort) : null, 'page' => $n > 1 ? $n : null]))) ? '?' . $qs : '');
    $pageTitle = ($cat ? $cat['name'] . ' — SPH Forum' : 'SPH Forum — Prediction Market Community') . ($page > 1 ? " (page $page)" : '') . ' | ' . $site;
    $pageDescription = $cat && $cat['description'] ? $cat['description'] . ' Join the discussion on the Smart Prediction Hub forum.'
        : 'Talk prediction markets with other traders: Kalshi, Polymarket, elections, sports, crypto and strategies. Ask questions and share ideas.';
    $canonical = SPH_SITE_URL . $base . ($page > 1 ? '?page=' . $page : '');
    if ($search !== '' || $sort !== 'latest') $robots = 'noindex, follow';
}
if ($robots !== '') $extraHead .= '<meta name="robots" content="' . $h($robots) . '">';

require __DIR__ . '/includes/layout-top.php';

// ------------------------------------------------------------------ output
if ($view === 'missing'): ?>
<section class="mk-hero"><div class="mk-wrap">
    <div class="mk-crumbs"><a href="/">Home</a> / <a href="/forum">Forum</a></div>
    <h1>Discussion <span>not found</span></h1>
    <p>This discussion was removed or never existed.</p>
</div></section>
<main class="mk-page"><div class="mk-wrap fr-grid"><div><a class="fr-btn" href="/forum">Back to the forum</a></div><?= $sidebar() ?></div></main>

<?php elseif ($view === 'thread'): ?>
<section class="mk-hero fr-hero"><div class="mk-wrap">
    <div class="mk-crumbs"><a href="/">Home</a> / <a href="/forum">Forum</a> / <a href="/forum/c/<?= $h(rawurlencode($t['cat_slug'])) ?>"><?= $h($t['cat_name']) ?></a></div>
    <h1 class="fr-title"><?= $h($t['title']) ?></h1>
    <div class="fr-hero-meta">
        <span><?= $avatar($t['author']) ?> <a class="fr-author" href="/user/profile.php?id=<?= (int)$t['user_id'] ?>"><?= $h(forum_author($t['author'])) ?></a></span>
        <span><i class="fa-regular fa-clock"></i> <time datetime="<?= $h(date('c', strtotime($t['created_at']))) ?>"><?= $h(forum_ago($t['created_at'])) ?></time></span>
        <span><i class="fa-regular fa-comment"></i> <?= (int)$t['comment_count'] ?> <?= (int)$t['comment_count'] === 1 ? 'comment' : 'comments' ?></span>
        <span><i class="fa-regular fa-eye"></i> <?= number_format((int)$t['view_count']) ?> <?= (int)$t['view_count'] === 1 ? 'view' : 'views' ?></span>
    </div>
</div></section>
<main class="mk-page"><div class="mk-wrap fr-grid">
    <div class="fr-main">
        <?= $alerts() ?>
        <?php if ($t['status'] !== 'published'): ?><div class="fr-alert warn"><i class="fa-solid fa-hourglass-half"></i> Only you can see this discussion — <?= $h(strtolower(forum_status_label($t['status']))) ?>.</div><?php endif; ?>
        <article class="fr-post" id="post">
            <div class="fr-body"><?= forum_format($t['body']) ?></div>
            <div class="fr-post-foot">
                <a class="fr-cat" href="/forum/c/<?= $h(rawurlencode($t['cat_slug'])) ?>"><i class="fa-solid <?= $h($t['cat_icon'] ?: 'fa-comments') ?>"></i> <?= $h($t['cat_name']) ?></a>
                <?php if ($t['is_locked']): ?><span class="fr-tag"><i class="fa-solid fa-lock"></i> Locked</span><?php endif; ?>
                <span class="grow"></span>
                <?php if ($canPost && (int)$t['user_id'] === $uid): ?>
                    <form method="post" action="<?= $h($canonPath) ?>" class="fr-inline" data-confirm="Delete your discussion and all its comments?"><?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_thread"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                        <button class="fr-link danger" type="submit"><i class="fa-regular fa-trash-can"></i> Delete</button></form>
                <?php elseif ($canPost): ?>
                    <form method="post" action="<?= $h($canonPath) ?>" class="fr-inline fr-report"><?= csrf_field() ?>
                        <input type="hidden" name="action" value="report"><input type="hidden" name="type" value="thread"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                        <input type="hidden" name="return" value="<?= $h($canonPath) ?>"><input type="hidden" name="reason" value="">
                        <button class="fr-link" type="submit"><i class="fa-regular fa-flag"></i> Report</button></form>
                <?php endif; ?>
            </div>
        </article>

        <h2 class="fr-h2" id="comments"><?= (int)$t['comment_count'] ?> <?= (int)$t['comment_count'] === 1 ? 'comment' : 'comments' ?></h2>
        <div class="fr-comments">
            <?php if (!$comments): ?><p class="fr-empty">No comments yet — be the first to reply.</p><?php endif; ?>
            <?php foreach ($comments as $c): $ret = $canonPath . ($page > 1 ? '?page=' . $page : ''); ?>
                <div class="fr-comment" id="c<?= (int)$c['id'] ?>">
                    <?= $avatar($c['author']) ?>
                    <div class="fr-comment-main">
                        <div class="fr-comment-head"><a class="fr-author" href="/user/profile.php?id=<?= (int)$c['user_id'] ?>"><?= $h(forum_author($c['author'])) ?></a>
                            <?= (int)$c['user_id'] === (int)$t['user_id'] ? '<span class="fr-tag op">Author</span>' : '' ?>
                            <a href="#c<?= (int)$c['id'] ?>" class="fr-time"><time datetime="<?= $h(date('c', strtotime($c['created_at']))) ?>"><?= $h(forum_ago($c['created_at'])) ?></time></a></div>
                        <?php if ($c['body'] !== ''): ?><div class="fr-body"><?= forum_format($c['body']) ?></div><?php endif; ?>
                        <?php if ($c['gif_url']): ?><img class="fr-gif" src="<?= $h($c['gif_url']) ?>" alt="GIF" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?>
                        <?php if ($canPost): ?><div class="fr-comment-actions">
                            <?php if ((int)$c['user_id'] === $uid): ?>
                                <form method="post" action="<?= $h($ret) ?>" class="fr-inline" data-confirm="Delete your comment?"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_comment"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="return" value="<?= $h($ret) ?>">
                                    <button class="fr-link danger" type="submit">Delete</button></form>
                            <?php else: ?>
                                <button type="button" class="fr-link fr-reply" data-name="<?= $h(forum_author($c['author'])) ?>">Reply</button>
                                <form method="post" action="<?= $h($ret) ?>" class="fr-inline fr-report"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="report"><input type="hidden" name="type" value="comment"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                    <input type="hidden" name="return" value="<?= $h($ret) ?>"><input type="hidden" name="reason" value="">
                                    <button class="fr-link" type="submit">Report</button></form>
                            <?php endif; ?>
                        </div><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?= $pager($page, $pages, fn($n) => $canonPath . ($n > 1 ? '?page=' . $n : '') . '#comments') ?>

        <?php if ($t['is_locked']): ?>
            <div class="fr-alert"><i class="fa-solid fa-lock"></i> This discussion is locked. New comments are turned off.</div>
        <?php elseif ($t['status'] !== 'published'): ?>
        <?php elseif ($canWrite): ?>
            <form method="post" action="<?= $h($canonPath) ?>#reply" class="fr-reply-form" id="reply" novalidate <?= $user ? '' : 'data-guest="1"' ?>><?= csrf_field() ?>
                <input type="hidden" name="action" value="comment"><input type="hidden" name="thread" value="<?= (int)$t['id'] ?>">
                <label for="frComment" class="fr-label">Add a comment</label>
                <div class="fr-editor">
                    <textarea id="frComment" name="body" rows="4" maxlength="<?= FORUM_COMMENT_MAX ?>" placeholder="Share your view… links are allowed"><?= $h($commentForm['body']) ?></textarea>
                    <div class="fr-gif-preview" <?= $commentForm['gif'] !== '' ? '' : 'hidden' ?>><img alt="Selected GIF"<?= ($g = forum_gif_url($commentForm['gif'])) ? ' src="' . $h($g) . '"' : '' ?>><button type="button" class="fr-gif-remove" aria-label="Remove GIF">×</button></div>
                    <input type="hidden" name="gif" value="<?= $h($commentForm['gif']) ?>">
                    <div class="fr-tools">
                        <button type="button" class="fr-tool" data-panel="emoji" aria-label="Add emoji"><i class="fa-regular fa-face-smile"></i></button>
                        <button type="button" class="fr-tool" data-panel="gif" aria-label="Add GIF"><span class="fr-gif-label">GIF</span></button>
                        <span class="grow"></span>
                        <button type="submit" class="fr-btn">Post comment</button>
                    </div>
                    <div class="fr-panel" data-for="emoji" hidden></div>
                    <div class="fr-panel" data-for="gif" data-search="<?= forum_setting('forum_giphy_key') !== '' ? '1' : '0' ?>" hidden></div>
                </div>
            </form>
        <?php elseif ($adminView): ?>
            <div class="fr-alert">You are viewing this account as an admin — commenting is turned off.</div>
        <?php else: ?>
            <?= $joinBox($canonPath, 'Join the discussion') ?>
        <?php endif; ?>
    </div>
    <?= $sidebar($t['cat_slug']) ?>
</div></main>

<?php elseif ($view === 'new'): ?>
<section class="mk-hero fr-hero"><div class="mk-wrap">
    <div class="mk-crumbs"><a href="/">Home</a> / <a href="/forum">Forum</a> / New discussion</div>
    <h1>Start a <span>discussion</span></h1>
    <p>Ask a question, share an idea or a market you are watching. Links are welcome — keep it useful for other readers.</p>
</div></section>
<main class="mk-page"><div class="mk-wrap fr-grid">
    <div class="fr-main">
        <?= $alerts() ?>
        <?php if ($canWrite): ?>
        <?php if (!$user): ?><div class="fr-alert"><i class="fa-solid fa-circle-info"></i> Write your post below — you can sign in or create a free account when you publish.</div><?php endif; ?>
        <form method="post" action="/forum/new" class="fr-new" novalidate <?= $user ? '' : 'data-guest="1"' ?>><?= csrf_field() ?>
            <input type="hidden" name="action" value="thread">
            <label class="fr-label" for="frCat">Category</label>
            <select id="frCat" name="category" required>
                <option value="">Choose a category…</option>
                <?php foreach ($cats as $c): ?><option value="<?= $h($c['slug']) ?>" <?= $form['category'] === $c['slug'] ? 'selected' : '' ?>><?= $h($c['name']) ?></option><?php endforeach; ?>
            </select>
            <label class="fr-label" for="frTitle">Title</label>
            <input id="frTitle" type="text" name="title" minlength="<?= FORUM_TITLE_MIN ?>" maxlength="<?= FORUM_TITLE_MAX ?>" required value="<?= $h($form['title']) ?>" placeholder="e.g. Is Kalshi or Polymarket better for election markets?">
            <label class="fr-label" for="frBody">Your post</label>
            <div class="fr-editor">
                <textarea id="frBody" name="body" rows="10" minlength="<?= FORUM_BODY_MIN ?>" maxlength="<?= FORUM_BODY_MAX ?>" required placeholder="Write your post. Paste links to markets, news or sources — they become clickable."><?= $h($form['body']) ?></textarea>
                <div class="fr-tools">
                    <button type="button" class="fr-tool" data-panel="emoji" aria-label="Add emoji"><i class="fa-regular fa-face-smile"></i></button>
                    <span class="fr-hint">Links allowed (up to <?= FORUM_MAX_LINKS ?>). No HTML.</span>
                    <span class="grow"></span>
                    <button type="submit" class="fr-btn">Publish discussion</button>
                </div>
                <div class="fr-panel" data-for="emoji" hidden></div>
            </div>
        </form>
        <?php elseif ($adminView): ?>
            <div class="fr-alert">You are viewing this account as an admin — posting is turned off.</div>
        <?php else: ?>
            <?= $joinBox('/forum/new' . ($form['category'] !== '' ? '?c=' . rawurlencode($form['category']) : ''), 'Create a free account to post') ?>
        <?php endif; ?>
    </div>
    <?= $sidebar($form['category'] ?: null) ?>
</div></main>

<?php else: /* home + category */ ?>
<section class="mk-hero fr-hero"><div class="mk-wrap">
    <div class="mk-crumbs"><a href="/">Home</a> / <?= $cat ? '<a href="/forum">Forum</a> / ' . $h($cat['name']) : 'Forum' ?></div>
    <?php if ($cat): ?>
        <h1><i class="fa-solid <?= $h($cat['icon'] ?: 'fa-comments') ?> fr-h1-ic"></i> <?= $h($cat['name']) ?></h1>
        <p><?= $h($cat['description'] ?? '') ?></p>
    <?php elseif ($view === 'cat'): ?>
        <h1>Category <span>not found</span></h1>
    <?php else: ?>
        <h1>SPH Forum <span>— talk prediction markets</span></h1>
        <p>Ask questions, share market ideas and compare notes on Kalshi, Polymarket, elections, sports and crypto with other traders.</p>
    <?php endif; ?>
</div></section>
<main class="mk-page"><div class="mk-wrap fr-grid">
    <div class="fr-main">
        <?= $alerts() ?>
        <?php if (!$cat && $view === 'home' && $page === 1 && $search === ''): ?>
        <div class="fr-cat-grid">
            <?php foreach ($cats as $c): ?>
                <a class="fr-cat-card" href="<?= $h(forum_category_url($c)) ?>">
                    <i class="fa-solid <?= $h($c['icon'] ?: 'fa-comments') ?>"></i>
                    <strong><?= $h($c['name']) ?></strong>
                    <span><?= (int)$c['threads'] ?> discussions<?= $c['last_activity'] ? ' · ' . $h(forum_ago($c['last_activity'])) : '' ?></span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="fr-list-head">
            <h2 class="fr-h2"><?= $search !== '' ? 'Results for “' . $h($search) . '”' : ($cat ? 'Discussions' : 'Latest discussions') ?></h2>
            <div class="fr-sort">
                <?php foreach (['latest' => 'Active', 'new' => 'New', 'top' => 'Top'] as $k => $label): ?>
                    <a href="<?= $h($listUrl(1, $k)) ?>" class="<?= $sort === $k ? 'on' : '' ?>" rel="nofollow"><?= $label ?></a>
                <?php endforeach; ?>
            </div>
            <form class="fr-search" method="get" action="<?= $h($base) ?>" role="search"><i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" name="q" value="<?= $h($search) ?>" placeholder="Search the forum…" aria-label="Search the forum"></form>
        </div>
        <div class="fr-list">
            <?php if (!$threads): ?>
                <div class="fr-empty-box"><i class="fa-regular fa-comments"></i><p><?= $search !== '' ? 'No discussions match your search.' : 'No discussions here yet. Start the first one!' ?></p>
                    <a class="fr-btn" href="/forum/new<?= $cat ? '?c=' . $h(rawurlencode($cat['slug'])) : '' ?>">Start a discussion</a></div>
            <?php endif; ?>
            <?php foreach ($threads as $t) echo $threadItem($t); ?>
        </div>
        <?= $pager($page, $pages, fn($n) => $listUrl($n)) ?>
    </div>
    <?= $sidebar($cat['slug'] ?? null) ?>
</div></main>
<?php endif; ?>
<?php if ($jsonLd): ?><script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif; ?>
<?php require __DIR__ . '/includes/layout-bottom.php';
