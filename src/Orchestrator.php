<?php
declare(strict_types=1);

/**
 * Persistent multi-agent orchestrator.
 *
 * A run (campaign) is a DAG of tasks. Each task is executed by one specialty
 * (capability) and moves through:
 *   pending → ready → running → (waiting_approval →) done
 *                         ↘ ready (retry with backoff) / failed / blocked
 * Guarantees, all enforced in MySQL so several cron workers can run at once:
 *  - a task is claimed by exactly one worker (conditional UPDATE + lease);
 *  - a crashed worker's lease expires and the task is recovered (bounded attempts);
 *  - a late result from a cancelled/expired lease is discarded (lease owner check);
 *  - regenerating a task resets only that task and its descendants;
 *  - every output is versioned and every transition is logged in orch_events.
 */
final class OrchestratorError extends InvalidArgumentException {}
/** Executor signals a task that must not be retried (configuration, invalid input). */
final class PermanentTaskError extends RuntimeException {}

final class Orchestrator {
    /**
     * "Available now" is a fixed past instant, never the current clock: a task made ready must stay
     * claimable even if the database clock steps backwards (observed under WSL2 time sync, up to
     * several minutes). Only deliberate delays (retry backoff) are expressed relative to the clock.
     */
    public const AVAILABLE_NOW = '2000-01-01 00:00:00';
    /**
     * Liveness of the worker holding a task: a MariaDB named lock owned by its connection.
     * The server releases it when the process dies (connection closed), independently of the
     * wall clock. A lease is only recovered when it has expired AND nobody holds this lock, so a
     * clock jump can never hand a task that is still running to a second worker.
     */
    private const LIVE_LOCK = "CONCAT(DATABASE(),':orch:',%s)";
    public const TERMINAL = ['done', 'failed', 'cancelled'];
    private const MAX_TASKS = 60;
    private const MAX_AUTO_REVISIONS = 2;
    private string $owner;

    /** @param array<string,callable(array $task,array $context):array> $executors */
    public function __construct(private PDO $db, private array $executors = [], private int $tenantConcurrency = 3, ?string $owner = null) {
        $this->owner = $owner ?? substr(gethostname().':'.getmypid().':'.bin2hex(random_bytes(4)), 0, 80);
    }

    public function owner(): string { return $this->owner; }

    // ------------------------------------------------------------------ creation

    /**
     * @param list<array{key:string,capability:string,deps?:list<string>,approval?:bool,max_attempts?:int,timeout?:int,priority?:int}> $tasks
     */
    public function createRun(int $tenant, int $brand, array $tasks, array $input = [], array $opts = []): int {
        return $this->retryDeadlock(fn() => $this->createRunOnce($tenant, $brand, $tasks, $input, $opts));
    }

