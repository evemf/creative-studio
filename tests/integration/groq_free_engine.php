<?php
declare(strict_types=1);
// Groq as the free primary text engine: free-plan verification from the provider's own limits,
// 'free' policy (never paid), Ollama as a bounded fallback, JSON/low-reasoning payload, and 429 handling.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/GroqFreeTier.php';

$db = test_db_fresh();
$cost = new CostEngine($db);
$tenant = test_tenant($db, 'Cliente Groq');
$validate = fn(array $o) => stage_result('copy', $o);
$ok = ['status' => 200, 'body' => ['choices' => [['message' => ['content' => '{"caption":"Hola","headline":"Titular","cta":"Lee","hashtags":["#a"]}']]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20]], 'headers' => []];

// Pure helpers.
check(rate_limit_wait(['retry-after' => '3']) === 3.0, 'retry-after seconds');
check(abs(rate_limit_wait(['x-ratelimit-remaining-tokens' => '0', 'x-ratelimit-reset-tokens' => '7.66s']) - 7.66) < .001, 'token window reset');
check(rate_limit_wait(['x-ratelimit-remaining-requests' => '0', 'x-ratelimit-reset-requests' => '2m59.56s']) > 179, 'daily window reset');
check(rate_limit_wait(['x-ratelimit-remaining-requests' => '5', 'x-ratelimit-reset-requests' => '2m']) === null, 'no wait while quota remains');
check(groq_limits_are_free(groq_rate_limits(['x-ratelimit-limit-requests' => '1000', 'x-ratelimit-limit-tokens' => '8000'])), 'free plan limits recognised');
check(!groq_limits_are_free(groq_rate_limits(['x-ratelimit-limit-requests' => '500000', 'x-ratelimit-limit-tokens' => '250000'])), 'developer plan limits are not free');
check(!groq_limits_are_free(groq_rate_limits([])), 'missing headers are not evidence');
check(intelligence_policy(['ai_execution_policy' => 'nonsense']) === 'self_hosted', 'unknown policy fails closed');
$p = groq_chat_payload(['model' => 'openai/gpt-oss-120b', 'inference' => null], ['model' => 'x', 'messages' => [['role' => 'system', 'content' => 'Respond JSON only']], 'max_tokens' => 10]);
check($p['response_format'] === ['type' => 'json_object'] && $p['reasoning_effort'] === 'low', 'groq payload uses JSON mode and low reasoning');
$p = groq_chat_payload(['model' => 'llama', 'inference' => null], ['model' => 'x', 'messages' => [['role' => 'user', 'content' => 'hola']], 'max_tokens' => 10]);
check(!isset($p['response_format']) && !isset($p['reasoning_effort']), 'no JSON mode when the task does not ask for JSON');

// Free-plan verification: enabled but unattested route is blocked until the probe confirms free limits.
// The migration enables the catalogue row but cannot attest it.
$row = $db->query("SELECT id,enabled,billing_attestation,inference FROM ai_models WHERE provider='groq' AND model='openai/gpt-oss-120b'")->fetch();
check($row && (int)$row['enabled'] === 1 && $row['billing_attestation'] === null && str_contains((string)$row['inference'], 'low'), 'migration enables Groq without attesting it');
$groqId = (int)$row['id'];
$db->exec("UPDATE ai_models SET enabled=0 WHERE provider<>'groq' OR id<>$groqId");
$ollama = test_model($db, 'self_hosted', ['provider' => 'ollama', 'model' => 'local-a', 'quality' => 4, 'priority' => 90]);
$ollama2 = test_model($db, 'self_hosted', ['provider' => 'ollama', 'model' => 'local-b', 'quality' => 3, 'priority' => 80]);
$paid = test_model($db, 'paid', ['provider' => 'deepseek', 'model' => 'deepseek-chat', 'input_micros_per_mtok' => 300_000, 'output_micros_per_mtok' => 1_200_000, 'quality' => 5]);
$config = ['generation_free_only' => false, 'ai_execution_policy' => 'free', 'ollama_role' => 'fallback', 'groq_free_key_sha256' => hash('sha256', 'k-groq'), 'provider_keys' => ['groq' => 'k-groq', 'deepseek' => 'k-ds'],
    'ollama_url' => 'http://eveliax-ollama:11434', 'ollama_owned_hardware_confirmed' => true, 'ollama_private_docker_confirmed' => true];
