<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';

$db = test_db_fresh();
$cost = new CostEngine($db);
$tenant = test_tenant($db, 'Cliente IA');
$config = ['generation_free_only'=>false, 'provider_keys' => ['groq' => 'k-groq', 'google' => 'k-google', 'deepseek' => 'k-ds', 'openrouter' => 'k-or']];
$validate = fn(array $o) => stage_result('copy', $o);
$ok = ['status' => 200, 'body' => ['choices' => [['message' => ['content' => '{"caption":"Hola","headline":"Titular","cta":"Lee","hashtags":["#a"]}']]], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 200]]];

$paid = test_model($db, 'paid', ['provider' => 'deepseek', 'model' => 'deepseek-chat', 'input_micros_per_mtok' => 300_000, 'output_micros_per_mtok' => 1_200_000, 'quality' => 5]);
$free1 = test_model($db, 'free_quota', ['provider' => 'groq', 'model' => 'gpt-oss', 'priority' => 10, 'stages' => '["copy","script"]']);
$free2 = test_model($db, 'free_quota', ['provider' => 'google', 'model' => 'gemma', 'priority' => 5]);
$unknown = test_model($db, 'unknown', ['provider' => 'openrouter', 'model' => 'some-paid-model']);
$nokey = test_model($db, 'free_quota', ['provider' => 'mistral', 'model' => 'no-key']);
$wrongStage = test_model($db, 'free_quota', ['provider' => 'groq', 'model' => 'script-only', 'stages' => '["script"]', 'priority' => 99]);

// Ranking: free before paid, unknown last, models without keys or for other stages excluded.
$engine = new IntelligenceEngine($db, $cost, $config, fn() => $ok);
$ids = array_column($engine->candidates($tenant, 'copy'), 'id');
check($ids === [$free1['id'], $free2['id'], $paid['id'], $unknown['id']], 'candidate order '.json_encode($ids));

// Fallback: first free provider down (503), second answers. Every request is reserved.
$calls = [];
$transport = function (array $p, array $payload) use (&$calls, $ok) {
    $calls[] = $payload['model'];
    return $payload['model'] === 'gpt-oss' ? ['status' => 503, 'body' => []] : $ok;
};
$engine = new IntelligenceEngine($db, $cost, $config, $transport);
$out = $engine->run($tenant, 'copy', ['brief' => 'uno'], 'job:1:copy', 'sys', $validate);
check($out['caption'] === 'Hola', 'fallback output');
check($calls === ['gpt-oss', 'gemma'], 'one request per reservation then fallback '.json_encode($calls));
check((int)$cost->budget($tenant)['spent_micros'] === 0, 'free route spends nothing');

// Cache: identical request never reaches a provider.
$calls = [];
$engine->run($tenant, 'copy', ['brief' => 'uno'], 'job:2:copy', 'sys', $validate);
check($calls === [], 'cache hit avoids provider call');
check((int)$db->query("SELECT COUNT(*) FROM ai_calls WHERE cache_hit=1")->fetchColumn() === 1, 'cache hit traced');

// Circuit breaker: after 3 failing attempts the model is skipped for 5 minutes.
for ($i = 0; $i < 2; $i++) $engine->run($tenant, 'copy', ['brief' => 'cb'.$i], 'job:3:copy', 'sys', $validate);
$open = $db->query('SELECT open_until FROM provider_health WHERE model_id='.(int)$free1['id'])->fetchColumn();
check($open !== null, 'breaker opened');
check(!in_array($free1['id'], array_column($engine->candidates($tenant, 'copy'), 'id'), true), 'open breaker excludes model');
$calls = [];
$engine->run($tenant, 'copy', ['brief' => 'after'], 'job:4:copy', 'sys', $validate);
check($calls === ['gemma'], 'breaker skips failing model');

