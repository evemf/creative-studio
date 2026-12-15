<?php
declare(strict_types=1);
// Voice Studio end to end with a simulated RunPod API (no network).
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/../../src/MediaTools.php';
require_once __DIR__.'/../../src/Assets.php';

$db = test_db_fresh();
$cost = new CostEngine($db);
$t1 = test_tenant($db, 'Voz A');
$t2 = test_tenant($db, 'Voz B');
foreach ([$t1, $t2] as $t) $db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,'')")->execute([$t, 'Marca '.$t]);
$b1 = (int)$db->query("SELECT id FROM brands WHERE tenant_id=$t1")->fetchColumn();
$b2 = (int)$db->query("SELECT id FROM brands WHERE tenant_id=$t2")->fetchColumn();
$config = ['oauth_encryption_key' => base64_encode(random_bytes(32))];

// No GPU configured → clear error, nothing queued.
expect(InvalidArgumentException::class, fn() => voice_job_create($db, $t1, $b1, 1, ['engine' => 'kokoro', 'language' => 'es', 'voice' => 'ef_dora', 'text' => 'Hola']), 'no GPU endpoint');

// Credentials are sealed; wrong key cannot open them.
service_store_key($db, $config, 'runpod', 'rp_secret_key_123', 1);
$sealed = (string)$db->query("SELECT sealed FROM service_credentials WHERE service='runpod'")->fetchColumn();
check(!str_contains($sealed, 'rp_secret') && service_key($db, $config, 'runpod') === 'rp_secret_key_123', 'key sealed and recoverable');
expect(RuntimeException::class, fn() => service_key($db, ['oauth_encryption_key' => base64_encode(random_bytes(32))], 'runpod'), 'other key cannot decrypt');

// GPU endpoint: 0.75 USD/h rounded upward = 209 micros/s.
$db->exec("INSERT INTO ai_models(provider,model,label,cost_class,kind,capability,endpoint_ref,price_micros_per_second,enabled) VALUES('runpod','gpu:abc123xyz','Voz UE','infra','gpu','tts','abc123xyz',209,1)");
$intel = new IntelligenceEngine($db, $cost, ['provider_keys' => ['runpod' => 'x']]);
check($intel->candidates($t1, 'copy') === [], 'GPU rows never used as text models');

// Fake RunPod.
$fixture=tempnam(sys_get_temp_dir(),'voice-test-');media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i','sine=frequency=440:duration=1','-f','mp3',$fixture]);$fixtureAudio=(string)file_get_contents($fixture);unlink($fixture);
$remote = [];
$lastPolicy = null; $failNext = 0; $gpuPools='AMPERE_24';
$http = function (string $method, string $url, string $key, ?array $body) use (&$remote, &$lastPolicy, &$failNext,$fixtureAudio,&$gpuPools) {
    if ($key !== 'rp_secret_key_123') return ['status' => 401, 'body' => []];
    if(str_ends_with($url,'/graphql'))return ['status'=>200,'body'=>['data'=>['myself'=>['endpoints'=>[['id'=>'abc123xyz','name'=>'Voice fixture','gpuIds'=>$gpuPools,'gpuCount'=>1,'workersMin'=>0,'workersMax'=>1,'idleTimeout'=>5]]]]]];
    if (str_ends_with($url, '/run') && $failNext) { $failNext = 0; $remote['lost'.count($remote).'xyz'] = $body['input']; return ['status' => 502, 'body' => []]; }
    if (str_ends_with($url, '/run')) { $lastPolicy = $body['policy']; $id = 'job'.count($remote).'abcdef'; $remote[$id] = $body['input']; return ['status' => 200, 'body' => ['id' => $id, 'status' => 'IN_QUEUE']]; }
    if (preg_match('#/status/(\w+)$#', $url, $m)) {
        $in = $remote[$m[1]] ?? null;
        if (!$in) return ['status' => 404, 'body' => []];
        if (str_contains($in['text'], 'FALLA')) return ['status' => 200, 'body' => ['status' => 'FAILED', 'error' => 'CUDA OOM', 'executionTime' => 3000]];
        return ['status' => 200, 'body' => ['status' => 'COMPLETED', 'executionTime' => 9000, 'delayTime' => 1000, 'output' => ['audio_b64' => base64_encode($fixtureAudio), 'format' => 'mp3']]];
    }
    return ['status' => 200, 'body' => []];
};

// Without a verified tariff there is no maximum: nothing is sent.
$j0 = voice_job_create($db, $t1, $b1, 1, ['engine' => 'kokoro', 'language' => 'es', 'voice' => 'ef_dora', 'text' => 'Sin tarifa']);
voice_work($db, $config, null, $http);
$row = $db->query("SELECT status,error FROM voice_jobs WHERE id=$j0")->fetch();
check($row['status'] === 'failed' && str_contains($row['error'], 'tarifa') && $remote === [], 'no tariff, no remote call');

