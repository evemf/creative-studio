<?php
declare(strict_types=1);
/**
 * End-to-end campaign flow through the real UI, the real CLI worker and the real
 * Intelligence/Cost Engines. The only simulated piece is the LLM endpoint
 * (tests/http/fake_llm.php, a local OpenAI-compatible server): this proves the
 * internal flow, not the quality or availability of any AI provider.
 */
require __DIR__.'/lib.php';

$db = test_db_fresh();
$llmPort = 19000 + random_int(0, 900);
$llm = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$llmPort, __DIR__.'/fake_llm.php'], [1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $p);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $llmPort); $i++) usleep(100000);
$env = new HttpEnv($db, ['allow_api' => true, 'ollama_owned_hardware_confirmed'=>true, 'ollama_url' => 'http://127.0.0.1:'.$llmPort]);
$db->prepare("INSERT INTO ai_models(provider,model,label,cost_class,enabled,kind,capability) VALUES('ollama','simulado','LLM simulado de pruebas','self_hosted',1,'llm','text')")->execute();
$t = test_tenant($db, 'Cliente flujo');
$pw = http_user($db, $t, 'flow@example.test');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, 'Hotel Mar', 'Hotel familiar en Barcelona']);
$brand = (int)$db->lastInsertId();
$db->prepare("INSERT INTO office_workers(tenant_id,role,name,slot) VALUES(?,'copy','Laia',1)")->execute([$t]);

$c = new HttpClient($env);
$c->login('flow@example.test', $pw);
$c->post('index.php', ['action' => 'job', 'formats' => ['reel'], 'language' => 'es', 'brand' => $brand, 'brief' => 'Campaña de cinco reels para enero']);
$job = (int)$db->query("SELECT id FROM jobs WHERE tenant_id=$t")->fetchColumn();
check($job > 0, 'campaña creada desde la interfaz');
$list=$c->get('index.php')['body'];
// Flows separated by origin tabs (since 240dee4): one-off campaigns vs recurring series batches.
check(str_contains($list,'Mis campañas')&&str_contains($list,'Encargos recurrentes')&&str_contains($list,'index.php?origin=series'),'distinción de flujos');
check(str_contains($list,'campaign.php?id='.$job),'la campaña aparece en Mis campañas');
check(!str_contains($c->get('index.php?origin=series')['body'],'campaign.php?id='.$job),'la campaña puntual no aparece entre los encargos recurrentes');
check(str_contains($list,'id="campaign-'.$job.'"'),'campaña puntual visible');
check(!str_contains($c->get('index.php?origin=series')['body'],'id="campaign-'.$job.'"'),'campaña puntual separada de encargos recurrentes');

$worker = function () use ($env): void {
    $out = []; exec('STUDIO_CONFIG='.escapeshellarg($env->configFile).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(TEST_ROOT.'/bin/worker.php').' --max-tasks=20 --seconds=30 2>&1', $out, $code);
    check($code === 0, 'worker CLI termina correctamente: '.implode("\n", $out));
};
$worker();
$j = $db->query("SELECT status,stage,results FROM jobs WHERE id=$job")->fetch();
check($j['status'] === 'review' && (int)$j['stage'] === 7, 'el worker real procesa toda la campaña hasta revisión');
check(isset(json_decode($j['results'], true)['copy']['caption']), 'los entregables quedan en la campaña');
check((int)$db->query("SELECT COUNT(*) FROM ai_calls WHERE tenant_id=$t AND status='ok'")->fetchColumn() >= 4, 'cada llamada de IA queda trazada');
check((int)$db->query("SELECT COALESCE(SUM(cost_micros),0) FROM ai_calls WHERE tenant_id=$t")->fetchColumn() === 0, 'modelo autoalojado: coste cero contabilizado');

