<?php
declare(strict_types=1);

/**
 * Cost Engine. Guarantees that no AI call can spend money that was not
 * authorized and reserved first.
 *
 * Cost classes:
 *  self_hosted  open model on own infrastructure (cost tracked as infra, 0 per call)
 *  free_quota   external API with a free allowance (0 per call, daily cap enforced)
 *  paid         external API billed per token (prices required; needs authorization)
 *  infra        on-demand infrastructure billed by time (prices required; needs authorization)
 *  unknown      cost not established: never executed automatically
 *
 * Amounts are integer micro-units of the billing currency (config billing_currency).
 */
final class CostUnknown extends RuntimeException {}
final class AuthorizationRequired extends RuntimeException {
    public function __construct(public readonly int $authorizationId, public readonly int $estimatedMicros, string $message = 'Esta tarea requiere autorización de coste') { parent::__construct($message); }
}
final class BudgetExceeded extends RuntimeException {}
final class FreeQuotaExhausted extends RuntimeException {}

const COST_CLASSES = ['self_hosted', 'free_quota', 'paid', 'infra', 'unknown'];
const PAID_POLICIES = ['block', 'client_approval', 'admin_approval', 'auto_within_budget'];

final class CostEngine {
    public function __construct(private PDO $db, private string $period = '') {
        $this->period = $period ?: gmdate('Y-m');
    }

    /** Rough token estimate (≈4 chars/token) and price; null when cost cannot be known. */
    public static function estimate(array $model, int $promptChars, int $maxOutputTokens): ?int {
        return match ($model['cost_class']) {
            'self_hosted', 'free_quota' => 0,
            'paid', 'infra' => (($model['input_micros_per_mtok'] ?? null) === null || ($model['output_micros_per_mtok'] ?? null) === null) ? null
                : self::price($model, (int)ceil($promptChars / 4), $maxOutputTokens),
            default => null,
        };
    }

    public static function price(array $model, int $tokensIn, int $tokensOut): int {
        if (in_array($model['cost_class'], ['self_hosted', 'free_quota'], true)) return 0;
        return (int)ceil(($tokensIn * (int)$model['input_micros_per_mtok'] + $tokensOut * (int)$model['output_micros_per_mtok']) / 1_000_000);
    }

    public function policy(int $tenant): array {
        $s = $this->db->prepare('SELECT * FROM cost_policies WHERE tenant_id=?');
        $s->execute([$tenant]);
        return $s->fetch() ?: ['tenant_id' => $tenant, 'paid_policy' => 'block', 'auto_approve_below_micros' => 0, 'monthly_limit_micros' => 0, 'alert_ratio' => '0.80'];
    }