$engine = new IntelligenceEngine($db, $cost, $config, fn() => $ok);
$ids = array_column($engine->candidates($tenant, 'copy'), 'id');
check(!in_array($groqId, $ids, true), 'unverified Groq route is not offered');
check(!in_array((int)$paid['id'], $ids, true), 'free policy never offers a paid route');

$probes = 0;
$free = function (string $key) use (&$probes) { $probes++; return ['status' => 200, 'headers' => ['x-ratelimit-limit-requests' => '1000', 'x-ratelimit-limit-tokens' => '8000']]; };
$unconfirmed = array_replace($config, ['groq_free_key_sha256' => '']);
check(groq_free_tier_refresh($db, $unconfirmed, true, $free)['state'] === 'unconfirmed' && $probes === 0, 'unconfirmed key cannot make even a probe');
check(groq_free_tier_refresh($db, $config, false, $free)['state'] === 'free', 'probe confirms free-plan quota after operator confirmation');
$row = $db->query("SELECT billing_attestation,daily_request_limit,billing_evidence FROM ai_models WHERE id=$groqId")->fetch();
check($row['billing_attestation'] === 'provider_hard_limit' && (int)$row['daily_request_limit'] === 1000 && str_contains($row['billing_evidence'], '8000'), 'attestation and provider ceiling recorded');
check(groq_free_tier_refresh($db, $config, false, $free)['state'] === 'skipped' && $probes === 1, 'probe runs at most once per interval');
check(!str_contains((string)$row['billing_evidence'], 'k-groq'), 'the key never reaches stored evidence');
$blocked = new IntelligenceEngine($db, $cost, $unconfirmed, fn() => $ok);
check(!in_array($groqId, array_column($blocked->candidates($tenant, 'copy'), 'id'), true), 'old quota evidence cannot bypass explicit confirmation');
$rotated = array_replace($config, ['provider_keys' => ['groq' => 'rotated-test-key'], 'groq_free_key_sha256' => hash('sha256', 'rotated-test-key')]);
$blocked = new IntelligenceEngine($db, $cost, $rotated, fn() => $ok);
check(!in_array($groqId, array_column($blocked->candidates($tenant, 'copy'), 'id'), true), 'old quota evidence does not authorize a new key');

$ids = array_column($engine->candidates($tenant, 'copy'), 'id');
check($ids === [$groqId, (int)$ollama['id'], (int)$ollama2['id']], 'Groq first, Ollama as fallback: '.json_encode($ids));
$primary = new IntelligenceEngine($db, $cost, ['ollama_role' => 'primary'] + $config, fn() => $ok);
check(array_column($primary->candidates($tenant, 'copy'), 'id')[0] === (int)$ollama['id'], 'operator can promote Ollama back to primary');

// Groq answers: one request with the Groq-specific payload.
$sent = [];
$engine = new IntelligenceEngine($db, $cost, $config, function (array $p, array $payload) use (&$sent, $ok) { $sent[] = $payload; return $ok; });
check($engine->run($tenant, 'copy', ['brief' => 'uno', 'no_cache' => true], 'g:1', 'Respond JSON', $validate)['headline'] === 'Titular', 'Groq result accepted');
check(count($sent) === 1 && ($sent[0]['reasoning_effort'] ?? '') === 'low' && ($sent[0]['response_format']['type'] ?? '') === 'json_object', 'Groq payload sent');

// Data minimisation: contact data and secrets in brand documents never reach the external provider.
$sent = [];
$engine = new IntelligenceEngine($db, $cost, $config, function (array $p, array $payload) use (&$sent, $ok) { $sent[] = $payload; return $ok; });
$engine->run($tenant, 'copy', ['brief' => 'Contacto: ana.perez@example.org, +34 612 345 678, clave gsk_abcdefghijklmnopqrstuvwxyz; @marca en https://marca.example/2024', 'no_cache' => true], 'g:pii', 'Respond JSON', $validate);
$user = $sent[0]['messages'][1]['content'];
check(!str_contains($user, 'ana.perez@') && !str_contains($user, '612 345 678') && !str_contains($user, 'gsk_abc'), 'personal data and secrets redacted for Groq');
$brief = json_decode($user, true)["brief"] ?? "";
check(str_contains($brief, "@marca") && str_contains($brief, "https://marca.example/2024"), "public handles and URLs kept");

