<?php
declare(strict_types=1);
require_once __DIR__.'/GpuJobs.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/Assets.php';

/**
 * Neural video on RunPod Serverless (gpu-workers/comfyui): Wan 2.2 TI2V 5B (Apache-2.0),
 * text-to-video and image-to-video in one model, native ComfyUI nodes only.
 * Paid by the client, gated by SpendGuard (grant + RunPod account ceiling) and CostEngine.
 */
const NEURAL_PRESETS = [
    // width × height (multiples of 32), frames (4n+1) at 24 fps, steps, hard execution timeout (s)
    'draft' => ['w' => 544, 'h' => 960, 'frames' => 73, 'fps' => 24, 'steps' => 16, 'timeout' => 420],
    'standard' => ['w' => 704, 'h' => 1280, 'frames' => 121, 'fps' => 24, 'steps' => 20, 'timeout' => 900],
];
const NEURAL_WAN22 = ['unet' => 'wan2.2_ti2v_5B_fp16.safetensors', 'encoder' => 'umt5_xxl_fp8_e4m3fn_scaled.safetensors', 'vae' => 'wan2.2_vae.safetensors',
    'model' => 'Wan-AI/Wan2.2-TI2V-5B', 'license' => 'Apache-2.0'];

/** ComfyUI API graph (native nodes) for Wan 2.2 TI2V 5B. $image: uploaded input name or null for text-to-video. */
function neural_wan22_graph(string $prompt, int $seed, string $preset, bool $vertical, ?string $image): array {
    $p = NEURAL_PRESETS[$preset] ?? throw new InvalidArgumentException('Calidad no válida');
    if (!preg_match('//u', $prompt) || mb_strlen(trim($prompt)) < 3 || mb_strlen($prompt) > 2000) throw new InvalidArgumentException('Describe el vídeo (3–2000 caracteres)');
    if ($image !== null && !preg_match('/^studio-[a-f0-9]{32}\.(png|jpg)$/D', $image)) throw new InvalidArgumentException('Imagen de entrada no válida');
    [$w, $h] = $vertical ? [$p['w'], $p['h']] : [$p['h'], $p['w']];
    $n = static fn(string $type, array $inputs) => ['class_type' => $type, 'inputs' => $inputs];
    $latent = ['vae' => ['3', 0], 'width' => $w, 'height' => $h, 'length' => $p['frames'], 'batch_size' => 1];
    $g = [
        '1' => $n('UNETLoader', ['unet_name' => NEURAL_WAN22['unet'], 'weight_dtype' => 'default']),
        '2' => $n('CLIPLoader', ['clip_name' => NEURAL_WAN22['encoder'], 'type' => 'wan', 'device' => 'default']),
        '3' => $n('VAELoader', ['vae_name' => NEURAL_WAN22['vae']]),
        '4' => $n('CLIPTextEncode', ['clip' => ['2', 0], 'text' => trim($prompt)]),
        '5' => $n('CLIPTextEncode', ['clip' => ['2', 0], 'text' => 'blurry, low quality, distorted faces, extra fingers, watermark, text, subtitles, flicker, static frame']),
        '6' => $n('Wan22ImageToVideoLatent', $latent),
        '7' => $n('ModelSamplingSD3', ['model' => ['1', 0], 'shift' => 8.0]),
        '8' => $n('KSampler', ['model' => ['7', 0], 'positive' => ['4', 0], 'negative' => ['5', 0], 'latent_image' => ['6', 0], 'seed' => $seed, 'steps' => $p['steps'], 'cfg' => 5.0,
            'sampler_name' => 'uni_pc', 'scheduler' => 'simple', 'denoise' => 1.0]),
        '9' => $n('VAEDecode', ['samples' => ['8', 0], 'vae' => ['3', 0]]),
        '10' => $n('CreateVideo', ['images' => ['9', 0], 'fps' => $p['fps']]),
        '11' => $n('SaveVideo', ['video' => ['10', 0], 'filename_prefix' => 'studio/wan22', 'format' => 'mp4', 'codec' => 'h264']),
    ];
    if ($image !== null) {
        $g['12'] = $n('LoadImage', ['image' => $image]);
        $g['13'] = $n('ImageScale', ['image' => ['12', 0], 'upscale_method' => 'lanczos', 'width' => $w, 'height' => $h, 'crop' => 'center']);
        $g['6']['inputs']['start_image'] = ['13', 0];
    }
    return $g;
}

