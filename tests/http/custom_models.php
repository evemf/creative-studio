<?php
declare(strict_types=1);
// Custom models screen over HTTP: admin-only, tenant isolation of definitions and Modelfiles,
// platform scope only for superadministration, CSRF, and an honest message without Ollama.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/CustomModels.php';
$db = test_db_fresh();
$A = test_tenant($db, 'Cliente A'); $B = test_tenant($db, 'Cliente B');
$pwA = http_user($db, $A, 'admin-a@example.test', 'admin');
$pwE = http_user($db, $A, 'editor-a@example.test', 'editor');
$pwB = http_user($db, $B, 'admin-b@example.test', 'admin');
$pwR = http_user($db, $A, 'root@example.test', 'owner', true);
$db->exec("UPDATE ai_models SET enabled=1 WHERE provider='ollama' AND model IN ('qwen3.5:9b','qwen3.5:4b')");
$env = new HttpEnv($db);
$e = new HttpClient($env); $e->login('editor-a@example.test', $pwE);
check($e->get('custom-models.php')['status'] === 403, 'editors cannot manage models');
$a = new HttpClient($env); $a->login('admin-a@example.test', $pwA);
$r = $a->get('custom-models.php?edit=0');
check($r['status'] === 200 && str_contains($r['body'], 'No es un reentrenamiento') && str_contains($r['body'], 'Ollama no disponible'), 'honest method explanation and Ollama status');
check(str_contains($r['body'], 'qwen3.5:9b') && !str_contains($r['body'], 'Modelos de plataforma'), 'approved bases listed; no platform scope for client admins');
$form = ['action' => 'save', 'id' => '0', 'slug' => 'copy-ca', 'name' => 'Copy <b>CA</b>', 'specialization' => 'Copys', 'method' => 'instructions', 'base_model' => 'qwen3.5:9b',
    'system_prompt' => 'Ets una redactora experta en català. Respon sempre en català.', 'think' => 'off', 'p_temperature' => '0.6', 'cases' => "Eslògan per a una fleca | ca | 12 | | bakery"];
check($a->request('POST', 'custom-models.php', $form)['status'] === 403, 'CSRF required');
$r = $a->post('custom-models.php', $form);
check($r['status'] === 200 && str_contains($r['body'], 'Definición guardada'), 'definition saved');
check(str_contains($r['body'], 'Copy &lt;b&gt;CA&lt;/b&gt;') && !str_contains($r['body'], 'Copy <b>CA</b>'), 'escaped');
$id = (int)$db->query("SELECT id FROM custom_models WHERE slug='copy-ca'")->fetchColumn();
check(json_decode((string)$db->query("SELECT eval_cases FROM custom_models WHERE id=$id")->fetchColumn(), true)[0]['must_avoid'] === ['bakery'], 'evaluation cases parsed');
$r = $a->post('custom-models.php', ['action' => 'build', 'id' => (string)$id]);
check(str_contains($r['body'], 'servicio privado propio'), 'build refused without private Ollama, with reason');
$db->prepare("INSERT INTO custom_model_versions(custom_model_id,tenant_id,version,ollama_name,modelfile,config_sha256,status,built_by) VALUES(?,?,1,?,?,?, 'superseded',1)")
    ->execute([$id, $A, "studio/t$A-copy-ca:v1", "FROM qwen3.5:9b\nSYSTEM \"\"\"secret A\"\"\"\n", str_repeat('a', 64)]);
$vid = (int)$db->lastInsertId();
$m = $a->get("custom-models.php?modelfile=$vid");
check($m['status'] === 200 && str_contains($m['body'], 'secret A') && str_contains($m['headers'], 'attachment'), 'owner downloads Modelfile');
$b = new HttpClient($env); $b->login('admin-b@example.test', $pwB);
check($b->get("custom-models.php?modelfile=$vid")['status'] === 404, 'tenant B cannot download A Modelfile');
check(!str_contains($b->get('custom-models.php')['body'], 'copy-ca'), 'tenant B does not see A models');
$b->post('custom-models.php', $form + ['id' => (string)$id]);
check($db->query("SELECT name FROM custom_models WHERE id=$id")->fetchColumn() === 'Copy <b>CA</b>', 'tenant B cannot edit A model');
check(!str_contains($b->get('custom-models.php?scope=platform')['body'], 'PLATAFORMA ·'), 'client admin cannot reach platform scope');
$root = new HttpClient($env); $root->login('root@example.test', $pwR);
$r = $root->post('custom-models.php', ['scope' => 'platform', 'slug' => 'base-copy'] + $form);
check(str_contains($r['body'], 'Definición guardada') && (int)$db->query("SELECT tenant_id FROM custom_models WHERE slug='base-copy'")->fetchColumn() === 0, 'superadmin creates a platform model');
$env->stop();
echo 'HTTP custom models OK ('.test_checks()." checks)\n";
