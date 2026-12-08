<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/DesignProposals.php';
// Status of the image jobs of the proposals on screen. When cron is not running
// yet, it also advances this tenant's queue by one job so the page keeps moving.
session_boot();
$db = db();
$ctx = auth_require_role($db, 'editor');
$tenant = (int)$ctx['tenant'];
session_write_close();
header('Content-Type: application/json');
$ids = array_slice(array_filter(array_map('intval', explode(',', (string)($_GET['jobs'] ?? '')))), 0, 30);
if (!empty($_GET['advance'])) {
    @set_time_limit(120);
    try { image_jobs_work($db, studio_config(), 1, $tenant); } catch (Throwable $e) { error_log('graphic-status: '.$e->getMessage()); }
}
$out = [];
foreach ($ids as $id) if ($v = image_job_view($db, $tenant, $id)) $out[] = $v;
$revisions = [];
$s = $db->prepare('SELECT id, revision FROM design_proposals WHERE tenant_id=? AND brief_id=?');
$s->execute([$tenant, (int)($_GET['brief'] ?? 0)]);
foreach ($s->fetchAll() as $r) $revisions[(int)$r['id']] = (int)$r['revision'];
echo json_encode(['jobs' => $out, 'revisions' => $revisions]);