function neural_endpoint(PDO $db): ?array { return gpu_endpoints($db, 'video')[0] ?? null; }

/** Why neural video cannot run now (null = it may run, subject to the client's grant and budget). */
function neural_video_blocker(PDO $db, array $config, string $preset = 'draft'): ?string {
    if (studio_free_only($config)) return 'Modo gratuito activo: el vídeo neuronal usa GPU de pago (RunPod) y está bloqueado.';
    $ep = neural_endpoint($db);
    if (!$ep) return 'No hay ningún endpoint RunPod con capacidad «video» (gpu-workers/comfyui).';
    if ($ep['price_micros_per_second'] === null) return 'El endpoint de vídeo no tiene precio por segundo configurado.';
    if (service_key($db, $config, 'runpod') === '') return 'Falta la clave de RunPod.';
    $guard = new SpendGuard($db);
    try { $guard->quote('runpod', (string)$ep['model'], 'video', NEURAL_PRESETS[$preset]['timeout']); }
    catch (SpendQuoteUnavailable $e) { return 'Sin tarifa verificada para vídeo: '.$e->getMessage(); }
    $acc = $guard->accountUsage('runpod', 'USD');
    if (!$acc['verified']) return 'Saldo de RunPod sin verificar en las últimas '.SPEND_ACCOUNT_VERIFY_MAX_HOURS.' h.';
    if (($acc['remaining'] ?? 0) <= 0) return 'Techo acumulado de RunPod agotado.';
    return null;
}

/** Maximum cost of one generation from the verified tariff, for display before confirming. */
function neural_video_quote(PDO $db, string $preset = 'draft'): ?array {
    $ep = neural_endpoint($db);
    if (!$ep) return null;
    try { return (new SpendGuard($db))->quote('runpod', (string)$ep['model'], 'video', NEURAL_PRESETS[$preset]['timeout']); } catch (SpendQuoteUnavailable) { return null; }
}