// Invalid output is not accepted as a result: falls through, and when all free fail, paid needs authorization.
$db->exec('UPDATE provider_health SET open_until=NULL, consecutive_failures=0');
$bad = fn(array $p, array $payload) => $payload['model'] === 'deepseek-chat' ? $ok : ['status' => 200, 'body' => ['choices' => [['message' => ['content' => '{"caption":""}']]]]];
$engine = new IntelligenceEngine($db, $cost, $config, $bad);
// Without the platform's spend grant a paid route is not even offered for client approval.
expect(RuntimeException::class, fn() => $engine->run($tenant, 'copy', ['brief' => 'paid?'], 'job:5:copy', 'sys', $validate), 'paid route blocked without operator grant');
check((int)$db->query("SELECT COUNT(*) FROM ai_calls WHERE error_class='spend_not_authorized'")->fetchColumn() >= 1, 'blocked call traced');
check((int)$db->query("SELECT COUNT(*) FROM cost_authorizations")->fetchColumn() === 0, 'no client approval requested for unpayable route');
$db->prepare('UPDATE ai_models SET verified_at=UTC_DATE() WHERE id=?')->execute([$paid['id']]);
$guard = new SpendGuard($db);
$root = ['id' => 1, 'platform_admin' => true, 'tenant' => 0, 'role' => 'owner'];
$grant = $guard->requestGrant($root, ['payer' => 'platform', 'tenant_id' => 0, 'provider' => 'deepseek', 'model' => 'deepseek-chat', 'operation' => 'chat',
    'max_total_micros' => 100_000, 'max_per_request_micros' => 10_000, 'ceiling_basis' => 'prepaid_no_autoreload', 'ceiling_amount_micros' => 1_000_000,
    'ceiling_evidence' => 'Saldo prepago sin recarga automática (panel del proveedor)', 'ceiling_attested_at' => gmdate('Y-m-d'),
    'expires_at' => gmdate('Y-m-d', time() + 30 * 86400), 'sample_units' => 4000]);
$guard->approveGrant($grant, $root, (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$grant")->fetchColumn());
expect(AuthorizationRequired::class, fn() => $engine->run($tenant, 'copy', ['brief' => 'paid?'], 'job:5:copy', 'sys', $validate), 'paid route blocked by default policy');
check((int)$db->query("SELECT COUNT(*) FROM ai_calls WHERE status='blocked' AND cost_class='unknown'")->fetchColumn() >= 1, 'unknown route traced as blocked');

// With client approval policy, approve the pending request and rerun: real cost reconciled.
$cost->setPolicy($tenant, 'client_approval', 1_000_000, 0);
$cost->setPolicy(0, 'block', 10_000_000, 0);
try { $engine->run($tenant, 'copy', ['brief' => 'paid?'], 'job:5:copy', 'sys', $validate); } catch (AuthorizationRequired $e) { $auth = $e->authorizationId; }
check(isset($auth) && $auth > 0, 'authorization requested with estimate '.($e->estimatedMicros ?? '?'));
$cost->decide($auth, $tenant, true, 1, false);
$out = $engine->run($tenant, 'copy', ['brief' => 'paid?'], 'job:5:copy', 'sys', $validate);
check((int)$db->query("SELECT spent_micros FROM spend_grants WHERE id=$grant")->fetchColumn() === 540, 'operator grant settled with real usage');
$b = $cost->budget($tenant);
// 1000 in * 0.30 + 200 out * 1.20 per Mtok = 300 + 240 micros
check((int)$b['spent_micros'] === 540 && (int)$b['reserved_micros'] === 0, 'paid cost reconciled from usage '.json_encode($b));

// Tenant-level model restriction.
$db->prepare('INSERT INTO ai_model_access(tenant_id,model_id,allowed) VALUES(?,?,0)')->execute([$tenant, $free2['id']]);
check(!in_array($free2['id'], array_column($engine->candidates($tenant, 'copy'), 'id'), true), 'tenant model restriction');

// Legacy entry point keeps working through the engine.
$c = ['allow_api' => true, 'engine' => new IntelligenceEngine($db, $cost, $config, fn() => $ok), 'tenant' => $tenant, 'task_ref' => 'task:9', 'reserve_attempt' => fn() => null];
check(intelligence_run('copy', ['brief' => 'legacy'], $c)['headline'] === 'Titular', 'intelligence_run delegates to engine');

echo "Intelligence engine integration OK (".test_checks()." checks)\n";
