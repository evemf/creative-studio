<?php
declare(strict_types=1);
// Agent builder screen over HTTP: roles (viewer blocked, editor runs and approves writes, admin
// configures and approves costs), templates, versions, escaping, CSRF and tenant isolation.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/AgentRuntime.php';
$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A'); $B = test_tenant($db, 'Cliente B');
// Specialist configuration is reserved to the platform operator; a tenant admin only runs and approves.
$pwAd = http_user($db, $A, 'admin-a@example.test', 'admin', true);
$pwTa = http_user($db, $A, 'tenant-admin-a@example.test', 'admin');
$pwEd = http_user($db, $A, 'editor-a@example.test', 'editor');
$pwV = http_user($db, $A, 'viewer-a@example.test', 'viewer');
$pwB = http_user($db, $B, 'admin-b@example.test', 'admin');
$db->exec("UPDATE ai_models SET enabled=1 WHERE provider='ollama' AND model IN ('qwen3.5:9b','qwen3.5:4b')");
$m9 = (int)$db->query("SELECT id FROM ai_models WHERE model='qwen3.5:9b'")->fetchColumn();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A, 'Sakura', '']); $brand = (int)$db->lastInsertId();
$env = new HttpEnv($db);
$v = new HttpClient($env); $v->login('viewer-a@example.test', $pwV);
check($v->get('ai-agents.php')['status'] === 403, 'viewer blocked');
$ad = new HttpClient($env); $ad->login('admin-a@example.test', $pwAd);
$r = $ad->get('ai-agents.php');
check($r['status'] === 200 && str_contains($r['body'], 'Crear desde una plantilla') && (str_contains($r['body'], 'qwen3.5:9b') || str_contains($r['body'], 'Qwen 3.5 9B')), 'operator sees templates and models');
$ta = new HttpClient($env); $ta->login('tenant-admin-a@example.test', $pwTa);
check(!str_contains($ta->get('ai-agents.php')['body'], 'Crear desde una plantilla'), 'tenant admin cannot configure specialists');
check($ad->request('POST', 'ai-agents.php', ['action' => 'template', 'template' => 'copywriter', 'model_id' => (string)$m9])['status'] === 403, 'CSRF required');
$r = $ad->post('ai-agents.php', ['action' => 'template', 'template' => 'copywriter', 'model_id' => (string)$m9, 'agent_key' => '', 'language' => 'es']);
check($r['status'] === 302 && preg_match('/agent=(\d+)/', $r['headers'], $m), 'agent created from template');
$agent = (int)$m[1];
$page = $ad->get("ai-agents.php?agent=$agent")['body'];
check(str_contains($page, 'Redactor publicitario') && str_contains($page, 'Crear un borrador de publicación') && str_contains($page, 'Rendimiento por versión'), 'agent page shows tools and metrics');
$ed = new HttpClient($env); $ed->login('editor-a@example.test', $pwEd);
$r = $ed->post('ai-agents.php', ['action' => 'template', 'template' => 'reviewer', 'model_id' => (string)$m9]);
check(str_contains($r['body'], 'Solo administración'), 'editor cannot configure agents');
$r = $ed->post('ai-agents.php', ['action' => 'run', 'id' => (string)$agent, 'task' => 'Post sobre <script>alert(1)</script> ramen', 'brand' => (string)$brand]);
check($r['status'] === 302 && preg_match('/run=(\d+)/', $r['headers'], $m), 'editor launches a run');
$run = (int)$m[1];
$page = $ed->get("ai-agents.php?run=$run")['body'];
check(str_contains($page, 'En cola') && str_contains($page, '&lt;script&gt;') && !str_contains($page, '<script>alert(1)'), 'run queued, task escaped');
// Simulate the runtime pausing on a write action, then on a cost action.
$db->prepare("UPDATE agent_runs SET status='waiting_approval', pending_action=? WHERE id=?")->execute([json_encode(['tool' => 'draft_publication', 'input' => ['caption' => 'Hola', 'platform' => 'instagram'], 'reason' => 'borrador']), $run]);
check(str_contains($ed->get("ai-agents.php?run=$run")['body'], 'Crear un borrador de publicación'), 'pending action shown');
$ed->post('ai-agents.php', ['action' => 'approve', 'run' => (string)$run, 'note' => '']);
check(agent_run_row($db, $run)['status'] === 'queued' && json_decode(agent_run_row($db, $run)['pending_action'], true)['decision'] === 'approved', 'editor approves a write action');
$db->prepare("UPDATE agent_runs SET status='waiting_approval', pending_action=? WHERE id=?")->execute([json_encode(['tool' => 'create_image', 'input' => ['prompt' => 'ramen'], 'reason' => 'imagen']), $run]);
$r = $ed->post('ai-agents.php', ['action' => 'approve', 'run' => (string)$run, 'note' => '']);
check(str_contains($r['body'], 'aprueba administración') && agent_run_row($db, $run)['status'] === 'waiting_approval', 'editor cannot approve a cost action');
$ad->post('ai-agents.php', ['action' => 'reject', 'run' => (string)$run, 'note' => 'no']);
check(agent_run_row($db, $run)['status'] === 'queued', 'admin rejects');
$b = new HttpClient($env); $b->login('admin-b@example.test', $pwB);
check(!str_contains($b->get("ai-agents.php?run=$run")['body'], 'Ejecución #'.$run) && !str_contains($b->get("ai-agents.php?agent=$agent")['body'], '<code>copywriter</code>'), 'tenant B cannot see A run or agent');
$b->post('ai-agents.php', ['action' => 'cancel', 'run' => (string)$run]);
check(agent_run_row($db, $run)['status'] === 'queued', 'tenant B cannot cancel A run');
$ad->post('ai-agents.php', ['action' => 'cancel', 'run' => (string)$run]);
check(agent_run_row($db, $run)['status'] === 'cancelled', 'owner cancels');
$env->stop();
echo 'HTTP agents OK ('.test_checks()." checks)\n";
