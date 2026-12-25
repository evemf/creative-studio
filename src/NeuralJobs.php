<?php
declare(strict_types=1);
require_once __DIR__.'/GpuJobs.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/NeuralQuality.php';
require_once __DIR__.'/NeuralVideoWorkflow.php';
require_once __DIR__.'/NeuralDirection.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/AvatarLipSync.php';
require_once __DIR__.'/AvatarSpeech.php';

/**
 * Neural video on RunPod Serverless (gpu-workers/comfyui): Wan 2.2 TI2V 5B (Apache-2.0),
 * text-to-video and image-to-video in one model, native ComfyUI nodes only.
 * Paid by the client, gated by SpendGuard (grant + RunPod account ceiling) and CostEngine.
 */
// Quality profiles (draft, standard, professional, cinematic): see NeuralDirection.php.
const NEURAL_PRESETS = NEURAL_VIDEO_PROFILES;
const NEURAL_WAN22 = ['unet' => 'wan2.2_ti2v_5B_fp16.safetensors', 'encoder' => 'umt5_xxl_fp8_e4m3fn_scaled.safetensors', 'vae' => 'wan2.2_vae.safetensors',
    'model' => 'Wan-AI/Wan2.2-TI2V-5B', 'license' => 'Apache-2.0'];

/** Generation plan of one shot: engine, sampler, segments, output size, and what the result must show.
 * $direction null = legacy callers (avatar performances): their own prompt, one 5B segment, native size. */
function neural_shot_plan(string $preset, ?array $direction, bool $vertical, bool $reference): array {
    $p = NEURAL_VIDEO_PROFILES[$preset] ?? throw new InvalidArgumentException('Calidad no válida');
    if ($direction === null && $p['engine'] !== 'wan22_5b') throw new InvalidArgumentException('Este perfil necesita dirección de cámara y escena');
    $segments = $direction ? neural_direction_segments($direction, $preset) : 1;
    [$w, $h] = $vertical ? [$p['w'], $p['h']] : [$p['h'], $p['w']];
    $plan = ['engine' => $p['engine'], 'w' => $w, 'h' => $h, 'frames' => $p['frames'], 'fps' => $p['fps'], 'steps' => $p['steps'], 'cfg' => $p['cfg'], 'shift' => $p['shift'],
        'sampler' => $p['sampler'], 'scheduler' => $p['scheduler'], 'segments' => $segments, 'reference' => $reference];
    if ($p['engine'] === 'wan22_5b') $plan['models'] = NEURAL_WAN22;
    else {
        $pose = NEURAL_CAMERA_MOVES[$direction['camera']]['pose'];
        $plan['models'] = ['t2v' => NEURAL_A14B['t2v'], 'i2v' => NEURAL_A14B['i2v'], 'camera' => NEURAL_A14B['camera'], 'vae' => NEURAL_A14B['vae'], 'encoder' => NEURAL_A14B['encoder']];
        $plan['mode'] = $reference && $pose !== null && $direction['camera'] !== 'static' ? 'camera' : ($reference ? 'i2v' : 't2v');
        if ($plan['mode'] === 'camera') { $plan['pose'] = $pose; $plan['speed'] = NEURAL_CAMERA_INTENSITY[$direction['intensity']]['speed']; }
    }
    $upscale = 'none';
    if ($direction && !empty($p['final'])) {
        $plan['final'] = $vertical ? $p['final'] : array_reverse($p['final']);
        $plan['upscale'] = $p['upscale'] && $segments === 1; $upscale = $plan['upscale'] ? 'realesrgan_x2plus' : 'lanczos';
    }
    $frames = $p['frames'] + ($segments - 1) * ($p['frames'] - 1);
    [$ow, $oh] = $plan['final'] ?? [$w, $h];
    return ['graph' => $plan, 'clip' => ['width' => $ow, 'height' => $oh, 'fps' => $p['fps'], 'frames' => $frames, 'boundaries' => $segments > 1 ? [$p['frames'] - 1] : []],
        'upscale' => $upscale, 'interpolate_to' => $direction ? ($p['interpolate_to'] ?? null) : null];
}

