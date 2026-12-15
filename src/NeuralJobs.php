<?php
declare(strict_types=1);
require_once __DIR__.'/GpuJobs.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/NeuralQuality.php';
require_once __DIR__.'/NeuralVideoWorkflow.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/AvatarLipSync.php';
require_once __DIR__.'/AvatarSpeech.php';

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
    $g=NeuralVideoWorkflow::wan22(NEURAL_WAN22,$w,$h,$p['frames'],$p['fps'],$p['steps'],$image!==null);
    $g['4']['inputs']['text']=trim($prompt);
    $g['8']['inputs']['seed']=$seed;
    if($image!==null)$g['12']['inputs']['image']=$image;
    return $g;
}

const NEURAL_KANDINSKY='kandinsky6_lite_distill';
const NEURAL_KANDINSKY_TIMEOUT=900;
function neural_capability(string $workflow):string {
 return match($workflow){'wan22_ti2v'=>'video',NEURAL_KANDINSKY=>'video_av',AVATAR_LIP_ENGINE=>'lip_sync',AVATAR_SPEECH_ENGINE=>'speech_video',default=>throw new InvalidArgumentException('Motor neuronal desconocido')};
}
function neural_endpoint(PDO $db,string $workflow='wan22_ti2v'): ?array { return gpu_endpoints($db,neural_capability($workflow))[0] ?? null; }
function neural_timeout(string $preset,string $workflow):int {
 neural_capability($workflow);
 if(!isset(NEURAL_PRESETS[$preset]))throw new InvalidArgumentException('Perfil no válido');
 return match($workflow){NEURAL_KANDINSKY=>NEURAL_KANDINSKY_TIMEOUT,AVATAR_LIP_ENGINE=>AVATAR_LIP_TIMEOUT,AVATAR_SPEECH_ENGINE=>AVATAR_SPEECH_TIMEOUT,default=>NEURAL_PRESETS[$preset]['timeout']};
}
function neural_av_payload(string $prompt,int $seed,array $images=[]):array {
 if(!preg_match('//u',$prompt)||mb_strlen(trim($prompt))<3||mb_strlen($prompt)>2000||count($images)>1)throw new InvalidArgumentException('Escena audiovisual no válida');
 return ['engine'=>NEURAL_KANDINSKY,'prompt'=>trim($prompt),'seed'=>$seed,'images'=>array_values($images)];
}

/** Why neural video cannot run now (null = it may run, subject to the client's grant and budget). */
function neural_video_blocker(PDO $db, array $config, string $preset = 'draft',string $workflow='wan22_ti2v'): ?string {
    if($workflow===AVATAR_SPEECH_ENGINE&&($why=avatar_speech_blocker($db,$config)))return $why;
    if($workflow===AVATAR_LIP_ENGINE&&!avatar_lip_enabled())return 'Motor labial pendiente de autorización comercial y despliegue.';
    if (studio_free_only($config)) return 'Modo gratuito activo: el vídeo neuronal usa GPU de pago (RunPod) y está bloqueado.';
    $ep = neural_endpoint($db,$workflow);
    if (!$ep) return 'No hay ningún endpoint RunPod con capacidad «'.neural_capability($workflow).'» ('.($workflow===AVATAR_SPEECH_ENGINE?'gpu-workers/avatar-speech':($workflow===AVATAR_LIP_ENGINE?'gpu-workers/musetalk':($workflow===NEURAL_KANDINSKY?'gpu-workers/kandinsky':'gpu-workers/comfyui'))).').';
    if ($ep['price_micros_per_second'] === null) return 'El endpoint de vídeo no tiene precio por segundo configurado.';
    if (service_key($db, $config, 'runpod') === '') return 'Falta la clave de RunPod.';
    $guard = new SpendGuard($db);
    if($guard->stopped('runpod'))return 'RunPod está detenido por el control de gasto.';
    try { $quote=$guard->quote('runpod', (string)$ep['model'], neural_capability($workflow), neural_timeout($preset,$workflow)); }
    catch (SpendQuoteUnavailable $e) { return 'Sin tarifa verificada para vídeo: '.$e->getMessage(); }
    $acc = $guard->accountUsage('runpod', 'USD');
    if (!$acc['verified']) return 'Saldo de RunPod sin verificar en las últimas '.SPEND_ACCOUNT_VERIFY_MAX_HOURS.' h.';
    if (($acc['remaining'] ?? 0) < (int)$quote['max_total']) return 'El presupuesto mensual de RunPod no cubre esta generación.';
    if (($acc['balance_after_verification'] ?? 0) < (int)$quote['max_total']) return 'El saldo verificado no cubre esta generación.';
    return null;
}

/** Maximum cost of one generation from the verified tariff, for display before confirming. */
function neural_video_quote(PDO $db, string $preset = 'draft',string $workflow='wan22_ti2v'): ?array {
    $ep = neural_endpoint($db,$workflow);
    if (!$ep) return null;
    try { return (new SpendGuard($db))->quote('runpod', (string)$ep['model'], neural_capability($workflow), neural_timeout($preset,$workflow)); } catch (SpendQuoteUnavailable) { return null; }
}
/** Prefer the longer, higher-resolution proposal clip only when the existing
 * authorization and both budgets already cover it. This is a read-only hint:
 * the worker still reserves and checks the current quote before submission. */
