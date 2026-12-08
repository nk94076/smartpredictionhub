<?php
require __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/../app/accounts.php';
send_user_headers();
user_session_start();
capture_first_touch();

if (current_user()) { redirect(user_next_url('account.php')); }

$message = '';
$msgType = 'error';
$email = '';
$remember = true;
if (isset($_GET['logout'])) { $message = 'You have been signed out.'; $msgType = 'success'; }
if (isset($_GET['registered'])) { $message = 'Your account is ready. Please sign in.'; $msgType = 'success'; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = client_ip();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');
    $remember = !empty($_POST['remember']);
    $msgType = 'error';

    if (!csrf_check()) {
        $message = 'Your session expired. Please refresh the page and try again.';
    } else {
        [$okLogin, $message] = user_password_login($email, $pass, $remember);
        if ($okLogin) redirect(user_next_url('account.php'));
    }
}

auth_page_start('Sign In', 'Sign in to your Smart Prediction Hub account.', ['label' => 'Register', 'href' => 'register.php']);
?>
<section class="auth-section">
    <div class="auth-wrap">
        <div class="auth-panel">
            <span class="auth-kicker"><i class="fa-solid fa-chart-line"></i> SMART PREDICTION HUB</span>
            <h1>Welcome back to your market workspace.</h1>
            <p>Sign in to keep your platform research, saved reading and market tools together in one place.</p>
            <div class="auth-benefits">
                <div class="auth-benefit"><i class="fa-solid fa-bookmark"></i><span>Save platform reviews and guides for later.</span></div>
                <div class="auth-benefit"><i class="fa-solid fa-scale-balanced"></i><span>Keep track of platforms you want to compare.</span></div>
                <div class="auth-benefit"><i class="fa-solid fa-bell"></i><span>Get useful updates without losing your place.</span></div>
            </div>
            <div class="auth-mini-card"><small>SMARTER RESEARCH</small><strong>One account. Your saved prediction-market research.</strong></div>
        </div>

        <div class="auth-form-card">
            <div class="auth-form-head">
                <div>
                    <h2>Sign in</h2>
                    <p>Enter your account details to continue.</p>
                </div>
                <a class="auth-switch" href="register.php<?= user_next_url('') !== '' ? '?next=' . e(rawurlencode(user_next_url(''))) : '' ?>">Create account →</a>
            </div>

            <?= auth_message($message, $msgType) ?>

            <form id="loginForm" method="post" action="login.php" novalidate>
                <?= csrf_field() ?><?= user_next_field() ?>
                <div class="form-group">
                    <label for="loginEmail">Email address</label>
                    <div class="input-wrap"><i class="fa-regular fa-envelope"></i>
                        <input id="loginEmail" name="email" type="email" placeholder="you@example.com" autocomplete="email" maxlength="190" required value="<?= e($email) ?>" <?= $email === '' ? 'autofocus' : '' ?>>
                    </div>
                </div>
                <div class="form-group">
                    <label for="loginPassword"><span>Password</span><a href="forgot.php">Forgot password?</a></label>
                    <div class="input-wrap"><i class="fa-solid fa-lock"></i>
                        <input id="loginPassword" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" maxlength="256" required <?= $email !== '' ? 'autofocus' : '' ?>>
                        <button type="button" class="password-toggle" data-target="loginPassword" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                    </div>
                </div>
                <label class="check-row" style="margin:2px 0 20px"><input type="checkbox" name="remember" value="1" <?= $remember ? 'checked' : '' ?>><span>Keep me signed in on this device.</span></label>
                <button class="auth-submit" type="submit">Sign in <i class="fa-solid fa-arrow-right"></i></button>
            </form>

            <?php if (acc_google_enabled()): ?>
            <div class="auth-divider"><span>OR CONTINUE WITH</span></div>
            <div class="social-auth">
                <a href="google.php?next=<?= e(rawurlencode(user_next_url('/user/account.php'))) ?>"><i class="fa-brands fa-google"></i> Continue with Google</a>
            </div>
            <?php endif; ?>
            <div class="form-note">Don’t have an account? <a href="register.php<?= user_next_url('') !== '' ? '?next=' . e(rawurlencode(user_next_url(''))) : '' ?>">Create one here</a>.</div>
        </div>
    </div>
</section>
<?php auth_page_end();