    private function createRunOnce(int $tenant, int $brand, array $tasks, array $input, array $opts): int {
        self::validateGraph($tasks);
        $key = isset($opts['idempotency_key']) ? substr((string)$opts['idempotency_key'], 0, 120) : null;
        $this->db->beginTransaction();
        try {
            if ($key !== null) {
                $s = $this->db->prepare('SELECT id,tenant_id FROM orch_runs WHERE idempotency_key=? FOR UPDATE');
                $s->execute([$key]);
                if ($row = $s->fetch()) {
                    $this->db->commit();
                    if ((int)$row['tenant_id'] !== $tenant) throw new OrchestratorError('Clave de idempotencia en uso');
                    return (int)$row['id'];
                }
            }
            $s = $this->db->prepare('SELECT 1 FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');
            $s->execute([$brand, $tenant]);
            if (!$s->fetchColumn()) throw new OrchestratorError('Marca no disponible');
            $mode = in_array($opts['mode'] ?? 'assisted', ['manual', 'assisted', 'autonomous'], true) ? ($opts['mode'] ?? 'assisted') : 'assisted';
            $this->db->prepare('INSERT INTO orch_runs(tenant_id,brand_id,job_id,kind,mode,priority,budget_micros,input,idempotency_key,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)')
                ->execute([$tenant, $brand, $opts['job_id'] ?? null, substr((string)($opts['kind'] ?? 'campaign'), 0, 30), $mode, (int)($opts['priority'] ?? 0),
                    isset($opts['budget_micros']) ? max(0, (int)$opts['budget_micros']) : null, json_encode($input, JSON_THROW_ON_ERROR), $key, $opts['user'] ?? null]);
            $run = (int)$this->db->lastInsertId();
            $ids = [];
            $ins = $this->db->prepare('INSERT INTO orch_tasks(run_id,tenant_id,task_key,capability,status,priority,max_attempts,timeout_seconds,requires_approval,input,output) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($tasks as $t) {
                $done = array_key_exists('output', $t);
                $ins->execute([$run, $tenant, $t['key'], $t['capability'], $done ? 'done' : 'pending', (int)($t['priority'] ?? 0),
                    max(1, min(10, (int)($t['max_attempts'] ?? 3))), max(10, min(3600, (int)($t['timeout'] ?? 300))), !empty($t['approval']) ? 1 : 0,
                    isset($t['input']) ? json_encode($t['input'], JSON_THROW_ON_ERROR) : null, $done ? json_encode($t['output'], JSON_THROW_ON_ERROR) : null]);
                $ids[$t['key']] = (int)$this->db->lastInsertId();
                if ($done) $this->db->prepare('INSERT INTO orch_task_versions(task_id,version,output) VALUES(?,1,?)')->execute([$ids[$t['key']], json_encode($t['output'], JSON_THROW_ON_ERROR)]);
            }
            $dep = $this->db->prepare('INSERT INTO orch_deps(task_id,depends_on) VALUES(?,?)');
            foreach ($tasks as $t) foreach ($t['deps'] ?? [] as $d) $dep->execute([$ids[$t['key']], $ids[$d]]);
            $this->event($tenant, $run, null, 'run.created', ['tasks' => count($tasks), 'mode' => $mode]);
            $this->promote($run);
            $this->refreshRun($run);
            $this->db->commit();
            return $run;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** Rejects duplicate keys, unknown dependencies and cycles (Kahn's algorithm). */
    public static function validateGraph(array $tasks): void {
        if (!$tasks || count($tasks) > self::MAX_TASKS) throw new OrchestratorError('Número de tareas no válido');
        $deps = [];
        foreach ($tasks as $t) {
            $k = (string)($t['key'] ?? '');
            if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $k) || isset($deps[$k])) throw new OrchestratorError('Clave de tarea no válida o repetida: '.$k);
            if (!preg_match('/^[a-z][a-z0-9_]{0,29}$/D', (string)($t['capability'] ?? ''))) throw new OrchestratorError('Especialidad no válida');
            $deps[$k] = array_values(array_unique(array_map('strval', $t['deps'] ?? [])));
        }
        $in = array_fill_keys(array_keys($deps), 0);
        foreach ($deps as $k => $list) foreach ($list as $d) {
            if (!isset($deps[$d])) throw new OrchestratorError("Dependencia desconocida: $d");
            if ($d === $k) throw new OrchestratorError('Dependencia circular');
            $in[$k]++;
        }
        $queue = array_keys(array_filter($in, fn($n) => $n === 0));
        $seen = 0;
        while ($queue) {
            $n = array_shift($queue); $seen++;
            foreach ($deps as $k => $list) if (in_array($n, $list, true) && --$in[$k] === 0) $queue[] = $k;
        }
        if ($seen !== count($deps)) throw new OrchestratorError('Dependencia circular');
    }

    // ------------------------------------------------------------------ execution

    /** Claims one ready task atomically. Respects per-tenant concurrency. */
    public function claim(?int $tenant = null, ?array $capabilities = null): ?array {
        return $this->retryDeadlock(fn() => $this->claimOnce($tenant, $capabilities));
    }

    private function claimOnce(?int $tenant, ?array $capabilities): ?array {
        $sql = "SELECT t.id,t.tenant_id,t.run_id FROM orch_tasks t JOIN orch_runs r ON r.id=t.run_id AND r.status='running' JOIN tenants n ON n.id=t.tenant_id AND n.active=1
                WHERE t.status='ready' AND t.available_at<=UTC_TIMESTAMP()";
        $p = [];
        if ($tenant !== null) { $sql .= ' AND t.tenant_id=?'; $p[] = $tenant; }
        if ($capabilities) { $sql .= ' AND t.capability IN ('.implode(',', array_fill(0, count($capabilities), '?')).')'; array_push($p, ...array_values($capabilities)); }
        $sql .= ' ORDER BY r.priority DESC, t.priority DESC, t.id LIMIT 20';
        $s = $this->db->prepare($sql);
        $s->execute($p);
        foreach ($s->fetchAll() as $c) {
            $liveAcquired=false;
            $this->db->beginTransaction();
            try {
                $this->db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$c['tenant_id']]);
                $run=$this->lockRun((int)$c['run_id']);
                if($run['status']!=='running'){$this->db->commit();continue;}
                // A campaign with a hard budget uses one execution lane at a time.
                // Other campaigns and unrestricted independent stages remain concurrent.
                if($run['budget_micros']!==null){
                    $busy=$this->db->prepare("SELECT id FROM orch_tasks WHERE run_id=? AND status='running' LIMIT 1 FOR UPDATE");$busy->execute([$run['id']]);
                    if($busy->fetchColumn()){$this->db->commit();continue;}
                }
                $n = $this->db->prepare("SELECT COUNT(*) FROM orch_tasks WHERE tenant_id=? AND status='running' AND (lease_expires_at>UTC_TIMESTAMP() OR IS_USED_LOCK(".sprintf(self::LIVE_LOCK, 'id').") IS NOT NULL)");
                $n->execute([$c['tenant_id']]);
                if ((int)$n->fetchColumn() >= $this->tenantConcurrency) { $this->db->commit(); continue; }
                $u = $this->db->prepare("UPDATE orch_tasks SET status='running',lease_owner=?,lease_expires_at=UTC_TIMESTAMP()+INTERVAL timeout_seconds SECOND,
                    attempts=attempts+1,started_at=UTC_TIMESTAMP(),error=NULL,block_reason=NULL WHERE id=? AND status='ready' AND available_at<=UTC_TIMESTAMP()");
                $u->execute([$this->owner, $c['id']]);
                if ($u->rowCount() !== 1) { $this->db->commit(); continue; }
                $lock = $this->db->prepare('SELECT GET_LOCK('.sprintf(self::LIVE_LOCK, '?').',0)');
                $lock->execute([$c['id']]);
                if ((int)$lock->fetchColumn() !== 1) { $this->db->rollBack(); continue; }
                $liveAcquired=true;
                $task = $this->task((int)$c['id']);
                $this->assign($task);
                $task = $this->task((int)$c['id']);
                $this->event((int)$task['tenant_id'], (int)$task['run_id'], (int)$task['id'], 'task.started', ['attempt' => (int)$task['attempts'], 'worker' => $task['worker_id']]);
                $this->db->commit();
                return $task;
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                if($liveAcquired)$this->releaseLive((int)$c['id']);
                throw $e;
            }
        }
        return null;
    }

    /** Extends the lease of a long-running task. False if the lease was lost. */
    public function heartbeat(int $taskId): bool {
        $s = $this->db->prepare("UPDATE orch_tasks SET lease_expires_at=UTC_TIMESTAMP()+INTERVAL timeout_seconds SECOND WHERE id=? AND status='running' AND lease_owner=?");
        $s->execute([$taskId, $this->owner]);
        return $s->rowCount() === 1;
    }

