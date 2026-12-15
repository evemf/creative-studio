<?php
declare(strict_types=1);

/**
 * Voice Studio: consented voice profiles and synthesis jobs executed on a GPU
 * endpoint (RunPod Serverless, worker in gpu-workers/voice). Jobs survive
 * browser closure: bin/worker.php advances them; the page reads their status.
 *
 * Engines:
 *  kokoro      preset voices (Apache-2.0), no cloning
 *  chatterbox  zero-shot cloning from an authorized sample (MIT, watermarked)
 */
const VOICE_ENGINES = ['kokoro' => 'Voz predefinida (Kokoro)', 'chatterbox' => 'Voz clonada autorizada (Chatterbox)'];
const VOICE_LANGS = ['es' => 'Español', 'en' => 'Inglés', 'fr' => 'Francés', 'it' => 'Italiano', 'pt' => 'Portugués', 'de' => 'Alemán', 'ar'=>'Árabe', 'da'=>'Danés', 'el'=>'Griego', 'fi'=>'Finés', 'he'=>'Hebreo', 'hi'=>'Hindi', 'ja'=>'Japonés', 'ko'=>'Coreano', 'ms'=>'Malayo', 'nl'=>'Neerlandés', 'no'=>'Noruego', 'pl'=>'Polaco', 'ru'=>'Ruso', 'sv'=>'Sueco', 'sw'=>'Suajili', 'tr'=>'Turco', 'zh'=>'Chino mandarín'];
// Kokoro v1.0 preset voices per language (see hexgrad/Kokoro-82M VOICES.md).
const KOKORO_VOICES = ['es' => ['ef_dora' => 'Dora (mujer)', 'em_alex' => 'Álex (hombre)', 'em_santa' => 'Santa (hombre)'],
    'en' => ['af_heart' => 'Heart (woman)', 'am_michael' => 'Michael (man)'], 'fr' => ['ff_siwis' => 'Siwis (femme)'],
    'it' => ['if_sara' => 'Sara (donna)', 'im_nicola' => 'Nicola (uomo)'], 'pt' => ['pf_dora' => 'Dora (mulher)', 'pm_alex' => 'Alex (homem)'], 'de' => []];
const CHATTERBOX_LANGS = ['es','en','fr','it','pt','de','ar','da','el','fi','he','hi','ja','ko','ms','nl','no','pl','ru','sv','sw','tr','zh'];
const VOICE_MAX_CHARS = 5000;
const VOICE_EXPRESSIONS=['natural'=>'Natural','calm'=>'Serena','warm'=>'Cercana','energetic'=>'Enérgica','dramatic'=>'Dramática'];
function voice_expression_validate(mixed $v,string $engine):string {
 if(!is_string($v)||!isset(VOICE_EXPRESSIONS[$v]))throw new InvalidArgumentException('Interpretación no válida');
 if($engine!=='chatterbox'&&$v!=='natural')throw new InvalidArgumentException('La interpretación expresiva requiere Chatterbox.');
 return $v;
}
const VOICE_CONSENT_TEXT = 'Declaro que la persona titular de esta voz ha autorizado expresamente su uso para generar audio sintético para esta marca, que conoce que el audio se procesará en un servicio de GPU en la nube y que puede revocar esta autorización en cualquier momento.';

function voice_root(): string { $c=function_exists('studio_setting')?studio_setting('voice_root',''):''; return is_string($c)&&$c!==''?rtrim($c,'/'):dirname(__DIR__).'/private-voices'; }

function voice_profile_create(PDO $db, int $tenant, int $brand, int $userId, array $p): int {
    $name = trim((string)($p['name'] ?? ''));
    $holder = trim((string)($p['holder'] ?? ''));
    $lang = (string)($p['language'] ?? 'es');
    if ($name === '' || mb_strlen($name) > 100 || $holder === '' || mb_strlen($holder) > 150) throw new InvalidArgumentException('Indica el nombre del perfil y de la persona titular');
    if (!in_array($lang, CHATTERBOX_LANGS, true)) throw new InvalidArgumentException('Idioma no disponible para clonación');
    if (empty($p['consent'])) throw new InvalidArgumentException('Se necesita la autorización expresa de la persona titular');
    $s = $db->prepare('SELECT id FROM voice_samples WHERE id=? AND tenant_id=? AND brand_id=? AND language=?');
    $s->execute([(int)($p['sample'] ?? 0), $tenant, $brand, $lang]);
    $sample = (int)$s->fetchColumn();
    if (!$sample) throw new InvalidArgumentException('Elige una muestra de esta marca');
    $db->prepare('INSERT INTO voice_profiles(tenant_id,brand_id,name,language,sample_id,consent_holder,consent_text,consent_user_id,consent_ip) VALUES(?,?,?,?,?,?,?,?,?)')
        ->execute([$tenant, $brand, $name, $lang, $sample, $holder, VOICE_CONSENT_TEXT, $userId, substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45)]);
    $id = (int)$db->lastInsertId();
    audit($db, $userId, $tenant, 'voice.profile_consent', 'voice_profile:'.$id, ['holder' => $holder, 'sample' => $sample]);
    return $id;
}

