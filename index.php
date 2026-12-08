<?php
/**
 * Fallback front controller for clean URLs (/markets, /platform, /reviews/x, /blog …).
 *
 * The full rules live in deploy/nginx-cloudpanel.conf (paste them into CloudPanel → Vhost).
 * Until they are pasted, CloudPanel's default vhost still sends every request for a file that
 * does not exist to /index.php (`try_files $uri $uri/ /index.php?$args`), so this file maps the
 * clean address to the real script — the same mapping as deploy/router.php and the nginx rules.
 * Existing files (markets.php, assets, admin/*.php …) never reach this file.
 */
$root = __DIR__;
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if ($path === '' || $path === '/index.php') $path = '/';

$run = function (string $script, array $get = []) use ($root) {
    $_GET = $get + $_GET;
    $_REQUEST = $get + $_REQUEST;
    $_SERVER['SCRIPT_FILENAME'] = $root . $script;
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $script;
    chdir(dirname($root . $script));
    require $root . $script;
    exit;
};

// Private folders and files are never served (also blocked by the nginx rules once pasted).
if (preg_match('~^/(app|includes|deploy|\.git)(/|$)|^/(admin|user)/includes/|/\.(?!well-known)|\.(sql|md|log|ini|bak|env|sh|py|zip|lock)$~i', $path)) {
    $run('/page.php', ['p' => '/__not_found__']);
}

if (preg_match('~^/event/([A-Za-z0-9_-]+)/?$~', $path, $m)) $run('/event.php', ['id' => $m[1]]);
if (preg_match('~^/markets/([a-z]+)/?$~', $path, $m)) $run('/markets.php', ['category' => $m[1]]);
if (preg_match('~^/forum/c/([a-z0-9-]+)/?$~', $path, $m)) $run('/forum.php', ['c' => $m[1]]);
if (preg_match('~^/forum/t/([0-9]+)(-[a-z0-9-]*)?/?$~', $path, $m)) $run('/forum.php', ['t' => $m[1]]);
if (preg_match('~^/forum/new/?$~', $path)) $run('/forum.php', ['new' => '1']);
if (preg_match('~^/prediction-markets/([a-z0-9-]+)/?$~', $path, $m)) $run('/prediction-market.php', ['slug' => $m[1]]);
if (preg_match('~^/(blog|news)/?$~', $path, $m)) $run('/posts.php', ['type' => $m[1]]);
if (preg_match('~^/(blog|news)/category/([a-z0-9-]+)/?$~', $path, $m)) $run('/posts.php', ['type' => $m[1], 'category' => $m[2]]);
if (preg_match('~^/(blog|news)/([a-z0-9-]+)/?$~', $path, $m)) $run('/article.php', ['type' => $m[1], 'slug' => $m[2]]);
if ($path === '/sitemap.xml') $run('/sitemap.php');
if ($path === '/') $run('/page.php', ['p' => '/']);

// /markets → markets.php (public PHP pages in the site root only)
$clean = rtrim($path, '/');
if (preg_match('~^/[A-Za-z0-9_-]+$~', $clean) && !in_array($clean, ['/index', '/page'], true) && is_file($root . $clean . '.php')) {
    $run($clean . '.php');
}

// everything else: designed .html pages, CMS pages, CMS redirects, 404 — page.php decides
$run('/page.php', ['p' => $clean === '' ? '/' : $clean]);