    /** Stores the output of a claimed task. Returns false (and discards it) if the lease is no longer ours. */
    public function complete(int $taskId, array $output): bool {
        try { return $this->retryDeadlock(fn() => $this->completeOnce($taskId, $output)); }
        finally { $this->releaseLive($taskId); }
    }

    private function releaseLive(int $taskId): void {
        if ($this->db->inTransaction()) return;
        $this->db->prepare('SELECT RELEASE_LOCK('.sprintf(self::LIVE_LOCK, '?').')')->execute([$taskId]);
    }

    private function completeOnce(int $taskId, array $output): bool {
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT run_id FROM orch_tasks WHERE id=?');$q->execute([$taskId]);$run=$q->fetchColumn();if($run)$this->lockRun((int)$run);
            $s = $this->db->prepare("SELECT * FROM orch_tasks WHERE id=? AND status='running' AND lease_owner=? FOR UPDATE");
            $s->execute([$taskId, $this->owner]);
            $t = $s->fetch();
            if (!$t) { $this->db->commit(); return false; }
            $json = json_encode($output, JSON_THROW_ON_ERROR);
            $status = $t['requires_approval'] ? 'waiting_approval' : 'done';
            $this->db->prepare('UPDATE orch_tasks SET status=?,output=?,lease_owner=NULL,lease_expires_at=NULL,finished_at=UTC_TIMESTAMP(),error=NULL WHERE id=?')->execute([$status, $json, $taskId]);
            $this->db->prepare('INSERT INTO orch_task_versions(task_id,version,output,feedback) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE output=VALUES(output)')
                ->execute([$taskId, $t['version'], $json, json_decode((string)$t['input'], true)['feedback'] ?? null]);
            $this->event((int)$t['tenant_id'], (int)$t['run_id'], $taskId, $status === 'done' ? 'task.done' : 'task.waiting_approval', ['version' => (int)$t['version']]);
            // The supervisor returns work before asking a human to approve it.
            $returned = $this->applyReturns($t, $output);
            if (!$returned) $this->promote((int)$t['run_id']);
            $this->refreshRun((int)$t['run_id']);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** Records a failure of a claimed task: retry with backoff, block, or fail. */
    public function fail(int $taskId, Throwable $error): string {
        try { return $this->retryDeadlock(fn() => $this->failOnce($taskId, $error)); }
        finally { $this->releaseLive($taskId); }
    }

    private function failOnce(int $taskId, Throwable $error): string {
        [$kind, $message] = self::classify($error);
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT run_id FROM orch_tasks WHERE id=?');$q->execute([$taskId]);$run=$q->fetchColumn();if($run)$this->lockRun((int)$run);
            $s = $this->db->prepare("SELECT * FROM orch_tasks WHERE id=? AND status='running' AND lease_owner=? FOR UPDATE");
            $s->execute([$taskId, $this->owner]);
            $t = $s->fetch();
            if (!$t) { $this->db->commit(); return 'discarded'; }
            if ($kind === 'blocked_authorization' || $kind === 'blocked_budget') {
                $result = 'blocked';
                $this->db->prepare("UPDATE orch_tasks SET status='blocked',block_reason=?,error=?,lease_owner=NULL,lease_expires_at=NULL,attempts=GREATEST(0,attempts-1) WHERE id=?")
                    ->execute([$kind === 'blocked_authorization' ? 'authorization' : 'budget', $message, $taskId]);
            } elseif ($kind === 'retry' && (int)$t['attempts'] < (int)$t['max_attempts']) {
                $result = 'retry';
                $delay = self::backoff((int)$t['attempts']);
                $this->db->prepare("UPDATE orch_tasks SET status='ready',error=?,lease_owner=NULL,lease_expires_at=NULL,available_at=UTC_TIMESTAMP()+INTERVAL ? SECOND WHERE id=?")
                    ->execute([$message, $delay, $taskId]);
                $this->event((int)$t['tenant_id'], (int)$t['run_id'], $taskId, 'task.retry_scheduled', ['in_seconds' => $delay, 'attempt' => (int)$t['attempts']]);
            } else {
                $result = 'failed';
                $this->db->prepare("UPDATE orch_tasks SET status='failed',error=?,lease_owner=NULL,lease_expires_at=NULL,finished_at=UTC_TIMESTAMP() WHERE id=?")->execute([$message, $taskId]);
            }
            // Technical class/code kept in the event log (admins), never in user-facing text.
            $this->event((int)$t['tenant_id'], (int)$t['run_id'], $taskId, 'task.'.$result, ['error' => $message, 'class' => $error::class, 'code' => (string)$error->getCode(), 'detail' => mb_substr($error->getMessage(), 0, 200)]);
            $this->refreshRun((int)$t['run_id']);
            $this->db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** One unit of work: recover, claim, execute, record. Returns the processed task id or null. */
    public function tick(?int $tenant = null, ?callable $contextBuilder = null): ?int {
        $this->recoverExpired();
        $task = $this->claim($tenant, $this->executors ? array_keys($this->executors) : null);
        if (!$task) return null;
        try {
            $budget = $this->runBudgetExceeded((int)$task['run_id']);
            if ($budget) throw new BudgetExceeded($budget);
            $exec = $this->executors[$task['capability']] ?? null;
            if (!$exec) throw new PermanentTaskError('No hay ejecutor para '.$task['capability']);
            $ctx = $contextBuilder ? $contextBuilder($task, $this) : $this->context((int)$task['id']);
            $out = $exec($task, $ctx);
            if (!is_array($out)) throw new PermanentTaskError('Resultado no válido');
            $this->complete((int)$task['id'], $out);
        } catch (Throwable $e) {
            $this->fail((int)$task['id'], $e);
        }
        return (int)$task['id'];
    }

    /** Recovers tasks whose worker died (lease expired). */
    public function recoverExpired(): int {
        $live = 'IS_USED_LOCK('.sprintf(self::LIVE_LOCK, 'id').') IS NULL';
        $s = $this->db->query("SELECT id,tenant_id,run_id,attempts,max_attempts FROM orch_tasks WHERE status='running' AND lease_expires_at<UTC_TIMESTAMP() AND $live LIMIT 50");
        $n = 0;
        foreach ($s->fetchAll() as $t) {
            $retry = (int)$t['attempts'] < (int)$t['max_attempts'];
            $u = $this->db->prepare($retry
                ? "UPDATE orch_tasks SET status='ready',lease_owner=NULL,lease_expires_at=NULL,available_at=UTC_TIMESTAMP()+INTERVAL ? SECOND,error='Trabajo interrumpido; se reintenta' WHERE id=? AND status='running' AND lease_expires_at<UTC_TIMESTAMP() AND $live"
                : "UPDATE orch_tasks SET status='failed',lease_owner=NULL,lease_expires_at=NULL,finished_at=UTC_TIMESTAMP(),error='Trabajo interrumpido demasiadas veces' WHERE id=? AND status='running' AND lease_expires_at<UTC_TIMESTAMP() AND $live");
            $u->execute($retry ? [self::backoff((int)$t['attempts']), $t['id']] : [$t['id']]);
            if ($u->rowCount() === 1) {
                $n++;
                $this->event((int)$t['tenant_id'], (int)$t['run_id'], (int)$t['id'], 'task.lease_expired', ['retry' => $retry]);
                $this->refreshRun((int)$t['run_id']);
            }
        }
        return $n;
    }

    // ------------------------------------------------------------------ human actions

    public function approve(int $tenant, int $taskId, int $user): void {
        $this->tx(function () use ($tenant, $taskId, $user) {
            $t = $this->lockTask($tenant, $taskId);
            if ($t['status'] !== 'waiting_approval') throw new OrchestratorError('La tarea no está pendiente de aprobación');
            $this->db->prepare("UPDATE orch_tasks SET status='done',approved_by=? WHERE id=?")->execute([$user, $taskId]);
            $this->event($tenant, (int)$t['run_id'], $taskId, 'task.approved', ['user' => $user]);
            $this->promote((int)$t['run_id']);
            $this->refreshRun((int)$t['run_id']);
        });
    }

    /** Partial regeneration: resets the task and its descendants; ancestors keep their outputs. */
    public function regenerate(int $tenant, int $taskId, string $feedback = '', ?int $user = null, bool $auto = false): array {
        return $this->tx(function () use ($tenant, $taskId, $feedback, $user, $auto) {
            $t = $this->lockTask($tenant, $taskId);
            $run = $this->lockRun((int)$t['run_id']);
            if ($run['status'] === 'cancelled') throw new OrchestratorError('La campaña está cancelada');
            if ($t['status'] === 'running') throw new OrchestratorError('La tarea se está ejecutando; espera a que termine');
            $reset = array_merge([$taskId], $this->descendants((int)$t['run_id'], $taskId));
            $this->assertIdle($reset);
            foreach ($reset as $id) {
                $own = $id === $taskId;
                $cur = $this->task($id);
                $input = json_decode((string)$cur['input'], true) ?: [];
                if ($own) {
                    $input['feedback'] = mb_substr(trim($feedback), 0, 4000);
                    if (($cur['output'] ?? null) !== null) $input['previous_output'] = json_decode((string)$cur['output'], true);
                }
                $this->db->prepare("UPDATE orch_tasks SET version=version+IF(output IS NULL,0,1),status='pending',output=NULL,error=NULL,block_reason=NULL,attempts=0,available_at='".self::AVAILABLE_NOW."',
                    lease_owner=NULL,lease_expires_at=NULL,approved_by=NULL,finished_at=NULL,revisions=revisions+?,input=? WHERE id=?")
                    ->execute([$own && $auto ? 1 : 0, json_encode($input, JSON_THROW_ON_ERROR), $id]);
            }
            if (in_array($run['status'], ['failed', 'done', 'stalled'], true)) $this->db->prepare("UPDATE orch_runs SET status='running' WHERE id=?")->execute([$run['id']]);
            $this->event($tenant, (int)$t['run_id'], $taskId, $auto ? 'task.returned' : 'task.regenerate', ['reset' => count($reset), 'user' => $user, 'feedback' => mb_substr($feedback, 0, 300)]);
            $this->promote((int)$t['run_id']);
            $this->refreshRun((int)$t['run_id']);
            return $reset;
        });
    }

    /** Restores an earlier version of a deliverable; its descendants are regenerated from it. */
    public function restoreVersion(int $tenant, int $taskId, int $version, ?int $user = null): void {
        $this->tx(function () use ($tenant, $taskId, $version, $user) {
            $t = $this->lockTask($tenant, $taskId);
            if (in_array($t['status'], ['running', 'cancelled'], true)) throw new OrchestratorError('La tarea no admite restauración ahora');
            $s = $this->db->prepare('SELECT output FROM orch_task_versions WHERE task_id=? AND version=? AND output IS NOT NULL');
            $s->execute([$taskId, $version]);
            $out = $s->fetchColumn();
            if ($out === false) throw new OrchestratorError('Versión no disponible');
            $run=$this->lockRun((int)$t['run_id']);
            if($run['status']==='cancelled')throw new OrchestratorError('La campaña está cancelada');
            $reset = $this->descendants((int)$t['run_id'], $taskId);
            $this->assertIdle(array_merge([$taskId],$reset));
            if ($reset) $this->db->prepare('UPDATE orch_tasks SET version=version+IF(output IS NULL,0,1),status=\'pending\',output=NULL,error=NULL,block_reason=NULL,attempts=0,approved_by=NULL,finished_at=NULL WHERE id IN ('.implode(',', array_map('intval', $reset)).')')->execute();
            $next=(int)$t['version']+1;
            $this->db->prepare("UPDATE orch_tasks SET version=?,status=IF(requires_approval,'waiting_approval','done'),output=?,error=NULL,block_reason=NULL,approved_by=NULL,finished_at=UTC_TIMESTAMP() WHERE id=?")->execute([$next,$out,$taskId]);
            $this->db->prepare('INSERT INTO orch_task_versions(task_id,version,output,feedback) VALUES(?,?,?,?)')->execute([$taskId,$next,$out,'Versión restaurada: '.$version]);
            $this->event($tenant, (int)$t['run_id'], $taskId, 'task.version_restored', ['version' => $version, 'user' => $user, 'reset' => count($reset)]);
            $this->db->prepare("UPDATE orch_runs SET status='running' WHERE id=? AND status IN ('done','failed','stalled')")->execute([$t['run_id']]);
            $this->promote((int)$t['run_id']);
            $this->refreshRun((int)$t['run_id']);
        });
    }

    /** Retries failed tasks (and resumes the run) without touching finished work. */
    public function resume(int $tenant, int $runId): int {
        return $this->tx(function () use ($tenant, $runId) {
            $run = $this->lockRun($runId);
            if ((int)$run['tenant_id'] !== $tenant) throw new OrchestratorError('Campaña no disponible');
            $q=$this->db->prepare("SELECT id FROM orch_tasks WHERE run_id=? AND status='cancelled' AND IS_USED_LOCK(".sprintf(self::LIVE_LOCK,'id').") IS NOT NULL LIMIT 1 FOR UPDATE");$q->execute([$runId]);
            if($q->fetchColumn())throw new OrchestratorError('La ejecución anterior todavía está terminando. No se puede reanudar sin riesgo de duplicar trabajo.');
            $s = $this->db->prepare("UPDATE orch_tasks SET status='pending',attempts=0,error=NULL,block_reason=NULL,available_at='".self::AVAILABLE_NOW."' WHERE run_id=? AND (status IN ('failed','cancelled') OR (status='blocked' AND block_reason='budget'))");
            $s->execute([$runId]);
            $this->db->prepare("UPDATE orch_runs SET status='running' WHERE id=?")->execute([$runId]);
            $this->event($tenant, $runId, null, 'run.resumed', ['tasks' => $s->rowCount()]);
            $this->promote($runId);
            $this->refreshRun($runId);
            return $s->rowCount();
        });
    }

    public function cancel(int $tenant, int $runId, ?int $user = null): void {
        $this->tx(function () use ($tenant, $runId, $user) {
            $run = $this->lockRun($runId);
            if ((int)$run['tenant_id'] !== $tenant) throw new OrchestratorError('Campaña no disponible');
            $this->db->prepare("UPDATE orch_tasks SET status='cancelled',lease_owner=NULL,lease_expires_at=NULL WHERE run_id=? AND status NOT IN ('done','failed','cancelled')")->execute([$runId]);
            $this->db->prepare("UPDATE orch_runs SET status='cancelled' WHERE id=?")->execute([$runId]);
            $this->event($tenant, $runId, null, 'run.cancelled', ['user' => $user]);
            $this->syncJob($runId);
        });
    }

    /** Called when a cost authorization is approved/rejected (see task_ref_requeue). */
    public function unblock(int $tenant, int $taskId, bool $approved, string $reason = ''): void {
        $this->tx(function () use ($tenant, $taskId, $approved, $reason) {
            $t = $this->lockTask($tenant, $taskId);
            if ($t['status'] !== 'blocked') return;
            if ($approved) $this->db->prepare("UPDATE orch_tasks SET status='ready',block_reason=NULL,error=NULL,available_at='".self::AVAILABLE_NOW."' WHERE id=?")->execute([$taskId]);
            else $this->db->prepare("UPDATE orch_tasks SET status='failed',error=?,finished_at=UTC_TIMESTAMP() WHERE id=?")->execute([mb_substr($reason ?: 'Coste rechazado', 0, 300), $taskId]);
            $this->event($tenant, (int)$t['run_id'], $taskId, $approved ? 'task.unblocked' : 'task.failed', ['reason' => $reason]);
            $this->refreshRun((int)$t['run_id']);
        });
    }

    // ------------------------------------------------------------------ queries

    public function task(int $id): array {
        $s = $this->db->prepare('SELECT * FROM orch_tasks WHERE id=?');
        $s->execute([$id]);
        return $s->fetch() ?: throw new OrchestratorError('Tarea no disponible');
    }

    /** @return list<array> tasks of a run, in topological-ish order (by id). */
    public function tasks(int $tenant, int $runId): array {
        $s = $this->db->prepare('SELECT t.*,w.name worker_name,(SELECT GROUP_CONCAT(d.depends_on) FROM orch_deps d WHERE d.task_id=t.id) deps FROM orch_tasks t LEFT JOIN office_workers w ON w.id=t.worker_id AND w.tenant_id=t.tenant_id WHERE t.run_id=? AND t.tenant_id=? ORDER BY t.id');
        $s->execute([$runId, $tenant]);
        return $s->fetchAll();
    }

    public function run(int $tenant, int $runId): ?array {
        $s = $this->db->prepare('SELECT * FROM orch_runs WHERE id=? AND tenant_id=?');
        $s->execute([$runId, $tenant]);
        return $s->fetch() ?: null;
    }

    public function events(int $tenant, int $runId, int $limit = 100): array {
        $s = $this->db->prepare('SELECT * FROM orch_events WHERE tenant_id=? AND run_id=? ORDER BY id DESC LIMIT '.max(1, min(500, $limit)));
        $s->execute([$tenant, $runId]);
        return $s->fetchAll();
    }

    public function versions(int $tenant, int $taskId): array {
        $s = $this->db->prepare('SELECT v.* FROM orch_task_versions v JOIN orch_tasks t ON t.id=v.task_id WHERE t.tenant_id=? AND v.task_id=? ORDER BY v.version DESC');
        $s->execute([$tenant, $taskId]);
        return $s->fetchAll();
    }

    /** Context for an executor: run input, feedback and the outputs of all ancestors keyed by capability. */
    public function context(int $taskId): array {
        $t = $this->task($taskId);
        $s = $this->db->prepare('SELECT r.input,r.brand_id,r.tenant_id,b.name,b.context FROM orch_runs r JOIN brands b ON b.id=r.brand_id AND b.tenant_id=r.tenant_id WHERE r.id=?');
        $s->execute([$t['run_id']]);
        $r = $s->fetch();
        $previous = [];
        foreach ($this->ancestors((int)$t['run_id'], $taskId) as $id) {
            $a = $this->task($id);
            if ($a['output'] !== null) $previous[$a['capability']] = json_decode((string)$a['output'], true);
        }
        $input = json_decode((string)$t['input'], true) ?: [];
        require_once __DIR__.'/ContentLanguage.php';require_once __DIR__.'/BrandKit.php';require_once __DIR__.'/BriefInterpreter.php';
        $brief=(string)(json_decode((string)$r['input'],true)['brief']??'');
        $locale=content_language_explicit_request($brief)??content_language_resolve(brand_profile($this->db,(int)$r['tenant_id'],(int)$r['brand_id']),(string)$r['name'],'',BriefInterpreter::language(mb_strtolower((string)$r['context'])));
        return ['brand' => $r['name'], 'brand_id' => (int)$r['brand_id'], 'context' => $r['context'], 'brief' => $brief,'content_language'=>$locale,
            'previous' => $previous, 'feedback' => (string)($input['feedback'] ?? ''), 'previous_output' => $input['previous_output'] ?? null, 'task_ref' => self::ref($t)];
    }

    public static function ref(array $t): string { return 'orch:'.$t['run_id'].':'.$t['id'].':v'.$t['version']; }

    // ------------------------------------------------------------------ internals

    /** Moves pending tasks whose dependencies are all done to ready. */
    private function promote(int $runId): void {
        $this->db->prepare("UPDATE orch_tasks t
            LEFT JOIN (orch_deps d INNER JOIN orch_tasks p ON p.id=d.depends_on AND p.status<>'done') ON d.task_id=t.id
            SET t.status='ready'
            WHERE t.run_id=? AND t.status='pending' AND d.task_id IS NULL")->execute([$runId]);
    }

    /** Derives the run status from its tasks; detects stalls. */
    private function refreshRun(int $runId): void {
        $s = $this->db->prepare('SELECT status,COUNT(*) n FROM orch_tasks WHERE run_id=? GROUP BY status');
        $s->execute([$runId]);
        $c = array_map('intval', $s->fetchAll(PDO::FETCH_KEY_PAIR));
        $total = array_sum($c);
        $run = $this->db->prepare('SELECT * FROM orch_runs WHERE id=?');
        $run->execute([$runId]);
        $r = $run->fetch();
        if (!$r || $r['status'] === 'cancelled') { $this->syncJob($runId); return; }
        $active = ($c['ready'] ?? 0) + ($c['running'] ?? 0) + ($c['waiting_approval'] ?? 0) + ($c['blocked'] ?? 0);
        $status = match (true) {
            ($c['done'] ?? 0) === $total => 'done',
            ($c['failed'] ?? 0) > 0 && ($c['running'] ?? 0) + ($c['ready'] ?? 0) === 0 => 'failed',
            $active === 0 => 'stalled',
            default => 'running',
        };
        if ($status !== $r['status']) {
            $this->db->prepare('UPDATE orch_runs SET status=? WHERE id=?')->execute([$status, $runId]);
            $this->event((int)$r['tenant_id'], $runId, null, 'run.'.$status, []);
            $msg = ['done' => 'Campaña #%d completada y aprobada.', 'failed' => 'La campaña #%d tiene una incidencia que requiere revisión.', 'stalled' => 'La campaña #%d está detenida: revisa sus tareas.'][$status] ?? null;
            if ($msg) $this->notify((int)$r['tenant_id'], $status === 'done' ? 'info' : 'warning', 'orch.'.$status, sprintf($msg, $r['job_id'] ?? $runId), 'orch:'.$runId.':'.$status);
        }
        if (($c['waiting_approval'] ?? 0) > 0) $this->notify((int)$r['tenant_id'], 'info', 'orch.approval', sprintf('La campaña #%d tiene entregables pendientes de tu aprobación.', $r['job_id'] ?? $runId), 'orch:'.$runId.':approval:'.$this->approvalStamp($runId));
        $this->syncJob($runId);
    }

    private function approvalStamp(int $runId): string {
        $s = $this->db->prepare("SELECT GROUP_CONCAT(CONCAT(id,'.',version)) FROM orch_tasks WHERE run_id=? AND status='waiting_approval'");
        $s->execute([$runId]);
        return substr(hash('sha256', (string)$s->fetchColumn()), 0, 12);
    }

    /** Keeps the legacy jobs row (used by campaigns UI and editors) in step with the run. */
    private function syncJob(int $runId): void {
        $s = $this->db->prepare('SELECT * FROM orch_runs WHERE id=?');
        $s->execute([$runId]);
        $r = $s->fetch();
        if (!$r || !$r['job_id']) return;
        $t = $this->db->prepare('SELECT capability,status,output,error,block_reason FROM orch_tasks WHERE run_id=? ORDER BY id');
        $t->execute([$runId]);
        $results = [];
        $stage = count(STAGES_PIPELINE);
        $error = null;
        $blocked = false;
        $waiting = false;
        foreach ($t->fetchAll() as $row) {
            if ($row['output'] !== null && in_array($row['status'], ['done', 'waiting_approval'], true)) $results[$row['capability']] = json_decode((string)$row['output'], true);
            $idx = array_search($row['capability'], STAGES_PIPELINE, true);
            if ($idx !== false && $row['status'] !== 'done' && $row['status'] !== 'waiting_approval') $stage = min($stage, (int)$idx);
            if ($row['status'] === 'failed') $error ??= $row['error'];
            if ($row['status'] === 'blocked') { $blocked = true; $error ??= $row['error']; }
            if ($row['status'] === 'waiting_approval') $waiting = true;
        }
        $status = match (true) {
            $r['status'] === 'cancelled' => 'cancelled',
            $r['status'] === 'failed' => 'failed',
            $blocked => 'authorization',
            $waiting || $r['status'] === 'done' => 'review',
            $r['status'] === 'stalled' => 'failed',
            default => 'queued',
        };
        $old = $this->db->prepare('SELECT results FROM jobs WHERE id=?');
        $old->execute([$r['job_id']]);
        $merged = (json_decode((string)$old->fetchColumn(), true) ?: []);
        foreach (STAGES_PIPELINE as $cap) unset($merged[$cap]);
        $merged = $results + $merged;
        $this->db->prepare('UPDATE jobs SET results=?,stage=?,status=?,error=? WHERE id=? AND tenant_id=?')
            ->execute([json_encode($merged ?: new stdClass(), JSON_THROW_ON_ERROR), $stage, $status, $status === 'review' ? null : $error, $r['job_id'], $r['tenant_id']]);
    }

    /** Quality may return work to the professional responsible (bounded). */
    private function applyReturns(array $t, array $output): bool {
        $returns = $output['returns'] ?? null;
        if (!is_array($returns) || !$returns) return false;
        $done = false;
        foreach ($returns as $capability => $reason) {
            $s = $this->db->prepare('SELECT id,revisions FROM orch_tasks WHERE run_id=? AND capability=? LIMIT 1');
            $s->execute([$t['run_id'], (string)$capability]);
            $target = $s->fetch();
            if (!$target || (int)$target['revisions'] >= self::MAX_AUTO_REVISIONS) continue;
            $this->regenerate((int)$t['tenant_id'], (int)$target['id'], 'Supervisión de calidad: '.mb_substr((string)$reason, 0, 1000), null, true);
            $done = true;
        }
        return $done;
    }

    /** Assigns an active professional of the same specialty with the fewest running tasks. */
    private function assign(array $task): void {
        // A stage bound to an IA specialist must be attributed to an actual compatible
        // specialist, not an arbitrary avatar of the same role. The current version
        // hash is the compatibility contract for interchangeable clones.
        $stage = match ($task['capability']) {
            'quality' => 'review',
            'strategy','script','copy','creative' => $task['capability'],
            default => null,
        };
        if ($stage !== null) {
            $q = $this->db->prepare("SELECT a.id,v.config_sha256 FROM agents a JOIN agent_versions v ON v.id=a.current_version_id AND v.tenant_id=a.tenant_id WHERE a.tenant_id=? AND a.stage=? AND a.status='active'");
            $q->execute([$task['tenant_id'],$stage]);
            if ($primary=$q->fetch(PDO::FETCH_ASSOC)) {
                $q=$this->db->prepare("SELECT w.id FROM office_workers w JOIN agents a ON a.office_worker_id=w.id AND a.tenant_id=w.tenant_id JOIN agent_versions v ON v.id=a.current_version_id AND v.tenant_id=a.tenant_id
                    WHERE w.tenant_id=? AND w.active=1 AND a.status='active' AND (a.id=? OR (w.role=? AND a.stage IS NULL AND v.config_sha256=?))
                    ORDER BY ((SELECT COUNT(*) FROM orch_tasks x WHERE x.worker_id=w.id AND x.tenant_id=w.tenant_id AND x.status='running') + (SELECT COUNT(*) FROM agent_runs ar WHERE ar.agent_id=a.id AND ar.tenant_id=w.tenant_id AND ar.status='running')) ASC,w.id,a.id LIMIT 1");
                $q->execute([$task['tenant_id'],$primary['id'],$task['capability'],$primary['config_sha256']]);
                $w=$q->fetchColumn();
                $this->db->prepare('UPDATE orch_tasks SET worker_id=? WHERE id=?')->execute([$w?:null,$task['id']]);
                return;
            }
        }
        $s = $this->db->prepare("SELECT w.id FROM office_workers w WHERE w.tenant_id=? AND w.role=? AND w.active=1
            ORDER BY (SELECT COUNT(*) FROM orch_tasks x WHERE x.worker_id=w.id AND x.status='running') ASC, w.id LIMIT 1");
        $s->execute([$task['tenant_id'], $task['capability']]);
        $w = $s->fetchColumn();
        $this->db->prepare('UPDATE orch_tasks SET worker_id=? WHERE id=?')->execute([$w ?: null, $task['id']]);
    }

    private function runBudgetExceeded(int $runId): ?string {
        $s = $this->db->prepare('SELECT tenant_id,budget_micros FROM orch_runs WHERE id=?');
        $s->execute([$runId]);
        $r = $s->fetch();
        if (!$r || $r['budget_micros'] === null) return null;
        $q = $this->db->prepare('SELECT COALESCE(SUM(cost_micros),0) FROM ai_calls WHERE tenant_id=? AND task_ref LIKE ?');
        $q->execute([$r['tenant_id'], 'orch:'.$runId.':%']);
        $spent = (int)$q->fetchColumn();
        return $spent >= (int)$r['budget_micros'] ? 'Presupuesto de la campaña agotado ('.money($spent).' de '.money((int)$r['budget_micros']).')' : null;
    }

    /** @return list<int> */
    private function descendants(int $runId, int $taskId): array {
        $edges = $this->edges($runId);
        $out = [];
        $stack = [$taskId];
        while ($stack) {
            $n = array_pop($stack);
            foreach ($edges as [$child, $parent]) if ($parent === $n && !in_array($child, $out, true)) { $out[] = $child; $stack[] = $child; }
        }
        return $out;
    }

    /** @return list<int> */
    private function ancestors(int $runId, int $taskId): array {
        $edges = $this->edges($runId);
        $out = [];
        $stack = [$taskId];
        while ($stack) {
            $n = array_pop($stack);
            foreach ($edges as [$child, $parent]) if ($child === $n && !in_array($parent, $out, true)) { $out[] = $parent; $stack[] = $parent; }
        }
        return $out;
    }

    private function edges(int $runId): array {
        $s = $this->db->prepare('SELECT d.task_id,d.depends_on FROM orch_deps d JOIN orch_tasks t ON t.id=d.task_id WHERE t.run_id=?');
        $s->execute([$runId]);
        return array_map(fn($r) => [(int)$r['task_id'], (int)$r['depends_on']], $s->fetchAll());
    }

    /** Never invalidate an output while a dependent executor may still produce it or incur a cost. */
    private function assertIdle(array $ids): void {
        if(!$ids)return;
        $q=$this->db->prepare("SELECT id FROM orch_tasks WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).") AND (status='running' OR (status='cancelled' AND IS_USED_LOCK(".sprintf(self::LIVE_LOCK,'id').") IS NOT NULL)) LIMIT 1 FOR UPDATE");
        $q->execute($ids);if($q->fetchColumn())throw new OrchestratorError('Hay tareas en ejecución. Espera a que termine el trabajo antes de modificar estas etapas.');
    }

    private function lockTask(int $tenant, int $taskId): array {
        $q=$this->db->prepare('SELECT run_id FROM orch_tasks WHERE id=? AND tenant_id=?');$q->execute([$taskId,$tenant]);
        $run=$q->fetchColumn();if(!$run)throw new OrchestratorError('Tarea no disponible');
        $this->lockRun((int)$run);
        $s = $this->db->prepare('SELECT * FROM orch_tasks WHERE id=? AND tenant_id=? FOR UPDATE');
        $s->execute([$taskId, $tenant]);
        return $s->fetch() ?: throw new OrchestratorError('Tarea no disponible');
    }

    private function lockRun(int $runId): array {
        $s = $this->db->prepare('SELECT * FROM orch_runs WHERE id=? FOR UPDATE');
        $s->execute([$runId]);
        return $s->fetch() ?: throw new OrchestratorError('Campaña no disponible');
    }

    /** InnoDB deadlocks/lock timeouts are normal under concurrency: retry the transaction, not the task. */
    private function retryDeadlock(callable $fn): mixed {
        for ($i = 1; ; $i++) {
            try { return $fn(); }
            catch (PDOException $e) {
                $code = (int)($e->errorInfo[1] ?? 0);
                if ($i >= 6 || !($e->getCode() === '40001' || $code === 1213 || $code === 1205)) throw $e;
                usleep(random_int(5000, 30000) * $i);
            }
        }
    }

    private function tx(callable $fn): mixed {
        if (!$this->db->inTransaction()) return $this->retryDeadlock(fn() => $this->txOnce($fn));
        return $this->txOnce($fn);
    }

    private function txOnce(callable $fn): mixed {
        $own = !$this->db->inTransaction();
        if ($own) $this->db->beginTransaction();
        try { $r = $fn(); if ($own) $this->db->commit(); return $r; }
        catch (Throwable $e) { if ($own && $this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    private function event(int $tenant, int $run, ?int $task, string $type, array $detail): void {
        $this->db->prepare('INSERT INTO orch_events(tenant_id,run_id,task_id,type,detail) VALUES(?,?,?,?,?)')
            ->execute([$tenant, $run, $task, substr($type, 0, 40), $detail ? json_encode($detail, JSON_THROW_ON_ERROR) : null]);
    }

    private function notify(int $tenant, string $level, string $kind, string $message, string $dedupe): void {
        $this->db->prepare("INSERT IGNORE INTO notifications(tenant_id,audience,level,kind,message,dedupe_key) VALUES(?,'client',?,?,?,?)")
            ->execute([$tenant, $level, $kind, mb_substr($message, 0, 500), substr($dedupe, 0, 190)]);
    }

    /** Exponential backoff with jitter: 30s, 60s, 120s… capped at 30 min. */
    public static function backoff(int $attempt): int {
        $base = (int)min(1800, 30 * 2 ** max(0, $attempt - 1));
        return $base + random_int(0, (int)max(1, $base / 5));
    }

    /** @return array{0:string,1:string} [retry|permanent|blocked_authorization|blocked_budget, user-safe message] */
    public static function classify(Throwable $e): array {
        if ($e instanceof AuthorizationRequired) return ['blocked_authorization', mb_substr($e->getMessage().' · coste estimado '.money($e->estimatedMicros), 0, 300)];
        if ($e instanceof BudgetExceeded || $e instanceof CostUnknown) return ['blocked_budget', mb_substr($e->getMessage(), 0, 300)];
        $msg = function_exists('worker_error_message') ? worker_error_message($e) : 'No se pudo completar la tarea';
        if ($e instanceof PermanentTaskError) return ['permanent', mb_substr($e->getMessage(), 0, 300)];
        if ($e instanceof InvalidArgumentException || $e instanceof JsonException) return ['permanent', $msg];
        if ($e instanceof RuntimeException && preg_match('/^(API disabled|API quota disabled|Monthly API quota exhausted|No scenes available|Quota guard missing)/', $e->getMessage())) return ['permanent', $msg];
        return ['retry', $msg];
    }
}

/** Order in which the legacy campaign UI shows stages (jobs.stage index). */
const STAGES_PIPELINE = ['strategy', 'research', 'script', 'copy', 'creative', 'media', 'quality'];