/** ComfyUI API graph for a shot. $image: uploaded input name or null for text-to-video. */
function neural_wan22_graph(string $prompt, int $seed, string $preset, bool $vertical, ?string $image, ?array $direction = null): array {
    if (!isset(NEURAL_PRESETS[$preset])) throw new InvalidArgumentException('Calidad no válida');
    if (!preg_match('//u', $prompt) || mb_strlen(trim($prompt)) < 3 || mb_strlen($prompt) > 2000) throw new InvalidArgumentException('Describe el vídeo (3–2000 caracteres)');
    if ($image !== null && !preg_match('/^studio-[a-f0-9]{32}\.(png|jpg)$/D', $image)) throw new InvalidArgumentException('Imagen de entrada no válida');
    $text = $direction ? neural_direction_prompt($prompt, $direction, $preset) : trim($prompt);
    $g = NeuralVideoWorkflow::shot(neural_shot_plan($preset, $direction, $vertical, $image !== null)['graph']);
    $fill = ['__PROMPT__' => $text, '__REFERENCE_IMAGE__' => (string)$image, '__SEED__' => $seed, '__SEED_2__' => ($seed % 2147483646) + 1];
    array_walk_recursive($g, static function (&$v) use ($fill) { if (is_string($v) && array_key_exists($v, $fill)) $v = $fill[$v]; });
    return $g;
}

const NEURAL_KANDINSKY='kandinsky6_lite_distill';
const NEURAL_KANDINSKY_TIMEOUT=900;
function neural_capability(string $workflow):string {
 return match($workflow){'wan22_ti2v'=>'video',NEURAL_KANDINSKY=>'video_av',AVATAR_LIP_ENGINE=>'lip_sync',AVATAR_SPEECH_ENGINE=>'speech_video',default=>throw new InvalidArgumentException('Motor neuronal desconocido')};
}
function neural_endpoint(PDO $db,string $workflow='wan22_ti2v'): ?array { return gpu_endpoints($db,neural_capability($workflow))[0] ?? null; }
function neural_timeout(string $preset,string $workflow,?array $direction=null):int {
 neural_capability($workflow);
 if(!isset(NEURAL_PRESETS[$preset]))throw new InvalidArgumentException('Perfil no válido');
 return match($workflow){NEURAL_KANDINSKY=>NEURAL_KANDINSKY_TIMEOUT,AVATAR_LIP_ENGINE=>AVATAR_LIP_TIMEOUT,AVATAR_SPEECH_ENGINE=>AVATAR_SPEECH_TIMEOUT,default=>$direction?neural_direction_timeout($direction,$preset):NEURAL_PRESETS[$preset]['timeout']};
}
/** Direction stored on a job (null for legacy jobs). */
function neural_job_direction(array $j):?array {
 if(empty($j['direction']))return null;$d=json_decode((string)$j['direction'],true);
 return is_array($d)?neural_direction($d,(string)$j['preset']):throw new InvalidArgumentException('Dirección de vídeo dañada');
}
function neural_av_payload(string $prompt,int $seed,array $images=[]):array {
 if(!preg_match('//u',$prompt)||mb_strlen(trim($prompt))<3||mb_strlen($prompt)>2000||count($images)>1)throw new InvalidArgumentException('Escena audiovisual no válida');
 return ['engine'=>NEURAL_KANDINSKY,'prompt'=>trim($prompt),'seed'=>$seed,'images'=>array_values($images)];
}

