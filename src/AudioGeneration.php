<?php
declare(strict_types=1);
require_once __DIR__.'/Gpu.php';
require_once __DIR__.'/SpendGuard.php';
require_once __DIR__.'/CostEngine.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/Assets.php';

/**
 * Neural sound design on RunPod Serverless (gpu-workers/audio):
 *   sfx    MOSS-SoundEffect v2.0, Apache-2.0: ambiences and effects, 1–30 s
 *   music  ACE-Step v1 3.5B, Apache-2.0: music, 5–240 s
 * The client pays (payer=client): a client grant in SpendGuard, the RunPod account
 * ceiling and the client's CostEngine budget must all allow the full maximum.
 * Nothing is substituted when the engine is unavailable: the job fails with the reason.
 */
const AUDIO_ENGINES = [
    'sfx' => ['label' => 'Efectos y ambientes (MOSS-SoundEffect v2.0)', 'model' => 'OpenMOSS-Team/MOSS-SoundEffect-v2.0', 'license' => 'Apache-2.0', 'min' => 1.0, 'max' => 30.0],
    'music' => ['label' => 'Música (ACE-Step v1 3.5B)', 'model' => 'ACE-Step/ACE-Step-v1-3.5B', 'license' => 'Apache-2.0', 'min' => 5.0, 'max' => 240.0],
];

/** Hard execution limit sent to RunPod: cold start, model load and generation, never unbounded. */
function audio_execution_timeout(string $engine, float $seconds): int {
    return $engine === 'sfx' ? (int)ceil(90 + 4 * $seconds) : (int)ceil(90 + 1.5 * $seconds);
}

function audio_endpoint(PDO $db, string $engine): ?array {
    return gpu_endpoints($db, $engine)[0] ?? null;
}

/** Why this engine cannot run now (null = it may run, subject to the client's grant and budget). */
function audio_engine_blocker(PDO $db, array $config, string $engine): ?string {
    if (!isset(AUDIO_ENGINES[$engine])) return 'Motor de audio desconocido';
    if (studio_free_only()) return 'Modo gratuito activo: la generación de audio neuronal usa GPU de pago (RunPod) y está bloqueada.';
    $ep = audio_endpoint($db, $engine);
    if (!$ep) return 'No hay ningún endpoint RunPod registrado con capacidad «'.$engine.'» (gpu-workers/audio).';
    if ($ep['price_micros_per_second'] === null) return 'El endpoint de audio no tiene precio por segundo configurado.';
    if (service_key($db, $config, 'runpod') === '') return 'Falta la clave de RunPod.';
    $guard = new SpendGuard($db);
    try { $guard->quote('runpod', (string)$ep['model'], $engine, audio_execution_timeout($engine, AUDIO_ENGINES[$engine]['min'])); }
    catch (SpendQuoteUnavailable $e) { return 'Sin tarifa verificada para '.$engine.': '.$e->getMessage(); }
    $acc = $guard->accountUsage('runpod', 'USD');
    if (!$acc['verified']) return 'Saldo de RunPod sin verificar en las últimas '.SPEND_ACCOUNT_VERIFY_MAX_HOURS.' h.';
    if (($acc['remaining'] ?? 0) <= 0) return 'Techo acumulado de RunPod agotado.';
    return null;
}

function audio_job_enqueue(PDO $db, int $tenant, int $brand, int $user, string $engine, string $prompt, float $seconds, ?string $lyrics = null, ?string $idem = null): int {
    $e = AUDIO_ENGINES[$engine] ?? throw new InvalidArgumentException('Motor de audio no válido');
    $prompt = trim($prompt);
    if (!preg_match('//u', $prompt) || mb_strlen($prompt) < 3 || mb_strlen($prompt) > 600 || preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $prompt)) throw new InvalidArgumentException('Describe el sonido (3–600 caracteres)');
    if (!is_finite($seconds) || $seconds < $e['min'] || $seconds > $e['max']) throw new InvalidArgumentException('Duración de '.$e['min'].' a '.$e['max'].' s');
    $lyrics = $lyrics === null ? null : trim($lyrics);
    if ($lyrics !== null && ($engine !== 'music' || mb_strlen($lyrics) > 4000)) throw new InvalidArgumentException('Letra no válida');
    $key = sha1(json_encode([$brand, $engine, $prompt, round($seconds, 2), $lyrics, $idem]));
    $s = $db->prepare('SELECT id FROM audio_jobs WHERE tenant_id=? AND idem_key=?');
    $s->execute([$tenant, $key]);
    if ($id = $s->fetchColumn()) return (int)$id;
    $q = $db->prepare('SELECT 1 FROM brands WHERE id=? AND tenant_id=?');
    $q->execute([$brand, $tenant]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
    $db->prepare('INSERT INTO audio_jobs(tenant_id,brand_id,user_id,idem_key,engine,prompt,lyrics,seconds,seed) VALUES(?,?,?,?,?,?,?,?,?)')
        ->execute([$tenant, $brand, $user, $key, $engine, $prompt, $lyrics, round($seconds, 2), random_int(0, 2147483646)]);
    return (int)$db->lastInsertId();
}

