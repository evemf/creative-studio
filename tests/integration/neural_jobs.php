<?php
declare(strict_types=1);
/**
 * Neural video on RunPod (Wan 2.2 TI2V via gpu-workers/comfyui) on a real MySQL/MariaDB:
 * graph contract with the worker's node allowlist, spend gates, submission payload, result
 * measurement and storage, and the direct-production path (story from a generated image,
 * boomerang to the requested length). RunPod is replaced by a declared local transport that
 * returns a real H.264 file made by FFmpeg; no neural inference happens here.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/DirectProduction.php';

$db = test_db_fresh();
$config = studio_config();
$A = test_tenant($db, 'Sakura'); $B = test_tenant($db, 'Otra');
$db->prepare("INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)")->execute([$A, 'a@test', 'x']); $ua = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Sakura Ramen', '']); $brandA = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$B, 'Otra', '']); $brandB = (int)$db->lastInsertId();

// ---- 1. Graph contract: only node classes the worker allows, valid sizes, reference image wiring.
preg_match('/ALLOWED_NODES = \{(.*?)\}/s', (string)file_get_contents(TEST_ROOT.'/gpu-workers/comfyui/handler.py'), $m);
preg_match_all('/"([A-Za-z0-9]+)"/', $m[1], $allowed);
$g = neural_wan22_graph('A busy ramen restaurant at night, steam rising', 42, 'standard', true, 'studio-'.str_repeat('b', 32).'.png');
check(!array_diff(array_column($g, 'class_type'), $allowed[1]), 'graph uses only worker-allowed nodes');
$byClass = static fn(array $g, string $c) => array_values(array_filter($g, static fn($n) => $n['class_type'] === $c));
$lat = $byClass($g, 'Wan22ImageToVideoLatent')[0]; $load = array_search('LoadImage', array_column($g, 'class_type', null), true);
$scaleId = (string)array_keys(array_filter($g, static fn($n) => $n['class_type'] === 'ImageScale' && ($n['inputs']['image'][0] ?? null) === (string)array_keys(array_filter($g, static fn($n) => $n['class_type'] === 'LoadImage'))[0]))[0];
check($lat['inputs']['width'] === 704 && $lat['inputs']['height'] === 1280 && $lat['inputs']['start_image'] === [$scaleId, 0], 'vertical 704×1280 image-to-video latent wired to the scaled reference');
check($lat['inputs']['length'] % 4 === 1 && $lat['inputs']['width'] % 32 === 0, 'frames 4n+1 and size multiple of 32');
check($byClass($g, 'KSampler')[0]['inputs']['seed'] === 42 && $byClass($g, 'LoadImage')[0]['inputs']['image'] === 'studio-'.str_repeat('b', 32).'.png', 'placeholders filled (seed, reference)');
check(!str_contains(json_encode($g), '__'), 'no placeholder left in the graph');
check(!$byClass(neural_wan22_graph('A sunrise over the sea', 1, 'draft', false, null), 'LoadImage'), 'text-to-video without image nodes');
expect(InvalidArgumentException::class, fn() => neural_wan22_graph('ok prompt', 1, 'draft', true, '../x.png'), 'unsafe input name refused');

// ---- 2. Gates: no endpoint → blocked; endpoint, tariff, account ceiling and client grant required.
check(str_contains((string)neural_video_blocker($db, $config), 'capacidad «video»'), 'blocked without endpoint');
$cfg = array_replace($config, ['image_engine_secrets' => ['cloudflare' => str_repeat('k', 40)], 'oauth_encryption_key' => base64_encode(random_bytes(32))]);
service_store_key($db, $cfg, 'runpod', 'rp_secret_key_123', $ua);
$db->exec("INSERT INTO ai_models(provider,model,label,cost_class,kind,capability,endpoint_ref,price_micros_per_second,enabled) VALUES('runpod','gpu:vid123abc','Wan','infra','gpu','video','vid123abc',500,1)");
$guard = new SpendGuard($db);
$root = ['id' => $ua, 'platform_admin' => true, 'tenant' => 0, 'role' => 'owner'];
$guard->setProfile('runpod', 'gpu:vid123abc', 'video', ['currency' => 'USD', 'unit' => 'second', 'micros_per_munit' => 500_000_000, 'startup_max_seconds' => 120, 'idle_seconds' => 5,
    'overhead_micros_per_second' => 500, 'provider_retries' => 0, 'storage_micros_per_request' => 0, 'transfer_micros_per_request' => 0, 'tax_rate_bp' => 0, 'max_units' => 1800], 'https://www.runpod.io/pricing', gmdate('Y-m-d'), $ua);
check(str_contains((string)neural_video_blocker($db, $cfg), 'sin verificar'), 'blocked until the RunPod balance is verified');
$guard->verifyAccount('runpod', 'USD', 5_000_000, true, 'operator', 'Panel RunPod: 5 USD, auto-pay off', $root);
check(neural_video_blocker($db, $cfg) === null, 'available once verified');
$q = neural_video_quote($db, 'draft');
check($q['max_total'] === (600 + 120 + 5) * 500, 'max cost shown before confirming: '.$q['max_total']);
$cost = new CostEngine($db);
$cost->setPolicy(0, 'block', 50_000_000, 0);
$cost->setPolicy($A, 'auto_within_budget', 2_000_000, 0);

// Fake RunPod: returns a real 5 s H.264 MP4 of the draft preset size.
$remote = [];
$tmpMp4 = sys_get_temp_dir().'/neural-'.getmypid().'.mp4';
media_ffmpeg('/usr/bin/ffmpeg', ['-f', 'lavfi', '-i', 'testsrc2=size=544x960:rate=24', '-frames:v', '121', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', $tmpMp4]);
$http = function (string $method, string $url, string $key, ?array $body) use (&$remote, $tmpMp4) {
    if ($key !== 'rp_secret_key_123') return ['status' => 401, 'body' => []];
    if(str_ends_with($url,'/graphql'))return ['status'=>200,'body'=>['data'=>['myself'=>['endpoints'=>[['id'=>'vid123abc','name'=>'Video fixture','gpuIds'=>'AMPERE_24,ADA_24,AMPERE_48','gpuCount'=>1,'workersMin'=>0,'workersMax'=>1,'idleTimeout'=>5]]]]]];
    if (str_ends_with($url, '/run')) { $id = 'vid'.count($remote).'abcdef'; $remote[$id] = $body; return ['status' => 200, 'body' => ['id' => $id]]; }
    if (preg_match('#/status/(\w+)$#', $url, $m) && isset($remote[$m[1]])) return ['status' => 200, 'body' => ['status' => 'COMPLETED', 'executionTime' => 200000, 'delayTime' => 40000,
        'output' => ['files' => [['filename' => 'wan22_00001_.mp4', 'mime' => 'video/mp4', 'b64' => base64_encode((string)file_get_contents($tmpMp4))]]]]];
    return ['status' => 404, 'body' => []];
};
$fakeImage = function (string $method, string $url, array $headers, mixed $body): array {
    $im = imagecreatetruecolor((int)$body['width'], (int)$body['height']); imagefill($im, 0, 0, imagecolorallocate($im, 150, 60, 40));
    ob_start(); imagejpeg($im); return [200, json_encode(['success' => true, 'result' => ['image' => base64_encode((string)ob_get_clean())]])];
};
image_engine_save($db, 'cloudflare', ['account_id' => str_repeat('a', 32), 'daily_cap' => 2000, 'attestation' => 'provider_hard_limit', 'evidence' => 'Panel: plan Workers Free, sin método de pago', 'enabled' => 1], $ua);

// ---- 3. Direct production: story from a generated image, neural motion on RunPod.
$plan = production_plan($db, $cfg, $A, $brandA, 'Una story de 8 segundos de un restaurante japonés lleno de clientes');
check($plan['items'][0]['motion'] === 'neural_runpod' && str_contains((string)$plan['items'][0]['requirements'][1]['engine'], 'coste máximo'), 'plan offers neural video with its maximum cost');
$order = production_create($db, $A, $brandA, $ua, $plan);
production_tick($db, $cfg, $A); image_jobs_work($db, $cfg, 2, $A, $fakeImage); production_tick($db, $cfg, $A);
$item = $db->query("SELECT * FROM production_items WHERE order_id=$order")->fetch();
check((int)$item['neural_job_id'] > 0, 'neural job created from the generated image');
neural_work($db, $cfg, $http);
$nj = $db->query('SELECT * FROM neural_jobs WHERE id='.(int)$item['neural_job_id'])->fetch();
check($nj['status'] === 'failed' && str_contains((string)$nj['error'], 'No hay presupuesto autorizado vigente') && $remote === [], 'no client grant: nothing sent');
$grant = $guard->requestGrant($root, ['payer' => 'client', 'tenant_id' => $A, 'provider' => 'runpod', 'model' => 'gpu:vid123abc', 'operation' => 'video',
    'max_total_micros' => 1_500_000, 'max_per_request_micros' => 400_000, 'ceiling_basis' => 'prepaid_no_autoreload', 'ceiling_amount_micros' => 5_000_000,
    'ceiling_evidence' => 'Panel RunPod: saldo 5 USD, auto-pay desactivado', 'ceiling_attested_at' => gmdate('Y-m-d'), 'expires_at' => gmdate('Y-m-d', time() + 30 * 86400), 'sample_units' => 600]);
$guard->approveGrant($grant, ['id' => $ua, 'platform_admin' => false, 'tenant' => $A, 'role' => 'admin'], (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$grant")->fetchColumn());
production_tick($db, $cfg, $A);
production_retry($db, $A, (int)$item['id']);
production_tick($db, $cfg, $A); production_tick($db, $cfg, $A);
$item = $db->query("SELECT * FROM production_items WHERE order_id=$order")->fetch();
neural_work($db, $cfg, $http);
$sent = end($remote);
check(count($remote) === 1 && $byClass($sent['input']['workflow'], 'Wan22ImageToVideoLatent') && count($sent['input']['images']) === 1, 'workflow and reference image sent');
check(preg_match('/^studio-[a-f0-9]{32}\.jpg$/', $sent['input']['images'][0]['name']) && $byClass($sent['input']['workflow'], 'LoadImage')[0]['inputs']['image'] === $sent['input']['images'][0]['name'], 'input name matches LoadImage');
check($sent['policy']['executionTimeout'] === 600 * 1000, 'hard execution timeout for the draft preset');
neural_work($db, $cfg, $http);
$nj = $db->query('SELECT * FROM neural_jobs WHERE id='.(int)$item['neural_job_id'])->fetch();
check($nj['status'] === 'done' && (int)$nj['cost_micros'] === (600+120+5)*500, 'clip stored and maximum retained pending invoice: '.json_encode($nj));
$prov = json_decode((string)$db->query('SELECT provenance FROM brand_resources WHERE id='.(int)$nj['result_resource_id'])->fetchColumn(), true);
check($prov['model'] === 'Wan-AI/Wan2.2-TI2V-5B' && $prov['license'] === 'Apache-2.0', 'provenance with model and licence');
check($nj['quality_status'] === 'candidate' && json_decode((string)$nj['direction'], true)['camera'] === 'push_in' && $prov['validation']['commercial'] === 'candidate' && in_array($prov['camera_motion_source'], ['neural', 'virtual_post'], true), 'production clips are directed, measured and labelled: '.json_encode([$nj['quality_status'], $nj['quality_note'], $prov['camera_motion_source'] ?? null]));
production_tick($db, $cfg, $A);
$v = production_order_view($db, $A, $order)['items'][0];
check($v['status'] === 'review' && abs($v['qa']['measured']['duration'] - 121 / 24) <= 0.2 && $v['qa']['measured']['width'] === 1080, 'story keeps the real 5 s of the neural clip (no loop or reverse, 7c20938): '.json_encode($v['qa'] ?? $v['error']));
check($v['qa']['measured']['motion'] === 'neural', 'QA records neural motion');
check(neural_job_view($db, $B, (int)$item['neural_job_id']) === null, 'tenant B cannot see A neural job');

// A clip that the measurement rejects (near-static, like job #7) is kept in the library but never used as neural video.
require_once TEST_ROOT.'/tests/fixtures/motion_clips.php'; @unlink($tmpMp4);
motion_fixture_clip('/usr/bin/ffmpeg', $tmpMp4, 272, 480, 24, 121, fn($x) => [1 + 0.02 * $x, 0, 0], 0, 0, null, 7, [544, 960]); // like #7: 2 % push-in, quiet scene
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Floristería', '']); $brandC = (int)$db->lastInsertId(); // empty library: no clip to reuse
$order2 = production_create($db, $A, $brandC, $ua, production_plan($db, $cfg, $A, $brandC, 'Una story de 8 segundos de un mercado de flores con acercamiento lento'));
production_tick($db, $cfg, $A); image_jobs_work($db, $cfg, 2, $A, $fakeImage); production_tick($db, $cfg, $A); production_tick($db, $cfg, $A);
$item2 = $db->query("SELECT * FROM production_items WHERE order_id=$order2")->fetch();
neural_work($db, $cfg, $http); neural_work($db, $cfg, $http); // submit, then collect
$nj2 = $db->query('SELECT * FROM neural_jobs WHERE id='.(int)$item2['neural_job_id'])->fetch();
check($nj2['status'] === 'done' && $nj2['quality_status'] === 'rejected' && str_contains((string)$nj2['quality_note'], 'no se mueven'), 'still result measured and rejected: '.json_encode([$nj2['status'], $nj2['error'], $nj2['quality_status'], $nj2['quality_note']]));
production_tick($db, $cfg, $A);
$v2 = production_order_view($db, $A, $order2)['items'][0];
check($v2['status'] === 'failed' && str_contains((string)$v2['error'], 'descartado'), 'rejected clip is not delivered as neural video: '.json_encode([$v2['status'], $v2['error'] ?? null]));
check((int)$db->query('SELECT COUNT(*) FROM brand_resources WHERE id='.(int)$nj2['result_resource_id'])->fetchColumn() === 1, 'the paid result stays in the library with its verdict');
@unlink($tmpMp4);
echo 'Neural jobs integration OK ('.test_checks()." checks; RunPod y Cloudflare simulados con transporte local declarado; FFmpeg real)\n";