    public function setPolicy(int $tenant, string $paidPolicy, int $monthlyLimit, int $autoBelow, float $alertRatio = 0.8): void {
        if (!in_array($paidPolicy, PAID_POLICIES, true) || $monthlyLimit < 0 || $autoBelow < 0 || $alertRatio <= 0 || $alertRatio > 1) throw new InvalidArgumentException('Política no válida');
        $this->db->prepare('INSERT INTO cost_policies(tenant_id,paid_policy,monthly_limit_micros,auto_approve_below_micros,alert_ratio) VALUES(?,?,?,?,?)
            ON DUPLICATE KEY UPDATE paid_policy=VALUES(paid_policy),monthly_limit_micros=VALUES(monthly_limit_micros),auto_approve_below_micros=VALUES(auto_approve_below_micros),alert_ratio=VALUES(alert_ratio)')
            ->execute([$tenant, $paidPolicy, $monthlyLimit, $autoBelow, $alertRatio]);
        $this->ensureBudget($tenant, $monthlyLimit, true);
    }

    /** tenant 0 = platform budget. */
    public function ensureBudget(int $tenant, ?int $limit = null, bool $overwriteLimit = false): void {
        $limit ??= (int)$this->policy($tenant)['monthly_limit_micros'];
        $sql = 'INSERT INTO budgets(tenant_id,period,limit_micros) VALUES(?,?,?) ON DUPLICATE KEY UPDATE limit_micros='.($overwriteLimit ? 'VALUES(limit_micros)' : 'limit_micros');
        $this->db->prepare($sql)->execute([$tenant, $this->period, $limit]);
    }

    public function budget(int $tenant): array {
        $this->ensureBudget($tenant);
        $s = $this->db->prepare('SELECT * FROM budgets WHERE tenant_id=? AND period=?');
        $s->execute([$tenant, $this->period]);
        $b = $s->fetch();
        $b['remaining_micros'] = max(0, (int)$b['limit_micros'] - (int)$b['reserved_micros'] - (int)$b['spent_micros']);
        return $b;
    }

    /**
     * Authorize and reserve before a call. Idempotent on $key: calling again
     * with the same key returns the existing active reservation.
     * @return array{id:int,estimated:int}
     */
    private function validateExisting(array $r,int $tenant,array $model,string $taskRef,int $estimate): void {
        if ((int)$r['tenant_id']!==$tenant || (int)$r['model_id']!==(int)$model['id'] || $r['task_ref']!==$taskRef || (int)$r['estimated_micros']!==$estimate || $r['status']!=='reserved') throw new InvalidArgumentException('Clave de reserva no reutilizable');
    }
    private function retryTransaction(callable $fn): mixed {
        for ($i=0;;$i++) {
            try { return $fn(); } catch (PDOException $e) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                if ($i>=4 || !in_array((int)($e->errorInfo[1]??0),[1213,1205],true)) throw $e;
                usleep(random_int(10000,30000)*(1<<$i));
            }
        }
    }
    public function reserve(int $tenant,array $model,?int $estimate,string $taskRef,string $key): array {
        if ($tenant<=0 || $estimate<0) throw new InvalidArgumentException('Reserva no válida');
        return $this->retryTransaction(fn()=> $this->reserveOnce($tenant,$model,$estimate,$taskRef,$key));
    }
    private function reserveOnce(int $tenant, array $model, ?int $estimate, string $taskRef, string $key): array {
        if ($estimate === null) {
            $this->notify($tenant, 'both', 'warning', 'cost_unknown', 'Se ha bloqueado una tarea porque el coste de '.$model['provider'].' / '.$model['model'].' es desconocido.', 'cost_unknown:'.$tenant.':'.$model['id'].':'.$this->period);
            throw new CostUnknown('Coste desconocido: la operación no se ejecuta automáticamente');
        }
        if ($estimate === 0) return $this->reserveFree($tenant, $model, $taskRef, $key);

        $this->ensureBudget($tenant);
        $this->ensureBudget(0);
        $this->db->beginTransaction();
        try {
            // Lock budgets individually in a consistent order.
            $lock = $this->db->prepare(
                'SELECT tenant_id,limit_micros,reserved_micros,spent_micros
                 FROM budgets
                 WHERE tenant_id=? AND period=?
                 FOR UPDATE'
            );

            $rows = [];

            foreach (array_unique([0, $tenant]) as $t) {
                $lock->execute([$t, $this->period]);

                $row = $lock->fetch(PDO::FETCH_ASSOC);

                if ($row) {
                    $rows[(int)$row['tenant_id']] = $row;
                }

                $lock->closeCursor();
            }

            // Check idempotency after acquiring budget locks.
            $s = $this->db->prepare(
                'SELECT id,estimated_micros,tenant_id,model_id,task_ref,status
                 FROM cost_reservations
                 WHERE idempotency_key=? FOR UPDATE'
            );

            $s->execute([$key]);

            if ($existing = $s->fetch()) {
                $this->validateExisting($existing,$tenant,$model,$taskRef,$estimate);
                $this->db->commit();

                return [
                    'id' => (int)$existing['id'],
                    'estimated' => (int)$existing['estimated_micros']
                ];
            }

            try { $authorization = $this->requireAuthorization($tenant,$model,$estimate,$taskRef); } catch (AuthorizationRequired $e) { $this->db->commit(); throw $e; }
            foreach ([0, $tenant] as $t) {
                $r = $rows[$t] ?? null;
                if (!$r || (int)$r['limit_micros'] - (int)$r['reserved_micros'] - (int)$r['spent_micros'] < $estimate) {
                    throw new BudgetExceeded($t === 0 ? 'Presupuesto global de la plataforma agotado' : 'Presupuesto mensual del cliente agotado');
                }
            }
            $this->db->prepare('UPDATE budgets SET reserved_micros=reserved_micros+? WHERE tenant_id IN (0,?) AND period=?')->execute([$estimate, $tenant, $this->period]);
            $this->db->prepare('INSERT INTO cost_reservations(tenant_id,period,idempotency_key,model_id,task_ref,estimated_micros) VALUES(?,?,?,?,?,?)')
                ->execute([$tenant, $this->period, $key, $model['id'], $taskRef, $estimate]);
            $id = (int)$this->db->lastInsertId();
            if ($authorization !== null) {
                $u=$this->db->prepare("UPDATE cost_authorizations SET consumed=1 WHERE id=? AND consumed=0 AND status='approved'");
                $u->execute([$authorization]);
                if ($u->rowCount()!==1) throw new RuntimeException("Autorización ya consumida");
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($e instanceof BudgetExceeded) $this->notify($tenant, 'both', 'error', 'budget_exhausted', $e->getMessage().'. Tarea bloqueada: '.$taskRef, 'budget_exhausted:'.$tenant.':'.$this->period);
            throw $e;
        }
        try { $this->checkThresholds($tenant); } catch (PDOException $e) { error_log("Cost threshold notification failed"); }
        return ['id' => $id, 'estimated' => $estimate];
    }

    private function reserveFree(int $tenant, array $model, string $taskRef, string $key): array {
        $this->db->beginTransaction();
        try {
            $s = $this->db->prepare('SELECT id,tenant_id,model_id,task_ref,estimated_micros,status FROM cost_reservations WHERE idempotency_key=? FOR UPDATE');
            $s->execute([$key]);
            if ($existing = $s->fetch()) { $this->validateExisting($existing,$tenant,$model,$taskRef,0); $this->db->commit(); return ['id' => (int)$existing['id'], 'estimated' => 0]; }
            // Reserve the shared provider allowance atomically, before the per-model cap.
            // OpenRouter's standard free-account allowance is shared across :free models.
            $provider = (string)($model['provider'] ?? '');
            $providerLimit = $model['provider_daily_request_limit'] ?? ($provider === 'openrouter' ? 50 : null);
            if (($model['cost_class'] ?? '') === 'free_quota' && $providerLimit !== null) {
                if (!is_int($providerLimit) || $providerLimit < 0 || $provider === '') throw new InvalidArgumentException('Cuota diaria de proveedor no válida');
                $day = gmdate('Y-m-d');
                $this->db->prepare('INSERT INTO free_usage_provider_daily(provider,day,requests) VALUES(?,?,0) ON DUPLICATE KEY UPDATE requests=requests')->execute([$provider,$day]);
                $u = $this->db->prepare('UPDATE free_usage_provider_daily SET requests=requests+1 WHERE provider=? AND day=? AND requests<?');
                $u->execute([$provider,$day,$providerLimit]);
                if ($u->rowCount() !== 1) throw new FreeQuotaExhausted('Cuota gratuita compartida agotada para '.$provider);
            }
            if (($model['daily_request_limit'] ?? null) !== null) {
                $day = gmdate('Y-m-d');
                $this->db->prepare('INSERT INTO free_usage_daily(model_id,day,requests) VALUES(?,?,0) ON DUPLICATE KEY UPDATE requests=requests')->execute([$model['id'], $day]);
                $u = $this->db->prepare('UPDATE free_usage_daily SET requests=requests+1 WHERE model_id=? AND day=? AND requests<?');
                $u->execute([$model['id'], $day, (int)$model['daily_request_limit']]);
                if ($u->rowCount() !== 1) throw new FreeQuotaExhausted('Cuota gratuita diaria agotada para '.$model['model']);
            }
            $this->db->prepare('INSERT INTO cost_reservations(tenant_id,period,idempotency_key,model_id,task_ref,estimated_micros) VALUES(?,?,?,?,?,0)')
                ->execute([$tenant, $this->period, $key, $model['id'], $taskRef]);
            $id = (int)$this->db->lastInsertId();
            $this->db->commit();
            return ['id' => $id, 'estimated' => 0];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function requireAuthorization(int $tenant, array $model, int $estimate, string $taskRef): ?int {
        $policy = $this->policy($tenant);
        $mode = $policy['paid_policy'];
        if ($mode === 'block') throw new AuthorizationRequired(0, $estimate, 'Los recursos de pago están bloqueados para este cliente');
        if ($mode === 'auto_within_budget' || ($estimate <= (int)$policy['auto_approve_below_micros'] && (int)$policy['auto_approve_below_micros'] > 0)) return null;
        $s = $this->db->prepare("SELECT id,status,estimated_micros FROM cost_authorizations WHERE tenant_id=? AND task_ref=? AND model_id=? AND consumed=0 AND status IN ('pending','approved') ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $s->execute([$tenant, $taskRef, $model['id']]);
        $a = $s->fetch();
        if ($a && $a['status'] === 'approved' && (int)$a['estimated_micros'] >= $estimate) return (int)$a['id'];
        if (!$a) {
            $this->db->prepare('INSERT INTO cost_authorizations(tenant_id,task_ref,model_id,estimated_micros,approver) VALUES(?,?,?,?,?)')
                ->execute([$tenant, $taskRef, $model['id'], $estimate, $mode === 'admin_approval' ? 'admin' : 'client']);
            $id = (int)$this->db->lastInsertId();
            $this->notify($tenant, $mode === 'admin_approval' ? 'admin' : 'both', 'warning', 'authorization_requested',
                sprintf('Autorización solicitada: %s con %s, coste estimado %s.', $taskRef, $model['model'], money($estimate)), 'auth:'.$id);
        } else $id = (int)$a['id'];
        throw new AuthorizationRequired($id, $estimate);
    }

    /** Decide a pending authorization. Clients may decide only 'client' approvals. */
    public function decide(int $authorizationId, int $tenant, bool $approve, int $userId, bool $asPlatformAdmin): array {
        $this->db->beginTransaction();
        try {
            $s = $this->db->prepare("SELECT * FROM cost_authorizations WHERE id=? AND tenant_id=? AND status='pending' FOR UPDATE");
            $s->execute([$authorizationId, $tenant]);
            $a = $s->fetch();
            if (!$a) throw new InvalidArgumentException('Autorización no disponible');
            if ($a['approver'] === 'admin' && !$asPlatformAdmin) throw new InvalidArgumentException('Solo la superadministración puede aprobar este coste');
            $this->db->prepare('UPDATE cost_authorizations SET status=?,decided_by=?,decided_at=UTC_TIMESTAMP() WHERE id=?')->execute([$approve ? 'approved' : 'rejected', $userId, $authorizationId]);
            $this->db->commit();
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
        audit($this->db, $userId, $tenant, $approve ? 'cost.approve' : 'cost.reject', 'authorization:'.$authorizationId, ['estimated_micros' => (int)$a['estimated_micros'], 'task' => $a['task_ref']]);
        if ($approve) task_ref_requeue($this->db, $tenant, (string)$a['task_ref']);
        else task_ref_fail($this->db, $tenant, (string)$a['task_ref'], 'Coste rechazado');
        return $a;
    }

    private function lockReservationBudgets(int $id): void {
        $q=$this->db->prepare('SELECT tenant_id,period FROM cost_reservations WHERE id=?');$q->execute([$id]);$r=$q->fetch();
        if (!$r) return;
        $q=$this->db->prepare('SELECT tenant_id FROM budgets WHERE tenant_id=? AND period=? FOR UPDATE');
        foreach ([0,(int)$r['tenant_id']] as $t) {$q->execute([$t,$r['period']]);$q->closeCursor();}
    }
    /** Commit the real cost (or the estimate if the provider did not report usage). */
    public function settle(int $reservationId, ?int $actual): void {
        if ($actual!==null && $actual<0) throw new InvalidArgumentException("Coste negativo");
        $this->retryTransaction(fn()=> $this->settleOnce($reservationId,$actual));
    }
    private function settleOnce(int $reservationId, ?int $actual): void {
        $this->db->beginTransaction();
        try {
            $this->lockReservationBudgets($reservationId);
            $s = $this->db->prepare("SELECT * FROM cost_reservations WHERE id=? AND status='reserved' FOR UPDATE");
            $s->execute([$reservationId]);
            $r = $s->fetch();
            if (!$r) { $this->db->commit(); return; }
            $est = (int)$r['estimated_micros'];
            $real = $actual ?? $est;
            if ($est > 0 || $real > 0) {
                $this->db->prepare('UPDATE budgets SET reserved_micros=GREATEST(0,reserved_micros-?),spent_micros=spent_micros+? WHERE tenant_id IN (0,?) AND period=?')
                    ->execute([$est, $real, $r['tenant_id'], $r['period']]);
            }
            $this->db->prepare("UPDATE cost_reservations SET status='committed',actual_micros=?,settled_at=UTC_TIMESTAMP() WHERE id=?")->execute([$real, $reservationId]);
            $this->db->commit();
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
        if ($real > $est && $est > 0) $this->notify((int)$r['tenant_id'], 'both', 'warning', 'cost_overrun', sprintf('El coste real (%s) superó la estimación (%s) en %s.', money($real), money($est), $r['task_ref']), 'overrun:'.$reservationId);
        $this->checkThresholds((int)$r['tenant_id']);
    }

    /** Correct a provider-billed reservation after importing verified invoice data. */
    public function reconcileInvoice(int $reservationId,int $actual):void {
        if($actual<0)throw new InvalidArgumentException('Coste negativo');
        $this->retryTransaction(function()use($reservationId,$actual){
            $this->db->beginTransaction();
            try{
                $this->lockReservationBudgets($reservationId);
                $s=$this->db->prepare("SELECT * FROM cost_reservations WHERE id=? AND status='committed' FOR UPDATE");
                $s->execute([$reservationId]);$r=$s->fetch();
                if($r){
                    $delta=$actual-(int)$r['actual_micros'];
                    if($delta!==0){
                        $this->db->prepare('UPDATE budgets SET spent_micros=GREATEST(0,spent_micros+?) WHERE tenant_id IN (0,?) AND period=?')->execute([$delta,$r['tenant_id'],$r['period']]);
                        $this->db->prepare('UPDATE cost_reservations SET actual_micros=? WHERE id=?')->execute([$actual,$reservationId]);
                    }
                }
                $this->db->commit();
            }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
        });
    }

    public function release(int $reservationId): void {
        $this->retryTransaction(fn()=> $this->releaseOnce($reservationId));
    }
    private function releaseOnce(int $reservationId): void {
        $this->db->beginTransaction();
        try {
            $this->lockReservationBudgets($reservationId);
            $s = $this->db->prepare("SELECT * FROM cost_reservations WHERE id=? AND status='reserved' FOR UPDATE");
            $s->execute([$reservationId]);
            if ($r = $s->fetch()) {
                if ((int)$r['estimated_micros'] > 0) $this->db->prepare('UPDATE budgets SET reserved_micros=GREATEST(0,reserved_micros-?) WHERE tenant_id IN (0,?) AND period=?')->execute([$r['estimated_micros'], $r['tenant_id'], $r['period']]);
                $this->db->prepare("UPDATE cost_reservations SET status='released',settled_at=UTC_TIMESTAMP() WHERE id=?")->execute([$reservationId]);
            }
            $this->db->commit();
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    /** Releases reservations left behind by crashed workers (older than $minutes). */
    public function releaseStale(int $minutes = 30): int {
        $s = $this->db->prepare("SELECT id FROM cost_reservations WHERE status='reserved' AND created_at < UTC_TIMESTAMP() - INTERVAL ? MINUTE");
        $s->execute([$minutes]);
        $ids = $s->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) $this->release((int)$id);
        return count($ids);
    }

    /** Expire only unapproved GPU requests. No provider request or reservation
     * is released by this sweep. An approved request is never silently revoked. */
    public function expirePendingGpuAuthorizations(int $minutes = 1440): int {
        if ($minutes < 1) throw new InvalidArgumentException('Caducidad no válida');
        $q = $this->db->prepare("SELECT id FROM cost_authorizations WHERE status='pending' AND consumed=0 AND created_at <= UTC_TIMESTAMP()-INTERVAL ? MINUTE AND (task_ref REGEXP '^voice:[0-9]+
        $ratio = (float)$this->policy($tenant)['alert_ratio'];
        foreach ([$tenant, 0] as $t) {
            $b = $this->budget($t);
            if ((int)$b['limit_micros'] < 1) continue;
            $used = ((int)$b['spent_micros'] + (int)$b['reserved_micros']) / (int)$b['limit_micros'];
            if ($used >= $ratio) $this->notify($t ?: null, $t ? 'both' : 'admin', 'warning', 'budget_threshold',
                sprintf('%s ha consumido el %d%% de su presupuesto mensual.', $t ? 'El cliente' : 'La plataforma', (int)round($used * 100)), 'threshold:'.$t.':'.$this->period);
        }
    }

    /** audience: client | admin | both. dedupe_key prevents repeated alerts. */
    public function notify(?int $tenant, string $audience, string $level, string $kind, string $message, ?string $dedupe = null): void {
        foreach ($audience === 'both' ? ['client', 'admin'] : [$audience] as $a) {
            $this->db->prepare('INSERT IGNORE INTO notifications(tenant_id,audience,level,kind,message,dedupe_key) VALUES(?,?,?,?,?,?)')
                ->execute([$a === 'client' && $tenant === null ? null : $tenant, $a, $level, $kind, mb_substr($message, 0, 500), $dedupe === null ? null : substr($a.':'.$dedupe, 0, 190)]);
        }
    }
}

function money(int $micros, ?string $currency = null): string {
    static $cur = null;
    if ($currency === null) {
        if ($cur === null) { try { $cur = (string)(studio_config()['billing_currency'] ?? 'USD'); } catch (Throwable) { $cur = 'USD'; } }
        $currency = $cur;
    }
    return number_format($micros / 1_000_000, $micros > 0 && $micros < 10_000 ? 4 : 2, ',', '.').' '.$currency;
}

function money_parse(string $value): int {
    $v = str_replace([' ', ','], ['', '.'], trim($value));
    if ($v === '' ) return 0;
    if (!preg_match('/^\d+(\.\d{1,6})?$/D', $v)) throw new InvalidArgumentException('Importe no válido');
    [$int, $dec] = array_pad(explode('.', $v), 2, '');
    return (int)$int * 1_000_000 + (int)str_pad($dec, 6, '0');
}

/** task_ref format: job:{id}:{stage} | task:{id}. Resume work after an approval. */
function task_ref_requeue(PDO $db, int $tenant, string $ref): void {
    if (preg_match('/^job:(\d+):/', $ref, $m)) $db->prepare("UPDATE jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^task:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE office_tasks SET status='queued' WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^voice:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE voice_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^audio:(\d+)$/D', $ref, $m)) {
        $db->prepare("UPDATE audio_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
        $db->prepare("UPDATE production_items SET status='waiting',error=NULL WHERE audio_job_id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    }
    elseif (preg_match('/^neural:(\d+)$/D', $ref, $m)) {
        $db->prepare("UPDATE neural_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
        $db->prepare("UPDATE production_items SET status='waiting',error=NULL WHERE neural_job_id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    }
    elseif (preg_match('/^orch:\d+:(\d+):v\d+$/D', $ref, $m)) { require_once __DIR__.'/Orchestrator.php'; (new Orchestrator($db))->unblock($tenant, (int)$m[1], true); }
}

function task_ref_fail(PDO $db, int $tenant, string $ref, string $reason): void {
    if (preg_match('/^job:(\d+):/', $ref, $m)) $db->prepare("UPDATE jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^task:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE office_tasks SET status='failed' WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^voice:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE voice_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^audio:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE audio_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^neural:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE neural_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^orch:\d+:(\d+):v\d+$/D', $ref, $m)) { require_once __DIR__.'/Orchestrator.php'; (new Orchestrator($db))->unblock($tenant, (int)$m[1], false, $reason); }
}
 OR task_ref REGEXP '^audio:[0-9]+
        $ratio = (float)$this->policy($tenant)['alert_ratio'];
        foreach ([$tenant, 0] as $t) {
            $b = $this->budget($t);
            if ((int)$b['limit_micros'] < 1) continue;
            $used = ((int)$b['spent_micros'] + (int)$b['reserved_micros']) / (int)$b['limit_micros'];
            if ($used >= $ratio) $this->notify($t ?: null, $t ? 'both' : 'admin', 'warning', 'budget_threshold',
                sprintf('%s ha consumido el %d%% de su presupuesto mensual.', $t ? 'El cliente' : 'La plataforma', (int)round($used * 100)), 'threshold:'.$t.':'.$this->period);
        }
    }

    /** audience: client | admin | both. dedupe_key prevents repeated alerts. */
    public function notify(?int $tenant, string $audience, string $level, string $kind, string $message, ?string $dedupe = null): void {
        foreach ($audience === 'both' ? ['client', 'admin'] : [$audience] as $a) {
            $this->db->prepare('INSERT IGNORE INTO notifications(tenant_id,audience,level,kind,message,dedupe_key) VALUES(?,?,?,?,?,?)')
                ->execute([$a === 'client' && $tenant === null ? null : $tenant, $a, $level, $kind, mb_substr($message, 0, 500), $dedupe === null ? null : substr($a.':'.$dedupe, 0, 190)]);
        }
    }
}

function money(int $micros, ?string $currency = null): string {
    static $cur = null;
    if ($currency === null) {
        if ($cur === null) { try { $cur = (string)(studio_config()['billing_currency'] ?? 'USD'); } catch (Throwable) { $cur = 'USD'; } }
        $currency = $cur;
    }
    return number_format($micros / 1_000_000, $micros > 0 && $micros < 10_000 ? 4 : 2, ',', '.').' '.$currency;
}

function money_parse(string $value): int {
    $v = str_replace([' ', ','], ['', '.'], trim($value));
    if ($v === '' ) return 0;
    if (!preg_match('/^\d+(\.\d{1,6})?$/D', $v)) throw new InvalidArgumentException('Importe no válido');
    [$int, $dec] = array_pad(explode('.', $v), 2, '');
    return (int)$int * 1_000_000 + (int)str_pad($dec, 6, '0');
}

/** task_ref format: job:{id}:{stage} | task:{id}. Resume work after an approval. */
function task_ref_requeue(PDO $db, int $tenant, string $ref): void {
    if (preg_match('/^job:(\d+):/', $ref, $m)) $db->prepare("UPDATE jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^task:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE office_tasks SET status='queued' WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^voice:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE voice_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^audio:(\d+)$/D', $ref, $m)) {
        $db->prepare("UPDATE audio_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
        $db->prepare("UPDATE production_items SET status='waiting',error=NULL WHERE audio_job_id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    }
    elseif (preg_match('/^neural:(\d+)$/D', $ref, $m)) {
        $db->prepare("UPDATE neural_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
        $db->prepare("UPDATE production_items SET status='waiting',error=NULL WHERE neural_job_id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    }
    elseif (preg_match('/^orch:\d+:(\d+):v\d+$/D', $ref, $m)) { require_once __DIR__.'/Orchestrator.php'; (new Orchestrator($db))->unblock($tenant, (int)$m[1], true); }
}

function task_ref_fail(PDO $db, int $tenant, string $ref, string $reason): void {
    if (preg_match('/^job:(\d+):/', $ref, $m)) $db->prepare("UPDATE jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^task:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE office_tasks SET status='failed' WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^voice:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE voice_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^audio:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE audio_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^neural:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE neural_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^orch:\d+:(\d+):v\d+$/D', $ref, $m)) { require_once __DIR__.'/Orchestrator.php'; (new Orchestrator($db))->unblock($tenant, (int)$m[1], false, $reason); }
}
 OR task_ref REGEXP '^neural:[0-9]+
        $ratio = (float)$this->policy($tenant)['alert_ratio'];
        foreach ([$tenant, 0] as $t) {
            $b = $this->budget($t);
            if ((int)$b['limit_micros'] < 1) continue;
            $used = ((int)$b['spent_micros'] + (int)$b['reserved_micros']) / (int)$b['limit_micros'];
            if ($used >= $ratio) $this->notify($t ?: null, $t ? 'both' : 'admin', 'warning', 'budget_threshold',
                sprintf('%s ha consumido el %d%% de su presupuesto mensual.', $t ? 'El cliente' : 'La plataforma', (int)round($used * 100)), 'threshold:'.$t.':'.$this->period);
        }
    }

    /** audience: client | admin | both. dedupe_key prevents repeated alerts. */
    public function notify(?int $tenant, string $audience, string $level, string $kind, string $message, ?string $dedupe = null): void {
        foreach ($audience === 'both' ? ['client', 'admin'] : [$audience] as $a) {
            $this->db->prepare('INSERT IGNORE INTO notifications(tenant_id,audience,level,kind,message,dedupe_key) VALUES(?,?,?,?,?,?)')
                ->execute([$a === 'client' && $tenant === null ? null : $tenant, $a, $level, $kind, mb_substr($message, 0, 500), $dedupe === null ? null : substr($a.':'.$dedupe, 0, 190)]);
        }
    }
}

function money(int $micros, ?string $currency = null): string {
    static $cur = null;
    if ($currency === null) {
        if ($cur === null) { try { $cur = (string)(studio_config()['billing_currency'] ?? 'USD'); } catch (Throwable) { $cur = 'USD'; } }
        $currency = $cur;
    }
    return number_format($micros / 1_000_000, $micros > 0 && $micros < 10_000 ? 4 : 2, ',', '.').' '.$currency;
}

function money_parse(string $value): int {
    $v = str_replace([' ', ','], ['', '.'], trim($value));
    if ($v === '' ) return 0;
    if (!preg_match('/^\d+(\.\d{1,6})?$/D', $v)) throw new InvalidArgumentException('Importe no válido');
    [$int, $dec] = array_pad(explode('.', $v), 2, '');
    return (int)$int * 1_000_000 + (int)str_pad($dec, 6, '0');
}

/** task_ref format: job:{id}:{stage} | task:{id}. Resume work after an approval. */
function task_ref_requeue(PDO $db, int $tenant, string $ref): void {
    if (preg_match('/^job:(\d+):/', $ref, $m)) $db->prepare("UPDATE jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^task:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE office_tasks SET status='queued' WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^voice:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE voice_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^audio:(\d+)$/D', $ref, $m)) {
        $db->prepare("UPDATE audio_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
        $db->prepare("UPDATE production_items SET status='waiting',error=NULL WHERE audio_job_id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    }
    elseif (preg_match('/^neural:(\d+)$/D', $ref, $m)) {
        $db->prepare("UPDATE neural_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
        $db->prepare("UPDATE production_items SET status='waiting',error=NULL WHERE neural_job_id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    }
    elseif (preg_match('/^orch:\d+:(\d+):v\d+$/D', $ref, $m)) { require_once __DIR__.'/Orchestrator.php'; (new Orchestrator($db))->unblock($tenant, (int)$m[1], true); }
}

function task_ref_fail(PDO $db, int $tenant, string $ref, string $reason): void {
    if (preg_match('/^job:(\d+):/', $ref, $m)) $db->prepare("UPDATE jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^task:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE office_tasks SET status='failed' WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^voice:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE voice_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^audio:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE audio_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^neural:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE neural_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^orch:\d+:(\d+):v\d+$/D', $ref, $m)) { require_once __DIR__.'/Orchestrator.php'; (new Orchestrator($db))->unblock($tenant, (int)$m[1], false, $reason); }
}
) ORDER BY id LIMIT 200");
        $q->execute([$minutes]);
        $ids = $q->fetchAll(PDO::FETCH_COLUMN);
        $count = 0;
        foreach ($ids as $id) {
            $count += $this->retryTransaction(function () use ($id, $minutes): int {
                $this->db->beginTransaction();
                try {
                    $q = $this->db->prepare("SELECT * FROM cost_authorizations WHERE id=? AND status='pending' AND consumed=0 AND created_at <= UTC_TIMESTAMP()-INTERVAL ? MINUTE FOR UPDATE");
                    $q->execute([$id,$minutes]); $a=$q->fetch();
                    if (!$a) { $this->db->commit(); return 0; }
                    $this->db->prepare("UPDATE cost_authorizations SET status='rejected',decided_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
                    // Do not fail a task that has another active approval.
                    $q=$this->db->prepare("SELECT COUNT(*) FROM cost_authorizations WHERE tenant_id=? AND task_ref=? AND consumed=0 AND status IN ('pending','approved')");
                    $q->execute([$a['tenant_id'],$a['task_ref']]);
                    if (!(int)$q->fetchColumn()) task_ref_fail($this->db,(int)$a['tenant_id'],(string)$a['task_ref'],'Solicitud de coste caducada. Puedes iniciar una nueva generación.');
                    $this->db->commit();
                    return 1;
                } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
            });
        }
        return $count;
    }

    private function checkThresholds(int $tenant): void {
        $ratio = (float)$this->policy($tenant)['alert_ratio'];
        foreach ([$tenant, 0] as $t) {
            $b = $this->budget($t);
            if ((int)$b['limit_micros'] < 1) continue;
            $used = ((int)$b['spent_micros'] + (int)$b['reserved_micros']) / (int)$b['limit_micros'];
            if ($used >= $ratio) $this->notify($t ?: null, $t ? 'both' : 'admin', 'warning', 'budget_threshold',
                sprintf('%s ha consumido el %d%% de su presupuesto mensual.', $t ? 'El cliente' : 'La plataforma', (int)round($used * 100)), 'threshold:'.$t.':'.$this->period);
        }
    }

    /** audience: client | admin | both. dedupe_key prevents repeated alerts. */
    public function notify(?int $tenant, string $audience, string $level, string $kind, string $message, ?string $dedupe = null): void {
        foreach ($audience === 'both' ? ['client', 'admin'] : [$audience] as $a) {
            $this->db->prepare('INSERT IGNORE INTO notifications(tenant_id,audience,level,kind,message,dedupe_key) VALUES(?,?,?,?,?,?)')
                ->execute([$a === 'client' && $tenant === null ? null : $tenant, $a, $level, $kind, mb_substr($message, 0, 500), $dedupe === null ? null : substr($a.':'.$dedupe, 0, 190)]);
        }
    }
}

function money(int $micros, ?string $currency = null): string {
    static $cur = null;
    if ($currency === null) {
        if ($cur === null) { try { $cur = (string)(studio_config()['billing_currency'] ?? 'USD'); } catch (Throwable) { $cur = 'USD'; } }
        $currency = $cur;
    }
    return number_format($micros / 1_000_000, $micros > 0 && $micros < 10_000 ? 4 : 2, ',', '.').' '.$currency;
}

function money_parse(string $value): int {
    $v = str_replace([' ', ','], ['', '.'], trim($value));
    if ($v === '' ) return 0;
    if (!preg_match('/^\d+(\.\d{1,6})?$/D', $v)) throw new InvalidArgumentException('Importe no válido');
    [$int, $dec] = array_pad(explode('.', $v), 2, '');
    return (int)$int * 1_000_000 + (int)str_pad($dec, 6, '0');
}

/** task_ref format: job:{id}:{stage} | task:{id}. Resume work after an approval. */
function task_ref_requeue(PDO $db, int $tenant, string $ref): void {
    if (preg_match('/^job:(\d+):/', $ref, $m)) $db->prepare("UPDATE jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^task:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE office_tasks SET status='queued' WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^voice:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE voice_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^audio:(\d+)$/D', $ref, $m)) {
        $db->prepare("UPDATE audio_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
        $db->prepare("UPDATE production_items SET status='waiting',error=NULL WHERE audio_job_id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    }
    elseif (preg_match('/^neural:(\d+)$/D', $ref, $m)) {
        $db->prepare("UPDATE neural_jobs SET status='queued',error=NULL WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
        $db->prepare("UPDATE production_items SET status='waiting',error=NULL WHERE neural_job_id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    }
    elseif (preg_match('/^orch:\d+:(\d+):v\d+$/D', $ref, $m)) { require_once __DIR__.'/Orchestrator.php'; (new Orchestrator($db))->unblock($tenant, (int)$m[1], true); }
}

function task_ref_fail(PDO $db, int $tenant, string $ref, string $reason): void {
    if (preg_match('/^job:(\d+):/', $ref, $m)) $db->prepare("UPDATE jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^task:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE office_tasks SET status='failed' WHERE id=? AND tenant_id=? AND status='authorization'")->execute([(int)$m[1], $tenant]);
    elseif (preg_match('/^voice:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE voice_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^audio:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE audio_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^neural:(\d+)$/D', $ref, $m)) $db->prepare("UPDATE neural_jobs SET status='failed',error=? WHERE id=? AND tenant_id=? AND status='authorization'")->execute([$reason, (int)$m[1], $tenant]);
    elseif (preg_match('/^orch:\d+:(\d+):v\d+$/D', $ref, $m)) { require_once __DIR__.'/Orchestrator.php'; (new Orchestrator($db))->unblock($tenant, (int)$m[1], false, $reason); }
}
