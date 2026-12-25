<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/OrchestratorRuntime.php';

$db = test_db_fresh();
$db->exec('CREATE TABLE orch_test_exec (task_id BIGINT NOT NULL, version INT NOT NULL, owner INT NOT NULL, PRIMARY KEY(task_id,version))');
$t1 = test_tenant($db, 'Orq A');
$t2 = test_tenant($db, 'Orq B');
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?),(?,?,?)")->execute([$t1, 'Marca A', 'ctx', $t2, 'Marca B', 'ctx']);
$b1 = (int)$db->query("SELECT id FROM brands WHERE tenant_id=$t1")->fetchColumn();
$b2 = (int)$db->query("SELECT id FROM brands WHERE tenant_id=$t2")->fetchColumn();
$caps = ['strategy', 'research', 'script', 'copy', 'creative', 'media', 'quality'];
$calls = [];
$ok = function (array $t, array $ctx) use (&$calls): array { $calls[] = $t['task_key']; return ['key' => $t['task_key'], 'saw' => array_keys($ctx['previous']), 'feedback' => $ctx['feedback']]; };
$o = new Orchestrator($db, array_fill_keys($caps, $ok), 10);
$status = fn(int $run) => $db->query("SELECT task_key,status FROM orch_tasks WHERE run_id=$run")->fetchAll(PDO::FETCH_KEY_PAIR);
$drain = function (Orchestrator $o, ?int $tenant = null) { $n = 0; while ($o->tick($tenant) !== null) if (++$n > 200) break; return $n; };
$spec = orch_campaign_spec();
$dump = fn(int $run) => json_encode($db->query("SELECT task_key,status,attempts,available_at,lease_expires_at,error,UTC_TIMESTAMP() now FROM orch_tasks WHERE run_id=$run")->fetchAll(), JSON_UNESCAPED_UNICODE);

// 1. Graph validation
expect(OrchestratorError::class, fn() => Orchestrator::validateGraph([['key' => 'a', 'capability' => 'copy', 'deps' => ['b']], ['key' => 'b', 'capability' => 'copy', 'deps' => ['a']]]), 'ciclo rechazado');
expect(OrchestratorError::class, fn() => Orchestrator::validateGraph([['key' => 'a', 'capability' => 'copy', 'deps' => ['zz']]]), 'dependencia desconocida rechazada');
expect(OrchestratorError::class, fn() => Orchestrator::validateGraph([['key' => 'a', 'capability' => 'copy'], ['key' => 'a', 'capability' => 'copy']]), 'clave repetida rechazada');
expect(OrchestratorError::class, fn() => $o->createRun($t1, $b2, $spec), 'no se crea una campaña con la marca de otro cliente');

