<?php
/** Link from the "Confirm your email" message. */
require __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/../app/accounts.php';
send_user_headers();
user_session_start();

$uid = acc_verify_token((int)($_GET['u'] ?? 0), (string)($_GET['t'] ?? ''));
$me = current_user();
if ($uid && $me && (int)$me['id'] === $uid) redirect('account.php?verified=1');
auth_page_start('Confirm email', 'Confirm your email address.', $me ? ['label' => 'My account', 'href' => 'account.php'] : ['label' => 'Sign in', 'href' => 'login.php']);
?>
<section class="auth-section"><div class="auth-wrap" style="grid-template-columns:1fr;max-width:560px">
    <div class="auth-form-card">
        <div class="auth-form-head"><div><h2><?= $uid ? 'Email confirmed' : 'Link not valid' ?></h2>
            <p><?= $uid ? 'Thanks — your email address is verified.' : 'This confirmation link is wrong or has expired (links last 7 days).' ?></p></div></div>
        <?= $uid ? auth_message('Your account now shows as verified on reviews and in the forum.', 'success')
                 : auth_message('Sign in and use “Send the link again” on your dashboard to get a new link.') ?>
        <a class="auth-submit" href="<?= $me ? 'account.php' : 'login.php?next=' . e(rawurlencode('/user/account.php')) ?>" style="text-decoration:none"><?= $me ? 'Go to my dashboard' : 'Sign in' ?> <i class="fa-solid fa-arrow-right"></i></a>
    </div>
</div></section>
<?php auth_page_end();
