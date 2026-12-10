<?php
declare(strict_types=1);
/**
 * Agent collaboration on a real MySQL/MariaDB: delegation (inline child runs, depth, cycles,
 * child approval with parent waiting), agents bound to campaign stages executed by the real
 * orchestrator DAG, reviewer returning work with feedback, and learning from corrections and
 * approvals. The model is a declared local script; tools, data and orchestration are real.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/OrchestratorRuntime.php';

$db = test_db_fresh();
$A = test_tenant($db, 'Sakura');
$db->prepare('INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)')->execute([$A, 'a@test', 'x']); $ua = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Sakura Ramen', 'Restaurante japonés']); $bA = (int)$db->lastInsertId();
$db->exec("UPDATE ai_models SET enabled=1 WHERE provider='ollama' AND model IN ('qwen3.5:9b','qwen3.5:4b')");
$m9 = (int)$db->query("SELECT id FROM ai_models WHERE model='qwen3.5:9b'")->fetchColumn();
$config = ['ollama_url' => 'http://127.0.0.1:11434', 'ollama_owned_hardware_confirmed' => true, 'generation_free_only' => true];
knowledge_add($db, $A, $bA, null, 'manual', 'Manual', "Tono\n\nHablamos de tú. Nunca decimos «barato».");

// Scripted model: behaviour per agent (identified by its name in the system prompt) and transcript.
$calls = []; $reviewRound = 0;
$cite = function (array $ctx): ?string { foreach ($ctx['transcript'] as $s) if (isset($s['result']['result']['hits'][0])) return $s['result']['result']['hits'][0]['citation']; return null; };
$did = fn(array $ctx, string $tool) => (bool)array_filter($ctx['transcript'], fn($s) => ($s['tool'] ?? '') === $tool && ($s['kind'] ?? '') === 'tool_result');
$brain = function (string $system, array $ctx) use ($cite, $did, &$reviewRound): array {
    $who = preg_match('/^Eres «([^»]+)»/u', $system, $m) ? $m[1] : '?';
    switch ($who) {
        case 'Coordinador de proyecto':
            if (!$did($ctx, 'delegate')) return ['action' => 'tool', 'tool' => 'delegate', 'input' => ['agent_key' => 'copywriter', 'task' => 'Post del ramen de miso', 'context' => 'Lanzamiento de otoño']];
            $r = array_values(array_filter($ctx['transcript'], fn($s) => ($s['tool'] ?? '') === 'delegate' && ($s['kind'] ?? '') === 'tool_result'));
            return ['action' => 'final', 'output' => ['plan' => ['Copy encargado al redactor'], 'deliverables' => [json_encode($r[0]['result']['output'] ?? null, JSON_UNESCAPED_UNICODE)]]];
        case 'Coordinador circular':
            return $did($ctx, 'delegate') ? ['action' => 'final', 'output' => ['plan' => ['x'], 'deliverables' => ['y']]] : ['action' => 'tool', 'tool' => 'delegate', 'input' => ['agent_key' => 'circular', 'task' => 'Yo mismo']];
        case 'Redactor publicitario':
            if (str_contains($ctx['task'], 'Borrador') && !$did($ctx, 'draft_publication')) return ['action' => 'tool', 'tool' => 'draft_publication', 'input' => ['caption' => 'Ramen de otoño', 'platform' => 'instagram']];
            if (!$did($ctx, 'knowledge_search')) return ['action' => 'tool', 'tool' => 'knowledge_search', 'input' => ['query' => 'tono']];
            $fix = str_contains($ctx['task'], 'Revisor') ? ' Reserva tu mesa.' : '';
            return ['action' => 'final', 'output' => ['caption' => 'Ven a probar el ramen de miso, te esperamos'.$fix.' ['.$cite($ctx).']', 'headline' => 'Ramen de otoño', 'cta' => 'Reserva', 'hashtags' => ['#ramen']]];
        case 'Estratega':
            if (!$did($ctx, 'knowledge_search')) return ['action' => 'tool', 'tool' => 'knowledge_search', 'input' => ['query' => 'tono de la marca']];
            return ['action' => 'final', 'output' => ['objectives' => ['Llenar mesas entre semana'], 'audience' => 'Vecinos de Gràcia', 'pillars' => ['Producto', 'Equipo', 'Barrio'],
                'calendar' => [['title' => 'Ramen de otoño', 'type' => 'reel', 'date' => '2030-10-01', 'platforms' => ['instagram'], 'caption' => 'Hola']], 'platform_strategy' => 'Reels semanales ['.$cite($ctx).']']];
        case 'Guionista':
            return ['action' => 'final', 'output' => ['hook' => '¿Ramen en 3 minutos?', 'scenes' => [['duration_seconds' => 5, 'narration' => 'Así preparamos el caldo', 'visual' => 'Olla humeante', 'shot' => 'plano medio', 'on_screen_text' => 'Caldo de 12 h', 'transition' => 'corte']], 'cta' => 'Reserva']];
        case 'Director creativo':
            return ['action' => 'final', 'output' => ['palette' => ['#233c35', '#c69b61'], 'typography' => 'Fraunces', 'composition' => 'Centrada en el cuenco', 'image_prompts' => ['Steaming miso ramen bowl, natural light, no text']]];
        case 'Revisor de calidad':
            $reviewRound++;
            if (!$did($ctx, 'knowledge_search')) return ['action' => 'tool', 'tool' => 'knowledge_search', 'input' => ['query' => 'tono']];
            $caption = (string)($ctx['input']['previous_stages']['copy']['caption'] ?? '');
            return str_contains($caption, 'Reserva tu mesa')
                ? ['action' => 'final', 'output' => ['decision' => 'aprobar', 'issues' => ['Cumple el manual ['.$cite($ctx).']']]]
                : ['action' => 'final', 'output' => ['decision' => 'corregir', 'issues' => ['Falta invitar a reservar mesa, como pide el manual ['.$cite($ctx).']'], 'return_to' => ['copy']]];
    }
    return ['action' => 'final', 'output' => ['x' => 'y']];
};
$transport = function (array $endpoint, array $payload) use (&$calls, $brain): array {
    $ctx = json_decode($payload['messages'][1]['content'], true);
    $calls[] = $payload['messages'][0]['content'];
    return ['status' => 200, 'body' => ['message' => ['content' => json_encode($brain($payload['messages'][0]['content'], $ctx), JSON_UNESCAPED_UNICODE)], 'prompt_eval_count' => 50, 'eval_count' => 20]];
};
$engine = new IntelligenceEngine($db, new CostEngine($db), $config, $transport);
$tick = fn() => agent_runs_tick($db, $config, null, 5, fn() => $engine, ['embedder' => null]);

// ---- 1. Delegation.
$copy = agent_from_template($db, $A, $ua, 'copywriter', $m9);
$coord = agent_from_template($db, $A, $ua, 'coordinator', $m9);
$r1 = agent_run_create($db, $A, $coord, $ua, 'Prepara el lanzamiento del ramen de otoño', $bA);
$tick();
$row = agent_run_row($db, $r1);
$child = $db->query("SELECT * FROM agent_runs WHERE parent_run_id=$r1")->fetch();
check($row['status'] === 'done' && $child && (int)$child['agent_id'] === $copy && $child['status'] === 'done', 'coordinator delegated to the copywriter and finished: '.$row['status']);
check(str_contains((string)$row['output'], 'ramen de miso') && str_contains(json_encode(agent_run_steps($db, $A, $r1), JSON_UNESCAPED_UNICODE), '"child_run":'.$child['id']), 'child delivery reached the coordinator');
check(in_array('knowledge_search', array_column(agent_run_steps($db, $A, (int)$child['id']), 'tool'), true), 'child used its own tools and knowledge');
$circ = agent_create($db, $A, $ua, ['agent_key' => 'circular', 'name' => 'Coordinador circular', 'specialty' => 'Pruebas'], ['instructions' => 'Agente de prueba que intenta delegar en sí mismo.', 'model_id' => $m9,
    'tools' => ['delegate'], 'knowledge' => ['enabled' => false], 'quality' => ['output_fields' => [['name' => 'plan', 'type' => 'list', 'required' => true], ['name' => 'deliverables', 'type' => 'list', 'required' => true]]]]);
$r2 = agent_run_create($db, $A, $circ, $ua, 'Bucle', $bA);
$tick();
check(str_contains(json_encode(agent_run_steps($db, $A, $r2), JSON_UNESCAPED_UNICODE), 'Delegación circular') && !$db->query("SELECT COUNT(*) FROM agent_runs WHERE parent_run_id=$r2")->fetchColumn(), 'circular delegation refused');
// Child needing approval: the parent waits and resumes after the decision.
$calls = [];
$r3 = agent_run_create($db, $A, $coord, $ua, 'Borrador del lanzamiento', $bA);
$db->exec("UPDATE agent_runs SET task='Borrador del lanzamiento' WHERE id=$r3");
$brainTask = 'Borrador del lanzamiento';
$tick();
$childR = $db->query("SELECT * FROM agent_runs WHERE parent_run_id=$r3")->fetch();
// the coordinator forwards 'Post del ramen de miso'; make the child ask for a draft
check($childR !== false, 'child created');
$db->exec("UPDATE agent_runs SET status='waiting_approval', pending_action='".json_encode(['tool' => 'draft_publication', 'input' => ['caption' => 'Ramen de otoño', 'platform' => 'instagram'], 'reason' => 'x'])."' WHERE id=".(int)$childR['id']);
$db->exec("UPDATE agent_runs SET status='waiting_children', pending_action='".json_encode(['tool' => 'delegate', 'child_run' => (int)$childR['id'], 'input' => ['agent_key' => 'copywriter', 'task' => 'x']])."' WHERE id=$r3");
$tick();
check(agent_run_row($db, $r3)['status'] === 'waiting_children', 'parent keeps waiting while the child waits for approval');
agent_run_decide($db, $A, (int)$childR['id'], $ua, true);
$tick(); $tick();
check(agent_run_row($db, (int)$childR['id'])['status'] === 'done' && (int)$db->query("SELECT COUNT(*) FROM publications WHERE tenant_id=$A")->fetchColumn() === 1, 'approved child action executed');
check(agent_run_row($db, $r3)['status'] === 'done', 'parent resumed with the child result and finished');

// ---- 2. Agents bound to campaign stages inside the real orchestrator DAG, with reviewer returns.
foreach (['strategist' => 'strategy', 'scriptwriter' => 'script', 'creative_director' => 'creative', 'reviewer' => 'review'] as $tpl => $stage) {
    $id = agent_from_template($db, $A, $ua, $tpl, $m9);
    agent_bind_stage($db, $A, $ua, $id, $stage);
}
agent_bind_stage($db, $A, $ua, $copy, 'copy');
expect(InvalidArgumentException::class, fn() => agent_bind_stage($db, $A, $ua, $copy, 'nope'), 'unknown stage refused');
$cfg = $config + ['_agent_engine' => $engine, '_agent_overrides' => ['embedder' => null]];
$stub = ['research' => fn() => ['status' => 'unverified', 'sources' => []], 'media' => fn() => ['status' => 'awaiting_assets', 'reason' => 'test']];
$o = new Orchestrator($db, $stub + orch_executors($db, $cfg), 10);
$run = $o->createRun($A, $bA, orch_campaign_spec(), ['brief' => 'Campaña de otoño del ramen de miso']);
$n = 0; while ($o->tick() !== null && ++$n < 40);
$tasks = $db->query("SELECT task_key,status,output,revisions FROM orch_tasks WHERE run_id=$run")->fetchAll(PDO::FETCH_UNIQUE);
check($tasks['quality']['status'] === 'waiting_approval', 'campaign reached human approval: '.json_encode(array_map(fn($t) => $t['status'], $tasks)));
foreach (['strategy' => 'strategist', 'script' => 'scriptwriter', 'copy' => 'copywriter', 'creative' => 'creative-director'] as $k => $key)
    check((json_decode($tasks[$k]['output'], true)['_agent']['agent'] ?? '') === $key, "$k produced by the bound agent $key");
check((int)$tasks['copy']['revisions'] >= 1 && str_contains($tasks['copy']['output'], 'Reserva tu mesa'), 'reviewer returned the copy and the copywriter corrected it');
$quality = json_decode($tasks['quality']['output'], true);
check(($quality['review']['decision'] ?? '') === 'aprobar', 'final review approved by the reviewer agent');
check(str_contains(json_encode(json_decode($tasks['strategy']['output'], true), JSON_UNESCAPED_UNICODE), '[S'), 'strategy grounded in the brand knowledge with a citation');
$writes = $db->query("SELECT COUNT(*) FROM agent_run_steps s JOIN agent_runs r ON r.id=s.run_id WHERE r.idempotency_key LIKE 'orch:%' AND s.kind='approval_request'")->fetchColumn();
check((int)$writes === 0, 'campaign agents never pause for approvals (read-only tools)');

// ---- 3. Learning: corrections become memory of the bound agent; approved copy becomes an example.
$db->prepare('INSERT INTO agent_memory(tenant_id,brand_id,agent,note) VALUES(?,?,?,?)')->execute([$A, $bA, 'copy', 'Usa siempre el nombre del barrio en las publicaciones.']);
$qid = (int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$run AND task_key='quality'")->fetchColumn();
$o->approve($A, $qid, $ua);
knowledge_sync_signals($db);
check((int)$db->query("SELECT COUNT(*) FROM knowledge_sources WHERE tenant_id=$A AND kind='memory' AND agent_key='copywriter' AND body LIKE '%barrio%'")->fetchColumn() === 1, 'stage correction stored as the copywriter memory');
check((int)$db->query("SELECT COUNT(*) FROM knowledge_sources WHERE tenant_id=$A AND kind='approved_example' AND origin LIKE 'orch_task:%'")->fetchColumn() === 1, 'approved campaign copy stored as an approved example');
$hits = knowledge_search($db, $A, 'barrio publicaciones', ['brand' => $bA, 'agent' => 'copywriter']);
check(in_array('memory', array_column($hits['hits'], 'kind'), true), 'the copywriter retrieves what it learned');
echo 'Agent collaboration OK ('.test_checks()." checks; modelo guionizado con transporte local declarado; orquestador, herramientas y datos reales)\n";
