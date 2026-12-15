<?php
declare(strict_types=1);
/**
 * Direct production end to end on a real MySQL/MariaDB with real FFmpeg/GD:
 * "story de diez segundos de un restaurante japonés lleno de clientes, con sonido ambiental y un meme".
 * Cloudflare (image) and RunPod (MOSS-SoundEffect) are replaced by declared local transports:
 * the neural outputs are simulated; interpretation, queues, spend gates, composition, QA,
 * isolation, approval and the Instagram draft are real.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/DirectProduction.php';

$db = test_db_fresh();
$config = studio_config();
$A = test_tenant($db, 'Sakura'); $B = test_tenant($db, 'Otra');
$db->prepare("INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)")->execute([$A, 'a@test', 'x']); $ua = (int)$db->lastInsertId();
$db->prepare("INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)")->execute([$B, 'b@test', 'x']); $ub = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Sakura Ramen', 'Restaurante japonés en Barcelona']); $brandA = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$B, 'Otra', '']); $brandB = (int)$db->lastInsertId();
$request = 'Quiero una story de diez segundos de un restaurante japonés lleno de clientes, con sonido ambiental y un meme "cuando pides ramen / y llega en 3 minutos"';

// ---- 1. Interpretation.
$p = BriefInterpreter::interpret($request);
check(count($p['items']) === 2 && $p['items'][0]['kind'] === 'story_video' && $p['items'][0]['seconds'] === 10, 'story video of 10 s');
check(($p['items'][0]['audio']['kind'] ?? '') === 'ambient' && $p['items'][1]['kind'] === 'meme', 'ambient audio on the story, meme as second piece');
check($p['items'][1]['caption'] === ['top' => 'cuando pides ramen', 'bottom' => 'y llega en 3 minutos'], 'meme caption from quotes');
check(BriefInterpreter::interpret("Fes-me un reel de 15 segons d'una cafeteria plena de gent amb so ambient")['language'] === 'ca', 'catalan detected');
check(BriefInterpreter::interpret('Create a 20 second reel of a surf school with music')['items'][0]['audio']['kind'] === 'music', 'english music request');
check(BriefInterpreter::interpret('Hazme una presentación sobre ventas')['unsupported'][0]['kind'] === 'presentation', 'unsupported pieces routed, not faked');
expect(InvalidArgumentException::class, fn() => BriefInterpreter::interpret("x\x01y"), 'control characters refused');

// ---- 2. No engines: the plan explains the blockers; production blocks instead of faking.
$plan = production_plan($db, $config, $A, $brandA, $request);
check($plan['items'][0]['blocked'] && str_contains((string)$plan['items'][0]['requirements'][0]['blocker'], 'no está disponible'), 'image blocker shown');
check(str_contains((string)$plan['items'][0]['requirements'][2]['blocker'], 'endpoint RunPod'), 'audio blocker shown: '.json_encode($plan['items'][0]['requirements'][2]));
check($plan['items'][0]['motion'] === 'camera' && str_contains($plan['items'][0]['requirements'][1]['what'], 'no es vídeo neuronal'), 'camera motion labelled honestly');
$o0 = production_create($db, $A, $brandA, $ua, $plan);
production_tick($db, $config, $A);
$v0 = production_order_view($db, $A, $o0);
check($v0['items'][0]['status'] === 'blocked' && str_contains((string)$v0['items'][0]['error'], 'Imagen'), 'blocked with reason, nothing produced');
check($v0['status'] === 'failed' && !$db->query("SELECT COUNT(*) FROM brand_resources")->fetchColumn(), 'no fake output stored');
check(production_order_view($db, $B, $o0) === null, 'tenant B cannot see A order');
expect(InvalidArgumentException::class, fn() => production_retry($db, $B, $v0['items'][0]['id']), 'tenant B cannot retry A item');

// ---- 3. Engines configured (simulated transports).
$requests = [];
$fakeImage = function (string $method, string $url, array $headers, mixed $body) use (&$requests): array {
    $requests[] = $body;
    $w = (int)$body['width']; $h = (int)$body['height']; // multipart fields arrive as strings
    $im = imagecreatetruecolor($w, $h);
    for ($y = 0; $y < $h; $y += 4) imagefilledrectangle($im, 0, $y, $w, $y + 3, imagecolorallocate($im, 90 + (int)(80 * $y / $h), 40, 30));
    for ($i = 0; $i < 30; $i++) imagefilledellipse($im, ($i * 97) % $w, (int)($h * 0.55) + ($i * 31) % (int)($h * 0.3), 60, 90, imagecolorallocate($im, 230, 200, 160));
    ob_start(); imagejpeg($im, null, 88); $b = ob_get_clean();
    return [200, json_encode(['success' => true, 'result' => ['image' => base64_encode($b)]])];
};
$cfg = array_replace($config, ['image_engine_secrets' => ['cloudflare' => str_repeat('k', 40)], 'oauth_encryption_key' => base64_encode(random_bytes(32))]);
image_engine_save($db, 'cloudflare', ['account_id' => str_repeat('a', 32), 'daily_cap' => 2000, 'attestation' => 'provider_hard_limit', 'evidence' => 'Panel: plan Workers Free, sin método de pago', 'enabled' => 1], $ua);

$root = ['id' => $ua, 'platform_admin' => true, 'tenant' => 0, 'role' => 'owner'];
$adminA = ['id' => $ua, 'platform_admin' => false, 'tenant' => $A, 'role' => 'admin'];
service_store_key($db, $cfg, 'runpod', 'rp_secret_key_123', $ua);
$db->exec("INSERT INTO ai_models(provider,model,label,cost_class,kind,capability,endpoint_ref,price_micros_per_second,enabled) VALUES('runpod','gpu:sfx123abc','SFX','infra','gpu','sfx','sfx123abc',300,1)");
$guard = new SpendGuard($db);
$guard->setProfile('runpod', 'gpu:sfx123abc', 'sfx', ['currency' => 'USD', 'unit' => 'second', 'micros_per_munit' => 300_000_000, 'startup_max_seconds' => 60,
    'idle_seconds' => 5, 'overhead_micros_per_second' => 300, 'provider_retries' => 0, 'storage_micros_per_request' => 0, 'transfer_micros_per_request' => 0,
    'tax_rate_bp' => 0, 'max_units' => 600], 'https://www.runpod.io/pricing', gmdate('Y-m-d'), $ua);
$plan = production_plan($db, $cfg, $A, $brandA, $request);
check(str_contains((string)$plan['items'][0]['requirements'][2]['blocker'], 'sin verificar'), 'audio blocked until RunPod balance verified');
$guard->verifyAccount('runpod', 'USD', 5_000_000, true, 'operator', 'Panel RunPod: 5 USD, auto-pay off', $root);
$plan = production_plan($db, $cfg, $A, $brandA, $request);
check(!$plan['items'][0]['blocked'] && !$plan['items'][1]['blocked'], 'plan executable once engines are verified');

$remote = [];
$tmpAudio = sys_get_temp_dir().'/studio-sfx-'.getmypid().'.mp3';
$fakeRunPod = function (string $method, string $url, string $key, ?array $body) use (&$remote, $tmpAudio) {
    if ($key !== 'rp_secret_key_123') return ['status' => 401, 'body' => []];
    if(str_ends_with($url,'/graphql'))return ['status'=>200,'body'=>['data'=>['myself'=>['endpoints'=>[['id'=>'sfx123abc','name'=>'Sound fixture','gpuIds'=>'AMPERE_24','gpuCount'=>1,'workersMin'=>0,'workersMax'=>1,'idleTimeout'=>5]]]]]];
    if (str_ends_with($url, '/run')) { $id = 'job'.count($remote).'abcdef'; $remote[$id] = $body; return ['status' => 200, 'body' => ['id' => $id, 'status' => 'IN_QUEUE']]; }
    if (preg_match('#/status/(\w+)$#', $url, $m) && isset($remote[$m[1]])) {
        $in = $remote[$m[1]]['input'];
        media_ffmpeg('/usr/bin/ffmpeg', ['-f', 'lavfi', '-i', 'anoisesrc=c=brown:a=0.1:d='.$in['seconds'], '-ar', '48000', '-ac', '2', '-c:a', 'libmp3lame', '-q:a', '4', $tmpAudio]);
        return ['status' => 200, 'body' => ['status' => 'COMPLETED', 'executionTime' => 41000, 'delayTime' => 9000, 'output' => ['audio_b64' => base64_encode((string)file_get_contents($tmpAudio)), 'format' => 'mp3']]];
    }
    return ['status' => 404, 'body' => []];
};

// Client must authorize its own GPU spend (payer=client).
$cost = new CostEngine($db);
$cost->setPolicy(0, 'block', 50_000_000, 0);
$cost->setPolicy($A, 'auto_within_budget', 2_000_000, 0);
$order = production_create($db, $A, $brandA, $ua, $plan);
production_tick($db, $cfg, $A);
$items = $db->query("SELECT * FROM production_items WHERE order_id=$order ORDER BY position")->fetchAll();
check($items[0]['status'] === 'waiting' && $items[0]['image_job_id'] && $items[0]['audio_job_id'], 'story waits for image and audio jobs');
check($items[1]['status'] === 'waiting' && $items[1]['image_job_id'] && !$items[1]['audio_job_id'], 'meme waits for its image only');
audio_work($db, $cfg, $fakeRunPod);
$aj = $db->query('SELECT * FROM audio_jobs WHERE id='.(int)$items[0]['audio_job_id'])->fetch();
check($aj['status'] === 'failed' && str_contains((string)$aj['error'], 'No hay presupuesto autorizado vigente') && $remote === [], 'no client grant: nothing sent to RunPod');

$grant = $guard->requestGrant($root, ['payer' => 'client', 'tenant_id' => $A, 'provider' => 'runpod', 'model' => 'gpu:sfx123abc', 'operation' => 'sfx',
    'max_total_micros' => 1_000_000, 'max_per_request_micros' => 200_000, 'ceiling_basis' => 'prepaid_no_autoreload', 'ceiling_amount_micros' => 5_000_000,
    'ceiling_evidence' => 'Panel RunPod: saldo 5 USD, auto-pay desactivado', 'ceiling_attested_at' => gmdate('Y-m-d'), 'expires_at' => gmdate('Y-m-d', time() + 30 * 86400), 'sample_units' => 130]);
$guard->approveGrant($grant, $adminA, (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$grant")->fetchColumn());
production_tick($db, $cfg, $A);
check($db->query('SELECT status FROM production_items WHERE id='.(int)$items[0]['id'])->fetchColumn() === 'failed', 'failed audio fails the story with its reason');
production_retry($db, $A, (int)$items[0]['id']);
production_tick($db, $cfg, $A);
$items = $db->query("SELECT * FROM production_items WHERE order_id=$order ORDER BY position")->fetchAll();
check((int)$items[0]['audio_job_id'] !== (int)$aj['id'], 'retry creates a new audio job, never resends the failed one');
audio_work($db, $cfg, $fakeRunPod);
check(count($remote) === 1 && end($remote)['input']['engine'] === 'sfx' && end($remote)['input']['seconds'] === 10.0, 'sfx job sent with the requested duration');
check(end($remote)['policy']['executionTimeout'] === audio_execution_timeout('sfx', 10) * 1000, 'hard execution timeout sent to RunPod');
check(!preg_match('/[áéíóú]/u', end($remote)['input']['prompt']) || str_contains(end($remote)['input']['prompt'], 'ambient'), 'audio prompt carries English scaffolding');
audio_work($db, $cfg, $fakeRunPod);
$aj = $db->query('SELECT * FROM audio_jobs WHERE id='.(int)$items[0]['audio_job_id'])->fetch();
check($aj['status'] === 'done' && (int)$aj['cost_micros'] === (int)$aj['estimated_micros'], 'audio stored; maximum retained pending invoice: '.$aj['cost_micros']);
check((int)$db->query("SELECT spent_micros FROM spend_grants WHERE id=$grant")->fetchColumn() === (int)$aj['estimated_micros'] && $guard->accountUsage('runpod', 'USD')['committed'] === (int)$aj['estimated_micros'], 'client grant and account ceiling settled');
$prov = json_decode((string)$db->query('SELECT provenance FROM brand_resources WHERE id='.(int)$aj['result_resource_id'])->fetchColumn(), true);
check($prov['license'] === 'Apache-2.0' && $prov['model'] === 'OpenMOSS-Team/MOSS-SoundEffect-v2.0', 'audio provenance with model and license');

image_jobs_work($db, $cfg, 5, $A, $fakeImage);
check(count($requests) === 2 && (int)$requests[0]['width'] === 768 && (int)$requests[0]['height'] === 1360, 'vertical image generated at cost-aware size');
for ($n = 0; $n < 3; $n++) production_tick($db, $cfg, $A);
$view = production_order_view($db, $A, $order);
[$story, $meme] = $view['items'];
check($story['status'] === 'review' && $story['qa']['passed'] && $story['qa']['measured']['width'] === 1080 && $story['qa']['measured']['height'] === 1920, 'story composed at 1080×1920: '.json_encode($story));
check(abs($story['qa']['measured']['duration'] - 10.0) <= 0.2 && $story['qa']['measured']['audio'] === 'aac', 'exactly 10 s with AAC ambient track');
check(str_contains(implode(' ', $story['qa']['notes']), 'no es vídeo neuronal'), 'QA states that motion is camera animation');
[$path] = production_resource_file($db, $A, $brandA, $story['resource'], ['video/mp4']);
$probe = media_streams('/usr/bin/ffprobe', $path);
check($probe['video']['codec'] === 'h264' && $probe['audio']['sample_rate'] === 48000, 'independent ffprobe confirms H.264 + 48 kHz audio');
check($meme['status'] === 'review' && $meme['qa']['measured']['width'] === 1080 && $meme['qa']['measured']['captions']['bottom']['size'] >= 40, 'meme rendered with legible captions');
check($view['status'] === 'review', 'order ready for review');

// ---- 4. Approval and publication draft with integrity.
expect(InvalidArgumentException::class, fn() => production_publication_draft($db, $A, $story['id'], ''), 'draft requires approval');
expect(InvalidArgumentException::class, fn() => production_approve($db, $B, $ub, $story['id']), 'tenant B cannot approve A item');
production_approve($db, $A, $ua, $story['id']);
$pub = production_publication_draft($db, $A, $story['id'], '');
$row = $db->query("SELECT * FROM publications WHERE id=$pub")->fetch();
check($row['format'] === 'story' && $row['status'] === 'draft' && (int)$row['tenant_id'] === $A, 'instagram story draft created');
check(production_publication_draft($db, $A, $story['id'], '') === $pub, 'draft idempotent');
production_approve($db, $A, $ua, $meme['id']);
expect(InvalidArgumentException::class, fn() => production_publication_draft($db, $A, $meme['id'], ''), 'feed post needs a caption');
[$memePath] = production_resource_file($db, $A, $brandA, $meme['resource'], ['image/jpeg']);
file_put_contents($memePath, 'tampered', FILE_APPEND);
expect(InvalidArgumentException::class, fn() => production_publication_draft($db, $A, $meme['id'], 'Ramen en 3 minutos'), 'tampered file refused');
check(production_order_view($db, $A, $order)['status'] === 'approved', 'order approved when every piece is approved');

// ---- 5. Retry options: decline audio, unavailable audio blocks instead of silently dropping it.
$db->exec("UPDATE ai_models SET enabled=0 WHERE capability='sfx'");
$o2 = production_create($db, $A, $brandA, $ua, production_plan($db, $cfg, $A, $brandA, 'Un reel de 6 segundos de una barra de sushi con sonido ambiente'));
production_tick($db, $cfg, $A);
$i2 = production_order_view($db, $A, $o2)['items'][0];
check($i2['status'] === 'blocked' && str_contains((string)$i2['error'], 'Audio'), 'reel blocked when ambient engine is gone');
production_retry($db, $A, $i2['id'], ['without_audio' => true]);
production_tick($db, $cfg, $A); image_jobs_work($db, $cfg, 2, $A, $fakeImage); production_tick($db, $cfg, $A);
$i2 = production_order_view($db, $A, $o2)['items'][0];
check($i2['status'] === 'review' && $i2['audio_declined'] && $i2['qa']['measured']['audio'] === null && abs($i2['qa']['measured']['duration'] - 6.0) <= 0.2, 'user-declined audio produces a silent reel, recorded as declined');

// ---- 6. Narrated whiteboard video: script required, illustration from the image engine, real composition.
$wbReq = 'Genera un reel educativo de pizarra sobre cómo hacer pan de masa madre, con narración en catalán y subtítulos';
$wbPlan = production_plan($db, $cfg, $A, $brandA, $wbReq);
$wb = $wbPlan['items'][0];
check($wb['kind'] === 'whiteboard_video' && $wb['narration_language'] === 'ca' && $wb['steps'] === [] && !empty($wb['illustrate']), 'whiteboard planned in Catalan, script requested, illustration offered');
expect(InvalidArgumentException::class, fn() => production_create($db, $A, $brandA, $ua, $wbPlan), 'no script, no production');
// Declared local narration transport: a tone per sentence with its real timings.
$cfgWb = $cfg + ['_whiteboard_tts' => function (string $text, string $lang): array {
    $parts = preg_split('/(?<=[.!?])\s+/u', trim($text)); $t = 0.0; $seg = [];
    foreach ($parts as $p) { $d = max(1.0, mb_strlen($p) / 14); $seg[] = ['start' => $t, 'end' => $t + $d, 'text' => $p]; $t += $d; }
    $f = tempnam(sys_get_temp_dir(), 'tone'); media_ffmpeg('/usr/bin/ffmpeg', ['-f', 'lavfi', '-i', 'sine=frequency=220:duration='.round($t, 2), '-ac', '1', '-ar', '22050', '-f', 'wav', $f]);
    $wav = file_get_contents($f); @unlink($f); return ['wav' => $wav, 'segments' => $seg];
}];
$o3 = production_create($db, $A, $brandA, $ua, $wbPlan, [0 => ['title' => 'Pa de massa mare', 'steps' => [
    ['text' => 'Barreja farina i aigua', 'narration' => 'Primer barregem la farina amb l\'aigua.'],
    ['text' => 'Deixa fermentar 12 hores', 'narration' => 'Després deixem fermentar la massa.'],
    ['text' => 'Enforna a 240 °C', 'narration' => 'Finalment el coem ben calent.']]]]);
production_tick($db, $cfgWb, $A); image_jobs_work($db, $cfgWb, 2, $A, $fakeImage); production_tick($db, $cfgWb, $A);
$wv = production_order_view($db, $A, $o3)['items'][0];
check($wv['status'] === 'review' && $wv['qa']['measured']['width'] === 1080 && $wv['qa']['measured']['height'] === 1920 && $wv['qa']['measured']['audio'] === 'aac', 'narrated whiteboard composed: '.json_encode($wv['qa'] ?? $wv['error']));
check($wv['qa']['measured']['subtitle_cues'] >= 3 && $wv['qa']['measured']['duration'] > 6, 'subtitle cues for every sentence');
check(json_decode((string)$db->query('SELECT provenance FROM brand_resources WHERE id='.(int)$wv['resource'])->fetchColumn(), true)['image_resource'] > 0, 'generated illustration placed on the board');

// ---- 7. Caption fitting guards.
$font = media_font_file('impact', 800);
check(production_fit_caption($font, str_repeat('PALABRA ', 40), 990, 237)['size'] === 0, 'impossible caption reported as not fitting');
@unlink($tmpAudio);
echo 'Direct production integration OK ('.test_checks()." checks; Cloudflare y RunPod simulados con transporte local declarado; FFmpeg y GD reales)\n";