// 2. Ready set and parallel branches
$run = $o->createRun($t1, $b1, $spec, ['brief' => 'Lanzamiento'], ['idempotency_key' => 'k1']);
check($o->createRun($t1, $b1, $spec, [], ['idempotency_key' => 'k1']) === $run, 'creación idempotente');
check((int)$db->query("SELECT COUNT(*) FROM orch_runs")->fetchColumn() === 1, 'una sola campaña por clave');
$st = $status($run);
check($st['strategy'] === 'ready' && $st['research'] === 'pending', 'solo la raíz empieza preparada');
for ($i = 0; $i < 3; $i++) $o->tick();
$st = $status($run);
check($st['copy'] === 'ready' && $st['creative'] === 'ready', 'copy y dirección creativa se habilitan en paralelo');
$drain($o);
$st = $status($run);
check($st['quality'] === 'waiting_approval' && $st['media'] === 'done', 'calidad queda pendiente de aprobación humana: '.json_encode($db->query("SELECT task_key,status,error,attempts,available_at FROM orch_tasks WHERE run_id=$run")->fetchAll()));
$media = $o->task((int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$run AND task_key='media'")->fetchColumn());
$saw = json_decode($media['output'], true)['saw'];
sort($saw);
check($saw === ['copy', 'creative', 'research', 'script', 'strategy'], 'el montaje recibe los entregables de todos sus antecesores');
check($o->run($t1, $run)['status'] === 'running', 'campaña en curso mientras espera aprobación');
check($o->run($t2, $run) === null, 'otro cliente no ve la campaña');
$quality = (int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$run AND task_key='quality'")->fetchColumn();
expect(OrchestratorError::class, fn() => $o->approve($t2, $quality, 1), 'otro cliente no puede aprobar');
$o->approve($t1, $quality, 1);
check($o->run($t1, $run)['status'] === 'done', 'campaña completada tras aprobar');
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE tenant_id=$t1 AND kind='orch.done'")->fetchColumn() === 1, 'notificación de campaña completada');

// 3. Partial regeneration: only the task and its descendants
$copy = (int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$run AND task_key='copy'")->fetchColumn();
$before = $db->query("SELECT task_key,output FROM orch_tasks WHERE run_id=$run")->fetchAll(PDO::FETCH_KEY_PAIR);
expect(OrchestratorError::class, fn() => $o->regenerate($t2, $copy, 'x'), 'otro cliente no puede regenerar');
$reset = $o->regenerate($t1, $copy, 'Más directo, menos adjetivos', 1);
check(count($reset) === 3, 'se reinician copy, montaje y calidad (3 tareas)');
$st = $status($run);
check($st['strategy'] === 'done' && $st['script'] === 'done' && $st['creative'] === 'done' && $st['copy'] === 'ready' && $st['media'] === 'pending', 'el resto de la campaña se conserva');
$calls = [];
$drain($o);
check($calls === ['copy', 'media', 'quality'], 'solo se ejecutan las tareas afectadas');
$after = $db->query("SELECT task_key,output FROM orch_tasks WHERE run_id=$run")->fetchAll(PDO::FETCH_KEY_PAIR);
check($after['strategy'] === $before['strategy'] && $after['creative'] === $before['creative'], 'entregables anteriores intactos');
check(json_decode($after['copy'], true)['feedback'] === 'Más directo, menos adjetivos', 'el profesional recibe la corrección');
check(count($o->versions($t1, $copy)) === 2 && $o->versions($t2, $copy) === [], 'versiones conservadas y aisladas');

// 3b. Restore an earlier version: the deliverable returns, its descendants are redone
$o->restoreVersion($t1, $copy, 1, 1);
check($o->task($copy)['output'] === $before['copy'], 'versión anterior del copy restaurada');
check($status($run)['media'] === 'ready' && $status($run)['quality'] === 'pending', 'las tareas dependientes se rehacen a partir de la versión restaurada');
expect(OrchestratorError::class, fn() => $o->restoreVersion($t2, $copy, 1), 'otro cliente no puede restaurar');
check(count($o->versions($t1,$copy))===3,'restaurar crea una nueva versión trazable');
$activeMedia=$o->claim($t1,['media']);check($activeMedia!==null,'montaje dependiente en ejecución');
expect(OrchestratorError::class,fn()=>$o->regenerate($t1,$copy,'cambio concurrente'),'regeneración no descarta trabajo en ejecución');
expect(OrchestratorError::class,fn()=>$o->restoreVersion($t1,$copy,2),'restauración no descarta trabajo en ejecución');
check($o->task((int)$activeMedia['id'])['status']==='running','se mantiene la ejecución original');
$o->complete((int)$activeMedia['id'],$ok($activeMedia,$o->context((int)$activeMedia['id'])));
$drain($o);
$o->approve($t1, $quality, 1);

// 4. Retries with backoff, then failure, without blocking other branches
$fails = 0;
$flaky = new Orchestrator($db, ['strategy' => function () use (&$fails) { $fails++; throw new RuntimeException('Provider unavailable'); }] + array_fill_keys($caps, $ok), 10);
$r2 = $o->createRun($t1, $b1, $spec);
$sid = (int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$r2 AND task_key='strategy'")->fetchColumn();
$flaky->tick();
$row = $o->task($sid);
check($row['status'] === 'ready' && (int)$row['attempts'] === 1, 'error transitorio: se programa reintento');
check((int)$db->query("SELECT TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),available_at) FROM orch_tasks WHERE id=$sid")->fetchColumn() >= 25, 'reintento con espera (backoff)');
check($flaky->tick() === null, 'no se reintenta antes de tiempo');
for ($i = 0; $i < 2; $i++) { $db->exec("UPDATE orch_tasks SET available_at='".Orchestrator::AVAILABLE_NOW."' WHERE id=$sid"); $flaky->tick(); }
check($o->task($sid)['status'] === 'failed' && $fails === 3, 'tras 3 intentos queda como incidencia');
check($o->run($t1, $r2)['status'] === 'failed', 'campaña marcada con incidencia');
check(!str_contains((string)$o->task($sid)['error'], 'Provider'), 'el error mostrado no expone detalles técnicos');
$o->resume($t1, $r2);
$drain($o);
check($status($r2)['quality'] === 'waiting_approval', 'reanudar continúa sin repetir trabajo previo '.$dump($r2));

// 5. Permanent errors fail at once; authorization blocks and resumes
$cfgErr = new Orchestrator($db, ['strategy' => fn() => throw new RuntimeException('API disabled')] + array_fill_keys($caps, $ok), 10);
$r3 = $o->createRun($t1, $b1, $spec);
$cfgErr->tick();
$s3 = $o->task((int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$r3 AND task_key='strategy'")->fetchColumn());
check($s3['status'] === 'failed' && (int)$s3['attempts'] === 1 && str_contains($s3['error'], 'desactivada'), 'error de configuración: sin reintentos y con mensaje comprensible');
$auth = new Orchestrator($db, ['strategy' => fn() => throw new AuthorizationRequired(7, 2500)] + array_fill_keys($caps, $ok), 10);
$r4 = $o->createRun($t1, $b1, $spec);
$auth->tick();
$s4 = (int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$r4 AND task_key='strategy'")->fetchColumn();
check($o->task($s4)['status'] === 'blocked' && $o->task($s4)['block_reason'] === 'authorization', 'operación de pago bloqueada hasta autorización');
check($o->tick() === null, 'una tarea bloqueada no se ejecuta');
$ref = Orchestrator::ref($o->task($s4));
task_ref_requeue($db, $t1, $ref);
check($o->task($s4)['status'] === 'ready', 'al aprobar el coste la tarea continúa');

// 6. Cancellation discards late results
$r5 = $o->createRun($t1, $b1, $spec);
$w = new Orchestrator($db, array_fill_keys($caps, $ok), 10, 'worker-late');
$claimed = $w->claim($t1);
check($claimed !== null, 'tarea reclamada');
$o->cancel($t1, (int)$claimed['run_id']);
check($w->complete((int)$claimed['id'], ['late' => true]) === false, 'el resultado tardío de una campaña cancelada se descarta');
foreach ([$r3, $r4] as $r) $o->cancel($t1, $r);

// 7. Crash recovery with a real process killed mid-task (Caso H)
$r6 = $o->createRun($t1, $b1, $spec);
$p = proc_open([PHP_BINARY, __DIR__.'/helpers/orch_worker.php', 'hang'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, getenv());
$line = (string)fgets($pipes[1]);
$hung = (int)trim($line);
if ($hung <= 0) { proc_terminate($p, 9); $diag = 'stdout='.json_encode($line).' stderr='.json_encode(stream_get_contents($pipes[2])); } else $diag = '';
check($hung > 0 && $o->task($hung)['status'] === 'running', 'worker hijo reclama una tarea '.$diag.' '.json_encode($db->query("SELECT id,status,available_at,UTC_TIMESTAMP() now FROM orch_tasks WHERE run_id=$r6 AND task_key='strategy'")->fetch()));
check($o->recoverExpired() === 0, 'una tarea con lease vigente no se roba');
// Clock jump simulation: the lease looks expired but the worker is alive (holds its liveness lock).
$db->exec("UPDATE orch_tasks SET lease_expires_at=UTC_TIMESTAMP()-INTERVAL 1 HOUR WHERE id=$hung");
check($o->recoverExpired() === 0 && $o->task($hung)['status'] === 'running', 'un worker vivo no pierde su tarea aunque el reloj salte');
proc_terminate($p, 9); proc_close($p);
// The server releases the lock when it notices the closed connection: wait for that observable fact.
$freed = false;
for ($i = 0; $i < 200 && !$freed; $i++) { $freed = $db->query("SELECT IS_USED_LOCK(CONCAT(DATABASE(),':orch:',$hung)) IS NULL")->fetchColumn() == 1; if (!$freed) usleep(25000); }
check($freed, 'la caída del proceso libera su bloqueo de vida');
$db->exec("UPDATE orch_tasks SET lease_expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id=$hung"); // simulates the timeout elapsing
check($o->recoverExpired() === 1 && $o->task($hung)['status'] === 'ready', 'tarea interrumpida recuperada');
$db->exec("UPDATE orch_tasks SET available_at='".Orchestrator::AVAILABLE_NOW."' WHERE id=$hung");
$drain($o, $t1);
check($status($r6)['quality'] === 'waiting_approval' && (int)$o->task($hung)['attempts'] === 2, 'la campaña termina tras la caída (2 intentos) '.$dump($r6));
check((int)$db->query("SELECT COUNT(*) FROM orch_task_versions WHERE task_id=$hung")->fetchColumn() === 1, 'sin entregables duplicados tras la recuperación');

// 8. Concurrency: 6 OS processes, 8 campaigns, every task executed exactly once
$db->exec('DELETE FROM orch_test_exec');
$runs = [];
$flat = array_map(fn($t) => array_diff_key($t, ['approval' => 1]), $spec);
for ($i = 0; $i < 8; $i++) $runs[] = $o->createRun($i % 2 ? $t2 : $t1, $i % 2 ? $b2 : $b1, $flat);
$procs = []; $outs = [];
for ($i = 0; $i < 6; $i++) $procs[$i] = proc_open([PHP_BINARY, __DIR__.'/helpers/orch_worker.php', 'loop', '40'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $outs[$i], null, getenv());
$total = 0; $errors = '';
foreach ($procs as $i => $proc) { $total += (int)stream_get_contents($outs[$i][1]); $errors .= stream_get_contents($outs[$i][2]); proc_close($proc); }
check($errors === '', 'ningún worker concurrente falla: '.$errors);
$ids = implode(',', $runs);
check((int)$db->query("SELECT COUNT(*) FROM orch_runs WHERE id IN ($ids) AND status='done'")->fetchColumn() === 8, '8 campañas completadas por 6 procesos '.json_encode($db->query("SELECT t.run_id,t.task_key,t.status,t.attempts,t.available_at,t.lease_expires_at,t.error,UTC_TIMESTAMP() now FROM orch_tasks t WHERE t.run_id IN ($ids) AND t.status<>'done'")->fetchAll(), JSON_UNESCAPED_UNICODE).' total='.$total);
check($total === 56 && (int)$db->query('SELECT COUNT(*) FROM orch_test_exec')->fetchColumn() === 56, 'cada una de las 56 tareas se ejecutó exactamente una vez');
check((int)$db->query('SELECT COUNT(DISTINCT owner) FROM orch_test_exec')->fetchColumn() > 1, 'el trabajo se repartió entre procesos');

// 9. Per-tenant concurrency limit
$lim = new Orchestrator($db, array_fill_keys($caps, $ok), 1, 'lim-1');
$lim2 = new Orchestrator($db, array_fill_keys($caps, $ok), 1, 'lim-2');
$ra = $o->createRun($t2, $b2, $spec); $rb = $o->createRun($t2, $b2, $spec);
check($lim->claim($t2) !== null && $lim2->claim($t2) === null, 'límite de tareas simultáneas por cliente');
$db->exec("UPDATE orch_tasks SET status='cancelled' WHERE run_id IN ($ra,$rb)");

// 10. Quality returns work to the responsible professional (bounded)
$badCopy = function (array $t, array $ctx) { return $ctx['feedback'] === '' ? ['caption' => ''] : ['caption' => 'ok', 'headline' => 'h', 'cta' => 'c', 'hashtags' => ['a']]; };
$good = [
    'strategy' => fn() => ['objectives' => ['o'], 'audience' => 'a', 'pillars' => ['p'], 'calendar' => [['title' => 't']]],
    'research' => fn() => ['status' => 'unverified', 'sources' => []],
    'script' => fn() => ['hook' => 'h', 'cta' => 'c', 'scenes' => [['duration_seconds' => 5, 'narration' => 'n', 'visual' => 'v']]],
    'copy' => $badCopy,
    'creative' => fn() => ['palette' => ['#fff'], 'typography' => 't', 'composition' => 'c'],
    'media' => fn(array $t, array $ctx) => media_agent(['previous' => $ctx['previous']]),
    'quality' => fn(array $t, array $ctx) => orch_quality($ctx['previous']),
];
$q = new Orchestrator($db, $good, 10);
$r7 = $q->createRun($t1, $b1, $spec);
$drain($q, $t1);
$copy7 = $o->task((int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$r7 AND task_key='copy'")->fetchColumn());
check((int)$copy7['revisions'] === 1 && json_decode($copy7['output'], true)['caption'] === 'ok', 'el supervisor devuelve el texto al copywriter y se corrige');
check($status($r7)['quality'] === 'waiting_approval', 'tras la corrección la campaña vuelve a revisión');
check((int)$db->query("SELECT COUNT(*) FROM orch_events WHERE run_id=$r7 AND type='task.returned'")->fetchColumn() === 1, 'la devolución queda registrada');

// 11. Run budget
$db->prepare("INSERT INTO ai_calls(tenant_id,task_ref,stage,status,cost_micros) VALUES(?,?,?,?,?)")->execute([$t1, 'orch:999999:1:v1', 'strategy', 'ok', 5]);
$r8 = $o->createRun($t1, $b1, $spec, [], ['budget_micros' => 100]);
$db->prepare("INSERT INTO ai_calls(tenant_id,task_ref,stage,status,cost_micros) VALUES(?,?,?,?,?)")->execute([$t1, "orch:$r8:0:v1", 'strategy', 'ok', 150]);
$o->tick($t1);
$s8 = $o->task((int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$r8 AND task_key='strategy'")->fetchColumn());
check($s8['status'] === 'blocked' && $s8['block_reason'] === 'budget', 'presupuesto de campaña agotado bloquea nuevas tareas');

// 12. Legacy jobs are adopted and kept in sync for the existing UI
$db->exec("INSERT INTO jobs(tenant_id,brand_id,brief,results,stage) VALUES($t1,$b1,'Encargo antiguo','".json_encode(['strategy' => ['objectives' => 'x']])."',1)");
$jid = (int)$db->lastInsertId();
$o2 = new Orchestrator($db, array_fill_keys($caps, $ok), 10);
orch_reconcile($db, $o2, $t1);
$rj = (int)$db->query("SELECT id FROM orch_runs WHERE job_id=$jid")->fetchColumn();
check($rj > 0 && $status($rj)['strategy'] === 'done' && $status($rj)['research'] === 'ready', 'encargo existente adoptado conservando etapas hechas');
orch_reconcile($db, $o2, $t1);
check((int)$db->query("SELECT COUNT(*) FROM orch_runs WHERE job_id=$jid")->fetchColumn() === 1, 'adopción idempotente');
$db->exec("UPDATE jobs SET status='cancelled' WHERE id=$jid");
orch_reconcile($db, $o2, $t1);
check($o->run($t1, $rj)['status'] === 'cancelled', 'cancelar desde la interfaz cancela la campaña');
$db->exec("UPDATE jobs SET status='queued' WHERE id=$jid");
orch_reconcile($db, $o2, $t1);
$drain($o2, $t1);
$j = $db->query("SELECT status,stage,results FROM jobs WHERE id=$jid")->fetch();
check($j['status'] === 'review' && (int)$j['stage'] === 7 && isset(json_decode($j['results'], true)['copy']), 'reanudar desde la interfaz completa y sincroniza el encargo');

// 13. Real executors without AI configured: user-facing failure, no retry storm
$real = orchestrator($db, ['allow_api' => false, 'monthly_api_calls' => 0]);
$r9 = $real->createRun($t2, $b2, $spec);
$real->tick($t2);
$s9 = $o->task((int)$db->query("SELECT id FROM orch_tasks WHERE run_id=$r9 AND task_key='strategy'")->fetchColumn());
check($s9['status'] === 'failed' && (int)$s9['attempts'] === 1, 'ruta real sin IA configurada: incidencia inmediata y comprensible');

echo 'Orchestrator integration OK ('.test_checks()." checks)\n";
