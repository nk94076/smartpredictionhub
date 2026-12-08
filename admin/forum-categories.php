<?php
/** Admin → Forum → categories and forum settings (approval, GIPHY key). */
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../app/forum.php';
require_perm('forum.manage');
$back = 'forum-categories.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf($back);
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'settings') {
        $approve = !empty($_POST['require_approval']) ? '1' : '0';
        $key = trim((string)($_POST['giphy_key'] ?? ''));
        if ($key !== '' && !preg_match('/^[A-Za-z0-9]{16,64}$/', $key)) { flash('error', 'That does not look like a GIPHY API key.'); redirect($back); }
        foreach (['forum_require_approval' => $approve] + (isset($_POST['clear_key']) ? ['forum_giphy_key' => ''] : ($key !== '' ? ['forum_giphy_key' => $key] : [])) as $k => $v) {
            q('INSERT INTO cms_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
        }
        audit('forum.settings', 'settings', null, 'approval ' . ($approve === '1' ? 'on' : 'off') . (isset($_POST['clear_key']) ? ', GIPHY key removed' : ($key !== '' ? ', GIPHY key saved' : '')));
        flash('success', 'Forum settings saved.');
        redirect($back);
    }

    $name = mb_substr(trim(strip_tags((string)($_POST['name'] ?? ''))), 0, 80);
    $slug = forum_slugify(trim((string)($_POST['slug'] ?? '')) ?: $name);
    $desc = mb_substr(trim(strip_tags((string)($_POST['description'] ?? ''))), 0, 255);
    $iconCls = preg_match('/^fa-[a-z0-9-]{1,36}$/', (string)($_POST['icon'] ?? '')) ? $_POST['icon'] : 'fa-comments';
    $sort = (int)($_POST['sort_order'] ?? 0);
    $active = !empty($_POST['is_active']) ? 1 : 0;
    if (in_array($action, ['add', 'update'], true)) {
        if ($name === '') { flash('error', 'Name is required.'); redirect($back); }
        if (q('SELECT id FROM forum_categories WHERE slug = ? AND id <> ?', [$slug, $id])->fetchColumn()) {
            flash('error', "The URL “$slug” is already used by another category."); redirect($back);
        }
    }
    if ($action === 'add') {
        q('INSERT INTO forum_categories (slug, name, description, icon, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)', [$slug, $name, $desc ?: null, $iconCls, $sort]);
        audit('forum.category_create', 'forum_category', db()->lastInsertId(), $name);
        flash('success', "Category “$name” added.");
    } elseif ($action === 'update') {
        q('UPDATE forum_categories SET name = ?, slug = ?, description = ?, icon = ?, sort_order = ?, is_active = ? WHERE id = ?', [$name, $slug, $desc ?: null, $iconCls, $sort, $active, $id]);
        audit('forum.category_update', 'forum_category', $id, $name);
        flash('success', "Category “$name” saved.");
    } elseif ($action === 'delete') {
        $n = (int)q('SELECT COUNT(*) FROM forum_threads WHERE category_id = ?', [$id])->fetchColumn();
        if ($n) { flash('error', "This category still has $n discussions. Move them first (Forum → Move), or switch the category off instead."); redirect($back); }
        q('DELETE FROM forum_categories WHERE id = ?', [$id]);
        audit('forum.category_delete', 'forum_category', $id);
        flash('success', 'Category deleted.');
    }
    redirect($back);
}

$cats = q('SELECT c.*, (SELECT COUNT(*) FROM forum_threads t WHERE t.category_id = c.id) AS n FROM forum_categories c ORDER BY c.sort_order, c.name')->fetchAll();
$hasKey = forum_setting('forum_giphy_key') !== '';
layout_start('Forum categories', 'forum', '<a href="forum.php">Forum</a> / Categories & settings',
    '<a class="btn btn-light" href="/forum" target="_blank" rel="noopener">' . icon('globe', 16) . 'View forum</a>');