/** Why neural video cannot run now (null = it may run, subject to the client's grant and budget). */
function neural_video_blocker(PDO $db, array $config, string $preset = 'draft',string $workflow='wan22_ti2v',?array $direction=null,?array $selectedEndpoint=null): ?string {
    if($workflow==='wan22_ti2v'&&(NEURAL_VIDEO_PROFILES[$preset]['engine']??'')==='wan22_a14b'&&($config['neural_a14b_ready']??false)!==true)
        return 'El perfil cinematográfico usa Wan 2.2 A14B: faltan sus pesos en el volumen del endpoint (gpu-workers/comfyui/models-a14b.txt) y la confirmación del operador (STUDIO_NEURAL_A14B_READY=1). No se sustituye por otro modelo.';
    if($workflow===AVATAR_SPEECH_ENGINE&&($why=avatar_speech_blocker($db,$config)))return $why;
    if($workflow===AVATAR_LIP_ENGINE&&!avatar_lip_enabled())return 'Motor labial pendiente de autorización comercial y despliegue.';
    if (studio_free_only($config)) return 'Modo gratuito activo: el vídeo neuronal usa GPU de pago (RunPod) y está bloqueado.';
    $ep = $selectedEndpoint ?? neural_endpoint($db,$workflow);
    if (!$ep) return 'No hay ningún endpoint RunPod ni pasarela GPU propia con capacidad «'.neural_capability($workflow).'» ('.($workflow===AVATAR_SPEECH_ENGINE?'gpu-workers/avatar-speech':($workflow===AVATAR_LIP_ENGINE?'gpu-workers/musetalk':($workflow===NEURAL_KANDINSKY?'gpu-workers/kandinsky':'gpu-workers/comfyui'))).').';
    if ($ep['price_micros_per_second'] === null) return 'El endpoint de vídeo no tiene precio por segundo configurado.';
    if ($why = gpu_endpoint_blocker($db, $config, $ep, neural_capability($workflow), neural_timeout($preset,$workflow,$direction))) return $why;
    return null;
}

/** Maximum cost of one generation from the verified tariff, for display before confirming. */
function neural_video_quote(PDO $db, string $preset = 'draft',string $workflow='wan22_ti2v',?array $direction=null): ?array {
    $ep = neural_endpoint($db,$workflow);
    if (!$ep) return null;
    try { return (new SpendGuard($db))->quote((string)$ep['provider'], (string)$ep['model'], neural_capability($workflow), neural_timeout($preset,$workflow,$direction)); } catch (SpendQuoteUnavailable) { return null; }
}
/** Prefer the longer, higher-resolution proposal clip only when the existing
 * authorization and both budgets already cover it. This is a read-only hint:
 * the worker still reserves and checks the current quote before submission. */
function neural_proposal_preset(PDO $db,array $cfg,int $tenant):string {
    if(neural_video_blocker($db,$cfg,'standard')!==null)return 'draft';
    $quote=neural_video_quote($db,'standard');$ep=neural_endpoint($db);
    if(!$quote||!$ep||$quote['currency']!=='USD')return 'draft';
    $max=(int)$quote['max_total'];
    if($max<=0||gpu_endpoint_blocker($db,$cfg,$ep,neural_capability('wan22_ti2v'),neural_timeout('standard','wan22_ti2v'))!==null)return 'draft';
    require_once __DIR__.'/ModelOperations.php';
    if(!model_operations_grant($db,$tenant,'client',(string)$ep['model'],'video',$quote))return 'draft';
    $cost=new CostEngine($db);$policy=$cost->policy($tenant);
    if($policy['paid_policy']==='block'||($policy['paid_policy']!=='auto_within_budget'&&((int)$policy['auto_approve_below_micros']<$max||(int)$policy['auto_approve_below_micros']<=0)))return 'draft';
    $s=$db->prepare('SELECT limit_micros,reserved_micros,spent_micros FROM budgets WHERE tenant_id=? AND period=?');
    foreach([0,$tenant] as $t){
        $s->execute([$t,gmdate('Y-m')]);$b=$s->fetch(PDO::FETCH_ASSOC);
        $room=$b?(int)$b['limit_micros']-(int)$b['reserved_micros']-(int)$b['spent_micros']:(int)$cost->policy($t)['monthly_limit_micros'];
        if($room<$max)return 'draft';
    }
    return 'standard';
}