// Invented offer: one repair naming the claim, then a clean answer; the grounding source is the original context.
$sent = [];
$invented = ['status' => 200, 'body' => ['choices' => [['message' => ['content' => '{"caption":"Reserva una consulta gratuïta de 15 min","headline":"Automatitza","cta":"Reserva","hashtags":["#a"]}']]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20]]];
$engine = new IntelligenceEngine($db, $cost, $config, function (array $p, array $payload) use (&$sent, $ok, $invented) { $sent[] = $payload; return str_contains($payload['messages'][1]['content'], '"repair"') ? $ok : $invented; });
$out = intelligence_run('copy', ['brief' => 'Automatitzar tasques', 'no_cache' => false], ['allow_api' => true, 'engine' => $engine, 'tenant' => $tenant, 'task_ref' => 'g:offer']);
$repairs = array_values(array_filter($sent, static fn($x) => str_contains($x['messages'][1]['content'], '"repair"')));
check($out['caption'] === 'Hola' && count($repairs) === 1, 'invented offer repaired with one bounded repair request');
$repairContext = json_decode($repairs[0]['messages'][1]['content'], true);
check(str_contains($repairContext['repair'], 'consulta gratuïta'), 'repair names the invented claim');
check($repairContext['no_cache'] === true, 'repair explicitly disables cache even when the initial context did not');

// Tokens-per-minute 429 with a short reset: one wait and retry on the same route, no failover.
$sent = [];
$engine = new IntelligenceEngine($db, $cost, $config, function (array $p, array $payload) use (&$sent, $ok) {
    $sent[] = $payload['model'];
    return count($sent) === 1 ? ['status' => 429, 'body' => [], 'headers' => ['retry-after' => '0.3']] : $ok;
});
check($engine->run($tenant, 'copy', ['brief' => 'dos', 'no_cache' => true], 'g:2', 'Respond JSON', $validate)['headline'] === 'Titular' && $sent === ['openai/gpt-oss-120b', 'openai/gpt-oss-120b'], 'short 429 retried once on Groq');

// Daily ceiling exhausted: fail over to Ollama, and keep Groq closed until the provider's reset.
$sent = [];
$engine = new IntelligenceEngine($db, $cost, $config, function (array $p, array $payload) use (&$sent, $ok) {
    $sent[] = $payload['model'];
    return $payload['model'] === 'openai/gpt-oss-120b' ? ['status' => 429, 'body' => [], 'headers' => ['x-ratelimit-remaining-requests' => '0', 'x-ratelimit-reset-requests' => '2h0m0s']] : $ok;
});
check($engine->run($tenant, 'copy', ['brief' => 'tres', 'no_cache' => true], 'g:3', 'Respond JSON', $validate)['headline'] === 'Titular' && $sent === ['openai/gpt-oss-120b', 'local-a'], 'daily 429 falls back to Ollama: '.json_encode($sent));
$open = $db->query("SELECT TIMESTAMPDIFF(MINUTE,UTC_TIMESTAMP(),open_until) FROM provider_health WHERE model_id=$groqId")->fetchColumn();
check((int)$open >= 115, 'Groq stays closed until its daily window reopens ('.$open.' min)');
check(!in_array($groqId, array_column($engine->candidates($tenant, 'copy'), 'id'), true), 'closed Groq route skipped by later jobs');

