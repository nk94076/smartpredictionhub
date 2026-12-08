<?php
/** Admin → Forum: moderate discussions and comments (approve, hide, pin, lock, delete, reports). */
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../app/forum.php';
if (!can('forum.moderate')) {
    if (can('forum.manage')) redirect('forum-categories.php');
    require_perm('forum.moderate');
}

$tab = ($_GET['tab'] ?? '') === 'comments' ? 'comments' : 'threads';
$back = 'forum.php?' . http_build_query(array_intersect_key($_GET, array_flip(['tab', 'q', 'show', 'cat', 'page'])));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf($back);
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $msg = '';
    if (str_starts_with($action, 't_')) {
        $t = q('SELECT id, title FROM forum_threads WHERE id = ?', [$id])->fetch();
        if ($t) {
            switch ($action) {
                case 't_publish': q("UPDATE forum_threads SET status = 'published', report_count = 0, updated_at = NOW() WHERE id = ?", [$id]);
                    q("DELETE FROM forum_reports WHERE target_type = 'thread' AND target_id = ?", [$id]); $msg = 'Discussion is visible.'; break;
                case 't_hide': q("UPDATE forum_threads SET status = 'hidden', updated_at = NOW() WHERE id = ?", [$id]); $msg = 'Discussion hidden from the site.'; break;
                case 't_pin': q('UPDATE forum_threads SET is_pinned = 1 - is_pinned WHERE id = ?', [$id]); $msg = 'Pin changed.'; break;
                case 't_lock': q('UPDATE forum_threads SET is_locked = 1 - is_locked WHERE id = ?', [$id]); $msg = 'Lock changed.'; break;
                case 't_dismiss': q('UPDATE forum_threads SET report_count = 0 WHERE id = ?', [$id]);
                    q("DELETE FROM forum_reports WHERE target_type = 'thread' AND target_id = ?", [$id]); $msg = 'Reports dismissed.'; break;
                case 't_move':
                    $cid = (int)q('SELECT id FROM forum_categories WHERE id = ?', [(int)($_POST['category'] ?? 0)])->fetchColumn();
                    if ($cid) { q('UPDATE forum_threads SET category_id = ? WHERE id = ?', [$cid, $id]); $msg = 'Discussion moved.'; }
                    break;
                case 't_delete':
                    q("DELETE FROM forum_reports WHERE (target_type = 'thread' AND target_id = ?) OR (target_type = 'comment' AND target_id IN (SELECT id FROM forum_comments WHERE thread_id = ?))", [$id, $id]);
                    q('DELETE FROM forum_comments WHERE thread_id = ?', [$id]);
                    q('DELETE FROM forum_threads WHERE id = ?', [$id]);
                    $msg = 'Discussion and its comments deleted.'; break;
            }
            if ($msg) audit('forum.' . $action, 'forum_thread', $id, mb_strimwidth($t['title'], 0, 120, '…'));
        }
    } elseif (str_starts_with($action, 'c_')) {
        $c = q('SELECT id, thread_id, body FROM forum_comments WHERE id = ?', [$id])->fetch();
        if ($c) {
            switch ($action) {
                case 'c_publish': q("UPDATE forum_comments SET status = 'published', report_count = 0 WHERE id = ?", [$id]);
                    q("DELETE FROM forum_reports WHERE target_type = 'comment' AND target_id = ?", [$id]); $msg = 'Comment is visible.'; break;
                case 'c_hide': q("UPDATE forum_comments SET status = 'hidden' WHERE id = ?", [$id]); $msg = 'Comment hidden.'; break;
                case 'c_dismiss': q('UPDATE forum_comments SET report_count = 0 WHERE id = ?', [$id]);
                    q("DELETE FROM forum_reports WHERE target_type = 'comment' AND target_id = ?", [$id]); $msg = 'Reports dismissed.'; break;
                case 'c_delete': q("DELETE FROM forum_reports WHERE target_type = 'comment' AND target_id = ?", [$id]);
                    q('DELETE FROM forum_comments WHERE id = ?', [$id]); $msg = 'Comment deleted.'; break;
            }
            if ($msg) {
                forum_thread_touch((int)$c['thread_id']);
                audit('forum.' . $action, 'forum_comment', $id, mb_strimwidth((string)$c['body'], 0, 120, '…'));
            }
        }
    }
    if ($msg) flash('success', $msg);
    redirect($back);
}

