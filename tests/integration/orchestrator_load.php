<?php
declare(strict_types=1);
/**
 * Caso B (volumen): 50 campañas de un mismo cliente procesadas por N workers
 * concurrentes. Mide SOLO la sobrecarga del orquestador y MySQL: los ejecutores
 * simulan 5–40 ms de trabajo. No mide tiempos de IA, voz ni render de vídeo.
 *   STUDIO_LOAD_RUNS (50) STUDIO_LOAD_WORKERS (8)
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/OrchestratorRuntime.php';

$db = test_db_fresh();
$db->exec('CREATE TABLE orch_test_exec (task_id BIGINT NOT NULL, version INT NOT NULL, owner INT NOT NULL, PRIMARY KEY(task_id,version))');
$runsN = max(1, (int)(getenv('STUDIO_LOAD_RUNS') ?: 50));
$workers = max(1, (int)(getenv('STUDIO_LOAD_WORKERS') ?: 8));
$t = test_tenant($db, 'Óscar (carga)');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t, 'Marca', 'ctx']);
$b = (int)$db->lastInsertId();
$o = new Orchestrator($db, [], 50);
$spec = array_map(fn($x) => array_diff_key($x, ['approval' => 1]), orch_campaign_spec());
$start = microtime(true);
for ($i = 0; $i < $runsN; $i++) $o->createRun($t, $b, $spec, ['brief' => "Reel $i"], ['idempotency_key' => "load:$i"]);
$created = microtime(true) - $start;
$start = microtime(true);
$procs = []; $pipes = [];
for ($i = 0; $i < $workers; $i++) $procs[$i] = proc_open([PHP_BINARY, __DIR__.'/helpers/orch_worker.php', 'loop', '300'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], null, getenv());
$err = '';
foreach ($procs as $i => $p) { stream_get_contents($pipes[$i][1]); $err .= stream_get_contents($pipes[$i][2]); proc_close($p); }
$elapsed = microtime(true) - $start;
$tasks = $runsN * count($spec);
check($err === '', 'workers sin errores: '.$err);
check((int)$db->query("SELECT COUNT(*) FROM orch_runs WHERE status='done'")->fetchColumn() === $runsN, "$runsN campañas completadas");
check((int)$db->query('SELECT COUNT(*) FROM orch_test_exec')->fetchColumn() === $tasks, "$tasks tareas ejecutadas exactamente una vez");
$retries = (int)$db->query("SELECT COUNT(*) FROM orch_events WHERE type IN ('task.retry','task.failed','task.lease_expired')")->fetchColumn();
check($retries === 0, 'sin reintentos espurios por concurrencia');
printf("Load OK: %d campañas, %d tareas, %d workers · alta %.2fs · procesado %.2fs · %.1f tareas/s (solo orquestación)\n", $runsN, $tasks, $workers, $created, $elapsed, $tasks / $elapsed);
