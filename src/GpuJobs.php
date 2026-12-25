<?php
declare(strict_types=1);
require_once __DIR__.'/Gpu.php';
require_once __DIR__.'/SpendGuard.php';
require_once __DIR__.'/CostEngine.php';
require_once __DIR__.'/ModelAcceptanceGuard.php';

/**
 * Shared lifecycle of a paid asynchronous GPU job stored in a queue table
 * (audio_jobs, neural_jobs): SpendGuard ticket against the payer's grant and the
 * account ceiling → client budget (CostEngine) → submit with the quoted hard timeout →
 * poll → settle both ledgers conservatively pending invoice reconciliation. Uncertain submissions are never resent.
 * Tables need: id, tenant_id, status, attempts, payer, model_id, remote_id, reservation_id,
 * spend_operation_id, estimated_micros, cost_micros, error, updated_at.
 */
const GPU_JOB_TABLES = ['audio_jobs' => 'audio', 'neural_jobs' => 'neural'];

function gpu_job_table(string $table): string {
    return isset(GPU_JOB_TABLES[$table]) ? $table : throw new InvalidArgumentException('Cola GPU desconocida');
}

function gpu_job_fail(PDO $db, string $table, int $id, string $msg, ?int $cost = null): void {
    $db->prepare('UPDATE '.gpu_job_table($table)." SET status='failed',error=?,cost_micros=COALESCE(?,cost_micros) WHERE id=? AND status IN ('queued','running')")->execute([mb_substr($msg, 0, 300), $cost, $id]);
}

/** Reserve, authorize and submit one queued job. $input is passed to the selected transport. */
function gpu_job_submit(PDO $db, string $table, GpuTransport $client, array $job, array $endpoint, string $operation, int $units, array $input): void {
    $table = gpu_job_table($table);
    $fresh = $db->prepare("SELECT status FROM $table WHERE id=?"); $fresh->execute([$job['id']]);
    if ($fresh->fetchColumn() !== 'queued') return;
    gpu_assert_transport($client, $endpoint);
    $guard = new SpendGuard($db);
    try { $quote = $guard->quote($client->provider(), (string)$endpoint['model'], $operation, $units); }
    catch (SpendQuoteUnavailable $e) { gpu_job_fail($db, $table, (int)$job['id'], 'Sin tarifa verificada: '.$e->getMessage()); return; }
    try{model_acceptance_assert($db,$table,$job,$endpoint,$quote);}catch(RuntimeException $e){gpu_job_fail($db,$table,(int)$job['id'],$e->getMessage());return;}
    $estimate = (int)$quote['max_total'];
    $claim = $db->prepare("UPDATE $table SET attempts=attempts+1,model_id=? WHERE id=? AND status='queued'");
    $claim->execute([$endpoint['id'], $job['id']]);
    if ($claim->rowCount() !== 1) return;
    $taskRef = GPU_JOB_TABLES[$table].':'.$job['id'];
    $attempt = (int)$job['attempts'] + 1;
    try {
        $ticket = $guard->beginWithQuote((int)$job['tenant_id'], (string)$job['payer'], $quote, $taskRef.':a'.$attempt);
    } catch (SpendBlocked | SpendQuoteUnavailable | SpendDoNotResubmit $e) {
        gpu_job_fail($db, $table, (int)$job['id'], 'Gasto de GPU no autorizado: '.$e->getMessage());
        return;
    }
    $cost = new CostEngine($db);
    try {
        $res = $cost->reserve((int)$job['tenant_id'], $endpoint, $estimate, $taskRef, $taskRef.':'.$attempt);
    } catch (AuthorizationRequired $e) {
        $guard->markRejected($ticket, 'Pendiente de aprobación del cliente');
        $msg = $e->authorizationId ? 'Pendiente de autorizar el coste máximo ('.money($e->estimatedMicros).')' : 'Los recursos de pago están bloqueados para este cliente.';
        $db->prepare("UPDATE $table SET status=?,error=?,estimated_micros=? WHERE id=? AND status='queued'")->execute([$e->authorizationId ? 'authorization' : 'failed', $msg, $e->estimatedMicros, $job['id']]);
        return;
    } catch (CostUnknown | BudgetExceeded $e) {
        $guard->markRejected($ticket, 'Presupuesto del cliente');
        gpu_job_fail($db, $table, (int)$job['id'], $e instanceof CostUnknown ? 'El endpoint no tiene precio configurado: no se ejecuta.' : $e->getMessage());
        return;
    }
    // Persist the reservation before the first potentially billable network call.
    // After a crash a queued row with this marker must be reconciled, never sent again.
    $mark=$db->prepare("UPDATE $table SET reservation_id=?,spend_operation_id=?,estimated_micros=? WHERE id=? AND tenant_id=? AND status='queued' AND spend_operation_id IS NULL");
    $mark->execute([$res['id'],$ticket->id,$estimate,$job['id'],$job['tenant_id']]);
    if($mark->rowCount()!==1){$guard->markRejected($ticket,'Encargo modificado antes de enviar');$cost->release($res['id']);return;}
    try {
        $remote = $client->submit((string)$endpoint['endpoint_ref'], $input, $db, $ticket);
    } catch (RemoteOutcomeUncertain $e) {
        $guard->markUncertain($ticket->id, $e->getMessage());
        $cost->settle($res['id'], null);
        $db->prepare("UPDATE $table SET status='uncertain',error=?,reservation_id=?,spend_operation_id=?,estimated_micros=? WHERE id=?")
            ->execute(['Resultado incierto en la GPU: no se reenvía. Pendiente de conciliación.', $res['id'], $ticket->id, $estimate, $job['id']]);
        return;
    } catch (Throwable $e) {
        $guard->markRejected($ticket, mb_substr($e->getMessage(), 0, 200));
        $cost->release($res['id']);
        gpu_job_fail($db, $table, (int)$job['id'], mb_substr($e->getMessage(), 0, 300));
        return;
    }
    $guard->markSubmitted($ticket, $remote);
    $db->prepare("UPDATE $table SET status='running',remote_id=?,reservation_id=?,spend_operation_id=?,estimated_micros=?,error=NULL WHERE id=? AND status='queued'")
        ->execute([$remote, $res['id'], $ticket->id, $estimate, $job['id']]);
}

