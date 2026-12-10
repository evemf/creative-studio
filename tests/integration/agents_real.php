<?php
declare(strict_types=1);
/**
 * Real agent run on the private Ollama (qwen3.5 + Qwen3-Embedding), on the *_test database only:
 * a copywriter reads the brand manual with knowledge_search and delivers a cited caption in Spanish.
 *   bash bin/ollama-tunnel.sh usuario@contabo
 *   STUDIO_TEST_OLLAMA_URL=http://127.0.0.1:11434 php tests/integration/agents_real.php   [STUDIO_TEST_AGENT_MODEL=qwen3.5:4b]
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/AgentRuntime.php';
$url = rtrim((string)getenv('STUDIO_TEST_OLLAMA_URL'), '/');
if (!preg_match('~^http://(127\.0\.0\.1|localhost):\d{2,5}$~D', $url)) { echo "BLOCKED: Ollama no disponible: configura STUDIO_TEST_OLLAMA_URL (túnel local al servidor propio)\n"; exit(77); }
$model = getenv('STUDIO_TEST_AGENT_MODEL') ?: 'qwen3.5:4b';
$config = ['ollama_url' => $url, 'ollama_owned_hardware_confirmed' => true, 'generation_free_only' => true, 'embedding_model' => 'qwen3-embedding:0.6b'];
$db = test_db_fresh();
$A = test_tenant($db, 'Real');
$db->prepare('INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)')->execute([$A, 'r@test', 'x']); $u = (int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Sakura Ramen', 'Restaurante japonés en Barcelona']); $b = (int)$db->lastInsertId();
$db->prepare("UPDATE ai_models SET enabled=1 WHERE provider='ollama' AND model=?")->execute([$model]);
$mid = (int)$db->query("SELECT id FROM ai_models WHERE provider='ollama' AND model=".$db->quote($model))->fetchColumn();
knowledge_add($db, $A, $b, null, 'manual', 'Manual de tono', "Tono de voz\n\nHablamos de tú, con frases cortas y cercanas. Nunca usamos la palabra «barato». Siempre invitamos a reservar mesa.");
knowledge_index_tick($db, $config, 5);
$agent = agent_from_template($db, $A, $u, 'copywriter', $mid, ['language' => 'es']);
$run = agent_run_create($db, $A, $agent, $u, 'Escribe una publicación de Instagram para anunciar el ramen de miso de otoño.', $b);
$t0 = hrtime(true);
agent_runs_tick($db, $config, $A, 1);
$secs = (hrtime(true) - $t0) / 1e9;
$row = agent_run_row($db, $run);
$steps = agent_run_steps($db, $A, $run);
foreach ($steps as $s) printf("  %2d %-16s %-18s %s %s\n", $s['n'], $s['kind'], $s['tool'] ?? '', $s['ok'] ? 'ok' : 'FALLO', $s['ms'] !== null ? $s['ms'].' ms' : '');
printf("Estado %s en %.1f s · %d iteraciones · %d herramientas\nEntrega: %s\nCalidad: %s\n", $row['status'], $secs, $row['iterations'], $row['tool_calls'], $row['output'], $row['quality']);
check(in_array('knowledge_search', array_column($steps, 'tool'), true), 'the real model used the knowledge tool');
check(in_array($row['status'], ['done', 'needs_review'], true), 'the run delivered (done or needs_review with reasons)');
check($row['status'] !== 'done' || json_decode((string)$row['quality'], true)['passed'], 'done only with quality passed');
echo 'Agent real run OK ('.test_checks()." checks; $model real vía Ollama)\n";