function voice_profile_revoke(PDO $db, int $tenant, int $id, int $userId): void {
    $db->beginTransaction();
    try {
        $s = $db->prepare("UPDATE voice_profiles SET status='revoked',revoked_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND status='active'");
        $s->execute([$id, $tenant]);
        if (!$s->rowCount()) throw new InvalidArgumentException('Perfil no disponible');
        // Pending jobs using this voice are cancelled; finished audio stays (the client may delete it).
        $db->prepare("UPDATE voice_jobs SET status='cancelled',error='Autorización de voz revocada' WHERE profile_id=? AND tenant_id=? AND status IN ('queued','authorization') AND spend_operation_id IS NULL AND reservation_id IS NULL")->execute([$id, $tenant]);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    audit($db, $userId, $tenant, 'voice.profile_revoked', 'voice_profile:'.$id);
}

function voice_job_create(PDO $db, int $tenant, int $brand, int $userId, array $p): int {
    studio_require_paid_enabled();
    $engine = (string)($p['engine'] ?? 'kokoro');
    $lang = (string)($p['language'] ?? 'es');
    $text = trim(str_replace("\r", '', (string)($p['text'] ?? '')));
    $speed = round((float)($p['speed'] ?? 1), 2);
    if (!isset(VOICE_ENGINES[$engine]) || !isset(VOICE_LANGS[$lang])) throw new InvalidArgumentException('Motor o idioma no válido');
    if ($text === '' || !preg_match('//u', $text) || mb_strlen($text) > VOICE_MAX_CHARS) throw new InvalidArgumentException('El texto debe tener entre 1 y '.VOICE_MAX_CHARS.' caracteres');
    if (!is_finite($speed) || $speed < 0.7 || $speed > 1.3) throw new InvalidArgumentException('Velocidad fuera de rango');
    $expression=voice_expression_validate($p['expression']??'natural',$engine);
    if($expression!=='natural'&&!(studio_config()['voice_expression_worker_confirmed']??false))throw new InvalidArgumentException('Actualiza y valida primero el worker expresivo de voz.');
    $profile = null; $voice = '';
    if ($engine === 'kokoro') {
        $voice = (string)($p['voice'] ?? '');
        if (!isset(KOKORO_VOICES[$lang][$voice])) throw new InvalidArgumentException('Voz no disponible en ese idioma');
    } else {
        $s = $db->prepare("SELECT id,language FROM voice_profiles WHERE id=? AND tenant_id=? AND brand_id=? AND status='active'");
        $s->execute([(int)($p['profile'] ?? 0), $tenant, $brand]);
        $row = $s->fetch();
        if (!$row) throw new InvalidArgumentException('Perfil de voz no disponible o revocado');
        if ($row['language'] !== $lang) throw new InvalidArgumentException('El idioma debe coincidir con el perfil autorizado.');
        $profile = (int)$row['id'];
        if (!in_array($lang, CHATTERBOX_LANGS, true)) throw new InvalidArgumentException('Idioma no disponible para voz clonada');
    }
    $endpoints = gpu_endpoints($db, 'tts');
    if (!$endpoints) throw new InvalidArgumentException('No hay ningún servicio de GPU de voz habilitado. La plataforma debe configurarlo en Superadministración → Servicios.');
    $ep = $endpoints[0];
    $est = gpu_estimate_micros($ep, gpu_estimate_seconds($engine, $text));
    $db->prepare('INSERT INTO voice_jobs(tenant_id,brand_id,profile_id,model_id,engine,voice,language,text,speed,expression,estimated_micros,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$tenant, $brand, $profile, $ep['id'], $engine, $voice, $lang, $text, $speed, $expression, $est, $userId]);
    return (int)$db->lastInsertId();
}

function voice_job_cancel(PDO $db, int $tenant, int $id): void {
    $s = $db->prepare("UPDATE voice_jobs SET status='cancelled' WHERE id=? AND tenant_id=? AND status IN ('queued','authorization','failed') AND (status<>'queued' OR spend_operation_id IS NULL)");
    $s->execute([$id, $tenant]);
    if (!$s->rowCount()) throw new InvalidArgumentException('Encargo no cancelable');
}

function voice_job_retry(PDO $db, int $tenant, int $id): void {
    // Only a definitive rejection may be retried. Keep historical ledger rows;
    // a new attempt gets its own idempotency key and fresh authorization.
    $s = $db->prepare("UPDATE voice_jobs j LEFT JOIN spend_operations o ON o.id=j.spend_operation_id AND o.tenant_id=j.tenant_id AND o.provider='runpod' LEFT JOIN cost_reservations r ON r.id=j.reservation_id AND r.tenant_id=j.tenant_id SET j.status='queued',j.error=NULL,j.remote_id=NULL,j.reservation_id=NULL,j.spend_operation_id=NULL,j.cost_micros=NULL WHERE j.id=? AND j.tenant_id=? AND j.status='failed' AND j.attempts<5 AND j.remote_id IS NULL AND j.cost_micros IS NULL AND (j.spend_operation_id IS NULL OR (o.status='released' AND o.remote_ref IS NULL)) AND (j.reservation_id IS NULL OR r.status='released')");
    $s->execute([$id, $tenant]);
    if (!$s->rowCount()) throw new InvalidArgumentException('Encargo no reintentable');
}

/**
 * Advance voice jobs: submit queued ones (after cost reservation) and poll
 * running ones. Safe to call concurrently (per-job GET_LOCK + conditional updates).
 */
function voice_work(PDO $db, array $config, ?int $tenant = null, ?callable $http = null, int $max = 5): void {
    $filter = $tenant === null ? '' : ' AND j.tenant_id='.(int)$tenant;
    $rows = $db->query("SELECT j.*, TIMESTAMPDIFF(SECOND, j.updated_at, NOW()) age FROM voice_jobs j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.status IN ('queued','running')$filter ORDER BY j.status='running' DESC, j.id LIMIT ".(int)$max)->fetchAll();
    if (!$rows) return;
    try { $client = new RunPod(service_key($db, $config, 'runpod'), $http); }
    catch (InvalidArgumentException $e) {
        foreach ($rows as $j) if ($j['status'] === 'queued') $db->prepare("UPDATE voice_jobs SET status='failed',error=? WHERE id=? AND status='queued' AND spend_operation_id IS NULL AND reservation_id IS NULL")->execute([mb_substr($e->getMessage(), 0, 300), $j['id']]);
        return;
    }
    foreach ($rows as $j) {
        $lock = 'studio_voice_'.$j['id'];
        $l = $db->prepare('SELECT GET_LOCK(?,0)'); $l->execute([$lock]);
        if (!$l->fetchColumn()) continue;
        try {
            $q=$db->prepare("SELECT j.*, TIMESTAMPDIFF(SECOND,j.updated_at,NOW()) age FROM voice_jobs j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.id=? AND j.status IN ('queued','running')");
            $q->execute([$j['id']]);$fresh=$q->fetch();if(!$fresh)continue;$j=$fresh;
            if($j['status']==='queued'&&!empty($j['spend_operation_id'])){
                $q=$db->prepare("SELECT status,remote_ref FROM spend_operations WHERE id=? AND tenant_id=? AND provider='runpod'");
                $q->execute([$j['spend_operation_id'],$j['tenant_id']]);$op=$q->fetch();
                if($op&&$op['status']==='submitted'&&preg_match('/^[A-Za-z0-9_-]{6,120}$/D',(string)$op['remote_ref'])){
                    $db->prepare("UPDATE voice_jobs SET status='running',remote_id=?,error=NULL WHERE id=? AND status='queued'")->execute([$op['remote_ref'],$j['id']]);
                }elseif($op&&$op['status']==='released'){
                    if(!empty($j['reservation_id']))(new CostEngine($db))->release((int)$j['reservation_id']);
                    voice_fail($db,(int)$j['id'],'Solicitud anterior rechazada; puedes reintentar tras corregir la causa.');
                }else{
                    $message='Envío anterior interrumpido: concilia el trabajo remoto antes de repetirlo.';
                    if($op)(new SpendGuard($db))->markUncertain((int)$j['spend_operation_id'],$message);
                    if(!empty($j['reservation_id']))(new CostEngine($db))->settle((int)$j['reservation_id'],null);
                    $db->prepare("UPDATE voice_jobs SET status='uncertain',error=? WHERE id=? AND status='queued'")->execute([$message,$j['id']]);
                }
                continue;
            }
            $j['status'] === 'queued' ? voice_submit($db, $config, $client, $j) : voice_poll($db, $client, $j);
        }
        catch (Throwable $e) { error_log('voice job '.$j['id'].': '.$e->getMessage()); }
        finally { $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]); }
    }
}

