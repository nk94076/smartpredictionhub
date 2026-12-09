<?php
/** Newsletter sign-ups from the "Stay informed" forms on the site (api/subscribe.php). */
require __DIR__ . '/includes/auth.php';
require_perm('subscribers.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('subscribers.php');
    $id = (int)($_POST['id'] ?? 0);
    $act = (string)($_POST['action'] ?? '');
    $row = $id ? q('SELECT email FROM newsletter_subscribers WHERE id = ?', [$id])->fetch() : null;
    if ($row && $act === 'delete') {
        q('DELETE FROM newsletter_subscribers WHERE id = ?', [$id]);
        audit('subscriber.delete', 'subscriber', $id, $row['email']);
        flash('success', 'Subscriber removed.');
    } elseif ($row && in_array($act, ['unsubscribe', 'activate'], true)) {
        q('UPDATE newsletter_subscribers SET status = ? WHERE id = ?', [$act === 'activate' ? 'active' : 'unsubscribed', $id]);
        audit('subscriber.' . $act, 'subscriber', $id, $row['email']);
        flash('success', $act === 'activate' ? 'Subscriber re-activated.' : 'Marked as unsubscribed.');
    }
    header('Location: subscribers.php?' . http_build_query(array_intersect_key($_GET, ['q' => 1, 'status' => 1, 'page' => 1])));
    exit;
}

$fq = trim((string)($_GET['q'] ?? ''));
$fs = in_array($_GET['status'] ?? '', ['active', 'unsubscribed'], true) ? $_GET['status'] : '';
$w = [];
$a = [];
if ($fq !== '') { $w[] = '(email LIKE ? OR source LIKE ? OR ip LIKE ?)'; array_push($a, "%$fq%", "%$fq%", "%$fq%"); }
if ($fs !== '') { $w[] = 'status = ?'; $a[] = $fs; }
$where = $w ? 'WHERE ' . implode(' AND ', $w) : '';

if (($_GET['export'] ?? '') === 'csv') {
    audit('subscriber.export', 'subscriber', null, $fq . ' ' . $fs);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subscribers-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'status', 'signed_up', 'page', 'country', 'ip']);
    foreach (q("SELECT email, status, created_at, source, country, ip FROM newsletter_subscribers $where ORDER BY created_at DESC", $a) as $r) {
        fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v, array_values($r)));
    }
    exit;
}

$total = (int)q("SELECT COUNT(*) FROM newsletter_subscribers $where", $a)->fetchColumn();
$pg = paginate($total, 50);
$rows = q("SELECT * FROM newsletter_subscribers $where ORDER BY created_at DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $a)->fetchAll();
$counts = q("SELECT status, COUNT(*) c FROM newsletter_subscribers GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$week = (int)q("SELECT COUNT(*) FROM newsletter_subscribers WHERE created_at > NOW() - INTERVAL 7 DAY")->fetchColumn();

$actions = '<a class="btn btn-light" href="subscribers.php?' . e(http_build_query(['q' => $fq, 'status' => $fs, 'export' => 'csv'])) . '">' . icon('download', 16) . 'Export CSV</a>';
layout_start('Subscribers', 'subscribers', number_format((int)($counts['active'] ?? 0)) . ' active · ' . $week . ' new this week', $actions);
?>
<div class="card">
    <form class="filters" method="get" action="subscribers.php">
        <div class="search"><?= icon('search', 16) ?><input type="text" name="q" value="<?= e($fq) ?>" placeholder="Search email, page or IP…"></div>
        <select name="status">
            <option value="">All (<?= (int)array_sum($counts) ?>)</option>
            <option value="active" <?= $fs === 'active' ? 'selected' : '' ?>>Active (<?= (int)($counts['active'] ?? 0) ?>)</option>
            <option value="unsubscribed" <?= $fs === 'unsubscribed' ? 'selected' : '' ?>>Unsubscribed (<?= (int)($counts['unsubscribed'] ?? 0) ?>)</option>
        </select>
        <button class="btn btn-primary" type="submit"><?= icon('filter', 15) ?>Filter</button>
        <?php if ($fq !== '' || $fs !== ''): ?><a class="btn btn-light" href="subscribers.php">Reset</a><?php endif; ?>
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Email</th><th>Status</th><th>Signed up</th><th>Page</th><th>Location</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="6" class="empty">No subscribers yet. Sign-ups from the “Stay informed” forms on the site appear here.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?= e($r['email']) ?></strong></td>
                    <td><span class="badge <?= $r['status'] === 'active' ? 'b-green' : 'b-gray' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                    <td class="nowrap"><?= e(fmt_dt($r['created_at'], 'd M Y')) ?><span class="sub"><?= e(fmt_dt($r['created_at'], 'h:i A')) ?></span></td>
                    <td><?php if ($r['source']): ?><a href="<?= e($r['source']) ?>" target="_blank" rel="noopener"><?= e($r['source']) ?></a><?php else: ?>—<?php endif; ?></td>
                    <td class="nowrap"><?= e($r['country'] ?: '—') ?><span class="sub mono"><?= e($r['ip'] ?? '') ?></span></td>
                    <td>
                        <div class="actions">
                            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <?php if ($r['status'] === 'active'): ?>
                                    <button class="btn btn-light btn-icon" name="action" value="unsubscribe" title="Mark as unsubscribed"><?= icon('ban', 16) ?></button>
                                <?php else: ?>
                                    <button class="btn btn-light btn-icon" name="action" value="activate" title="Re-activate"><?= icon('restore', 16) ?></button>
                                <?php endif; ?>
                            </form>
                            <form method="post" class="inline" data-confirm="Remove <?= e($r['email']) ?> permanently?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button class="btn btn-soft btn-icon" name="action" value="delete" title="Delete"><?= icon('trash', 16) ?></button>
                            </form>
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