function audio_job_view(PDO $db, int $tenant, int $id): ?array {
    $s = $db->prepare('SELECT id,engine,prompt,seconds,status,error,result_resource_id,estimated_micros,cost_micros FROM audio_jobs WHERE id=? AND tenant_id=?');
    $s->execute([$id, $tenant]);
    $j = $s->fetch();
    if (!$j) return null;
    return ['id' => (int)$j['id'], 'engine' => $j['engine'], 'label' => AUDIO_ENGINES[$j['engine']]['label'] ?? $j['engine'], 'status' => $j['status'], 'error' => $j['error'],
        'resource' => $j['result_resource_id'] ? (int)$j['result_resource_id'] : null, 'seconds' => (float)$j['seconds'],
        'estimated_micros' => $j['estimated_micros'] === null ? null : (int)$j['estimated_micros'], 'cost_micros' => $j['cost_micros'] === null ? null : (int)$j['cost_micros']];
}

/** Advance audio jobs. Safe to call concurrently (per-job GET_LOCK + conditional updates). */
function audio_work(PDO $db, array $config, ?callable $http = null, int $max = 4): int {
    $rows = $db->query("SELECT j.*, TIMESTAMPDIFF(SECOND, j.updated_at, NOW()) age FROM audio_jobs j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.status IN ('queued','running') ORDER BY j.status='running' DESC, j.id LIMIT ".(int)$max)->fetchAll();
    if (!$rows) return 0;
    $done = 0;
    foreach ($rows as $j) {
        $l = $db->prepare('SELECT GET_LOCK(?,0)'); $l->execute(['studio_audio_'.$j['id']]);
        if (!$l->fetchColumn()) continue;
        try {
            if ($j['status'] === 'queued') {
                $why = audio_engine_blocker($db, $config, (string)$j['engine']);
                if ($why !== null) { audio_fail($db, (int)$j['id'], $why); continue; }
                audio_submit($db, $config, new RunPod(service_key($db, $config, 'runpod'), $http), $j);
            } else {
                audio_poll($db, $config, new RunPod(service_key($db, $config, 'runpod'), $http), $j);
            }
            $done++;
        } catch (Throwable $e) {
            error_log('audio job '.$j['id'].': '.$e->getMessage());
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute(['studio_audio_'.$j['id']]);
        }
    }
    return $done;
}