function neural_job_enqueue(PDO $db, int $tenant, int $brand, int $user, string $prompt, string $preset, ?int $reference, ?string $idem = null,string $workflow='wan22_ti2v',?array $direction=null): int {
    if (!isset(NEURAL_PRESETS[$preset])) throw new InvalidArgumentException('Calidad no válida');
    neural_capability($workflow);
    if($direction!==null){if($workflow!=='wan22_ti2v')throw new InvalidArgumentException('La dirección de cámara solo se aplica a Wan 2.2');$direction=neural_direction($direction,$preset);}
    elseif($workflow==='wan22_ti2v'&&NEURAL_VIDEO_PROFILES[$preset]['engine']!=='wan22_5b')throw new InvalidArgumentException('Este perfil necesita dirección de cámara y escena');
    if($workflow===AVATAR_LIP_ENGINE){if($reference!==null||mb_strlen($prompt)>2000)throw new InvalidArgumentException('Entrada labial no válida');}
    elseif($workflow===AVATAR_SPEECH_ENGINE){if(!preg_match('//u',$prompt)||mb_strlen(trim($prompt))<3||mb_strlen($prompt)>2000)throw new InvalidArgumentException('Dirección de actuación inválida.');}
    elseif($workflow===NEURAL_KANDINSKY)neural_av_payload($prompt,1);else neural_wan22_graph($prompt, 1, $preset, true, $reference!==null?'studio-'.str_repeat('0',32).'.png':null, $direction);
    if ($reference !== null) {
        $s = $db->prepare("SELECT 1 FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
        $s->execute([$reference, $tenant, $brand]);
        if (!$s->fetchColumn()) throw new InvalidArgumentException('Imagen de referencia no disponible para esta marca');
    }
    $key = sha1(json_encode($direction===null?[$brand, $workflow==='wan22_ti2v'?'wan22':$workflow, $preset, trim($prompt), $reference, $idem]:[$brand,'wan22',$preset,trim($prompt),$reference,$idem,$direction]));
    $s = $db->prepare('SELECT id FROM neural_jobs WHERE tenant_id=? AND idem_key=?');
    $s->execute([$tenant, $key]);
    if ($id = $s->fetchColumn()) return (int)$id;
    $q = $db->prepare('SELECT 1 FROM brands WHERE id=? AND tenant_id=?'); $q->execute([$brand, $tenant]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
    $db->prepare("INSERT INTO neural_jobs(tenant_id,brand_id,user_id,idem_key,kind,workflow,preset,prompt,reference_resource_id,seed,direction) VALUES(?,?,?,?,'video',?,?,?,?,?,?)")
        ->execute([$tenant, $brand, $user, $key, $workflow, $preset, trim($prompt), $reference, random_int(1, 2147483646), $direction===null?null:json_encode($direction)]);
    return (int)$db->lastInsertId();
}

function neural_job_view(PDO $db, int $tenant, int $id): ?array {
    $s = $db->prepare('SELECT id,preset,status,error,result_resource_id,estimated_micros,cost_micros,quality_status,quality_note FROM neural_jobs WHERE id=? AND tenant_id=?');
    $s->execute([$id, $tenant]);
    $j = $s->fetch();
    return $j ? ['id' => (int)$j['id'], 'preset' => $j['preset'], 'status' => $j['status'], 'error' => $j['error'], 'resource' => $j['result_resource_id'] ? (int)$j['result_resource_id'] : null,
        'estimated_micros' => $j['estimated_micros'] === null ? null : (int)$j['estimated_micros'], 'cost_micros' => $j['cost_micros'] === null ? null : (int)$j['cost_micros'],
        'quality' => $j['quality_status'], 'quality_note' => $j['quality_note']] : null;
}

function neural_work(PDO $db, array $config, ?callable $http = null, int $max = 3, bool $proposalOnly=false,bool $avatarOnly=false): int {
    return gpu_jobs_work($db, $config, 'neural_jobs', function (array $j, callable $resolveTransport) use ($db, $config): void {
        $workflow=(string)($j['workflow']??'wan22_ti2v');
        $direction = $workflow==='wan22_ti2v' ? neural_job_direction($j) : null;
        $ep = gpu_pool_select($db,$config,$j,'neural_jobs',neural_capability($workflow),neural_timeout((string)$j['preset'],$workflow,$direction),$resolveTransport) ?? throw new InvalidArgumentException('Endpoint de vídeo no disponible');
        $why = neural_video_blocker($db, $config, (string)$j['preset'],$workflow,$direction,$ep);
        if ($why !== null) { gpu_job_fail($db, 'neural_jobs', (int)$j['id'], $why); return; }
        $client = $resolveTransport($ep);
        if($workflow===AVATAR_SPEECH_ENGINE){$a=avatar_speech_job_assets($db,$config,$j,true);gpu_job_submit($db,'neural_jobs',$client,$j,$ep,'speech_video',AVATAR_SPEECH_TIMEOUT,avatar_speech_payload($a,$j));return;}
        if($workflow===AVATAR_LIP_ENGINE){
            $a=avatar_lip_job_assets($db,$config,$j);
            gpu_job_submit($db,'neural_jobs',$client,$j,$ep,'lip_sync',AVATAR_LIP_TIMEOUT,avatar_lip_payload($a));return;
        }
        $images = []; $name = null;
        if (!empty($j['avatar_id'])) {
            require_once __DIR__.'/AvatarVideo.php';
            if(empty($j['avatar_video_consent_at']))throw new InvalidArgumentException('Falta autorización de vídeo.');
            $ref=avatar_video_reference($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['avatar_id'],(int)$j['user_id'],(string)$j['avatar_reference_sha']);
            if(!empty($j['avatar_scene_sha'])){
                $ref=avatar_scene_reference($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['avatar_id'],(int)$j['user_id'],(int)$j['reference_resource_id'],(string)$j['avatar_scene_sha']);
            }
            $name='studio-'.bin2hex(random_bytes(16)).(($ref['mime']??'image/jpeg')==='image/png'?'.png':'.jpg');
            $bytes=file_get_contents($ref['path']);if(!is_string($bytes)||!hash_equals($ref['sha'],hash('sha256',$bytes)))throw new InvalidArgumentException('Referencia alterada.');
            $images[]=['name'=>$name,'b64'=>base64_encode($bytes)];
        } elseif (!empty($j['fictional_reference_id'])) {
            require_once __DIR__.'/FictionalAvatar.php';if(empty($j['avatar_video_consent_at'])||(int)$j['reference_resource_id']!==(int)$j['fictional_reference_id'])throw new InvalidArgumentException('Falta autorización de personaje ficticio.');
            $ref=fictional_avatar_reference($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['user_id'],(int)$j['fictional_reference_id'],(string)$j['fictional_reference_sha']);$bytes=file_get_contents($ref['path']);if(!is_string($bytes)||!hash_equals($ref['sha'],hash('sha256',$bytes)))throw new InvalidArgumentException('Referencia alterada.');$name='studio-'.bin2hex(random_bytes(16)).(asset_type($ref['path'])==='image/png'?'.png':'.jpg');$images[]=['name'=>$name,'b64'=>base64_encode($bytes)];
        } elseif ($j['reference_resource_id']) {
            $s = $db->prepare("SELECT filename,mime FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
            $s->execute([$j['reference_resource_id'], $j['tenant_id'], $j['brand_id']]);
            $r = $s->fetch();
            if (!$r || !preg_match('/^[a-f0-9]{48}$/D', $r['filename']) || !is_file($path = asset_root().'/'.$r['filename'])) throw new InvalidArgumentException('Imagen de referencia no disponible');
            $bytes = (string)file_get_contents($path);
            if (strlen($bytes) > 12 * 1024 * 1024) throw new InvalidArgumentException('Imagen de referencia demasiado grande');
            $name = 'studio-'.bin2hex(random_bytes(16)).($r['mime'] === 'image/png' ? '.png' : '.jpg');
            $images[] = ['name' => $name, 'b64' => base64_encode($bytes)];
        }
        if($workflow===NEURAL_KANDINSKY){
            if(!empty($j['avatar_id']))throw new InvalidArgumentException('La animación de identidades personales requiere el flujo de consentimiento específico.');
            $input=neural_av_payload((string)$j['prompt'],(int)$j['seed'],$images);
        }else $input=['workflow'=>neural_wan22_graph((string)$j['prompt'],(int)$j['seed'],(string)$j['preset'],true,$name,$direction),'images'=>$images,'timeout'=>neural_timeout((string)$j['preset'],$workflow,$direction)];
        gpu_job_submit($db,'neural_jobs',$client,$j,$ep,neural_capability($workflow),neural_timeout((string)$j['preset'],$workflow,$direction),$input);
    }, fn(array $j, GpuTransport $client) => gpu_job_poll($db, 'neural_jobs', $client, $j, fn(array $out): int => neural_store_result($db, $config, $j, $out), 1800), $http, $max,$proposalOnly,$avatarOnly);
}

/** Store the first MP4 returned by the worker after measuring it (H.264, expected length and size). */
function neural_store_result(PDO $db, array $config, array $j, array $out): int {
    if(!empty($j['avatar_id'])){
        require_once __DIR__.'/AvatarVideo.php';
        avatar_video_reference($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['avatar_id'],(int)$j['user_id'],(string)$j['avatar_reference_sha']);
        if(!empty($j['avatar_scene_sha']))avatar_scene_reference($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['avatar_id'],(int)$j['user_id'],(int)$j['reference_resource_id'],(string)$j['avatar_scene_sha']);
    }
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
        if (!chmod($path,0600)) throw new RuntimeException('No se pudo proteger el resultado');
        if (asset_type($path) !== 'video/mp4') throw new RuntimeException('no es MP4');
        $workflow=(string)($j['workflow']??'wan22_ti2v');
        neural_capability($workflow);
        $preset = NEURAL_PRESETS[$j['preset']];
        if($workflow===AVATAR_SPEECH_ENGINE){$a=avatar_speech_job_assets($db,$config,$j);$quality=avatar_speech_result_quality($config,$path,$a,$out,$j['speech_engine']);}
        elseif($workflow===AVATAR_LIP_ENGINE){
            $a=avatar_lip_job_assets($db,$config,$j);
            $quality=avatar_lip_result_quality($config,$path,$a,$out);
        }elseif($workflow===NEURAL_KANDINSKY){
            if(($out['engine']??'')!==NEURAL_KANDINSKY)throw new RuntimeException('El resultado no identifica el motor audiovisual solicitado');
            $quality=neural_quality_inspect($config,$path,'video',['width'=>480,'height'=>864,'frames'=>121,'fps'=>24,'camera_motion_check'=>true,'require_local_motion'=>true]);
            $streams=media_streams((string)($config['ffprobe_binary']??'/usr/bin/ffprobe'),$path);
            if(empty($streams['audio'])||($streams['audio']['codec']??'')!=='aac')throw new RuntimeException('El motor audiovisual no devolvió audio válido');
            $quality['audio_stream_verified']=true;
        }elseif($direction=neural_job_direction($j)){
            $quality=neural_directed_result($config,$path,$j,$direction);
        }else $quality=neural_quality_inspect($config,$path,'video',['width'=>$preset['w'],'height'=>$preset['h'],'frames'=>$preset['frames'],'fps'=>$preset['fps'],'camera_motion_check'=>true,'require_local_motion'=>!empty($j['avatar_id'])||!empty($j['fictional_reference_id'])]);
        $a14b=$workflow==='wan22_ti2v'&&NEURAL_VIDEO_PROFILES[$j['preset']]['engine']==='wan22_a14b';
        $prov = ['engine' => $workflow===NEURAL_KANDINSKY?'runpod:kandinsky':'runpod:comfyui', 'model' => $workflow===NEURAL_KANDINSKY?'kandinskylab/Kandinsky-6.0-Lite-distill-5s-Diffusers':($a14b?NEURAL_A14B['model']:NEURAL_WAN22['model']), 'license' => $workflow===NEURAL_KANDINSKY?'MIT':($a14b?NEURAL_A14B['license']:NEURAL_WAN22['license']), 'prompt' => $j['prompt'], 'seed' => (int)$j['seed'], 'preset' => $j['preset'],
            'reference_resource' => $j['reference_resource_id'] ? (int)$j['reference_resource_id'] : null, 'duration' => $quality['duration'], 'neural_quality'=>$quality, 'origin' => 'neural_job:'.$j['id'], 'generated' => true];
        if(!empty($j['avatar_id'])){
            $prov['avatar_id']=(int)$j['avatar_id'];if(!empty($j['avatar_scene_sha'])){$prov['avatar_scene_resource']=(int)$j['reference_resource_id'];$prov['rights_review_required']=true;}$prov['ai_generated']=true;$prov['identity_review_required']=true;$prov['lip_sync_verified']=false;$prov['avatar_motion_only']=$workflow!==AVATAR_LIP_ENGINE;
            if($workflow===AVATAR_LIP_ENGINE){
                $prov['engine']='runpod:musetalk';$prov['model']='TMElyralab/MuseTalk v1.5';$prov['license']='commercial-use-reviewed';
                $prov['lip_sync_generated']=true;$prov['lip_sync_review_required']=true;
                $prov['source_clip_id']=(int)$j['avatar_clip_id'];$prov['source_audio_id']=(int)$j['avatar_audio_id'];$prov['avatar_motion_source_id']=(int)($j['avatar_motion_source_id']??0);$prov['rights_review_required']=true;
            }
            avatar_video_reference($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['avatar_id'],(int)$j['user_id'],(string)$j['avatar_reference_sha']);
        }
        if(!empty($j['fictional_reference_id'])){require_once __DIR__.'/FictionalAvatar.php';fictional_avatar_reference($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['user_id'],(int)$j['fictional_reference_id'],(string)$j['fictional_reference_sha']);$prov['fictional_reference_id']=(int)$j['fictional_reference_id'];$prov['ai_generated']=true;$prov['identity_review_required']=true;$prov['avatar_motion_only']=$workflow!==AVATAR_LIP_ENGINE;$prov['lip_sync_verified']=false;if($workflow===AVATAR_LIP_ENGINE){$prov['engine']='runpod:musetalk';$prov['model']='TMElyralab/MuseTalk v1.5';$prov['license']='commercial-use-reviewed';$prov['lip_sync_generated']=true;$prov['lip_sync_review_required']=true;$prov['source_clip_id']=(int)$j['avatar_clip_id'];$prov['source_audio_id']=(int)$j['avatar_audio_id'];}}
        if($workflow===AVATAR_SPEECH_ENGINE){$prov['engine']='runpod:'.$j['speech_engine'];$prov['model']=$j['speech_engine']==='echo'?'BadToBest/EchoMimicV3 Flash':'Wan-AI/Wan2.2-S2V-14B';$prov['license']='Apache-2.0';$prov['ai_generated']=true;$prov['avatar_motion_only']=false;$prov['lip_sync_generated']=true;$prov['lip_sync_review_required']=true;$prov['rights_review_required']=true;$prov['source_audio_id']=(int)$j['avatar_audio_id'];}
        if(isset($quality['commercial'])){
            // The measured outcome travels with the file and the job: a rejected clip stays in the library
            // (it was paid for) but is never offered as quality video.
            $prov['direction']=$direction;$prov['profile']=$j['preset'];$prov['validation']=['technical'=>'passed','commercial'=>$quality['commercial']['status'],'human_review_required'=>true];
            $prov['camera_motion_source']=$quality['camera_motion_source'];$prov['post_processing']=$quality['post'];
            $note=$quality['commercial']['status']==='rejected'?'Calidad comercial no alcanzada: '.implode('; ',$quality['commercial']['reasons']):'Candidato comercial: pendiente de revisión visual';
            $db->prepare('UPDATE neural_jobs SET quality_status=?,quality_note=? WHERE id=? AND tenant_id=?')->execute([$quality['commercial']['status'],mb_substr($note,0,400),$j['id'],$j['tenant_id']]);
        }elseif($workflow==='wan22_ti2v')$db->prepare("UPDATE neural_jobs SET quality_status='technical' WHERE id=? AND tenant_id=?")->execute([$j['id'],$j['tenant_id']]);
        clearstatcache(true,$path);$size=(int)filesize($path);
        $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,'video/mp4',?,?)")
            ->execute([$j['tenant_id'], $j['brand_id'], $name, 'video-neuronal-'.$j['id'].'.mp4', $size, json_encode($prov, JSON_UNESCAPED_UNICODE)]);
        return (int)$db->lastInsertId();
    } catch (Throwable $e) { @unlink($path); throw $e; }
}

/** Measure a directed shot, then improve it only where a measurement says so:
 *  - frame-rate conversion for 16 fps engines, kept only if coherence does not degrade;
 *  - virtual camera when the model ignored the requested move (labelled post-production).
 * Replaces $path in place with the chosen version. */
function neural_directed_result(array $config,string $path,array $j,array $direction):array {
    require_once __DIR__.'/NeuralMotion.php';
    $ffmpeg=(string)($config['ffmpeg_binary']??'/usr/bin/ffmpeg');
    $plan=neural_shot_plan((string)$j['preset'],$direction,true,!empty($j['reference_resource_id']));$clip=$plan['clip'];
    $expect=neural_direction_expectations($direction);$post=[];$source='neural';
    $q=neural_quality_assess($config,$path,$clip,$expect);
    $try=static function(callable $make,string $label)use($path):?string{$tmp=$path.'.'.$label.'.mp4';try{$make($tmp);return $tmp;}catch(Throwable $e){@unlink($tmp);return null;}};
    // Opt-in: motion-compensated interpolation of a 5 s 1080×1920 clip took 348 s of CPU in our measurement (2026-12-18).
    if($plan['interpolate_to']&&$clip['fps']<$plan['interpolate_to']&&($config['neural_interpolation']??false)!==true)$post[]=['step'=>'interpolation','kept'=>false,'reason'=>'desactivada (STUDIO_NEURAL_INTERPOLATION=0): se entrega a la cadencia nativa del modelo'];
    elseif($plan['interpolate_to']&&$clip['fps']<$plan['interpolate_to']){
        $to=(int)$plan['interpolate_to'];$tmp=$try(fn($o)=>neural_interpolate($ffmpeg,$path,$o,$to),'fps');
        if($tmp){
            $c2=['fps'=>$to,'frames'=>neural_motion_probe((string)($config['ffprobe_binary']??'/usr/bin/ffprobe'),$tmp)['frames'],'boundaries'=>array_map(fn($b)=>(int)round($b*$to/$clip['fps']),$clip['boundaries'])]+$clip;
            try{$q2=neural_quality_assess($config,$tmp,$c2,$expect);}catch(Throwable){$q2=null;}
            $a=$q['motion']['coherence'];$b=$q2['motion']['coherence']??null;
            $keep=$b&&$b['flicker_luma_max']<=max(6.0,$a['flicker_luma_max']+1)&&$b['hard_cuts']<=$a['hard_cuts']&&$b['warp_residual_median']<=$a['warp_residual_median']*1.15+0.5;
            $post[]=['step'=>'interpolation','method'=>'ffmpeg_minterpolate_mci','from_fps'=>$clip['fps'],'to_fps'=>$to,'kept'=>(bool)$keep,'before'=>$a,'after'=>$b];
            if($keep){rename($tmp,$path);$q=$q2;$clip=$c2;}else @unlink($tmp);
        }else $post[]=['step'=>'interpolation','kept'=>false,'error'=>'no se pudo interpolar'];
    }
    $cameraFailed=array_values(array_filter($q['motion']['compliance']['failed'],fn($k)=>str_starts_with($k,'camera_')));
    if($cameraFailed&&$direction['camera_assist']&&NEURAL_CAMERA_MOVES[$direction['camera']]['virtual']){
        $tmp=$try(fn($o)=>neural_virtual_camera($ffmpeg,$path,$o,$direction['camera'],$direction['intensity'],$clip['width'],$clip['height'],(float)$clip['fps'],$clip['frames']),'camera');
        $q2=null;if($tmp)try{$q2=neural_quality_assess($config,$tmp,$clip,$expect);}catch(Throwable){}
        $fixed=$q2&&!array_filter($q2['motion']['compliance']['failed'],fn($k)=>str_starts_with($k,'camera_'));
        $post[]=['step'=>'virtual_camera','move'=>$direction['camera'],'kept'=>(bool)$fixed,'reason'=>'el modelo no hizo el movimiento pedido ('.implode(', ',$cameraFailed).')','note'=>'Movimiento añadido en postproducción, no generado por el modelo'];
        if($fixed){rename($tmp,$path);$q=$q2;$source='virtual_post';}elseif($tmp)@unlink($tmp);
    }
    return $q+['duration'=>$q['technical']['duration'],'camera_motion_source'=>$source,'post'=>$post,'plan'=>['engine'=>$plan['graph']['engine'],'mode'=>$plan['graph']['mode']??null,'segments'=>$plan['graph']['segments'],'upscale'=>$plan['upscale'],'steps'=>$plan['graph']['steps'],'sampler'=>$plan['graph']['sampler'],'cfg'=>$plan['graph']['cfg'],'shift'=>$plan['graph']['shift']]];
}
