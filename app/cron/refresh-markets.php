<?php
/**
 * Refresh live market data from all platforms into app/cache/.
 * Run from cron every 5 minutes (see DEPLOY.md):
 *   php /path/to/site/app/cron/refresh-markets.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); }
define('SPH_APP', true);
if (is_file(__DIR__ . '/../config.php')) require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../markets/aggregate.php';
set_time_limit(600);

$verbose = in_array('-v', $argv, true);
try {
    $stats = mk_refresh_locked($verbose);
    if ($stats === null) { fwrite(STDERR, "Another refresh is running.\n"); exit(0); }
    if ($verbose) echo json_encode($stats, JSON_PRETTY_PRINT), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Refresh failed: ' . $e->getMessage() . "\n");
    $failed = true;
}

// Platform directory (/prediction-markets): DefiLlama data once an hour, ratings/admin changes every run
try {
    require_once __DIR__ . '/../platforms.php';
    pf_refresh_if_stale($verbose);
    if (defined('DB_HOST')) {
        require_once __DIR__ . '/../db.php';
        pf_compose();
    }
    // keep the chart data of the biggest platforms warm (each is cached for 3 hours)
    foreach (array_slice(pf_public()['platforms'] ?? [], 0, 12) as $pl) if (!empty($pl['llslugs'])) pf_history($pl['llslugs']);
} catch (Throwable $e) {
    fwrite(STDERR, 'Platforms refresh failed: ' . $e->getMessage() . "\n");
    exit(1);
}
if (!empty($failed)) exit(1);