function audio_submit(PDO $db, array $config, RunPod $client, array $j): void {
    $fresh = $db->prepare('SELECT status FROM audio_jobs WHERE id=?'); $fresh->execute([$j['id']]);
    if ($fresh->fetchColumn() !== 'queued') return;
    $engine = (string)$j['engine'];
    $ep = audio_endpoint($db, $engine);
    if (!$ep) { audio_fail($db, (int)$j['id'], 'Endpoint de audio no disponible'); return; }
    $guard = new SpendGuard($db);
    $units = audio_execution_timeout($engine, (float)$j['seconds']);
    try { $quote = $guard->quote('runpod', (string)$ep['model'], $engine, $units); }
    catch (SpendQuoteUnavailable $e) { audio_fail($db, (int)$j['id'], 'Sin tarifa verificada: '.$e->getMessage()); return; }
    $estimate = (int)$quote['max_total'];
    $claim = $db->prepare("UPDATE audio_jobs SET attempts=attempts+1,model_id=? WHERE id=? AND status='queued'");
    $claim->execute([$ep['id'], $j['id']]);
    if ($claim->rowCount() !== 1) return;
    $attempt = (int)$j['attempts'] + 1;
    $taskRef = 'audio:'.$j['id'];
    try {
        $ticket = $guard->begin((int)$j['tenant_id'], (string)$j['payer'], 'runpod', (string)$ep['model'], $engine, $units, $taskRef.':a'.$attempt);
    } catch (SpendBlocked | SpendQuoteUnavailable | SpendDoNotResubmit $e) {
        audio_fail($db, (int)$j['id'], 'Gasto de GPU no autorizado: '.$e->getMessage());
        return;
    }
    $cost = new CostEngine($db);
    try {
        $res = $cost->reserve((int)$j['tenant_id'], $ep, $estimate, $taskRef, $taskRef.':'.$attempt);
    } catch (AuthorizationRequired $e) {
        $guard->markRejected($ticket, 'Pendiente de aprobación del cliente');
        $msg = $e->authorizationId ? 'Pendiente de autorizar el coste máximo ('.money($e->estimatedMicros).')' : 'Los recursos de pago están bloqueados para este cliente.';
        $db->prepare("UPDATE audio_jobs SET status=?,error=?,estimated_micros=? WHERE id=? AND status='queued'")->execute([$e->authorizationId ? 'authorization' : 'failed', $msg, $e->estimatedMicros, $j['id']]);
        return;
    } catch (CostUnknown | BudgetExceeded $e) {
        $guard->markRejected($ticket, 'Presupuesto del cliente');
        audio_fail($db, (int)$j['id'], $e instanceof CostUnknown ? 'El endpoint no tiene precio configurado: no se ejecuta.' : $e->getMessage());
        return;
    }
    $input = ['engine' => $engine, 'prompt' => $j['prompt'], 'seconds' => (float)$j['seconds'], 'seed' => (int)$j['seed'], 'format' => 'mp3'];
    if ($engine === 'music' && $j['lyrics'] !== null) $input['lyrics'] = $j['lyrics'];
    try {
        $remote = $client->submit((string)$ep['endpoint_ref'], $input, $db, $ticket);
    } catch (RemoteOutcomeUncertain $e) {
        $guard->markUncertain($ticket->id, $e->getMessage());
        $cost->settle($res['id'], null);
        $db->prepare("UPDATE audio_jobs SET status='uncertain',error=?,reservation_id=?,spend_operation_id=?,estimated_micros=? WHERE id=?")
            ->execute(['Resultado incierto en la GPU: no se reenvía. Pendiente de conciliación.', $res['id'], $ticket->id, $estimate, $j['id']]);
        return;
    } catch (Throwable $e) {
        $guard->markRejected($ticket, mb_substr($e->getMessage(), 0, 200));
        $cost->release($res['id']);
        audio_fail($db, (int)$j['id'], mb_substr($e->getMessage(), 0, 300));
        return;
    }
    $guard->markSubmitted($ticket, $remote);
    $db->prepare("UPDATE audio_jobs SET status='running',remote_id=?,reservation_id=?,spend_operation_id=?,estimated_micros=?,error=NULL WHERE id=? AND status='queued'")
        ->execute([$remote, $res['id'], $ticket->id, $estimate, $j['id']]);
}

function audio_settle(PDO $db, array $j, ?int $actual): void {
    if ($j['reservation_id']) (new CostEngine($db))->settle((int)$j['reservation_id'], $actual);
    if (!empty($j['spend_operation_id'])) (new SpendGuard($db))->settle((int)$j['spend_operation_id'], $actual);
}

