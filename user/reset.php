<?php
/** Choose a new password from the emailed link. */
require __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/../app/accounts.php';
send_user_headers();
user_session_start();

$uid = (int)($_GET['u'] ?? $_POST['u'] ?? 0);
$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$u = preg_match('/^[a-f0-9]{48}$/', $token) ? q("SELECT id, reset_token_hash, reset_sent_at FROM users WHERE id = ? AND status = 'active'", [$uid])->fetch() : null;
$valid = $u && $u['reset_token_hash'] && hash_equals($u['reset_token_hash'], hash('sha256', $token)) && strtotime((string)$u['reset_sent_at']) > time() - 3600;
$message = '';
if ($valid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password_confirm'] ?? '');
    if (!csrf_check()) $message = 'Your session expired. Please try again.';
    elseif (strlen($p1) < 8 || strlen($p1) > 256) $message = 'Password must be at least 8 characters.';
    elseif ($p1 !== $p2) $message = 'Passwords do not match.';
    else {
        q('UPDATE users SET password_hash = ?, has_password = 1, reset_token_hash = NULL, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?', [password_hash($p1, PASSWORD_DEFAULT), $uid]);
        // sign out everywhere, then sign in here
        q("UPDATE user_sessions SET logout_at = NOW(), logout_type = 'forced' WHERE user_id = ? AND logout_at IS NULL", [$uid]);
        session_regenerate_id(true);
        start_user_session($uid);
        redirect('account.php?pwreset=1');
    }
}
auth_page_start('New password', 'Choose a new password.', ['label' => 'Sign in', 'href' => 'login.php']);
?>
<section class="auth-section"><div class="auth-wrap" style="grid-template-columns:1fr;max-width:560px">
    <div class="auth-form-card">
        <div class="auth-form-head"><div><h2>Choose a new password</h2><p><?= $valid ? 'At least 8 characters.' : 'This reset link is wrong or has expired.' ?></p></div></div>
        <?php if (!$valid): ?>
            <?= auth_message('Reset links work for 1 hour. Please ask for a new one.') ?>
            <a class="auth-submit" href="forgot.php" style="text-decoration:none">Send a new link <i class="fa-solid fa-arrow-right"></i></a>
        <?php else: ?>
            <?= auth_message($message) ?>
            <form method="post" action="reset.php" novalidate><?= csrf_field() ?>
                <input type="hidden" name="u" value="<?= (int)$uid ?>"><input type="hidden" name="t" value="<?= e($token) ?>">
                <div class="form-group"><label for="rp1">New password</label><div class="input-wrap"><i class="fa-solid fa-lock"></i><input id="rp1" name="password" type="password" minlength="8" required autocomplete="new-password"></div></div>
                <div class="form-group"><label for="rp2">Repeat password</label><div class="input-wrap"><i class="fa-solid fa-shield-halved"></i><input id="rp2" name="password_confirm" type="password" minlength="8" required autocomplete="new-password"></div></div>
                <button class="auth-submit" type="submit">Save password <i class="fa-solid fa-arrow-right"></i></button>
            </form>
        <?php endif; ?>
    </div>
</div></section>
<?php auth_page_end();