$search = trim((string)($_GET['q'] ?? ''));
$show = (string)($_GET['show'] ?? '');
$catF = (int)($_GET['cat'] ?? 0);
$like = '%' . addcslashes($search, '%_\\') . '%';
$cats = q('SELECT id, name FROM forum_categories ORDER BY sort_order, name')->fetchAll();
$counts = q("SELECT (SELECT COUNT(*) FROM forum_threads WHERE status = 'pending') pending,
                    (SELECT COUNT(*) FROM forum_threads WHERE report_count > 0 AND status = 'published') rthreads,
                    (SELECT COUNT(*) FROM forum_comments WHERE report_count > 0 AND status = 'published') rcomments,
                    (SELECT COUNT(*) FROM forum_threads) threads, (SELECT COUNT(*) FROM forum_comments) comments")->fetch();

if ($tab === 'threads') {
    $w = ['1=1'];
    $p = [];
    if ($search !== '') { $w[] = '(t.title LIKE ? OR t.body LIKE ? OR u.email LIKE ? OR u.name LIKE ?)'; array_push($p, $like, $like, $like, $like); }
    if (in_array($show, ['published', 'pending', 'hidden'], true)) { $w[] = 't.status = ?'; $p[] = $show; }
    if ($show === 'reported') $w[] = 't.report_count > 0';
    if ($show === 'pinned') $w[] = 't.is_pinned = 1';
    if ($show === 'locked') $w[] = 't.is_locked = 1';
    if ($catF) { $w[] = 't.category_id = ?'; $p[] = $catF; }
    $where = implode(' AND ', $w);
    $pg = paginate((int)q("SELECT COUNT(*) FROM forum_threads t JOIN users u ON u.id = t.user_id WHERE $where", $p)->fetchColumn(), 30);
    $rows = q("SELECT t.*, u.name, u.email, c.name AS cat_name,
                      (SELECT GROUP_CONCAT(r.reason SEPARATOR ' | ') FROM forum_reports r WHERE r.target_type = 'thread' AND r.target_id = t.id) AS reasons
               FROM forum_threads t JOIN users u ON u.id = t.user_id JOIN forum_categories c ON c.id = t.category_id
               WHERE $where ORDER BY (t.status = 'pending') DESC, t.report_count DESC, t.created_at DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p)->fetchAll();
} else {
    $w = ['1=1'];
    $p = [];
    if ($search !== '') { $w[] = '(m.body LIKE ? OR u.email LIKE ? OR u.name LIKE ? OR t.title LIKE ?)'; array_push($p, $like, $like, $like, $like); }
    if (in_array($show, ['published', 'hidden'], true)) { $w[] = 'm.status = ?'; $p[] = $show; }
    if ($show === 'reported') $w[] = 'm.report_count > 0';
    if ($show === 'gif') $w[] = 'm.gif_url IS NOT NULL';
    $where = implode(' AND ', $w);
    $pg = paginate((int)q("SELECT COUNT(*) FROM forum_comments m JOIN users u ON u.id = m.user_id JOIN forum_threads t ON t.id = m.thread_id WHERE $where", $p)->fetchColumn(), 40);
    $rows = q("SELECT m.*, u.name, u.email, t.title, t.slug, t.id AS tid,
                      (SELECT GROUP_CONCAT(r.reason SEPARATOR ' | ') FROM forum_reports r WHERE r.target_type = 'comment' AND r.target_id = m.id) AS reasons
               FROM forum_comments m JOIN users u ON u.id = m.user_id JOIN forum_threads t ON t.id = m.thread_id
               WHERE $where ORDER BY m.report_count DESC, m.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p)->fetchAll();
}

$btn = function (string $action, int $id, string $icon, string $title, string $confirm = '', string $cls = 'btn-light') {
    return '<form method="post" class="inline"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="btn ' . $cls . ' btn-icon" title="' . e($title) . '">' . icon($icon, 15) . '</button></form>';
};
$statusBadge = fn(string $s) => '<span class="badge ' . ['published' => 'b-green', 'pending' => 'b-amber', 'hidden' => 'b-red'][$s] . '">' . e(forum_status_label($s)) . '</span>';

layout_start('Forum', 'forum', 'Discussions and comments from members — approve, hide, pin, lock or delete',
    '<a class="btn btn-light" href="/forum" target="_blank" rel="noopener">' . icon('globe', 16) . 'View forum</a>'
    . (can('forum.manage') ? ' <a class="btn btn-light" href="forum-categories.php">' . icon('settings', 16) . 'Categories & settings</a>' : ''));
?>
<div class="stats-grid mb" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px">
    <a class="card" href="forum.php?show=pending" style="padding:16px"><span class="muted small">Waiting for approval</span><br><strong style="font-size:22px"><?= (int)$counts['pending'] ?></strong></a>
    <a class="card" href="forum.php?show=reported" style="padding:16px"><span class="muted small">Reported discussions</span><br><strong style="font-size:22px"><?= (int)$counts['rthreads'] ?></strong></a>
    <a class="card" href="forum.php?tab=comments&amp;show=reported" style="padding:16px"><span class="muted small">Reported comments</span><br><strong style="font-size:22px"><?= (int)$counts['rcomments'] ?></strong></a>
    <div class="card" style="padding:16px"><span class="muted small">Total</span><br><strong style="font-size:22px"><?= number_format((int)$counts['threads']) ?></strong> <span class="muted small">discussions · <?= number_format((int)$counts['comments']) ?> comments</span></div>
</div>

<div class="card">
    <div style="display:flex;gap:8px;padding:14px 16px 0">
        <a class="btn btn-sm <?= $tab === 'threads' ? 'btn-primary' : 'btn-light' ?>" href="forum.php"><?= icon('message', 14) ?>Discussions</a>
        <a class="btn btn-sm <?= $tab === 'comments' ? 'btn-primary' : 'btn-light' ?>" href="forum.php?tab=comments"><?= icon('list', 14) ?>Comments</a>
    </div>
    <form class="filters" method="get">
        <?php if ($tab === 'comments'): ?><input type="hidden" name="tab" value="comments"><?php endif; ?>
        <div class="search"><?= icon('search', 16) ?><input type="text" name="q" value="<?= e($search) ?>" placeholder="Search text, member name or email…"></div>
        <select name="show"><option value="">All</option>
            <?php foreach (($tab === 'threads'
                ? ['pending' => 'Waiting for approval', 'reported' => 'Reported', 'published' => 'Published', 'hidden' => 'Hidden', 'pinned' => 'Pinned', 'locked' => 'Locked']
                : ['reported' => 'Reported', 'published' => 'Published', 'hidden' => 'Hidden', 'gif' => 'With GIF']) as $k => $v): ?>
                <option value="<?= $k ?>" <?= $show === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
        <?php if ($tab === 'threads'): ?>
        <select name="cat"><option value="0">All categories</option>
            <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $catF === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <button class="btn btn-light">Filter</button>
    </form>
    <div class="table-wrap"><table>
    <?php if ($tab === 'threads'): ?>
        <thead><tr><th>Discussion</th><th>Member</th><th>Status</th><th class="text-right">Comments</th><th>Started</th><th></th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="6" class="muted">No discussions match.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td style="max-width:420px"><a href="<?= e(forum_thread_url($r)) ?>" target="_blank" rel="noopener"><strong><?= e($r['title']) ?></strong></a>
                    <?= $r['is_pinned'] ? ' <span class="badge b-amber">Pinned</span>' : '' ?><?= $r['is_locked'] ? ' <span class="badge b-gray">Locked</span>' : '' ?>
                    <span class="sub"><?= e($r['cat_name']) ?> · <?= e(mb_strimwidth(forum_excerpt($r['body'], 200), 0, 140, '…')) ?></span>
                    <?php if ($r['report_count'] > 0): ?><span class="sub text-red">⚑ <?= (int)$r['report_count'] ?> report(s)<?= $r['reasons'] ? ': ' . e(mb_strimwidth($r['reasons'], 0, 160, '…')) : '' ?></span><?php endif; ?>
                    <form method="post" class="inline" style="display:flex;gap:6px;margin-top:6px"><?= csrf_field() ?><input type="hidden" name="action" value="t_move"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <select name="category" style="width:auto;padding:4px 8px;font-size:12px;border:1px solid #E2E8F0;border-radius:8px;background:#fff"><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === (int)$r['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
                        <button class="btn btn-light btn-sm" style="padding:3px 8px;font-size:12px">Move</button></form></td>
                <td class="small"><?php if (can('users.view')): ?><a href="user-view.php?id=<?= (int)$r['user_id'] ?>"><?= e($r['name']) ?></a><?php else: ?><?= e($r['name']) ?><?php endif; ?><br><span class="muted"><?= e($r['email']) ?></span></td>
                <td><?= $statusBadge($r['status']) ?></td>
                <td class="text-right"><?= (int)$r['comment_count'] ?></td>
                <td class="small nowrap"><?= e(fmt_dt($r['created_at'])) ?><br><span class="muted mono"><?= e($r['ip'] ?? '') ?></span></td>
                <td><div class="actions">
                    <?= $r['status'] !== 'published' ? $btn('t_publish', (int)$r['id'], 'check', 'Approve / show') : $btn('t_hide', (int)$r['id'], 'eye-off', 'Hide from the site') ?>
                    <?= $btn('t_pin', (int)$r['id'], 'pin', $r['is_pinned'] ? 'Unpin' : 'Pin to the top of its category') ?>
                    <?= $btn('t_lock', (int)$r['id'], $r['is_locked'] ? 'unlock' : 'lock', $r['is_locked'] ? 'Unlock comments' : 'Lock (no new comments)') ?>
                    <?= $r['report_count'] > 0 ? $btn('t_dismiss', (int)$r['id'], 'x', 'Dismiss reports') : '' ?>
                    <?= $btn('t_delete', (int)$r['id'], 'trash', 'Delete', 'Delete this discussion and all its comments permanently?', 'btn-light') ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    <?php else: ?>
        <thead><tr><th>Comment</th><th>Discussion</th><th>Member</th><th>Status</th><th>Posted</th><th></th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="6" class="muted">No comments match.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td style="max-width:380px"><?= e(mb_strimwidth($r['body'], 0, 220, '…')) ?: '<span class="muted">(GIF only)</span>' ?>
                    <?php if ($r['gif_url']): ?><br><img src="<?= e($r['gif_url']) ?>" alt="GIF" style="max-height:70px;border-radius:6px;margin-top:6px" referrerpolicy="no-referrer" loading="lazy"><?php endif; ?>
                    <?php if ($r['report_count'] > 0): ?><span class="sub text-red">⚑ <?= (int)$r['report_count'] ?> report(s)<?= $r['reasons'] ? ': ' . e(mb_strimwidth($r['reasons'], 0, 160, '…')) : '' ?></span><?php endif; ?></td>
                <td class="small" style="max-width:220px"><a href="<?= e(forum_thread_url(['id' => $r['tid'], 'slug' => $r['slug']])) ?>#c<?= (int)$r['id'] ?>" target="_blank" rel="noopener"><?= e(mb_strimwidth($r['title'], 0, 80, '…')) ?></a></td>
                <td class="small"><?php if (can('users.view')): ?><a href="user-view.php?id=<?= (int)$r['user_id'] ?>"><?= e($r['name']) ?></a><?php else: ?><?= e($r['name']) ?><?php endif; ?><br><span class="muted"><?= e($r['email']) ?></span></td>
                <td><?= $statusBadge($r['status']) ?></td>
                <td class="small nowrap"><?= e(fmt_dt($r['created_at'])) ?><br><span class="muted mono"><?= e($r['ip'] ?? '') ?></span></td>
                <td><div class="actions">
                    <?= $r['status'] !== 'published' ? $btn('c_publish', (int)$r['id'], 'check', 'Show again') : $btn('c_hide', (int)$r['id'], 'eye-off', 'Hide from the site') ?>
                    <?= $r['report_count'] > 0 ? $btn('c_dismiss', (int)$r['id'], 'x', 'Dismiss reports') : '' ?>
                    <?= $btn('c_delete', (int)$r['id'], 'trash', 'Delete', 'Delete this comment permanently?') ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    <?php endif; ?>
    </table></div>
    <?= render_pagination($pg) ?>
</div>
<?php layout_end();
