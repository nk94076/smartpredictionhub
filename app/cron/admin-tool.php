<?php
/**
 * Command-line helper for the server (never reachable from the web: app/ is blocked by nginx and this exits outside CLI).
 *
 *   php app/cron/admin-tool.php admins                       list admin accounts
 *   php app/cron/admin-tool.php unblock <ip|all>             remove admin-login IP blocks
 *   php app/cron/admin-tool.php trust-ip <ip>                never block this IP
 *   php app/cron/admin-tool.php trust-email <email>          never block this email
 *   php app/cron/admin-tool.php set-email <username> <email> let an admin sign in with an email
 *   php app/cron/admin-tool.php password <username|email>    set a new admin password (asks for it)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('SPH_APP', true);
require __DIR__ . '/../bootstrap.php';

$cmd = $argv[1] ?? '';
$arg = $argv[2] ?? '';
$add = function (string $key, string $value) {
    $cur = (string)q('SELECT v FROM cms_settings WHERE k = ?', [$key])->fetchColumn();
    $list = array_values(array_unique(array_filter(array_merge(preg_split('/[\s,]+/', $cur) ?: [], [strtolower($value)]))));
    q('INSERT INTO cms_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, implode("\n", $list)]);
    return $list;
};

switch ($cmd) {
    case 'admins':
        foreach (q('SELECT id, username, email, is_active, is_super, last_login_at FROM admin_users ORDER BY id')->fetchAll() as $a) {
            printf("#%d  %-20s %-32s %s%s  last login: %s\n", $a['id'], $a['username'], $a['email'] ?: '(no email)', $a['is_active'] ? 'active' : 'DISABLED', $a['is_super'] ? ' super' : '', $a['last_login_at'] ?: 'never');
        }
        break;
    case 'unblock':
        if ($arg === 'all') { q('DELETE FROM admin_ip_blocks'); echo "All admin IP blocks removed.\n"; break; }
        if (!filter_var($arg, FILTER_VALIDATE_IP)) exit("Usage: unblock <ip|all>\n");
        q('DELETE FROM admin_ip_blocks WHERE ip = ?', [$arg]);
        q('DELETE FROM user_login_attempts WHERE ip = ? AND success = 0', [$arg]);
        echo "Unblocked $arg\n";
        break;
    case 'trust-ip':
        if (!filter_var($arg, FILTER_VALIDATE_IP)) exit("Usage: trust-ip <ip>\n");
        $l = $add('secret_trusted_ips', $arg);
        q('DELETE FROM admin_ip_blocks WHERE ip = ?', [$arg]);
        echo "Trusted IPs: " . implode(', ', $l) . "\n";
        break;
    case 'trust-email':
        if (!filter_var($arg, FILTER_VALIDATE_EMAIL)) exit("Usage: trust-email <email>\n");
        echo "Trusted emails: " . implode(', ', $add('secret_trusted_emails', $arg)) . "\n";
        break;
    case 'set-email':
        $email = strtolower($argv[3] ?? '');
        if ($arg === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) exit("Usage: set-email <username> <email>\n");
        $n = q('UPDATE admin_users SET email = ? WHERE username = ?', [$email, $arg])->rowCount();
        echo $n ? "Admin $arg can now sign in with $email\n" : "No admin with username $arg\n";
        break;
    case 'password':
        $a = q('SELECT id, username FROM admin_users WHERE username = ? OR email = ?', [$arg, strtolower($arg)])->fetch();
        if (!$a) exit("No admin found for '$arg'. Run: php app/cron/admin-tool.php admins\n");
        echo "New password for {$a['username']} (min 10 characters): ";
        system('stty -echo 2>/dev/null');
        $p1 = trim((string)fgets(STDIN));
        system('stty echo 2>/dev/null');
        echo "\n";
        if (strlen($p1) < 10) exit("Too short — nothing changed.\n");
        q('UPDATE admin_users SET password_hash = ?, is_active = 1, session_version = session_version + 1 WHERE id = ?', [password_hash($p1, PASSWORD_BCRYPT, ['cost' => 12]), $a['id']]);
        q('DELETE FROM admin_ip_blocks');
        echo "Password changed for {$a['username']}. All IP blocks cleared. Sign in at /admin/login.php\n";
        break;
    default:
        echo "Commands: admins | unblock <ip|all> | trust-ip <ip> | trust-email <email> | set-email <username> <email> | password <username|email>\n";
}
