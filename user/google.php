<?php
/** Start "Continue with Google": remember where to come back to, then go to Google's consent screen. */
require __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/../app/accounts.php';
user_session_start();
$next = user_next_url('/user/account.php');
if (current_user()) redirect($next);
if (!acc_google_enabled()) redirect('login.php?next=' . rawurlencode($next));
header('Location: ' . acc_google_auth_url($next), true, 302);
exit;
