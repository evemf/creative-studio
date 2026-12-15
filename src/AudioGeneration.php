<?php
declare(strict_types=1);
require_once __DIR__.'/GpuJobs.php';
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

/** Advance audio jobs (shared RunPod lifecycle in GpuJobs.php). */
function audio_work(PDO $db, array $config, ?callable $http = null, int $max = 4): int {
    return gpu_jobs_work($db, $config, 'audio_jobs', function (array $j, callable $resolveTransport) use ($db, $config): void {
        $engine = (string)$j['engine'];
        $why = audio_engine_blocker($db, $config, $engine);
        if ($why !== null) { audio_fail($db, (int)$j['id'], $why); return; }
        $ep = audio_endpoint($db, $engine) ?? throw new InvalidArgumentException('Endpoint de audio no disponible');
        $client = $resolveTransport($ep);
        $input = ['engine' => $engine, 'prompt' => $j['prompt'], 'seconds' => (float)$j['seconds'], 'seed' => (int)$j['seed'], 'format' => 'mp3'];
        if ($engine === 'music' && $j['lyrics'] !== null) $input['lyrics'] = $j['lyrics'];
        gpu_job_submit($db, 'audio_jobs', $client, $j, $ep, $engine, audio_execution_timeout($engine, (float)$j['seconds']), $input);
    }, fn(array $j, GpuTransport $client) => gpu_job_poll($db, 'audio_jobs', $client, $j, fn(array $out): int => audio_store_result($db, $config, $j, $out)), $http, $max);
}

/** Decode, measure with ffprobe (real audio stream, duration within 0.5 s) and store in the brand library. */
function audio_store_result(PDO $db, array $config, array $j, array $out): int {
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
    gpu_job_fail($db, 'audio_jobs', $id, $msg, $cost);
}