function neural_job_enqueue(PDO $db, int $tenant, int $brand, int $user, string $prompt, string $preset, ?int $reference, ?string $idem = null): int {
    if (!isset(NEURAL_PRESETS[$preset])) throw new InvalidArgumentException('Calidad no válida');
    neural_wan22_graph($prompt, 1, $preset, true, null);
    if ($reference !== null) {
        $s = $db->prepare("SELECT 1 FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
        $s->execute([$reference, $tenant, $brand]);
        if (!$s->fetchColumn()) throw new InvalidArgumentException('Imagen de referencia no disponible para esta marca');
    }
    $key = sha1(json_encode([$brand, 'wan22', $preset, trim($prompt), $reference, $idem]));
    $s = $db->prepare('SELECT id FROM neural_jobs WHERE tenant_id=? AND idem_key=?');
    $s->execute([$tenant, $key]);
    if ($id = $s->fetchColumn()) return (int)$id;
    $q = $db->prepare('SELECT 1 FROM brands WHERE id=? AND tenant_id=?'); $q->execute([$brand, $tenant]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
    $db->prepare("INSERT INTO neural_jobs(tenant_id,brand_id,user_id,idem_key,kind,workflow,preset,prompt,reference_resource_id,seed) VALUES(?,?,?,?,'video','wan22_ti2v',?,?,?,?)")
        ->execute([$tenant, $brand, $user, $key, $preset, trim($prompt), $reference, random_int(1, 2147483646)]);
    return (int)$db->lastInsertId();
}

function neural_job_view(PDO $db, int $tenant, int $id): ?array {
    $s = $db->prepare('SELECT id,preset,status,error,result_resource_id,estimated_micros,cost_micros FROM neural_jobs WHERE id=? AND tenant_id=?');
    $s->execute([$id, $tenant]);
    $j = $s->fetch();
    return $j ? ['id' => (int)$j['id'], 'preset' => $j['preset'], 'status' => $j['status'], 'error' => $j['error'], 'resource' => $j['result_resource_id'] ? (int)$j['result_resource_id'] : null,
        'estimated_micros' => $j['estimated_micros'] === null ? null : (int)$j['estimated_micros'], 'cost_micros' => $j['cost_micros'] === null ? null : (int)$j['cost_micros']] : null;
}

function neural_work(PDO $db, array $config, ?callable $http = null, int $max = 3, bool $proposalOnly=false): int {
    return gpu_jobs_work($db, $config, 'neural_jobs', function (array $j, RunPod $client) use ($db, $config): void {
        $why = neural_video_blocker($db, $config, (string)$j['preset']);
        if ($why !== null) { gpu_job_fail($db, 'neural_jobs', (int)$j['id'], $why); return; }
        $ep = neural_endpoint($db) ?? throw new InvalidArgumentException('Endpoint de vídeo no disponible');
        $images = []; $name = null;
        if ($j['reference_resource_id']) {
            $s = $db->prepare("SELECT filename,mime FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
            $s->execute([$j['reference_resource_id'], $j['tenant_id'], $j['brand_id']]);
            $r = $s->fetch();
            if (!$r || !preg_match('/^[a-f0-9]{48}$/D', $r['filename']) || !is_file($path = asset_root().'/'.$r['filename'])) throw new InvalidArgumentException('Imagen de referencia no disponible');
            $bytes = (string)file_get_contents($path);
            if (strlen($bytes) > 12 * 1024 * 1024) throw new InvalidArgumentException('Imagen de referencia demasiado grande');
            $name = 'studio-'.bin2hex(random_bytes(16)).($r['mime'] === 'image/png' ? '.png' : '.jpg');
            $images[] = ['name' => $name, 'b64' => base64_encode($bytes)];
        }
        $graph = neural_wan22_graph((string)$j['prompt'], (int)$j['seed'], (string)$j['preset'], true, $name);
        gpu_job_submit($db, 'neural_jobs', $client, $j, $ep, 'video', NEURAL_PRESETS[$j['preset']]['timeout'], ['workflow' => $graph, 'images' => $images]);
    }, fn(array $j, RunPod $client) => gpu_job_poll($db, 'neural_jobs', $client, $j, fn(array $out): int => neural_store_result($db, $config, $j, $out), 1800), $http, $max,$proposalOnly);
}

/** Store the first MP4 returned by the worker after measuring it (H.264, expected length and size). */
function neural_store_result(PDO $db, array $config, array $j, array $out): int {
    $file = null;
    foreach ((array)($out['files'] ?? []) as $f) if (($f['mime'] ?? '') === 'video/mp4' && is_string($f['b64'] ?? null)) { $file = $f; break; }
    if (!$file) throw new RuntimeException('el worker no devolvió un MP4');
    $bytes = base64_decode($file['b64'], true);
    if (!is_string($bytes) || strlen($bytes) < 1000 || strlen($bytes) > 40 * 1024 * 1024) throw new RuntimeException('vídeo vacío o demasiado grande');
    asset_require_space(strlen($bytes));
    $root = asset_root();
    if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
    $name = bin2hex(random_bytes(24));
    $path = $root.'/'.$name;
    if (file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes)) { @unlink($path); throw new RuntimeException('Escritura incompleta'); }
    try {
        if (asset_type($path) !== 'video/mp4') throw new RuntimeException('no es MP4');
        $p = media_streams((string)($config['ffprobe_binary'] ?? '/usr/bin/ffprobe'), $path);
        $preset = NEURAL_PRESETS[$j['preset']];
        $expected = ($preset['frames'] - 1) / $preset['fps'];
        if (!$p['video'] || $p['video']['codec'] !== 'h264' || abs($p['duration'] - $expected) > 0.6 || $p['video']['width'] < 256) throw new RuntimeException(sprintf('vídeo inesperado (%s, %.2f s)', $p['video']['codec'] ?? '—', $p['duration']));
        $prov = ['engine' => 'runpod:comfyui', 'model' => NEURAL_WAN22['model'], 'license' => NEURAL_WAN22['license'], 'prompt' => $j['prompt'], 'seed' => (int)$j['seed'], 'preset' => $j['preset'],
            'reference_resource' => $j['reference_resource_id'] ? (int)$j['reference_resource_id'] : null, 'duration' => round($p['duration'], 2), 'origin' => 'neural_job:'.$j['id'], 'generated' => true];
        $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,'video/mp4',?,?)")
            ->execute([$j['tenant_id'], $j['brand_id'], $name, 'video-neuronal-'.$j['id'].'.mp4', strlen($bytes), json_encode($prov, JSON_UNESCAPED_UNICODE)]);
        return (int)$db->lastInsertId();
    } catch (Throwable $e) { @unlink($path); throw $e; }
}