function gpu_job_settle(PDO $db, array $job, ?int $actual): void {
    if ($job['reservation_id']) (new CostEngine($db))->settle((int)$job['reservation_id'], $actual);
    if (!empty($job['spend_operation_id'])) (new SpendGuard($db))->settle((int)$job['spend_operation_id'], $actual);
}

/**
 * Poll a running job. $store(array $output): int stores the result and returns the resource id.
 * $job needs 'age' (seconds since last update).
 */
function gpu_job_poll(PDO $db, string $table, GpuTransport $client, array $job, callable $store, int $maxAgeSeconds = 1200): void {
    $table = gpu_job_table($table);
    $s = $db->prepare("SELECT * FROM ai_models WHERE id=? AND kind='gpu'"); $s->execute([$job['model_id']]);
    $ep = $s->fetch();
    if (!$ep || !$job['remote_id']) { gpu_job_settle($db, $job, null); gpu_job_fail($db, $table, (int)$job['id'], 'Trabajo remoto perdido'); return; }
    gpu_assert_transport($client, $ep);
    $r = $client->status((string)$ep['endpoint_ref'], (string)$job['remote_id']);
    $body = $r['body'];
    $state = $r['status'] === 200 ? (string)($body['status'] ?? '') : '';
    // Execution/delay are not a bill: the selected GPU, startup, idle and
    // additional charges are not reliably itemised. Keep the approved maximum
    // until invoice reconciliation rather than releasing funds prematurely.
    $actual = null;
    if ($r['status'] === 404 && (int)$job['age'] > 120) {
        $message='El proveedor GPU no encuentra el trabajo remoto (HTTP 404). Comprueba el endpoint y concilia el coste; no se reenvía automáticamente.';
        if(!empty($job['spend_operation_id']))(new SpendGuard($db))->markUncertain((int)$job['spend_operation_id'],$message);
        $db->prepare("UPDATE $table SET status='uncertain',error=? WHERE id=? AND status='running'")->execute([$message,$job['id']]);
        return;
    }
    if ($state === 'COMPLETED') {
        gpu_job_settle($db, $job, $actual);
        $out = is_array($body['output'] ?? null) ? $body['output'] : [];
        try {
            if (!empty($out['error'])) throw new RuntimeException((string)$out['error']);
            $resource = $store($out);
        } catch (Throwable $e) {
            gpu_job_fail($db, $table, (int)$job['id'], 'Resultado de la GPU no válido: '.mb_substr($e->getMessage(), 0, 200), $actual ?? (int)$job['estimated_micros']);
            return;
        }
        $db->prepare("UPDATE $table SET status='done',result_resource_id=?,cost_micros=?,error=NULL WHERE id=? AND status='running'")->execute([$resource, $actual ?? (int)$job['estimated_micros'], $job['id']]);
    } elseif (in_array($state, ['FAILED', 'CANCELLED', 'TIMED_OUT'], true)) {
        gpu_job_settle($db, $job, $actual);
        $err = is_string($body['error'] ?? null) ? mb_substr($body['error'], 0, 200) : $state;
        gpu_job_fail($db, $table, (int)$job['id'], 'La generación falló en la GPU ('.($err ?: 'sin detalle').')', $actual ?? (int)$job['estimated_micros']);
    } elseif ((int)$job['age'] > $maxAgeSeconds) {
        $message=gpu_cancel_pending($client,(string)$ep['endpoint_ref'],(string)$job['remote_id']);
        if(!empty($job['spend_operation_id']))(new SpendGuard($db))->markUncertain((int)$job['spend_operation_id'],$message);
        $db->prepare("UPDATE $table SET status='uncertain',error=? WHERE id=? AND status='running'")->execute([$message,$job['id']]);
    } else {
        $db->prepare("UPDATE $table SET updated_at=updated_at WHERE id=?")->execute([$job['id']]);
    }
}