function voice_model(PDO $db, int $id): ?array {
    $s = $db->prepare("SELECT * FROM ai_models WHERE id=? AND kind='gpu'");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function voice_submit(PDO $db, array $config, RunPod $client, array $j): void {
    $fresh = $db->prepare('SELECT status FROM voice_jobs WHERE id=?'); $fresh->execute([$j['id']]);
    if ($fresh->fetchColumn() !== 'queued') return;
    $ep = voice_model($db, (int)$j['model_id']);
    if (!$ep || !$ep['enabled']) { voice_fail($db, (int)$j['id'], 'El servicio de GPU asignado ya no está habilitado'); return; }
    $input = ['engine' => $j['engine'], 'text' => $j['text'], 'language' => $j['language'], 'speed' => (float)$j['speed'], 'format' => 'mp3'];
    if ($j['engine'] === 'kokoro') $input['voice'] = $j['voice'];
    else {
        $s = $db->prepare("SELECT s.filename FROM voice_profiles p JOIN voice_samples s ON s.id=p.sample_id AND s.tenant_id=p.tenant_id AND s.brand_id=p.brand_id WHERE p.id=? AND p.tenant_id=? AND p.brand_id=? AND p.language=? AND p.status='active'");
        $s->execute([$j['profile_id'], $j['tenant_id'], $j['brand_id'], $j['language']]);
        $file = $s->fetchColumn();
        if (!$file || !preg_match('/^[a-f0-9]{48}$/D', $file) || !is_file($path = voice_root().'/'.$file)) { voice_fail($db, (int)$j['id'], 'La muestra autorizada no está disponible o el perfil fue revocado'); return; }
        $input['reference_audio_b64'] = base64_encode((string)file_get_contents($path));
    }
    $expression=voice_expression_validate($j['expression']??'natural',$j['engine']);
    if($expression!=='natural'){
        if(empty($config['voice_expression_worker_confirmed'])){voice_fail($db,(int)$j['id'],'Worker expresivo no confirmado.');return;}
        $input['expression']=$expression;
    }
    // 1. Itemised maximum from the verified tariff (no tariff, no request).
    $guard = new SpendGuard($db);
    $units = gpu_execution_timeout((string)$j['engine'], (string)$j['text']);
    try { $quote = $guard->quote('runpod', (string)$ep['model'], 'tts', $units); }
    catch (SpendQuoteUnavailable $e) { voice_fail($db, (int)$j['id'], 'Sin tarifa verificada de la GPU: '.$e->getMessage()); return; }
    if ($quote['currency'] !== (string)studio_setting('billing_currency', 'USD')) { voice_fail($db, (int)$j['id'], 'La tarifa de la GPU está en otra moneda que la facturación'); return; }
    require_once __DIR__.'/ModelAcceptanceGuard.php';
    try{model_acceptance_assert($db,'voice_jobs',$j,$ep,$quote);}catch(RuntimeException $e){voice_fail($db,(int)$j['id'],$e->getMessage());return;}
    $estimate = (int)$quote['max_total'];
    // Every reservation attempt gets its own idempotency key.
    $claim = $db->prepare("UPDATE voice_jobs SET attempts=attempts+1 WHERE id=? AND status='queued'");
    $claim->execute([$j['id']]);
    if ($claim->rowCount() !== 1) return;
    $attempt = (int)$j['attempts'] + 1;
    $taskRef = 'voice:'.$j['id'];
    // 2. Operator authorization against the provider ceiling (SpendGuard) comes first:
    //    without it the platform cannot spend, whatever the client approves.
    try {
        $ticket = $guard->beginWithQuote((int)$j['tenant_id'], 'platform', $quote, 'voice:'.$j['id'].':a'.$attempt);
    } catch (SpendBlocked | SpendQuoteUnavailable | SpendDoNotResubmit $e) {
        voice_fail($db, (int)$j['id'], 'Gasto de GPU no autorizado por la plataforma: '.$e->getMessage());
        return;
    }
    // 3. Client budget and client approval (CostEngine) on the same full maximum.
    $cost = new CostEngine($db);
    try {
        $res = $cost->reserve((int)$j['tenant_id'], $ep, $estimate, $taskRef, $taskRef.':'.$attempt);
    } catch (AuthorizationRequired $e) {
        $guard->markRejected($ticket, 'Pendiente de aprobación del cliente');
        $msg = $e->authorizationId ? 'Pendiente de autorizar el coste máximo ('.money($e->estimatedMicros).')' : 'Los recursos de pago están bloqueados para este cliente. Pide a la plataforma que active un presupuesto.';
        $db->prepare("UPDATE voice_jobs SET status=?,error=?,estimated_micros=? WHERE id=? AND status='queued'")->execute([$e->authorizationId ? 'authorization' : 'failed', $msg, $e->estimatedMicros, $j['id']]);
        return;
    } catch (CostUnknown | BudgetExceeded $e) {
        $guard->markRejected($ticket, 'Presupuesto del cliente');
        voice_fail($db, (int)$j['id'], $e instanceof CostUnknown ? 'El servicio de GPU no tiene precio configurado: no se ejecuta.' : $e->getMessage());
        return;
    }
    // 4. Persist the reservation before a potentially billable request.
    $mark=$db->prepare("UPDATE voice_jobs j LEFT JOIN voice_profiles p ON p.id=j.profile_id AND p.tenant_id=j.tenant_id AND p.brand_id=j.brand_id SET j.reservation_id=?,j.spend_operation_id=?,j.estimated_micros=? WHERE j.id=? AND j.tenant_id=? AND j.status='queued' AND j.spend_operation_id IS NULL AND (j.profile_id IS NULL OR p.status='active')");
    $mark->execute([$res['id'],$ticket->id,$estimate,$j['id'],$j['tenant_id']]);
    if($mark->rowCount()!==1){$guard->markRejected($ticket,'Encargo cancelado o autorización revocada antes de enviar');$cost->release($res['id']);voice_fail($db,(int)$j['id'],'Encargo cancelado o autorización revocada.');return;}
    try {
        $remote = $client->submit((string)$ep['endpoint_ref'], $input, $db, $ticket);
    } catch (RemoteOutcomeUncertain $e) {
        $guard->markUncertain($ticket->id, $e->getMessage());
        $cost->settle($res['id'], null);
        $db->prepare("UPDATE voice_jobs SET status='uncertain',error=?,reservation_id=?,spend_operation_id=?,estimated_micros=? WHERE id=?")
            ->execute(['Resultado incierto en la GPU: no se reenvía. Pendiente de conciliación con la factura.', $res['id'], $ticket->id, $estimate, $j['id']]);
        return;
    } catch (Throwable $e) {
        $guard->markRejected($ticket, mb_substr($e->getMessage(), 0, 200));
        $cost->release($res['id']);
        voice_fail($db, (int)$j['id'], mb_substr($e->getMessage(), 0, 300));
        return;
    }
    $guard->markSubmitted($ticket, $remote);
    $db->prepare("UPDATE voice_jobs SET status='running',remote_id=?,reservation_id=?,spend_operation_id=?,estimated_micros=?,error=NULL WHERE id=? AND status='queued'")
        ->execute([$remote, $res['id'], $ticket->id, $estimate, $j['id']]);
}

/** Settles client budget and operator grant together. $actual null = charge the maximum. */
function voice_settle(PDO $db, array $j, ?int $actual): void {
    if ($j['reservation_id']) (new CostEngine($db))->settle((int)$j['reservation_id'], $actual);
    if (!empty($j['spend_operation_id'])) (new SpendGuard($db))->settle((int)$j['spend_operation_id'], $actual);
}

function voice_poll(PDO $db, RunPod $client, array $j): void {
    $ep = voice_model($db, (int)$j['model_id']);
    if (!$ep || !$j['remote_id']) { voice_fail($db, (int)$j['id'], 'Trabajo remoto perdido'); voice_settle($db, $j, null); return; }
    $r = $client->status((string)$ep['endpoint_ref'], (string)$j['remote_id']);
    $body = $r['body'];
    $state = $r['status'] === 200 ? (string)($body['status'] ?? '') : '';
    $seconds = (int)ceil(((int)($body['executionTime'] ?? 0) + (int)($body['delayTime'] ?? 0)) / 1000);
    // Execution/delay are not a bill: the selected GPU, startup, idle and
    // additional charges are not reliably itemised. Keep the approved maximum
    // until invoice reconciliation rather than releasing funds prematurely.
    $actual = null;
    $age = (int)($j['age'] ?? 0);
    if ($r['status'] === 404 && $age > 120) {
        $message='RunPod no encuentra el trabajo remoto (HTTP 404). Comprueba el endpoint y concilia el coste; no se reenvía automáticamente.';
        if(!empty($j['spend_operation_id']))(new SpendGuard($db))->markUncertain((int)$j['spend_operation_id'],$message);
        $db->prepare("UPDATE voice_jobs SET status='uncertain',error=? WHERE id=? AND status='running'")->execute([$message,$j['id']]);
        return;
    }
    if ($state === 'COMPLETED') {
        $out = $body['output'] ?? [];
        $encoded = is_array($out) ? ($out['audio_b64'] ?? null) : null;
        $audio = is_string($encoded) && strlen($encoded) <= 69905068 ? base64_decode($encoded, true) : false;
        $mime = $audio ? voice_sniff($audio) : null;
        if (!$audio || !$mime || strlen($audio) > 50 * 1024 * 1024) {
            voice_settle($db, $j, $actual);
            voice_fail($db, (int)$j['id'], 'El servicio devolvió un audio no válido');
            return;
        }
        require_once __DIR__.'/Assets.php';require_once __DIR__.'/MediaTools.php';
        asset_require_space(strlen($audio));
        if (!is_dir($dir = voice_root().'/generated') && !mkdir($dir, 0700, true)) throw new RuntimeException('No se puede crear el directorio de audio');
        $file = bin2hex(random_bytes(24));
        $target = $dir.'/'.$file;
        if (file_put_contents($target, $audio, LOCK_EX) !== strlen($audio)) { @unlink($target); throw new RuntimeException('No se pudo guardar el audio completo'); }
        if (!chmod($target, 0600)) { @unlink($target); throw new RuntimeException('No se pudo proteger el audio'); }
        try{
            $info=media_streams((string)studio_setting('ffprobe_binary','/usr/bin/ffprobe'),$target);
            if(!$info['audio']||$info['video']||!is_finite($info['duration'])||$info['duration']<0.1||$info['duration']>1800)throw new RuntimeException('Pista de audio inválida');
            if($j['engine']==='chatterbox'){
                $q=$db->prepare("SELECT 1 FROM voice_profiles WHERE id=? AND tenant_id=? AND brand_id=? AND status='active'");
                $q->execute([$j['profile_id'],$j['tenant_id'],$j['brand_id']]);if(!$q->fetchColumn())throw new RuntimeException('La autorización de voz fue revocada durante la generación');
            }
        }catch(RuntimeException $e){if($e instanceof PDOException){@unlink($target);throw $e;}@unlink($target);voice_settle($db,$j,$actual);voice_fail($db,(int)$j['id'],$e->getMessage(),$actual);return;}
        voice_settle($db, $j, $actual);
        $db->prepare("UPDATE voice_jobs SET status='done',output_file=?,output_mime=?,output_bytes=?,cost_micros=?,error=NULL WHERE id=? AND status='running'")
            ->execute([$file, $mime, strlen($audio), $actual ?? (int)$j['estimated_micros'], $j['id']]);
    } elseif (in_array($state, ['FAILED', 'CANCELLED', 'TIMED_OUT'], true)) {
        voice_settle($db, $j, $actual);
        $err = is_string($body['error'] ?? null) ? mb_substr($body['error'], 0, 200) : $state;
        voice_fail($db, (int)$j['id'], 'La generación falló en la GPU ('.($err ?: 'sin detalle').')', $actual ?? (int)$j['estimated_micros']);
    } elseif ($age > 1200) {
        $message=gpu_cancel_pending($client,(string)$ep['endpoint_ref'],(string)$j['remote_id']);
        if(!empty($j['spend_operation_id']))(new SpendGuard($db))->markUncertain((int)$j['spend_operation_id'],$message);
        $db->prepare("UPDATE voice_jobs SET status='uncertain',error=? WHERE id=? AND status='running'")->execute([$message,$j['id']]);
    } else {
        $db->prepare('UPDATE voice_jobs SET updated_at=updated_at WHERE id=?')->execute([$j['id']]);
    }
}

function voice_fail(PDO $db, int $id, string $msg, ?int $cost = null): void {
    $db->prepare("UPDATE voice_jobs SET status='failed',error=?,cost_micros=COALESCE(?,cost_micros) WHERE id=? AND status IN ('queued','running')")->execute([mb_substr($msg, 0, 300), $cost, $id]);
}

function voice_sniff(string $b): ?string {
    if (str_starts_with($b, 'ID3') || (strlen($b) > 2 && ord($b[0]) === 0xFF && (ord($b[1]) & 0xE0) === 0xE0)) return 'audio/mpeg';
    if (str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WAVE') return 'audio/wav';
    return null;
}

/**
 * Guided recording: short original Catalan sentences covering varied sounds
 * (ny, ll, l·l, x/tx, ix, open/closed vowels, numbers, questions). Each recording
 * is stored with its transcript, building a dataset to train a Catalan voice
 * of the brand's own speaker later (e.g. fine-tuning a Catalan model with verified commercial rights).
 */
const CATALAN_PROMPTS = [
    'Bon dia, avui us explico una idea senzilla per millorar el vostre negoci.',
    'La llum de la tarda entra per la finestra i omple tota la sala.',
    'Tenim novetats aquesta setmana: passeu-vos per la botiga i descobriu-les.',
    'El cotxe groc s’ha aturat just davant de l’estació de trens.',
    'Quina és la vostra estratègia per arribar a més clients?',
    'Els nens juguen al pati mentre els pares xerren sota els arbres.',
    'Hem preparat una guia pràctica amb cinc consells fàcils d’aplicar.',
    'La col·laboració entre equips fa que tot sigui més àgil.',
    'Recordeu que la inscripció es tanca el divendres a les set del vespre.',
    'Aquesta xocolata desfeta és perfecta per a les tardes d’hivern.',
    'Vull agrair-vos la confiança que ens heu donat durant tots aquests anys.',
    'El projecte va néixer a Barcelona i ara arriba a tot el territori.',
    'Si teniu cap dubte, escriviu-nos i us respondrem de seguida.',
    'Les famílies poden reservar plaça a través del nostre web.',
    'Hi ha moments en què una imatge val més que mil paraules.',
    'Comptem amb vint-i-cinc persones voluntàries cada cap de setmana.',
    'L’any passat vam créixer un trenta per cent gràcies a vosaltres.',
    'Avui fa un sol esplèndid, ideal per sortir a passejar per la platja.',
    'Us presentem el nou catàleg, ple de colors i propostes diferents.',
    'Què en penseu? Deixeu-nos un comentari i compartiu la vostra opinió.',
    'El taller dura dues hores i no cal tenir experiència prèvia.',
    'Una bona història comença sempre amb una pregunta interessant.',
    'Guardeu aquest vídeo per tenir-lo a mà quan el necessiteu.',
    'La Núria i en Jordi us esperen a l’entrada amb un somriure.',
    'Seguiu-nos per no perdre-us cap de les properes activitats.',
    'Hem après molt d’aquesta experiència i volem compartir-ho amb vosaltres.',
    'El mercat del dissabte és ple de fruita fresca i productes de proximitat.',
    'Gràcies per ser-hi. Ens veiem molt aviat!',
    'Aquest és el nostre compromís: qualitat, proximitat i respecte.',
    'Feu clic a l’enllaç del perfil per saber-ne més.',
    'La pluja fina deixa els carrers de Sabadell lluents.',
    'El cel és blau, però a la muntanya hi ha boira.',
    'Tinc setze llibres i disset llibretes al prestatge.',
    'La veïna ha comprat raïm, préssecs i maduixes.',
    'El metge ens ha explicat què hem de fer.',
    'Això és una qüestió de temps i de paciència.',
    'La gent del barri es reuneix a la plaça.',
    'En Roger porta una motxilla vermella.',
    'No sé si vindràs demà o demà passat.',
    'Quina il·lusió tornar a veure-us!',
    'Tanca la porta, si us plau, que fa fred.',
    'El tren surt a les vuit i quaranta-cinc.',
    'El preu és de vint-i-tres euros amb cinquanta cèntims.',
    'La Júlia estudia enginyeria a Terrassa.',
    'L’avi recull les fulles seques del jardí.',
    'La pell de la taronja té una olor intensa.',
    'A la vora del riu hi creixen joncs i canyes.',
    'Vam pujar fins al cim de la Mola.',
    'El peix fresc es ven al mercat central.',
    'Aquest rellotge no funciona gens bé.',
    'Si plou, ajornarem la trobada fins dilluns.',
    'No hi estic d’acord, però t’escolto.',
    'De debò que ja has acabat tota la feina?',
    'Escolta el silenci abans de començar a parlar.',
    'El viatge va ser llarg, però molt agradable.',
    'La xarxa funciona millor després de reiniciar-la.',
    'L’equip ha resolt una incidència complicada.',
    'L’experiència ens ajuda a prendre decisions.',
    'La biblioteca obre de nou a sis.',
    'La qüestió és trobar una solució que funcioni.',
    'Els ocells canten quan surt el sol.',
    'La rosa vermella és al costat del llibre.',
    'A poc a poc, tot anirà agafant forma.',
    'No cal córrer: tenim prou temps.',
    'Quants dies falten per arribar a l’estiu?',
    'El gos jeu tranquil·lament sota la taula.',
    'La bicicleta té la roda del darrere punxada.',
    'La xifra exacta encara no s’ha confirmat.',
    'La reunió començarà d’aquí a mitja hora.',
    'Ens agradaria conèixer la vostra experiència.',
];
const GUIDED_TARGET_MINUTES = 30;

function voice_guided_save(PDO $db, int $tenant, int $brand, int $prompt, array $file): int {
    if (!isset(CATALAN_PROMPTS[$prompt])) throw new InvalidArgumentException('Frase no válida');
    if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('No se recibió la grabación');
    $size = filesize($file['tmp_name']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!$size || $size > 5 * 1024 * 1024 || !in_array($mime, ['audio/webm', 'video/webm', 'audio/ogg', 'application/ogg', 'audio/mp4', 'audio/x-m4a', 'audio/wav', 'audio/x-wav', 'audio/mpeg'], true)) throw new InvalidArgumentException('Grabación no válida');
    $root = voice_root();
    if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
    $db->beginTransaction();
    $path = null;
    $oldFiles = [];
    try {
        $db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tenant]);
        $q = $db->prepare('SELECT COALESCE(SUM(bytes),0) FROM voice_samples WHERE tenant_id=?'); $q->execute([$tenant]);
        if (($free=disk_free_space($root))===false || $free < $size+104857600) throw new RuntimeException('Espai insuficient per desar la gravació');
        // Re-recording a sentence replaces the previous take.
        $q = $db->prepare("SELECT id, filename FROM voice_samples WHERE tenant_id=? AND brand_id=? AND language='ca' AND transcript=?");
        $q->execute([$tenant, $brand, CATALAN_PROMPTS[$prompt]]);
        foreach ($q->fetchAll() as $old) {
            $used = $db->prepare("SELECT 1 FROM voice_profiles WHERE sample_id=? AND status='active'"); $used->execute([$old['id']]);
            if ($used->fetchColumn()) continue;
            $db->prepare('DELETE FROM voice_samples WHERE id=?')->execute([$old['id']]);
            if (preg_match('/^[a-f0-9]{48}$/D', $old['filename'])) $oldFiles[] = $root.'/'.$old['filename'];
        }
        $name = bin2hex(random_bytes(24)); $path = $root.'/'.$name;
        if (!move_uploaded_file($file['tmp_name'], $path)) throw new RuntimeException('No se pudo guardar');
        $db->prepare("INSERT INTO voice_samples(tenant_id,brand_id,filename,mime,bytes,transcript,language) VALUES(?,?,?,?,?,?,'ca')")->execute([$tenant, $brand, $name, $mime, $size, CATALAN_PROMPTS[$prompt]]);
        $id = (int)$db->lastInsertId();
        $db->commit();
        foreach ($oldFiles as $oldFile) @unlink($oldFile);
        return $id;
    } catch (Throwable $e) {
        $db->rollBack();
        if ($path && is_file($path)) unlink($path);
        throw $e;
    }
}