function neural_proposal_preset(PDO $db,array $cfg,int $tenant):string {
    if(neural_video_blocker($db,$cfg,'standard')!==null)return 'draft';
    $quote=neural_video_quote($db,'standard');$ep=neural_endpoint($db);
    if(!$quote||!$ep||$quote['currency']!=='USD')return 'draft';
    $max=(int)$quote['max_total'];$account=(new SpendGuard($db))->accountUsage('runpod','USD');
    if($max<=0||($account['remaining']??0)<$max||($account['balance_after_verification']??0)<$max)return 'draft';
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

function neural_job_enqueue(PDO $db, int $tenant, int $brand, int $user, string $prompt, string $preset, ?int $reference, ?string $idem = null,string $workflow='wan22_ti2v'): int {
    if (!isset(NEURAL_PRESETS[$preset])) throw new InvalidArgumentException('Calidad no válida');
    neural_capability($workflow);
    if($workflow===AVATAR_LIP_ENGINE){if($reference!==null||mb_strlen($prompt)>2000)throw new InvalidArgumentException('Entrada labial no válida');}
    elseif($workflow===AVATAR_SPEECH_ENGINE){if(!preg_match('//u',$prompt)||mb_strlen(trim($prompt))<3||mb_strlen($prompt)>2000)throw new InvalidArgumentException('Dirección de actuación inválida.');}
    elseif($workflow===NEURAL_KANDINSKY)neural_av_payload($prompt,1);else neural_wan22_graph($prompt, 1, $preset, true, null);
    if ($reference !== null) {
        $s = $db->prepare("SELECT 1 FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
        $s->execute([$reference, $tenant, $brand]);
        if (!$s->fetchColumn()) throw new InvalidArgumentException('Imagen de referencia no disponible para esta marca');
    }
    $key = sha1(json_encode([$brand, $workflow==='wan22_ti2v'?'wan22':$workflow, $preset, trim($prompt), $reference, $idem]));
    $s = $db->prepare('SELECT id FROM neural_jobs WHERE tenant_id=? AND idem_key=?');
    $s->execute([$tenant, $key]);
    if ($id = $s->fetchColumn()) return (int)$id;
    $q = $db->prepare('SELECT 1 FROM brands WHERE id=? AND tenant_id=?'); $q->execute([$brand, $tenant]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
    $db->prepare("INSERT INTO neural_jobs(tenant_id,brand_id,user_id,idem_key,kind,workflow,preset,prompt,reference_resource_id,seed) VALUES(?,?,?,?,'video',?,?,?,?,?)")
        ->execute([$tenant, $brand, $user, $key, $workflow, $preset, trim($prompt), $reference, random_int(1, 2147483646)]);
    return (int)$db->lastInsertId();
}

function neural_job_view(PDO $db, int $tenant, int $id): ?array {
    $s = $db->prepare('SELECT id,preset,status,error,result_resource_id,estimated_micros,cost_micros FROM neural_jobs WHERE id=? AND tenant_id=?');
    $s->execute([$id, $tenant]);
    $j = $s->fetch();
    return $j ? ['id' => (int)$j['id'], 'preset' => $j['preset'], 'status' => $j['status'], 'error' => $j['error'], 'resource' => $j['result_resource_id'] ? (int)$j['result_resource_id'] : null,
        'estimated_micros' => $j['estimated_micros'] === null ? null : (int)$j['estimated_micros'], 'cost_micros' => $j['cost_micros'] === null ? null : (int)$j['cost_micros']] : null;
}

function neural_work(PDO $db, array $config, ?callable $http = null, int $max = 3, bool $proposalOnly=false,bool $avatarOnly=false): int {
    return gpu_jobs_work($db, $config, 'neural_jobs', function (array $j, callable $resolveTransport) use ($db, $config): void {
        $workflow=(string)($j['workflow']??'wan22_ti2v');
        $why = neural_video_blocker($db, $config, (string)$j['preset'],$workflow);
        if ($why !== null) { gpu_job_fail($db, 'neural_jobs', (int)$j['id'], $why); return; }
        $ep = neural_endpoint($db,$workflow) ?? throw new InvalidArgumentException('Endpoint de vídeo no disponible');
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
        }else $input=['workflow'=>neural_wan22_graph((string)$j['prompt'],(int)$j['seed'],(string)$j['preset'],true,$name),'images'=>$images];
        gpu_job_submit($db,'neural_jobs',$client,$j,$ep,neural_capability($workflow),neural_timeout((string)$j['preset'],$workflow),$input);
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
        }else $quality=neural_quality_inspect($config,$path,'video',['width'=>$preset['w'],'height'=>$preset['h'],'frames'=>$preset['frames'],'fps'=>$preset['fps'],'camera_motion_check'=>true,'require_local_motion'=>!empty($j['avatar_id'])||!empty($j['fictional_reference_id'])]);
        $prov = ['engine' => $workflow===NEURAL_KANDINSKY?'runpod:kandinsky':'runpod:comfyui', 'model' => $workflow===NEURAL_KANDINSKY?'kandinskylab/Kandinsky-6.0-Lite-distill-5s-Diffusers':NEURAL_WAN22['model'], 'license' => $workflow===NEURAL_KANDINSKY?'MIT':NEURAL_WAN22['license'], 'prompt' => $j['prompt'], 'seed' => (int)$j['seed'], 'preset' => $j['preset'],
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
        $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,'video/mp4',?,?)")
            ->execute([$j['tenant_id'], $j['brand_id'], $name, 'video-neuronal-'.$j['id'].'.mp4', strlen($bytes), json_encode($prov, JSON_UNESCAPED_UNICODE)]);
        return (int)$db->lastInsertId();
    } catch (Throwable $e) { @unlink($path); throw $e; }
}