// Verified tariff: 209 micros/s, 30 s max cold start, 5 s idle, no tax (prices of the fake endpoint).
$guard = new SpendGuard($db);
$guard->setProfile('runpod', 'gpu:abc123xyz', 'tts', ['currency' => 'USD', 'unit' => 'second', 'micros_per_munit' => 209_000_000, 'startup_max_seconds' => 30,
    'idle_seconds' => 5, 'overhead_micros_per_second' => 209, 'provider_retries' => 0, 'storage_micros_per_request' => 0, 'transfer_micros_per_request' => 0,
    'tax_rate_bp' => 0, 'max_units' => 600], 'https://www.runpod.io/pricing', gmdate('Y-m-d'), 1);

// No operator grant: blocked before any client approval, nothing sent.
$j1 = voice_job_create($db, $t1, $b1, 1, ['engine' => 'kokoro', 'language' => 'es', 'voice' => 'ef_dora', 'text' => 'Hola mundo']);
voice_work($db, $config, null, $http);
$row = $db->query("SELECT status,error FROM voice_jobs WHERE id=$j1")->fetch();
check($row['status'] === 'failed' && str_contains($row['error'], 'no autorizado') && $remote === [], 'blocked by default without spend grant, no remote call');

// Operator grant (prepaid balance without auto-recharge).
$root = ['id' => 1, 'platform_admin' => true, 'tenant' => 0, 'role' => 'owner'];
$grant = $guard->requestGrant($root, ['payer' => 'platform', 'tenant_id' => 0, 'provider' => 'runpod', 'model' => 'gpu:abc123xyz', 'operation' => 'tts',
    'max_total_micros' => 1_000_000, 'max_per_request_micros' => 200_000, 'ceiling_basis' => 'prepaid_no_autoreload', 'ceiling_amount_micros' => 5_000_000,
    'ceiling_evidence' => 'Panel de facturación: saldo prepago, recarga automática desactivada', 'ceiling_attested_at' => gmdate('Y-m-d'),
    'expires_at' => gmdate('Y-m-d', time() + 30 * 86400), 'sample_units' => 60]);
