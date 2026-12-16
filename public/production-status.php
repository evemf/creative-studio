<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/DirectProduction.php';
// Status of a direct-production order. With ?advance=1 and no cron yet, it advances this
// tenant's image queue and deliverables by one bounded step so the page keeps moving.
// Audio jobs (paid GPU) are only advanced by the worker, never from a page view.
session_boot();
$db = db();
$ctx = auth_require_role($db, 'editor');
$tenant = (int)$ctx['tenant'];
$csrf=(string)($_SESSION['csrf']??'');
session_write_close();
header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
$order = (int)($_GET['order'] ?? 0);
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&!empty($_POST['advance'])) {
    if($csrf===''||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);studio_json_response(['error'=>'Sesión no válida']);exit;}
    if(!production_order_view($db,$tenant,$order)){http_response_code(404);studio_json_response(['error'=>'Encargo no disponible']);exit;}
    @set_time_limit(180);
    $config = studio_config();
    try { image_jobs_work($db, $config, 1, $tenant); production_tick($db, $config, $tenant, 2); }
    catch (Throwable $e) { error_log('production-status: '.$e->getMessage()); }
}
$view = production_order_view($db, $tenant, $order);
if (!$view) { http_response_code(404); echo '{}'; exit; }
studio_json_response(['status' => $view['status'], 'items' => array_map(fn($i) => ['id' => $i['id'], 'status' => $i['status'], 'error' => $i['error'], 'resource' => $i['resource']], $view['items'])], JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
