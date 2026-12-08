<?php
/** Forgot password: email a reset link (valid 1 hour). Always shows the same answer, so emails cannot be guessed. */
require __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/../app/accounts.php';
send_user_headers();
user_session_start();
if (current_user()) redirect('account.php?tab=security');

$message = '';
$type = 'error';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!csrf_check()) {
        $message = 'Your session expired. Please try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
    } elseif (user_login_rate_limited(client_ip())) {
        $message = 'Too many attempts. Please try again in 15 minutes.';
    } else {
        log_user_attempt(client_ip(), $email, false); // counts toward the rate limit
        $u = q("SELECT id, name, reset_sent_at FROM users WHERE email = ? AND status = 'active'", [$email])->fetch();
        if ($u && (!$u['reset_sent_at'] || strtotime($u['reset_sent_at']) < time() - 60)) {
            $token = bin2hex(random_bytes(24));
            q('UPDATE users SET reset_token_hash = ?, reset_sent_at = NOW() WHERE id = ?', [hash('sha256', $token), $u['id']]);
            $url = SPH_SITE_URL . '/user/reset.php?u=' . $u['id'] . '&t=' . $token;
            sph_mail($email, 'Reset your ' . SITE_NAME . ' password', sph_mail_layout('Reset your password',
                '<p>Hi ' . htmlspecialchars(explode(' ', $u['name'])[0], ENT_QUOTES) . ',</p><p>Someone asked to reset the password for your account. If it was you, choose a new password below. The link works for 1 hour.</p><p>If it was not you, you can ignore this email.</p>',
                $url, 'Choose a new password'));
        }
        $type = 'success';
        $message = 'If an account exists for ' . $email . ', we have sent a link to reset the password. Check your inbox (and spam folder).';
    }
}
auth_page_start('Forgot password', 'Reset your password.', ['label' => 'Sign in', 'href' => 'login.php']);
?>
<section class="auth-section"><div class="auth-wrap" style="grid-template-columns:1fr;max-width:560px">
    <div class="auth-form-card">
        <div class="auth-form-head"><div><h2>Forgot your password?</h2><p>Enter your email and we will send you a reset link.</p></div></div>
        <?= auth_message($message, $type) ?>
        <form method="post" action="forgot.php" novalidate><?= csrf_field() ?>
            <div class="form-group"><label for="fEmail">Email address</label>
                <div class="input-wrap"><i class="fa-regular fa-envelope"></i><input id="fEmail" name="email" type="email" required autocomplete="email" value="<?= e($email) ?>" placeholder="you@example.com"></div></div>
            <button class="auth-submit" type="submit">Send reset link <i class="fa-solid fa-arrow-right"></i></button>
        </form>
        <div class="form-note">Remembered it? <a href="login.php">Sign in</a>.</div>
    </div>
</div></section>
<?php auth_page_end();