$page = $c->get("campaign.php?id=$job")['body'];
check(str_contains($page,'Entregables de la campaña')&&str_contains($page,'quick.php?campaign='.$job.'&amp;piece=0'),'campaign board routes by piece');
check(str_contains($page, 'Pendiente de tu aprobación') && str_contains($page, 'Laia'), 'la página muestra el estado y el profesional asignado');
$shown = visible_text($page);
check(!str_contains($shown, '{"') && !str_contains($shown, 'simulado'), 'sin JSON ni nombres internos de modelos en pantalla');
$copyTask = (int)$db->query("SELECT t.id FROM orch_tasks t JOIN orch_runs r ON r.id=t.run_id WHERE r.job_id=$job AND t.capability='copy'")->fetchColumn();
$c->post("campaign.php?id=$job", ['action' => 'changes', 'task' => $copyTask, 'feedback' => 'Más cercano', 'remember' => 1]);
check((int)$db->query("SELECT COUNT(*) FROM agent_memory WHERE tenant_id=$t AND agent='copy' AND note='Más cercano'")->fetchColumn() === 1, 'la corrección se guarda como aprendizaje de la marca');
$worker();
$caption = json_decode((string)$db->query("SELECT output FROM orch_tasks WHERE id=$copyTask")->fetchColumn(), true)['caption'];
check(str_contains($caption, 'revisado: Más cercano'), 'el copywriter recibe y aplica la petición de cambio');
check((int)$db->query("SELECT COUNT(*) FROM ai_calls WHERE tenant_id=$t AND stage='strategy'")->fetchColumn() === 1, 'la estrategia no se vuelve a generar');
$quality = (int)$db->query("SELECT t.id FROM orch_tasks t JOIN orch_runs r ON r.id=t.run_id WHERE r.job_id=$job AND t.capability='quality'")->fetchColumn();
$c->get("campaign.php?id=$job");
$c->post("campaign.php?id=$job", ['action' => 'approve', 'task' => $quality]);
check($db->query("SELECT status FROM orch_runs WHERE job_id=$job")->fetchColumn() === 'done', 'aprobación desde la interfaz completa la campaña');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE tenant_id=$t AND action='campaign.approve'")->fetchColumn() === 1, 'la aprobación queda auditada');
$c->post('index.php', ['action' => 'handoff', 'id' => $job, 'platform' => 'instagram']);
check((int)$db->query("SELECT COUNT(*) FROM publications WHERE tenant_id=$t AND status='draft'")->fetchColumn() === 1, 'la campaña aprobada genera el borrador de publicación');

// Calendar idea → draft, without duplicates when prepared twice
check(str_contains($c->get('calendar.php?date=2030-01-10')['body'], 'Reel 1'), 'control: la idea aparece en el calendario antes de prepararla');
$c->get("quick.php?campaign=$job&piece=0");
$before = (int)$db->query("SELECT COUNT(*) FROM publications WHERE tenant_id=$t")->fetchColumn();
$fields = ['brand' => $brand, 'caption' => 'Idea del calendario', 'platform' => 'instagram', 'format' => 'feed', 'scheduled_at' => '2030-01-10T10:00', 'campaign' => $job, 'piece' => 0];
$r1 = $c->post('quick.php', $fields);
$r2 = $c->post('quick.php', $fields);
check((int)$db->query("SELECT COUNT(*) FROM publications WHERE tenant_id=$t")->fetchColumn() === $before + 1, 'preparar dos veces la misma idea no duplica el borrador');
preg_match('/Location: (publish-review\.php\?id=\d+)/', $r1['headers'], $l1); preg_match('/Location: (publish-review\.php\?id=\d+)/', $r2['headers'], $l2);
check(($l1[1] ?? 'a') === ($l2[1] ?? 'b'), 'la segunda vez se abre el borrador existente');
check(str_contains($c->get("quick.php?campaign=$job&piece=0")['headers'], $l1[1] ?? '#'), 'abrir la idea ya preparada lleva a su publicación');
$mapped=(int)$db->query("SELECT publication_id FROM campaign_piece_publications WHERE job_id=$job AND piece=0")->fetchColumn();
check(str_contains($c->get("journey.php?id=$mapped")['body'],"campaign.php?id=$job#piece-0"),'publication returns to its original campaign piece');
check(str_contains($c->get("publish-review.php?id=$mapped")['body'],"campaign.php?id=$job#piece-0"),'review returns to the same campaign piece');
check(str_contains($c->get("campaign.php?id=$job")['body'],"publish-review.php?id=$mapped"),'campaign opens the existing publication after handoff');
$cal = $c->get('calendar.php?date=2030-01-10')['body'];
check(substr_count($cal, 'Reel 1') === 0, 'el calendario no muestra la idea ya convertida en publicación');

$env->stop();
proc_terminate($llm); proc_close($llm);
echo 'HTTP campaign flow OK ('.test_checks()." checks; LLM simulado local)\n";
