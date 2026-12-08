<?php
/** Google sends the user back here (Authorized redirect URI in Google Cloud: https://<site>/user/google-callback.php). */
require __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/../app/accounts.php';
send_user_headers();
user_session_start();

$error = '';
if (isset($_GET['error'])) {
    $error = 'Google sign-in was cancelled.';
    $next = $_SESSION['google_oauth']['next'] ?? '/user/account.php';
    unset($_SESSION['google_oauth']);
} elseif (!acc_google_enabled() || !isset($_GET['code'], $_GET['state'])) {
    $error = 'Google sign-in is not available.';
    $next = '/user/account.php';
} else {
    [$uid, $next, $error] = acc_google_finish((string)$_GET['code'], (string)$_GET['state']);
    if ($uid) {
        session_regenerate_id(true);
        start_user_session($uid);
        // only same-site paths
        if (!preg_match('~^/(?!/)[^\s\\\\]*$~', $next)) $next = '/user/account.php';
        redirect($next);
    }
}
auth_page_start('Google sign-in', 'Google sign-in', ['label' => 'Sign in', 'href' => 'login.php']);
?>
<section class="auth-section"><div class="auth-wrap" style="grid-template-columns:1fr;max-width:560px">
    <div class="auth-form-card">
        <div class="auth-form-head"><div><h2>Google sign-in</h2><p>Something went wrong.</p></div></div>
        <?= auth_message($error) ?>
        <a class="auth-submit" href="login.php?next=<?= e(rawurlencode($next)) ?>" style="text-decoration:none">Back to sign in <i class="fa-solid fa-arrow-right"></i></a>
    </div>
</div></section>
<?php auth_page_end();