// Slow Ollama: at most two attempts in a worker, never every local model in turn.
$db->exec('DELETE FROM provider_health');
$sent = [];
$engine = new IntelligenceEngine($db, $cost, $config, function (array $p, array $payload) use (&$sent) { $sent[] = $payload['model']; return ['status' => 0, 'body' => [], 'headers' => []]; });
$extra = test_model($db, 'self_hosted', ['provider' => 'ollama', 'model' => 'local-c', 'quality' => 3, 'priority' => 75]);
try { $engine->run($tenant, 'copy', ['brief' => 'cuatro', 'no_cache' => true], 'g:4', 'Respond JSON', $validate); check(false, 'all down must fail'); }
catch (RuntimeException $e) { check(count(array_filter($sent, fn($m) => str_starts_with($m, 'local-'))) === 2, 'Ollama attempts bounded: '.json_encode($sent)); }

// Plan change: limits no longer look free → attestation revoked, route blocked again.
$db->exec('DELETE FROM provider_health');
$dev = fn(string $k) => ['status' => 200, 'headers' => ['x-ratelimit-limit-requests' => '500000', 'x-ratelimit-limit-tokens' => '250000']];
check(groq_free_tier_refresh($db, $config, true, $dev)['state'] === 'not_free', 'developer plan detected');
check(!in_array($groqId, array_column($engine->candidates($tenant, 'copy'), 'id'), true), 'Groq blocked once the key is no longer on the free plan');
// Provider unreachable: no decision, no repeated probing on every tick.
$probes = 0; $down = function (string $k) use (&$probes) { $probes++; return ['status' => 0, 'headers' => []]; };
$db->exec("UPDATE ai_models SET billing_evidence=NULL WHERE id=$groqId");
check(groq_free_tier_refresh($db, $config, false, $down)['state'] === 'unavailable' && groq_free_tier_refresh($db, $config, false, $down)['state'] === 'skipped' && $probes === 1, 'unreachable provider retried later, not every tick');
$db->exec("UPDATE ai_models SET billing_evidence='Groq: comprobación del plan pendiente (".gmdate('Y-m-d H:i', time() - 7200)." UTC)' WHERE id=$groqId");
check(groq_free_tier_refresh($db, $config, false, $free)['state'] === 'free', 'pending check retried after an hour');
$bad = fn(string $k) => ['status' => 400, 'headers' => []];
$db->exec("UPDATE ai_models SET billing_evidence=NULL WHERE id=$groqId");
check(groq_free_tier_refresh($db, $config, true, $bad)['state'] === 'unavailable', 'a rejected probe is no evidence that the plan changed');
check(groq_free_tier_refresh($db, ['provider_keys' => []], true, $down)['state'] === 'no_key', 'no key, no request');

// Regression: in Coolify the env hash is defined but empty. A confirmation saved from the panel must
// survive the worker's refresh and reloads instead of the route showing as blocked again.
$coolify = array_replace($config, ['groq_free_key_sha256' => '']);
check(groq_free_tier_refresh($db, $coolify, true, $free)['state'] === 'unconfirmed', 'without any confirmation the key stays unconfirmed');
provider_key_confirm($db, 'groq', 'k-groq', 1);
check(groq_free_tier_refresh($db, $coolify, true, $free)['state'] === 'free', 'panel confirmation persists across worker refreshes');
check(groq_free_tier_refresh($db, $coolify, false, $free)['state'] === 'skipped', 'and the daily refresh keeps the attested route');
$row = $db->query("SELECT billing_attestation FROM ai_models WHERE id=$groqId")->fetch();
check($row['billing_attestation'] === 'provider_hard_limit', 'attestation still present after refreshes');
check(in_array($groqId, array_column(intelligence_engine($db, $tenant, $coolify)->candidates($tenant, 'copy'), 'id'), true), 'engine built from the stored confirmation offers Groq');
$swapped = array_replace($coolify, ['provider_keys' => ['groq' => 'another-key']]);
check(!groq_free_key_confirmed(config_with_service_keys($db, $swapped), 'another-key'), 'stored confirmation is bound to the exact key');
check(config_with_service_keys($db, $config)['groq_free_key_sha256'] === hash('sha256', 'k-groq'), 'environment value keeps precedence');
check($db->query("SELECT COUNT(*) FROM provider_key_confirmations WHERE key_sha256 LIKE '%k-groq%'")->fetchColumn() == 0, 'only the hash is stored');

echo "Groq free engine OK (".test_checks()." checks)\n";