?>
<div class="card mb">
    <div class="card-head"><h2>Categories</h2><span class="muted small">Icons: any Font Awesome name, e.g. fa-futbol, fa-bitcoin-sign</span></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>URL</th><th>Description</th><th>Icon</th><th>Order</th><th>On</th><th class="text-right">Discussions</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($cats as $c): $fid = 'fc' . (int)$c['id']; ?>
            <tr>
                <td><form id="<?= $fid ?>" method="post" class="form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="update"></form>
                    <input form="<?= $fid ?>" class="input" type="text" name="name" value="<?= e($c['name']) ?>" maxlength="80" required style="min-width:170px"></td>
                <td><input form="<?= $fid ?>" class="input mono" type="text" name="slug" value="<?= e($c['slug']) ?>" maxlength="60" style="min-width:110px"></td>
                <td><input form="<?= $fid ?>" class="input" type="text" name="description" value="<?= e((string)$c['description']) ?>" maxlength="255" style="min-width:220px"></td>
                <td style="width:140px"><input form="<?= $fid ?>" class="input mono" type="text" name="icon" value="<?= e((string)$c['icon']) ?>" maxlength="40"></td>
                <td style="width:90px"><input form="<?= $fid ?>" class="input" type="number" style="min-width:70px" name="sort_order" value="<?= (int)$c['sort_order'] ?>"></td>
                <td><label class="switch"><input form="<?= $fid ?>" type="checkbox" name="is_active" value="1" <?= $c['is_active'] ? 'checked' : '' ?>></label></td>
                <td class="text-right"><?= (int)$c['n'] ?></td>
                <td><div class="actions">
                    <button form="<?= $fid ?>" class="btn btn-light btn-sm"><?= icon('check', 14) ?>Save</button>
                    <a class="btn btn-light btn-icon" href="/forum/c/<?= e($c['slug']) ?>" target="_blank" rel="noopener" title="View"><?= icon('eye', 15) ?></a>
                    <form method="post" class="inline" data-confirm="Delete category “<?= e($c['name']) ?>”?"><?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="delete">
                        <button class="btn btn-danger btn-icon" title="Delete"><?= icon('trash', 15) ?></button></form>
                </div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$cats): ?><tr><td colspan="8" class="muted">No categories yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>

<div class="grid grid-2">
    <div class="card"><div class="card-head"><h2>Add a category</h2></div><div class="card-body">
        <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="add">
            <div class="form-row">
                <div class="field"><label class="lbl">Name</label><input type="text" name="name" maxlength="80" required placeholder="e.g. Weather Markets"></div>
                <div class="field"><label class="lbl">URL <span class="muted">(auto)</span></label><input type="text" name="slug" maxlength="60" class="mono" placeholder="weather"></div>
            </div>
            <div class="field"><label class="lbl">Description</label><input type="text" name="description" maxlength="255"></div>
            <div class="form-row">
                <div class="field"><label class="lbl">Icon</label><input type="text" name="icon" maxlength="40" class="mono" value="fa-comments"></div>
                <div class="field"><label class="lbl">Order</label><input type="number" name="sort_order" value="<?= count($cats) * 10 ?>"></div>
            </div>
            <button class="btn btn-primary"><?= icon('plus', 16) ?>Add category</button>
        </form>
    </div></div>

    <div class="card"><div class="card-head"><h2>Forum settings</h2></div><div class="card-body">
        <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
            <div class="field"><label class="switch"><input type="checkbox" name="require_approval" value="1" <?= forum_requires_approval() ? 'checked' : '' ?>> New discussions need approval</label>
                <p class="hint">When on, new discussions stay hidden until an admin approves them (Forum → Waiting for approval). Comments always go live.</p></div>
            <div class="field"><label class="lbl">GIPHY API key <span class="muted">(optional — turns on GIF search)</span></label>
                <input type="password" name="giphy_key" autocomplete="off" maxlength="64" placeholder="<?= $hasKey ? 'Saved — leave empty to keep it' : 'Paste your key from developers.giphy.com' ?>">
                <p class="hint">Without a key, members can still add GIFs by pasting a GIPHY or Tenor link. Get a free key at developers.giphy.com → Create an App → API.
                    The key stays on the server.</p>
                <?php if ($hasKey): ?><label class="switch" style="margin-top:8px"><input type="checkbox" name="clear_key" value="1"> Remove the saved key</label><?php endif; ?></div>
            <button class="btn btn-primary"><?= icon('check', 16) ?>Save settings</button>
        </form>
    </div></div>
</div>
<?php layout_end();