function audio_poll(PDO $db, array $config, RunPod $client, array $j): void {
    $s = $db->prepare("SELECT * FROM ai_models WHERE id=? AND kind='gpu'"); $s->execute([$j['model_id']]);
    $ep = $s->fetch();
    if (!$ep || !$j['remote_id']) { audio_settle($db, $j, null); audio_fail($db, (int)$j['id'], 'Trabajo remoto perdido'); return; }
    $r = $client->status((string)$ep['endpoint_ref'], (string)$j['remote_id']);
    $body = $r['body'];
    $state = (string)($body['status'] ?? '');
    $seconds = (int)ceil(((int)($body['executionTime'] ?? 0) + (int)($body['delayTime'] ?? 0)) / 1000);
    $actual = $seconds > 0 && $ep['price_micros_per_second'] !== null ? $seconds * (int)$ep['price_micros_per_second'] : null;
    if ($state === 'COMPLETED') {
        audio_settle($db, $j, $actual);
        $out = is_array($body['output'] ?? null) ? $body['output'] : [];
        try {
            $resource = audio_store_result($db, $config, $j, $out);
        } catch (Throwable $e) {
            audio_fail($db, (int)$j['id'], 'Audio devuelto no válido: '.mb_substr($e->getMessage(), 0, 200), $actual);
            return;
        }
        $db->prepare("UPDATE audio_jobs SET status='done',result_resource_id=?,cost_micros=?,error=NULL WHERE id=? AND status='running'")
            ->execute([$resource, $actual ?? (int)$j['estimated_micros'], $j['id']]);
    } elseif (in_array($state, ['FAILED', 'CANCELLED', 'TIMED_OUT'], true) || ($r['status'] === 404 && (int)$j['age'] > 120)) {
        audio_settle($db, $j, $actual);
        $err = is_string($body['error'] ?? null) ? mb_substr($body['error'], 0, 200) : $state;
        audio_fail($db, (int)$j['id'], 'La generación de audio falló en la GPU ('.($err ?: 'sin detalle').')', $actual);
    } elseif ((int)$j['age'] > 1200) {
        $client->cancel((string)$ep['endpoint_ref'], (string)$j['remote_id']);
        audio_settle($db, $j, null);
        audio_fail($db, (int)$j['id'], 'Tiempo de espera agotado (20 min). Cancelado en la GPU.');
    } else {
        $db->prepare('UPDATE audio_jobs SET updated_at=updated_at WHERE id=?')->execute([$j['id']]);
    }
}

/** Decode, measure with ffprobe (real audio stream, duration within 0.5 s) and store in the brand library. */
function audio_store_result(PDO $db, array $config, array $j, array $out): int {
    if (!empty($out['error'])) throw new RuntimeException((string)$out['error']);
    $b64 = $out['audio_b64'] ?? null;
    $bytes = is_string($b64) && strlen($b64) <= 70_000_000 ? base64_decode($b64, true) : false;
    if (!is_string($bytes) || strlen($bytes) < 1000) throw new RuntimeException('sin datos de audio');
    asset_require_space(strlen($bytes));
    $root = asset_root();
    if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
    $name = bin2hex(random_bytes(24));
    $path = $root.'/'.$name;
    if (file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes)) { @unlink($path); throw new RuntimeException('Escritura incompleta'); }
    try {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!in_array($mime, ['audio/mpeg', 'audio/wav', 'audio/x-wav'], true)) throw new RuntimeException('formato '.$mime);
        $probe = media_streams((string)($config['ffprobe_binary'] ?? '/usr/bin/ffprobe'), $path);
        if (!$probe['audio'] || $probe['video']) throw new RuntimeException('no contiene una pista de audio');
        if (abs($probe['duration'] - (float)$j['seconds']) > 0.5) throw new RuntimeException(sprintf('duración %.2f s en lugar de %.2f s', $probe['duration'], (float)$j['seconds']));
        $engine = AUDIO_ENGINES[$j['engine']];
        $prov = ['engine' => 'runpod:'.$j['engine'], 'model' => $engine['model'], 'license' => $engine['license'], 'prompt' => $j['prompt'], 'seed' => (int)$j['seed'],
            'duration' => round($probe['duration'], 2), 'origin' => 'audio_job:'.$j['id'], 'generated' => true];
        $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')
            ->execute([$j['tenant_id'], $j['brand_id'], $name, ($j['engine'] === 'sfx' ? 'ambiente-' : 'musica-').$j['id'].($mime === 'audio/mpeg' ? '.mp3' : '.wav'), $mime, strlen($bytes), json_encode($prov, JSON_UNESCAPED_UNICODE)]);
        return (int)$db->lastInsertId();
    } catch (Throwable $e) { @unlink($path); throw $e; }
}

function audio_fail(PDO $db, int $id, string $msg, ?int $cost = null): void {
    $db->prepare("UPDATE audio_jobs SET status='failed',error=?,cost_micros=COALESCE(?,cost_micros) WHERE id=? AND status IN ('queued','running')")->execute([mb_substr($msg, 0, 300), $cost, $id]);
}