$guard->verifyAccount('runpod', 'USD', 5_000_000, true, 'operator', 'Panel RunPod: saldo prepago, auto-pay off', $root);
$guard->approveGrant($grant, $root, (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$grant")->fetchColumn());

// Client policy still blocks paid GPU usage: job fails with explanation, nothing sent, grant released.
voice_job_retry($db, $t1, $j1);
voice_work($db, $config, null, $http);
$row = $db->query("SELECT status,error FROM voice_jobs WHERE id=$j1")->fetch();
check($row['status'] === 'failed' && str_contains($row['error'], 'bloqueados') && $remote === [], 'client policy blocks, no remote call');
check((int)$db->query("SELECT reserved_micros FROM spend_grants WHERE id=$grant")->fetchColumn() === 0, 'grant reservation released when client blocks');

// Client approval: estimate shown, approval requeues, then completes and is billed by real seconds.
$cost->setPolicy(0, 'block', 50_000_000, 0);
$cost->setPolicy($t1, 'client_approval', 5_000_000, 0);
$j2 = voice_job_create($db, $t1, $b1, 1, ['engine' => 'kokoro', 'language' => 'es', 'voice' => 'ef_dora', 'text' => 'Bienvenidos a nuestra tienda.', 'speed' => '1.1']);
voice_work($db, $config, null, $http);
check($db->query("SELECT status FROM voice_jobs WHERE id=$j2")->fetchColumn() === 'authorization', 'waits for cost authorization');
$auth = (int)$db->query("SELECT id FROM cost_authorizations WHERE task_ref='voice:$j2'")->fetchColumn();
expect(InvalidArgumentException::class, fn() => $cost->decide($auth, $t2, true, 9, false), 'other tenant cannot approve voice cost');
$cost->decide($auth, $t1, true, 1, false);
check($db->query("SELECT status FROM voice_jobs WHERE id=$j2")->fetchColumn() === 'queued', 'approval requeues voice job');
voice_work($db, $config, null, $http);
check($db->query("SELECT status FROM voice_jobs WHERE id=$j2")->fetchColumn() === 'running' && count($remote) === 1, 'submitted to GPU');
check(end($remote)['voice'] === 'ef_dora' && !isset(end($remote)['reference_audio_b64']), 'preset voice payload');
check($lastPolicy['executionTimeout'] === 30000, 'provider receives the quoted hard timeout: '.json_encode($lastPolicy));
check($db->query("SELECT status FROM spend_operations WHERE remote_ref=(SELECT remote_id FROM voice_jobs WHERE id=$j2)")->fetchColumn() === 'submitted', 'spend operation linked to remote job');
voice_work($db, $config, null, $http);
$row = $db->query("SELECT * FROM voice_jobs WHERE id=$j2")->fetch();
check($row['status'] === 'done' && $row['output_mime'] === 'audio/mpeg' && is_file(voice_root().'/generated/'.$row['output_file']), 'audio stored');
check((int)$row['cost_micros'] === 65*209, 'conservative maximum until provider invoice');
$b = $cost->budget($t1);
check((int)$b['spent_micros'] === 65*209 && (int)$b['reserved_micros'] === 0, 'budget reconciled');
check((int)$db->query("SELECT spent_micros FROM spend_grants WHERE id=$grant")->fetchColumn() === 65*209, 'operator grant retains conservative maximum');

$remoteRef=(string)$row['remote_id'];
$guard->importCharges('runpod',[['external_ref'=>'voice-invoice-1','remote_ref'=>$remoteRef,'amount_micros'=>2400,'currency'=>'USD','occurred_at'=>gmdate('Y-m-d H:i:s')]],'invoice',1);
$guard->reconcile('runpod',1);$guard->reconcile('runpod',1);
check((int)$db->query("SELECT cost_micros FROM voice_jobs WHERE id=$j2")->fetchColumn()===2400&&(int)$cost->budget($t1)['spent_micros']===2400,'invoice corrects both ledgers and job exactly once');
$resource=voice_job_to_library($db,$t1,$b1,$j2,1);
check($resource>0&&voice_job_to_library($db,$t1,$b1,$j2,1)===$resource,'library reuse is idempotent');
expect(InvalidArgumentException::class,fn()=>voice_job_to_library($db,$t2,$b2,$j2,1),'other tenant cannot copy generated audio');
$q=$db->prepare('SELECT * FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=?');$q->execute([$resource,$t1,$b1]);$rr=$q->fetch();
check($rr&&is_file(asset_root().'/'.$rr['filename'])&&$rr['mime']==='audio/mpeg','real playable audio in library');
 // Uncertain submission (gateway error after sending): never resent, maximum kept until reconciliation.
$cost->setPolicy($t1, 'auto_within_budget', 5_000_000, 0);
$failNext = 1;
$ju = voice_job_create($db, $t1, $b1, 1, ['engine' => 'kokoro', 'language' => 'es', 'voice' => 'ef_dora', 'text' => 'Incierto']);
$before = count($remote);
voice_work($db, $config, null, $http); voice_work($db, $config, null, $http);
$row = $db->query("SELECT status,spend_operation_id FROM voice_jobs WHERE id=$ju")->fetch();
check($row['status'] === 'uncertain' && count($remote) === $before + 1, 'uncertain job sent once and not resent');
expect(InvalidArgumentException::class, fn() => voice_job_retry($db, $t1, $ju), 'uncertain job cannot be retried');
check($guard->operation((int)$row['spend_operation_id'])['status'] === 'uncertain', 'spend operation uncertain');



// Cloned voice requires an active consented profile; revocation blocks it.
@mkdir(voice_root(), 0700, true);
$sampleFile = bin2hex(random_bytes(24));
file_put_contents(voice_root().'/'.$sampleFile, 'RIFF....WAVEfmt ');
$db->prepare("INSERT INTO voice_samples(tenant_id,brand_id,filename,mime,bytes,language) VALUES(?,?,?,'audio/wav',16,'es')")->execute([$t1, $b1, $sampleFile]);
$sample = (int)$db->lastInsertId();
expect(InvalidArgumentException::class, fn() => voice_profile_create($db, $t1, $b1, 1, ['name' => 'Corporativa', 'holder' => 'Ana', 'sample' => $sample]), 'consent required');
expect(InvalidArgumentException::class, fn() => voice_profile_create($db, $t2, $b2, 1, ['name' => 'X', 'holder' => 'Y', 'sample' => $sample, 'consent' => 1]), 'cannot use another tenant sample');
$profile = voice_profile_create($db, $t1, $b1, 1, ['name' => 'Corporativa', 'holder' => 'Ana Pérez', 'sample' => $sample, 'consent' => 1, 'language' => 'es']);
expect(InvalidArgumentException::class, fn() => voice_job_create($db, $t2, $b2, 2, ['engine' => 'chatterbox', 'language' => 'es', 'profile' => $profile, 'text' => 'x']), 'other tenant cannot use profile');
$j3 = voice_job_create($db, $t1, $b1, 1, ['engine' => 'chatterbox', 'language' => 'es', 'profile' => $profile, 'text' => 'Hola con mi voz']);
voice_work($db, $config, null, $http);
check(base64_decode(end($remote)['reference_audio_b64']) === 'RIFF....WAVEfmt ', 'reference sample sent only for cloned voice');
$j4 = voice_job_create($db, $t1, $b1, 1, ['engine' => 'chatterbox', 'language' => 'es', 'profile' => $profile, 'text' => 'Otra']);
voice_profile_revoke($db, $t1, $profile, 1);
check($db->query("SELECT status FROM voice_jobs WHERE id=$j4")->fetchColumn() === 'cancelled', 'revocation cancels pending jobs');
expect(InvalidArgumentException::class, fn() => voice_job_create($db, $t1, $b1, 1, ['engine' => 'chatterbox', 'language' => 'es', 'profile' => $profile, 'text' => 'x']), 'revoked profile unusable');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action IN ('voice.profile_consent','voice.profile_revoked')")->fetchColumn() === 2, 'consent and revocation audited');

// A billed GPU failure must not be retried automatically.
$j5 = voice_job_create($db, $t1, $b1, 1, ['engine' => 'kokoro', 'language' => 'es', 'voice' => 'em_alex', 'text' => 'FALLA aquí']);
voice_work($db, $config, null, $http); voice_work($db, $config, null, $http);
$row = $db->query("SELECT status,error,cost_micros FROM voice_jobs WHERE id=$j5")->fetch();
check($row['status'] === 'failed' && str_contains($row['error'], 'CUDA OOM') && (int)$db->query("SELECT actual_micros FROM spend_operations WHERE id=(SELECT spend_operation_id FROM voice_jobs WHERE id=$j5)")->fetchColumn() === 65*209, 'failure retains maximum pending invoice');
expect(InvalidArgumentException::class, fn() => voice_job_retry($db, $t1, $j5), 'billed remote job cannot be retried');
$j5 = voice_job_create($db, $t1, $b1, 1, ['engine' => 'kokoro', 'language' => 'es', 'voice' => 'em_alex', 'text' => 'FALLA aquí']);

// Wrong RunPod key → job fails with a clear message, reservation released.
service_store_key($db, $config, 'runpod', 'wrong_key_xxx', 1);
voice_work($db, $config, null, $http);
$row = $db->query("SELECT status,error FROM voice_jobs WHERE id=$j5")->fetch();
check($row['status'] === 'failed' && str_contains($row['error'], 'rechazada'), 'bad key explained: '.$row['error']);
check((int)$db->query("SELECT COUNT(*) FROM cost_reservations WHERE status='reserved'")->fetchColumn() === 0, 'no reservation left behind');
$rejected=$db->query("SELECT spend_operation_id,reservation_id FROM voice_jobs WHERE id=$j5")->fetch();
check($rejected['spend_operation_id'] && $guard->operation((int)$rejected['spend_operation_id'])['status']==='released','definite rejection preserves audit evidence');
// A second retry after a failure before submission is not stuck (fresh idempotency key per attempt).
service_store_key($db, $config, 'runpod', 'rp_secret_key_123', 1);
voice_job_retry($db, $t1, $j5);
voice_work($db, $config, null, $http);
check($db->query("SELECT status FROM voice_jobs WHERE id=$j5")->fetchColumn() === 'running', 'retry after pre-submission failure is sent');
check((int)$db->query("SELECT spend_operation_id FROM voice_jobs WHERE id=$j5")->fetchColumn()!==(int)$rejected['spend_operation_id'],'retry uses a fresh spend operation');

// A provider-side pool change cannot silently use an old, cheaper price.
$gpuPools='AMPERE_24,ADA_24,AMPERE_48';
$drift=voice_job_create($db,$t1,$b1,1,['engine'=>'kokoro','language'=>'es','voice'=>'ef_dora','text'=>'Nueva GPU']);
$before=count($remote);
voice_work($db,$config,null,$http);
$r=$db->query("SELECT status,error FROM voice_jobs WHERE id=$drift")->fetch();
check($r['status']==='failed'&&str_contains($r['error'],'no cubre todas las GPU')&&count($remote)===$before,'expanded GPU pool blocked before run with previous tariff');
$gpuPools='AMPERE_24';
// Validation.
expect(InvalidArgumentException::class, fn() => voice_job_create($db, $t1, $b1, 1, ['engine' => 'kokoro', 'language' => 'de', 'voice' => 'ef_dora', 'text' => 'x']), 'voice/language mismatch');
expect(InvalidArgumentException::class, fn() => voice_job_create($db, $t1, $b1, 1, ['engine' => 'kokoro', 'language' => 'es', 'voice' => 'ef_dora', 'text' => str_repeat('a', 5001)]), 'text too long');
@unlink(voice_root().'/'.$sampleFile);
echo "Voice integration OK (".test_checks()." checks)\n";
