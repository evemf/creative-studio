<?php
declare(strict_types=1);
/**
 * GPU gateway transport end to end on real MySQL/MariaDB: an audio job is quoted, authorized
 * by a monthly budget, sent over HTTP to a real gpu-workers/gateway/gateway.py process,
 * polled, measured with ffprobe and stored in the brand library. The handler behind the
 * gateway is a CPU sine-tone stand-in (tests/fixtures/gpu-gateway): this proves transport,
 * spend and storage, not neural quality.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/AudioGeneration.php';

$python = trim((string)shell_exec('command -v python3'));
if ($python === '') { echo "BLOCKED: python3 no disponible\n"; exit(0); }
$token = bin2hex(random_bytes(20));
$sock = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)explode(':', stream_socket_get_name($sock, false))[1]; fclose($sock);
$proc = proc_open([$python, '-u', TEST_ROOT.'/gpu-workers/gateway/gateway.py'], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes,
    TEST_ROOT.'/tests/fixtures/gpu-gateway', ['GATEWAY_TOKEN' => $token, 'GATEWAY_PORT' => (string)$port, 'GATEWAY_GPU' => 'cpu-stand-in', 'PATH' => getenv('PATH')]);
register_shutdown_function(function () use ($proc) { proc_terminate($proc, 9); });

// Bridge: the transport only speaks HTTPS; this maps the test host to the local gateway.
$calls = [];
$bridge = function (string $method, string $url, string $key, ?array $body) use ($port, &$calls): array {
    $calls[] = [$method, $url];
    if (!str_starts_with($url, 'https://gw.test/')) return ['status' => 0, 'body' => []];
    $ch = curl_init('http://127.0.0.1:'.$port.substr($url, strlen('https://gw.test')));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer '.$key]]
        + ($method === 'POST' ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body ?? new stdClass())] : []));
    $raw = curl_exec($ch); $status = $raw === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $json = is_string($raw) ? json_decode($raw, true) : null;
    return ['status' => $status, 'body' => is_array($json) ? $json : []];
};
for ($i = 0; $i < 50 && $bridge('GET', 'https://gw.test/health', $token, null)['status'] !== 200; $i++) usleep(100_000);

$db = test_db_fresh();
$A = test_tenant($db, 'Pasarela');
$db->prepare('INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)')->execute([$A, 'gw@test', 'x']); $u = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Pasarela', '']); $brand = (int)$db->lastInsertId();
$cfg = array_replace(studio_config(), ['oauth_encryption_key' => base64_encode(random_bytes(32))]);

// --- Transport rules.
expect(InvalidArgumentException::class, fn() => new GpuGateway('short'), 'short token refused');
foreach (['http://gw.test', 'https://user:pw@gw.test', 'https://gw.test/?x=1', 'https://gw.test/#a', 'ftp://gw.test'] as $bad)
    expect(InvalidArgumentException::class, fn() => GpuGateway::base($bad), 'unsafe gateway URL refused: '.$bad);
check(GpuGateway::base('https://gw.test/eveliax/') === 'https://gw.test/eveliax', 'gateway base URL normalised');
check((new GpuGateway($token, $bridge))->health('https://gw.test')['gpu'] === 'cpu-stand-in', 'health reads the real gateway');
expect(SpendBlocked::class, fn() => (new GpuGateway(str_repeat('x', 40), $bridge))->health('https://gw.test'), 'wrong token rejected by the gateway');

// --- Registry and gates: endpoint, token, tariff and authorization, like RunPod but without its account cap.
$db->exec("INSERT INTO ai_models(provider,model,label,cost_class,kind,capability,endpoint_ref,price_micros_per_second,enabled,priority) VALUES('gpu_gateway','gw:sfxtest','SFX pasarela','infra','gpu','sfx','https://gw.test',300,1,5)");
check((gpu_endpoints($db, 'sfx')[0]['provider'] ?? '') === 'gpu_gateway', 'gateway endpoints listed with RunPod ones');
check(str_contains((string)audio_engine_blocker($db, $cfg, 'sfx'), 'token de la pasarela'), 'blocked without gateway token');
service_store_key($db, $cfg, 'gpu_gateway', $token, $u);
check(str_contains((string)audio_engine_blocker($db, $cfg, 'sfx'), 'Sin tarifa verificada'), 'blocked without verified tariff');
$g = new SpendGuard($db);
$g->setProfile('gpu_gateway', 'gw:sfxtest', 'sfx', ['currency' => 'USD', 'unit' => 'second', 'micros_per_munit' => 300_000_000, 'startup_max_seconds' => 30, 'idle_seconds' => 5,
    'overhead_micros_per_second' => 300, 'provider_retries' => 0, 'storage_micros_per_request' => 0, 'transfer_micros_per_request' => 0, 'tax_rate_bp' => 0, 'max_units' => 600], 'https://modal.com/pricing', gmdate('Y-m-d'), $u);
check(audio_engine_blocker($db, $cfg, 'sfx') === null, 'gateway engine available with token and tariff');
$cost = new CostEngine($db); $cost->setPolicy(0, 'block', 50_000_000, 0); $cost->setPolicy($A, 'auto_within_budget', 2_000_000, 0);

$job = audio_job_enqueue($db, $A, $brand, $u, 'sfx', 'Lluvia suave sobre un tejado', 3.0);
audio_work($db, $cfg, $bridge);
check(str_contains((string)$db->query("SELECT error FROM audio_jobs WHERE id=$job")->fetchColumn(), 'no autorizado'), 'no job without an authorization');
check(!array_filter($calls, fn($c) => str_ends_with($c[1], '/run')), 'nothing sent to the GPU without authorization');

$q = $g->quote('gpu_gateway', 'gw:sfxtest', 'sfx', audio_execution_timeout('sfx', 3.0));
$g->createBudget(['id' => $u, 'platform_admin' => true, 'tenant' => 0, 'role' => 'owner'], ['payer' => 'client', 'tenant_id' => $A, 'provider' => 'gpu_gateway', 'model' => '*', 'operation' => '*',
    'sample_model' => 'gw:sfxtest', 'sample_operation' => 'sfx', 'sample_units' => audio_execution_timeout('sfx', 3.0), 'monthly_micros' => 1_000_000, 'per_request_micros' => 200_000,
    'ceiling_basis' => 'provider_hard_limit', 'ceiling_evidence' => 'Límite duro del espacio de trabajo GPU', 'valid_until' => gmdate('Y-m-d', strtotime('+1 month')), 'quote_hash' => spend_quote_hash($q)]);
$job = audio_job_enqueue($db, $A, $brand, $u, 'sfx', 'Lluvia suave sobre un tejado', 3.0, null, 'gw-job-2');
audio_work($db, $cfg, $bridge);
$row = $db->query("SELECT * FROM audio_jobs WHERE id=$job")->fetch();
check($row['status'] === 'running' && preg_match('/^[a-f0-9]{32}$/', (string)$row['remote_id']), 'submitted to the gateway: '.$row['status'].' '.$row['error']);
$sent = array_values(array_filter($calls, fn($c) => str_ends_with($c[1], '/run')));
check(count($sent) === 1, 'exactly one submission');
check((string)$db->query('SELECT status FROM spend_operations WHERE id='.(int)$row['spend_operation_id'])->fetchColumn() === 'submitted', 'spend ticket marked submitted');
for ($i = 0; $i < 40 && $row['status'] === 'running'; $i++) { usleep(250_000); audio_work($db, $cfg, $bridge); $row = $db->query("SELECT * FROM audio_jobs WHERE id=$job")->fetch(); }
check($row['status'] === 'done' && (int)$row['result_resource_id'] > 0, 'job done and stored: '.$row['status'].' '.$row['error']);
$res = $db->query('SELECT * FROM brand_resources WHERE id='.(int)$row['result_resource_id'])->fetch();
check($res && (int)$res['tenant_id'] === $A && (int)$res['brand_id'] === $brand, 'result stored in the brand library');
check((string)$db->query('SELECT status FROM spend_operations WHERE id='.(int)$row['spend_operation_id'])->fetchColumn() === 'settled', 'spend settled conservatively');

// --- A wrong token at submission releases the reservation instead of leaving it uncertain.
service_store_key($db, $cfg, 'gpu_gateway', str_repeat('z', 40), $u);
$job = audio_job_enqueue($db, $A, $brand, $u, 'sfx', 'Viento entre los árboles', 2.0, null, 'gw-job-3');
audio_work($db, $cfg, $bridge);
$row = $db->query("SELECT * FROM audio_jobs WHERE id=$job")->fetch();
check($row['status'] === 'failed' && str_contains((string)$row['error'], 'token'), 'rejected token fails the job');
check((string)$db->query('SELECT status FROM spend_operations WHERE id='.(int)$row['spend_operation_id'])->fetchColumn() === 'released'
    || (int)$db->query("SELECT COUNT(*) FROM spend_operations WHERE idempotency_key LIKE 'audio:$job:%' AND status='released'")->fetchColumn() === 1, 'reservation released');

echo 'GPU gateway integration OK ('.test_checks()." checks; pasarela real, handler de CPU sin inferencia neuronal)\n";