/** Advance queued/running jobs of a table. $submit(array $job, callable $resolveTransport) and $poll(array $job, GpuTransport $client). */
function gpu_jobs_work(PDO $db, array $config, string $table, callable $submit, callable $poll, ?callable $http = null, int $max = 4, bool $proposalOnly=false,bool $avatarOnly=false): int {
    $table = gpu_job_table($table);
    if($proposalOnly&&$table!=='neural_jobs')throw new InvalidArgumentException('Invalid proposal GPU queue');
    $scope=$proposalOnly?" AND EXISTS (SELECT 1 FROM production_items i JOIN auto_proposal_batches a ON a.order_id=i.order_id AND a.tenant_id=i.tenant_id AND a.brand_id=i.brand_id AND a.status='dispatched' WHERE i.tenant_id=j.tenant_id AND i.brand_id=j.brand_id AND i.neural_job_id=j.id)":'';
    if($avatarOnly){if($table!=='neural_jobs')throw new InvalidArgumentException('Cola de identidad inválida');$scope.=" AND (j.avatar_id IS NOT NULL OR j.fictional_reference_id IS NOT NULL)";}
    $max=max(1,min(30,$max));
    // Interleave dispatch and polling. A full remote queue must not prevent
    // other authorized endpoints from receiving work. Preserve per-job locks.
    $rows = $db->query("SELECT eligible.* FROM (SELECT j.*, TIMESTAMPDIFF(SECOND,j.updated_at,NOW()) age,
        ROW_NUMBER() OVER(PARTITION BY j.status,j.tenant_id ORDER BY j.id) AS tenant_turn
        FROM $table j JOIN tenants t ON t.id=j.tenant_id AND t.active=1
        WHERE j.status IN ('queued','running')$scope) eligible
        ORDER BY tenant_turn, status='running' DESC, id LIMIT ".$max)->fetchAll();
    if($max>1){
        // When both phases exist, guarantee one slot for each, without exceeding max.
        foreach(['running','queued'] as $phase){
            if(in_array($phase,array_column($rows,'status'),true))continue;
            $q=$db->prepare("SELECT j.*,TIMESTAMPDIFF(SECOND,j.updated_at,NOW()) age FROM $table j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.status=? $scope ORDER BY j.id LIMIT 1");
            $q->execute([$phase]);$extra=$q->fetch();
            if($extra){if(count($rows)>=$max)array_pop($rows);$rows[]=$extra;}
        }
    }
    $done = 0;
    foreach ($rows as $j) {
        $lock = 'studio_'.GPU_JOB_TABLES[$table].'_'.$j['id'];
        $l = $db->prepare('SELECT GET_LOCK(?,0)'); $l->execute([$lock]);
        if (!$l->fetchColumn()) continue;
        try {
            // The initial queue snapshot may be stale while another worker held the lock.
            $q=$db->prepare("SELECT j.*, TIMESTAMPDIFF(SECOND,j.updated_at,NOW()) age FROM $table j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.id=? AND j.status IN ('queued','running')");
            $q->execute([$j['id']]);$fresh=$q->fetch();if(!$fresh)continue;$j=$fresh;
            if($j['status']==='queued'&&!empty($j['spend_operation_id'])){
                $q=$db->prepare("SELECT s.status,s.remote_ref FROM spend_operations s JOIN ai_models m ON m.id=? AND m.provider=s.provider WHERE s.id=? AND s.tenant_id=?");
                $q->execute([$j['model_id'],$j['spend_operation_id'],$j['tenant_id']]);$op=$q->fetch();
                if($op&&$op['status']==='submitted'&&preg_match('/^[A-Za-z0-9_-]{6,120}$/D',(string)$op['remote_ref'])){
                    $db->prepare("UPDATE $table SET status='running',remote_id=?,error=NULL WHERE id=? AND status='queued'")->execute([$op['remote_ref'],$j['id']]);
                }elseif($op&&$op['status']==='released'){
                    if(!empty($j['reservation_id']))(new CostEngine($db))->release((int)$j['reservation_id']);
                    gpu_job_fail($db,$table,(int)$j['id'],'Solicitud anterior rechazada; revisa antes de reintentar.');
                }else{
                    $message='Envío anterior interrumpido: concilia el trabajo remoto antes de repetirlo.';
                    if($op)(new SpendGuard($db))->markUncertain((int)$j['spend_operation_id'],$message);
                    if(!empty($j['reservation_id']))(new CostEngine($db))->settle((int)$j['reservation_id'],null);
                    $db->prepare("UPDATE $table SET status='uncertain',error=? WHERE id=? AND status='queued'")->execute([$message,$j['id']]);
                }
                $done++;continue;
            }
            // The submission callback selects the endpoint before resolving credentials.
            // Polling must use the persisted model, never a newly preferred provider.
            if ($j['status'] === 'queued') {
                $submit($j, static fn(array $ep): GpuTransport => gpu_transport($db, $config, (string)$ep['provider'], $http));
            } else {
                $model = $db->prepare("SELECT provider FROM ai_models WHERE id=? AND kind='gpu'");
                $model->execute([$j['model_id']]);
                $provider = $model->fetchColumn();
                if (!is_string($provider)) {
                    $message = 'Modelo remoto no disponible: concilia el trabajo antes de repetirlo.';
                    if (!empty($j['spend_operation_id'])) (new SpendGuard($db))->markUncertain((int)$j['spend_operation_id'], $message);
                    $db->prepare("UPDATE $table SET status='uncertain',error=? WHERE id=? AND status='running'")->execute([$message,$j['id']]);
                } else {
                    $poll($j, gpu_transport($db, $config, $provider, $http));
                }
            }
            $done++;
        } catch (InvalidArgumentException $e) {
            if ($j['status'] === 'queued') gpu_job_fail($db, $table, (int)$j['id'], $e->getMessage());
        } catch (Throwable $e) {
            error_log("$table {$j['id']}: ".$e->getMessage());
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
    }
    return $done;
}
