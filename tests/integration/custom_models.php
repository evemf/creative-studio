<?php
declare(strict_types=1);
/**
 * Custom models on Ollama against a real MySQL/MariaDB: validation, Modelfile, build through
 * /api/create reusing the base weights, idempotent rebuild, versioning and rollback, tenant
 * ownership in the Intelligence Engine, native chat contract (thinking, JSON, custom system
 * prompt preserved), evaluation and retirement. Ollama is a declared local fake: no inference.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/CustomModels.php';

$db = test_db_fresh();
$A = test_tenant($db, 'Sakura'); $B = test_tenant($db, 'Otra');
$config = ['ollama_url' => 'http://127.0.0.1:11434', 'ollama_owned_hardware_confirmed' => true, 'generation_free_only' => true];
$db->exec("UPDATE ai_models SET enabled=1 WHERE provider='ollama' AND model IN ('qwen3.5:9b','qwen3.5:4b')");
check(array_column(custom_model_bases($db), 'model') === ['qwen3.5:9b', 'qwen3.5:4b'], 'approved bases are the provisioned Apache-2.0 Qwen models');

// ---- Fake Ollama admin API with layer reuse accounting.
$models = ['qwen3.5:9b' => ['digest' => 'sha256:base9', 'system' => ''], 'qwen3.5:4b' => ['digest' => 'sha256:base4', 'system' => '']];
$calls = [];
$fake = function (string $method, string $path, ?array $body) use (&$models, &$calls): array {
    $calls[] = [$method, $path, $body];
    if ($path === '/api/tags') return ['status' => 200, 'body' => ['models' => array_map(fn($n, $m) => ['name' => $n, 'digest' => $m['digest'], 'size' => 1], array_keys($models), $models)]];
    if ($path === '/api/create') {
        if (!isset($models[$body['from']])) return ['status' => 404, 'body' => ['error' => 'model not found']];
        $models[$body['model']] = ['digest' => 'sha256:'.substr(sha1(json_encode($body)), 0, 12), 'system' => $body['system'], 'from' => $body['from'], 'parameters' => $body['parameters']];
        return ['status' => 200, 'body' => ['status' => 'success']];
    }
    if ($path === '/api/show') return isset($models[$body['model']]) ? ['status' => 200, 'body' => ['system' => $models[$body['model']]['system'], 'modelfile' => 'FROM x']] : ['status' => 404, 'body' => ['error' => 'not found']];
    if ($path === '/api/delete') { $found = isset($models[$body['model']]); unset($models[$body['model']]); return ['status' => $found ? 200 : 404, 'body' => []]; }
    return ['status' => 404, 'body' => []];
};
$ollama = new OllamaAdmin('http://127.0.0.1:11434', $fake);
expect(RuntimeException::class, fn() => OllamaAdmin::fromConfig(['ollama_url' => 'https://ollama.example.com']), 'public Ollama URL cannot be administered');

// ---- Validation.
$def = ['slug' => 'copy-catala', 'name' => 'Copy en català', 'specialization' => 'Textos breus per a xarxes socials en català', 'method' => 'instructions', 'base_model' => 'qwen3.5:9b',
    'system_prompt' => "Ets una redactora publicitària experta en català. Escriu frases breus, properes i sense anglicismes.", 'parameters' => ['temperature' => '0.7', 'top_p' => '0.9', 'num_ctx' => '8192'],
    'think' => 'off', 'eval_cases' => [['prompt' => 'Escriu un eslògan per a una cafeteria', 'language' => 'ca', 'max_words' => 15, 'must_avoid' => ['coffee']]]];
expect(InvalidArgumentException::class, fn() => custom_model_save($db, $A, 1, ['base_model' => 'llama-unknown'] + $def), 'unapproved base refused');
expect(InvalidArgumentException::class, fn() => custom_model_save($db, $A, 1, ['parameters' => ['temperature' => 5]] + $def), 'out-of-range parameter refused');
expect(InvalidArgumentException::class, fn() => custom_model_save($db, $A, 1, ['parameters' => ['mirostat_eta' => 1]] + $def), 'unknown parameter refused');
expect(InvalidArgumentException::class, fn() => custom_model_save($db, $A, 1, ['method' => 'lora'] + $def), 'LoRA needs an adapter path');
expect(InvalidArgumentException::class, fn() => custom_model_save($db, $A, 1, ['method' => 'finetune'] + $def), 'full training is not offered');
$id = custom_model_save($db, $A, 1, $def);
expect(InvalidArgumentException::class, fn() => custom_model_save($db, $A, 1, $def), 'duplicate slug refused');
expect(InvalidArgumentException::class, fn() => custom_model_row($db, $B, $id), 'tenant B cannot read A model');

// ---- Build: Modelfile, create from base (weights reused), verification, registration.
$r = custom_model_build($db, $config, $A, 1, $id, $ollama);
check($r['version'] === 1 && $r['ollama_name'] === "studio/t$A-copy-catala:v1", 'version 1 built as '.$r['ollama_name']);
$create = array_values(array_filter($calls, fn($c) => $c[1] === '/api/create'))[0][2];
check($create['from'] === 'qwen3.5:9b' && !isset($create['files']) && $create['parameters']['temperature'] === 0.7, 'created FROM the base model (no weight files uploaded)');
$v = $db->query('SELECT * FROM custom_model_versions WHERE id='.$r['version_id'])->fetch();
check(str_starts_with($v['modelfile'], "FROM qwen3.5:9b\nPARAMETER temperature 0.7") && str_contains($v['modelfile'], 'SYSTEM """Ets una') && $v['base_digest'] === 'sha256:base9', 'Modelfile and base digest recorded');
$ai = $db->query('SELECT * FROM ai_models WHERE custom_version_id='.$r['version_id'])->fetch();
check((int)$ai['owner_tenant_id'] === $A && (int)$ai['enabled'] === 1 && $ai['cost_class'] === 'self_hosted' && str_contains($ai['notes'], 'Mismos pesos'), 'registered as tenant-owned self-hosted model');
check(custom_model_build($db, $config, $A, 1, $id, $ollama)['unchanged'] === true, 'same configuration: no new version');
custom_model_save($db, $A, 1, ['parameters' => ['temperature' => '0.3']] + $def, $id);
$r2 = custom_model_build($db, $config, $A, 1, $id, $ollama);
check($r2['version'] === 2 && $db->query('SELECT status FROM custom_model_versions WHERE id='.$r['version_id'])->fetchColumn() === 'superseded', 'edit → version 2, version 1 superseded');
check((int)$db->query('SELECT enabled FROM ai_models WHERE custom_version_id='.$r['version_id'])->fetchColumn() === 0, 'only the active version is enabled');
custom_model_activate($db, $config, $A, 1, $id, $r['version_id'], $ollama);
check((int)$db->query("SELECT active_version_id FROM custom_models WHERE id=$id")->fetchColumn() === $r['version_id'], 'rollback to version 1');
custom_model_activate($db, $config, $A, 1, $id, $r2['version_id'], $ollama);
$ai2 = (int)$db->query('SELECT id FROM ai_models WHERE custom_version_id='.$r2['version_id'])->fetchColumn();

// ---- Intelligence Engine: ownership, explicit use, native contract.
$sent = [];
$transport = function (array $endpoint, array $payload) use (&$sent): array {
    $sent[] = [$endpoint, $payload];
    $answer = str_contains(json_encode($payload['messages'], JSON_UNESCAPED_UNICODE), 'Ets una redactora') ? 'Cafè de veritat, a prop de casa' : 'Generic coffee';
    return ['status' => 200, 'body' => ['message' => ['role' => 'assistant', 'content' => json_encode(['answer' => $answer]), 'thinking' => 'x'], 'prompt_eval_count' => 40, 'eval_count' => 9]];
};
$engineCfg = $config + ['ai_execution_policy' => 'self_hosted'];
$eA = new IntelligenceEngine($db, new CostEngine($db), $engineCfg, $transport);
$eB = new IntelligenceEngine($db, new CostEngine($db), $engineCfg, $transport);
check(!in_array($ai2, array_map('intval', array_column($eA->candidates($A, 'copy'), 'id')), true), 'custom model not used implicitly for generic stages');
check(array_map('intval', array_column($eA->candidates($A, 'copy', '', [$ai2]), 'id')) === [$ai2], 'explicitly assigned custom model available to its tenant');
check($eB->candidates($B, 'copy', '', [$ai2]) === [], 'tenant B cannot use A model even by id');
$out = $eA->run($A, 'copy', ['task' => 'eslògan', 'no_cache' => true], 'test:1', 'Return JSON {"answer": string}.', fn($r) => $r, 300, [$ai2]);
[$ep, $payload] = end($sent);
check(str_ends_with($ep['url'], '/api/chat') && $payload['stream'] === false && $payload['format'] === 'json' && $payload['think'] === false, 'native /api/chat with JSON mode and thinking off');
check(str_starts_with($payload['messages'][0]['content'], 'Ets una redactora') && str_contains($payload['messages'][0]['content'], 'Return JSON'), 'custom system prompt kept before task instructions');
check($out['answer'] === 'Cafè de veritat, a prop de casa', 'answer parsed from native response');
$call = $db->query("SELECT * FROM ai_calls WHERE task_ref='test:1' ORDER BY id DESC LIMIT 1")->fetch();
check((int)$call['tokens_in'] === 40 && (int)$call['tokens_out'] === 9 && (int)$call['cost_micros'] === 0, 'token usage traced at zero cost');

// ---- Evaluation stored per version.
$report = custom_model_evaluate($db, $config, $A, 1, $id, $eA);
check($report[0]['passed'] && $report[0]['checks']['language:ca'] && $report[0]['checks']['avoids:coffee'], 'evaluation checks pass: '.json_encode($report[0]));
check((int)$db->query("SELECT COUNT(*) FROM model_evaluations WHERE model_key='custom:$id:v2'")->fetchColumn() === 3, 'per-case and suite results stored for v2');
$bad = custom_model_score('Generic coffee for everyone', ['language' => 'ca', 'max_words' => 3, 'must_include' => ['cafè'], 'must_avoid' => ['coffee']], true);
check(!$bad['max_words'] && !$bad['includes:cafè'] && !$bad['avoids:coffee'], 'failing answers are scored as failing');

// ---- LoRA is verified, not faked.
$lora = custom_model_save($db, $A, 1, ['slug' => 'lora-test', 'method' => 'lora', 'adapter_ref' => '/models/adapters/brand-voice.gguf'] + $def);
expect(RuntimeException::class, fn() => custom_model_build($db, $config, $A, 1, $lora, $ollama), 'LoRA build waits for the operator import');
check($db->query("SELECT status FROM custom_model_versions WHERE custom_model_id=$lora")->fetchColumn() === 'failed', 'pending LoRA recorded as failed with instructions');
check(str_contains((string)$db->query("SELECT modelfile FROM custom_model_versions WHERE custom_model_id=$lora")->fetchColumn(), 'ADAPTER /models/adapters/brand-voice.gguf'), 'Modelfile with ADAPTER generated for the host');

// ---- Retirement deletes versions from Ollama; base weights untouched.
$left = custom_model_retire($db, $config, $A, 1, $id, $ollama);
check($left === [] && !isset($models["studio/t$A-copy-catala:v1"]) && !isset($models["studio/t$A-copy-catala:v2"]) && isset($models['qwen3.5:9b']), 'versions removed, base kept');
check((int)$db->query("SELECT COUNT(*) FROM ai_models WHERE custom_version_id IS NOT NULL AND enabled=1 AND owner_tenant_id=$A")->fetchColumn() === 0, 'no retired model left enabled');
expect(InvalidArgumentException::class, fn() => custom_model_build($db, $config, $A, 1, $id, $ollama), 'retired model cannot be rebuilt');
echo 'Custom models integration OK ('.test_checks()." checks; Ollama simulado con transporte local declarado)\n";
