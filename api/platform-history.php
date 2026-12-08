<?php
/** GET /api/platform-history.php?slug=<platform> — daily volume, open interest and fees for the platform chart. */
define('SPH_APP', true);
require __DIR__ . '/../app/platforms.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$slug = strtolower((string)($_GET['slug'] ?? ''));
$p = preg_match('/^[a-z0-9-]{1,80}$/', $slug) ? pf_find($slug) : null;
if (!$p) {
    http_response_code(404);
    echo json_encode(['error' => 'Unknown platform']);
    exit;
}
header('Cache-Control: public, max-age=900');
echo json_encode(['name' => $p['name']] + pf_history($p['llslugs'] ?? []), JSON_UNESCAPED_SLASHES);