function voice_guided_done(PDO $db, int $tenant, int $brand): array {
    $q = $db->prepare("SELECT transcript FROM voice_samples WHERE tenant_id=? AND brand_id=? AND language='ca' AND transcript IS NOT NULL");
    $q->execute([$tenant, $brand]);
    $done = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
    $out = [];
    foreach (CATALAN_PROMPTS as $i => $p) if (isset($done[$p])) $out[] = $i;
    return $out;
}

/** Explicitly reuse a completed voice result in the existing brand library.
 * No second inference or charge. Never copy a reference recording. */
function voice_job_to_library(PDO $db,int $tenant,int $brand,int $id,int $actor):int {
 require_once __DIR__.'/Assets.php';require_once __DIR__.'/MediaTools.php';
 $db->beginTransaction();$path=null;
 try{
  $q=$db->prepare("SELECT * FROM voice_jobs WHERE tenant_id=? AND brand_id=? AND id=? AND status='done' FOR UPDATE");
  $q->execute([$tenant,$brand,$id]);$j=$q->fetch(PDO::FETCH_ASSOC);if(!$j)throw new InvalidArgumentException('Locución no disponible');
  if($j['engine']==='chatterbox'){
   $q=$db->prepare("SELECT 1 FROM voice_profiles WHERE id=? AND tenant_id=? AND brand_id=? AND status='active' FOR UPDATE");
   $q->execute([$j['profile_id'],$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Perfil revocado: no se crean nuevas copias');
  }
  if(!empty($j['library_resource_id'])){
   $q=$db->prepare('SELECT filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?');$q->execute([$tenant,$brand,$j['library_resource_id']]);$existing=$q->fetchColumn();
   if(is_string($existing)&&preg_match('/^[a-f0-9]{48}$/D',$existing)&&is_file(asset_root().'/'.$existing)){$db->commit();return (int)$j['library_resource_id'];}
  }
  if(!preg_match('/^[a-f0-9]{48}$/D',(string)$j['output_file']))throw new RuntimeException('Archivo no válido');
  $src=voice_root().'/generated/'.$j['output_file'];$bytes=(int)$j['output_bytes'];
  if($bytes<=0||$bytes>50*1024*1024||!is_file($src)||filesize($src)!==$bytes)throw new RuntimeException('Locución no disponible en almacenamiento');
  $probe=media_streams((string)studio_setting('ffprobe_binary','/usr/bin/ffprobe'),$src);
  if(!$probe['audio']||$probe['video']||!is_finite($probe['duration'])||$probe['duration']<0.1||$probe['duration']>1800)throw new RuntimeException('Locución inválida');
  $mime=library_asset_type($src);if(!in_array($mime,['audio/mpeg','audio/wav','audio/x-wav'],true))throw new RuntimeException('Formato no admitido');
  asset_require_space($bytes);$root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Biblioteca no disponible');
  $filename=bin2hex(random_bytes(24));$path=$root.'/'.$filename;
  if(!copy($src,$path)||filesize($path)!==$bytes||!chmod($path,0600))throw new RuntimeException('No se pudo guardar la locución');
  $clone=$j['engine']==='chatterbox';
  $prov=['engine'=>'runpod:'.$j['engine'],'model'=>$clone?'ResembleAI/chatterbox':'hexgrad/Kokoro-82M','license'=>$clone?'MIT':'Apache-2.0','generated'=>true,'ai_generated'=>true,'origin'=>'voice_job:'.$id,'duration'=>round($probe['duration'],2),'language'=>$j['language'],'consent_profile'=>$clone?(int)$j['profile_id']:null];
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$filename,'Locución '.$j['language'].' #'.$id.($mime==='audio/mpeg'?'.mp3':'.wav'),$mime,$bytes,json_encode($prov,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  $resource=(int)$db->lastInsertId();$db->prepare('UPDATE voice_jobs SET library_resource_id=? WHERE id=?')->execute([$resource,$id]);
  audit($db,$actor,$tenant,'voice.library','resource:'.$resource,['job'=>$id]);
  $db->commit();return $resource;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($path!==null&&is_file($path))@unlink($path);throw $e;}
}
