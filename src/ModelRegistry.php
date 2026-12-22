<?php
declare(strict_types=1);
require_once __DIR__.'/SpeechService.php';
require_once __DIR__.'/SpeechEvaluation.php';
require_once __DIR__.'/Gpu.php';
require_once __DIR__.'/Services.php';
require_once __DIR__.'/OllamaRuntime.php';

/**
 * Registry of commercially eligible open neural models Creative Studio uses or plans to integrate.
 * Licences were checked on 2026-12-10 against each Hugging Face model card (cardData.license)
 * and the code repositories. Status:
 *   integrated  code, adapter and tests exist in this repository
 *   candidate   licence compatible, not yet integrated
 */
const MODEL_REGISTRY = [
    // ---- Image
    'flux2-klein-4b' => ['task' => 'image', 'label' => 'FLUX.2 [klein] 4B', 'repo' => 'black-forest-labs/FLUX.2-klein-4B', 'revision' => 'e7b7dc27f91d', 'weights' => 'Apache-2.0', 'runtime' => 'Cloudflare Workers AI (plan gratuito)', 'status' => 'integrated', 'notes' => 'Generación, referencias y edición. src/ImageEngine.php'],
    'flux1-schnell' => ['task' => 'image', 'label' => 'FLUX.1 [schnell]', 'repo' => 'black-forest-labs/FLUX.1-schnell', 'revision' => '169573f54945', 'weights' => 'Apache-2.0', 'runtime' => 'Cloudflare Workers AI', 'status' => 'integrated', 'notes' => 'Respaldo rápido de texto a imagen.'],
    'qwen-image' => ['task' => 'image', 'label' => 'Qwen-Image / Qwen-Image-Edit', 'repo' => 'Qwen/Qwen-Image', 'revision' => '75e0b4be04f6', 'weights' => 'Apache-2.0', 'runtime' => 'ComfyUI en GPU (RunPod)', 'status' => 'candidate', 'notes' => 'Mejor tipografía dentro de la imagen; 20B parámetros, requiere GPU de 24 GB+ con fp8.'],
    'z-image-turbo' => ['task' => 'image', 'label' => 'Z-Image-Turbo', 'repo' => 'Tongyi-MAI/Z-Image-Turbo', 'revision' => 'f332072aa78b', 'weights' => 'Apache-2.0', 'runtime' => 'ComfyUI en GPU (RunPod)', 'status' => 'candidate', 'notes' => 'Fotorrealismo rápido (pocos pasos).'],
    'isnet' => ['task' => 'image_edit', 'label' => 'IS-Net general use (rembg)', 'repo' => null, 'revision' => null, 'weights' => 'Apache-2.0', 'runtime' => 'Worker CPU propio (eveliax-image)', 'status' => 'integrated', 'notes' => 'Quitar fondos. gpu-workers/image'],
    'realesrgan' => ['task' => 'image_edit', 'label' => 'Real-ESRGAN realesr-general-x4v3', 'repo' => null, 'revision' => null, 'weights' => 'BSD-3-Clause', 'runtime' => 'Worker CPU propio (eveliax-image)', 'status' => 'integrated', 'notes' => 'Ampliación ×4 sin PyTorch.'],
    'birefnet' => ['task' => 'image_edit', 'label' => 'BiRefNet', 'repo' => 'ZhengPeng7/BiRefNet', 'revision' => 'e2bf8e4460fc', 'weights' => 'MIT', 'runtime' => 'GPU', 'status' => 'candidate', 'notes' => 'Recortes de mayor calidad; lento en CPU.'],
    // ---- Video
    'wan21-i2v-14b' => ['task' => 'video', 'label' => 'Wan 2.1 I2V 14B 480p', 'repo' => 'Wan-AI/Wan2.1-I2V-14B-480P', 'revision' => '6b73f84e6637', 'weights' => 'Apache-2.0', 'runtime' => 'ComfyUI propio (ruta wan_i2v)', 'status' => 'integrated', 'notes' => 'Imagen a vídeo; src/NeuralVideoWorkflow.php. Pendiente de despliegue con GPU.'],
    'wan21-t2v-1.3b' => ['task' => 'video', 'label' => 'Wan 2.1 T2V 1.3B', 'repo' => 'Wan-AI/Wan2.1-T2V-1.3B', 'revision' => '37ec512624d6', 'weights' => 'Apache-2.0', 'runtime' => 'ComfyUI propio (ruta wan_t2v)', 'status' => 'integrated', 'notes' => 'Texto a vídeo ligero (8 GB VRAM).'],
    'wan22-ti2v-5b' => ['task' => 'video', 'label' => 'Wan 2.2 TI2V 5B', 'repo' => 'Wan-AI/Wan2.2-TI2V-5B', 'revision' => '921dbaf3f167', 'weights' => 'Apache-2.0', 'runtime' => 'RunPod Serverless (gpu-workers/comfyui)', 'status' => 'integrated', 'notes' => 'Texto e imagen a vídeo en un modelo. Consulta el estado operativo y los resultados del endpoint de vídeo en el resumen GPU.'],
    'wan22-a14b-i2v' => ['task'=>'video','label'=>'Wan 2.2 I2V A14B','repo'=>'Wan-AI/Wan2.2-I2V-A14B','revision'=>null,'weights'=>'Apache-2.0','runtime'=>'ComfyUI GPU propia','status'=>'integrated','notes'=>'Workflow dual high/low noise. Configuración de pesos, preflight e inferencia real pendientes.'],
    'wan22-a14b-t2v' => ['task'=>'video','label'=>'Wan 2.2 T2V A14B','repo'=>'Wan-AI/Wan2.2-T2V-A14B','revision'=>null,'weights'=>'Apache-2.0','runtime'=>'ComfyUI GPU propia','status'=>'integrated','notes'=>'Dos etapas de denoise. No acredita inferencia.'],
    'qwen-image-edit-2511' => ['task'=>'image_edit','label'=>'Qwen Image Edit 2511','repo'=>'Qwen/Qwen-Image-Edit-2511','revision'=>null,'weights'=>'Apache-2.0','runtime'=>'ComfyUI GPU propia','status'=>'integrated','notes'=>'Edición por instrucciones con referencia privada. Preflight e inferencia pendientes.'],
    'kandinsky6-lite-distill'=>['task'=>'video','label'=>'Kandinsky 6 Lite · vídeo y sonido','repo'=>'kandinskylab/Kandinsky-6.0-Lite-distill-5s-Diffusers','revision'=>null,'weights'=>'MIT','runtime'=>'RunPod · worker video_av','status'=>'integrated','notes'=>'Adaptador y prueba real por separado de Wan. Requiere despliegue, pesos y autorización; no acredita inferencia.'],
    // ---- Avatars
    'echo-v3-flash'=>['task'=>'avatar','label'=>'EchoMimicV3 Flash','repo'=>'BadToBest/EchoMimicV3','revision'=>null,'weights'=>'Apache-2.0; review base and audio encoder','runtime'=>'RunPod speech_video','status'=>'integrated','notes'=>'Audio drives portrait and upper-body motion. 12 GB vendor claim; runtime acceptance and commercial dependencies required.'],
    'wan22-s2v'=>['task'=>'avatar','label'=>'Wan 2.2 S2V 14B','repo'=>'Wan-AI/Wan2.2-S2V-14B','revision'=>null,'weights'=>'Apache-2.0','runtime'=>'RunPod speech_video','status'=>'integrated','notes'=>'Direct speech-driven animation; upstream single GPU example 80 GB. Runtime acceptance required.'],
    'musetalk' => ['task' => 'avatar', 'label' => 'MuseTalk', 'repo' => 'TMElyralab/MuseTalk', 'revision' => 'c7513c27150a86d8c11222a5058940269fd06196', 'weights' => 'MIT code; dependencies and training rights require review', 'runtime' => 'RunPod lip_sync', 'status' => 'integrated', 'notes' => 'Sincronización de clip de avatar con locución real. Despliegue, auditoría comercial y aceptación de inferencia pendientes.'],
    // ---- Voice
    'f5-catts-small' => ['task'=>'voice','label'=>'F5-CaTTS Small · BSC','repo'=>'BSC-LT/F5-CaTTS','revision'=>null,'weights'=>'Open RAIL-M; review use restrictions and vocoder','runtime'=>'Candidate for own CPU/GPU','status'=>'candidate','notes'=>'158M Catalan zero-shot alternative; requires approved checkpoint, corresponding vocabulary, Catalan-specific tokenizer path (no pinyin), inference and speaker validation. No automatic voice substitution.'],
    'zipvoice-ca' => ['task'=>'voice','label'=>'ZipVoice-CA','repo'=>'ebellob/ZipVoice-CA','revision'=>'e895347631e9fea67e6ca40c5f8ce61484d5b0d1','weights'=>'Apache-2.0','runtime'=>'Servicio CPU propio (eveliax-zipvoice)','status'=>'integrated','notes'=>'Clonación catalana por referencia y perfiles privados. El ajuste de pesos usa un endpoint separado voice_finetune. No acredita inferencia.'],
    'piper' => ['task' => 'voice', 'label' => 'Piper (ca_ES-upc_ona, es_ES-davefx, en_US-ljspeech)', 'repo' => 'rhasspy/piper-voices', 'revision' => 'v1.0.0', 'weights' => 'CC BY-SA 3.0 ES · CC0 · dominio público', 'runtime' => 'Servicio CPU propio (eveliax-speech)', 'status' => 'integrated', 'notes' => 'piper-tts GPL-3.0 aislado como servicio de red. deployment/speech'],
    'kokoro' => ['task' => 'voice', 'label' => 'Kokoro 82M', 'repo' => 'hexgrad/Kokoro-82M', 'revision' => 'f3ff3571791e', 'weights' => 'Apache-2.0', 'runtime' => 'RunPod (gpu-workers/voice)', 'status' => 'integrated', 'notes' => 'Voces predefinidas es/en.'],
    'chatterbox' => ['task' => 'voice', 'label' => 'Chatterbox Multilingual', 'repo' => 'ResembleAI/chatterbox', 'revision' => '5bb1f6ee58e5', 'weights' => 'MIT', 'runtime' => 'RunPod (gpu-workers/voice)', 'status' => 'integrated', 'notes' => 'Clonación con consentimiento; marca de agua PerTh. Sin catalán.'],
    'openvoice-v2' => ['task' => 'voice', 'label' => 'OpenVoice V2 (conversor de timbre)', 'repo' => 'myshell-ai/OpenVoiceV2', 'revision' => 'f36e7edfe168', 'weights' => 'MIT', 'runtime' => 'CPU/GPU', 'status' => 'candidate', 'notes' => 'Vía para clonar voz en catalán sobre Piper.'],
    'cosyvoice' => ['task' => 'voice', 'label' => 'Fun-CosyVoice 3 0.5B', 'repo' => 'FunAudioLLM/Fun-CosyVoice3-0.5B-2512', 'revision' => '29e01c4e8d00', 'weights' => 'Apache-2.0', 'runtime' => 'GPU', 'status' => 'candidate', 'notes' => 'Clonación multilingüe (es/en); sin catalán.'],
    'faster-whisper' => ['task' => 'speech_to_text', 'label' => 'Whisper small (faster-whisper)', 'repo' => 'Systran/faster-whisper-small', 'revision' => '536b0662742c', 'weights' => 'MIT', 'runtime' => 'Servicio CPU propio (eveliax-speech)', 'status' => 'integrated', 'notes' => 'Transcripción y subtítulos con marcas de tiempo.'],
    'whisper-turbo' => ['task' => 'speech_to_text', 'label' => 'Whisper large-v3-turbo', 'repo' => 'openai/whisper-large-v3-turbo', 'revision' => '41f01f3fe87f', 'weights' => 'MIT', 'runtime' => 'GPU', 'status' => 'candidate', 'notes' => 'Mayor precisión para catalán en GPU.'],
    // ---- Sound and music
    'moss-sfx' => ['task' => 'sound', 'label' => 'MOSS-SoundEffect v2.0', 'repo' => 'OpenMOSS-Team/MOSS-SoundEffect-v2.0', 'revision' => '517659da401f', 'weights' => 'Apache-2.0', 'runtime' => 'RunPod (gpu-workers/audio, sfx)', 'status' => 'integrated', 'notes' => 'Ambientes y efectos 48 kHz, hasta 30 s.'],
    'ace-step' => ['task' => 'music', 'label' => 'ACE-Step v1 3.5B', 'repo' => 'ACE-Step/ACE-Step-v1-3.5B', 'revision' => '82cd0d7b6322', 'weights' => 'Apache-2.0', 'runtime' => 'RunPod (gpu-workers/audio, music)', 'status' => 'integrated', 'notes' => 'Música con o sin letra, hasta 240 s.'],
    // ---- Language and vision
    'qwen3-embedding-0.6b' => ['task' => 'embedding', 'label' => 'Qwen3-Embedding 0.6B', 'repo' => 'Qwen/Qwen3-Embedding-0.6B', 'revision' => '97b0c614be4d', 'weights' => 'Apache-2.0', 'runtime' => 'Ollama CPU propio', 'status' => 'integrated', 'notes' => 'Embeddings por defecto del conocimiento (1024 dimensiones). src/Embeddings.php'],
    'qwen3-embedding-4b' => ['task' => 'embedding', 'label' => 'Qwen3-Embedding 4B', 'repo' => 'Qwen/Qwen3-Embedding-4B', 'revision' => '5cf2132abc99', 'weights' => 'Apache-2.0', 'runtime' => 'Ollama CPU propio', 'status' => 'integrated', 'notes' => 'Más calidad y más lento; cambiarlo exige reindexar (embedding_model).'],
    'qwen35-9b' => ['task' => 'language', 'label' => 'Qwen3.5 9B', 'repo' => 'Qwen/Qwen3.5-9B', 'revision' => 'c20223623576', 'weights' => 'Apache-2.0', 'runtime' => 'Ollama CPU propio', 'status' => 'integrated', 'notes' => 'Modelo de lenguaje principal y base de modelos personalizados.'],
    'qwen35-4b' => ['task' => 'language', 'label' => 'Qwen3.5 4B', 'repo' => 'Qwen/Qwen3.5-4B', 'revision' => '851bf6e806ef', 'weights' => 'Apache-2.0', 'runtime' => 'Ollama CPU propio', 'status' => 'integrated', 'notes' => 'Alternativa ligera.'],
    'qwen35-2b' => ['task'=>'language','label'=>'Qwen3.5 2B','repo'=>'Qwen/Qwen3.5-2B','revision'=>null,'weights'=>'Apache-2.0','runtime'=>'Ollama CPU propio','status'=>'integrated','notes'=>'Alternativa ligera local; requiere descarga y aceptación real antes de usar.'],
    'qwen35-08b' => ['task'=>'language','label'=>'Qwen3.5 0.8B','repo'=>'Qwen/Qwen3.5-0.8B','revision'=>null,'weights'=>'Apache-2.0','runtime'=>'Ollama CPU propio','status'=>'integrated','notes'=>'Último recurso local de baja capacidad; validación de salida obligatoria.'],
    'qwen25-vl-7b' => ['task' => 'vision', 'label' => 'Qwen2.5-VL 7B', 'repo' => 'Qwen/Qwen2.5-VL-7B-Instruct', 'revision' => 'cc594898137f', 'weights' => 'Apache-2.0', 'runtime' => 'Ollama / GPU', 'status' => 'candidate', 'notes' => 'Lectura de imágenes y PDF escaneados para expertos.'],
];

/** Only commercially eligible routes are exposed. Pending legal reviews and rejected weights are not monitored or offered. */
function model_registry(): array {
    return MODEL_REGISTRY;
}

/** Live, read-only health of the runtimes behind the registry. Never queues work or spends. */
/** Configuration, connection and inference are separate acceptance stages. */
function model_gpu_readiness(array $rows, bool $freeOnly, bool $hasKey, bool $accountReady, bool $stopped): array {
    $registered=count($rows);
    if (!$registered) return ['ok'=>false,'state'=>'not_configured','detail'=>'Sin endpoint registrado'];
    $enabled=array_values(array_filter($rows,static fn($r)=>!empty($r['enabled'])));
    $n=count($enabled);
    $priced=count(array_filter($enabled,static fn($r)=>isset($r['price_micros_per_second'])&&(int)$r['price_micros_per_second']>0));
    $prefix=$registered.' registrado(s), '.$n.' habilitado(s), '.$priced.' habilitado(s) con precio';
    $why=[];
    if (!$n) $why[]='deshabilitados';
    if (!$hasKey) $why[]='falta credencial RunPod';
    if ($priced<$n) $why[]='falta precio';
    if ($freeOnly) $why[]='modo gratuito';
    if ($stopped) $why[]='parada de emergencia';
    if (!$accountReady) $why[]='saldo/techo sin verificar o agotado';
    return ['ok'=>!$why,'state'=>$why?'protected':'configured','detail'=>$prefix.($why?' · '.implode('; ',$why):' · requiere tarifa verificada, autorización por cliente e inferencia real')];
}
function model_health_label(array $row): string {
    return ['ready'=>'ACTIVO','configured'=>'POR VALIDAR','partial'=>'VALIDACIÓN PARCIAL','not_configured'=>'SIN CONFIGURAR','protected'=>'BLOQUEADO','error'=>'ERROR','verified'=>'VERIFICADO','optional'=>'OPCIONAL'][$row['state']??'']??(!empty($row['ok'])?'OK':'FALLA');
}
/** Explicit, read-only provider probes. Never submits, starts or retries a job. */
function model_runpod_probe(PDO $db,array $config,?callable $http=null):array {
    $key=service_key($db,$config,'runpod');
    $rows=$db->query("SELECT label,capability,endpoint_ref,enabled FROM ai_models WHERE provider='runpod' AND kind='gpu' ORDER BY capability,id")->fetchAll(PDO::FETCH_ASSOC);
    $out=[];
    foreach($rows as $r){
        $status=0;$workers=[];
        if($key!==''){
            try{$res=(new RunPod($key,$http))->health((string)$r['endpoint_ref']);$status=(int)$res['status'];$workers=is_array($res['body']['workers']??null)?$res['body']['workers']:[];}catch(Throwable $e){}
        }
        $counts=[];foreach(['ready','running','initializing','idle','unhealthy','throttled'] as $k)$counts[$k]=max(0,(int)($workers[$k]??0));
        $out[]=['label'=>(string)$r['label'],'capability'=>(string)$r['capability'],'enabled'=>(bool)$r['enabled'],'http'=>$status,'workers'=>$counts,
            'detail'=>$key===''?'Falta credencial':match($status){200=>'API responde; no acredita inferencia',401,403=>'Credencial o permisos rechazados',404=>'Endpoint no encontrado',0=>'Sin respuesta o identificador inválido',default=>'HTTP '.$status}];
    }
    return $out;
}
/** Persist the latest measured result. Age is historical information, not a health failure.
 * Runtime connectivity and safety gates are checked independently; profile-specific
 * evidence is filtered before calling this function. */
function model_evidence_state(array $evaluations,string $metric='technical_inference_v1'):string {
    $rows=array_values(array_filter($evaluations,static fn($e)=>$e['metric']===$metric));
    if(!$rows)return 'pending';
    usort($rows,static fn($a,$b)=>(int)$b['id']<=>(int)$a['id']);
    $at=strtotime((string)$rows[0]['created_at'].' UTC');
    if($at===false||$at>time()+60)return 'pending';
    if(empty($rows[0]['passed']))return 'failed';
    return 'passed';
}
function model_evidence_summary(array $keys,array $evals,string $metric='technical_inference_v1'):array {
    $states=[];$labels=[];
    foreach($keys as $key=>$label){
        $rows=array_values(array_filter($evals[$key]??[],static fn($e)=>$e['metric']===$metric));
        usort($rows,static fn($a,$b)=>(int)$b['id']<=>(int)$a['id']);
        $state=model_evidence_state($rows,$metric);$states[]=$state;
        $date=$state!=='pending'?' ('.substr((string)$rows[0]['created_at'],0,10).' UTC)':'';
        $labels[]=$label.': '.match($state){'passed'=>'verificado','failed'=>'prueba fallida',default=>'pendiente'}.$date;
    }
    $passed=count(array_filter($states,static fn($s)=>$s==='passed'));
    return ['state'=>$passed===count($states)&&$passed>0?'verified':($passed>0?'partial':(in_array('failed',$states,true)?'error':'configured')),'detail'=>implode(' · ',$labels)];
}
/** Only installed catalogue models need evidence. Optional downloads never make
 * an already verified service look unverified; embeddings alone are not chat. */
function model_ollama_evidence_summary(array $models,array $evaluations):array {
    $installed=[];$missing=[];$hasChat=false;
    foreach(OLLAMA_MODEL_KEYS as $tag=>$key){
        if(in_array($tag,$models,true)){
            $installed[$key]=$tag;
            if(!str_starts_with($tag,'qwen3-embedding:'))$hasChat=true;
        }else $missing[]=$tag;
    }
    $ev=model_evidence_summary($installed,$evaluations);
    if(!$hasChat&&in_array($ev['state'],['verified','partial'],true))$ev['state']='configured';
    $ev['detail']=($ev['detail']?:'Sin modelos del catálogo instalados').(!$hasChat?' · Sin modelo de texto del catálogo instalado':'').($missing?' · No descargados (alternativas del catálogo): '.implode(', ',$missing):'');
    $ev['installed_tags']=array_values($installed);
    return $ev;
}
/** Piper/Whisper round-trip evidence belongs to the actual voice, not the last language tested. */
function model_speech_voice_evidence(array $evaluations,string $voice,?string $profile=null):array {
    $lang=SPEECH_VOICES[$voice][0]??null;
    if($lang===null)return [];
    return array_values(array_filter($evaluations['piper']??[],static function($e)use($voice,$lang,$profile){
        if(($e['metric']??'')!=='roundtrip_wer_v4')return false;
        // A changed synthesis profile requires fresh evidence for that exact voice.
        $detail=json_decode((string)($e['detail']??''),true);
        $samples=$detail['samples']??[];
        if($profile!==null&&(!$samples||array_filter($samples,static fn($s)=>($s['voice']??null)!==$voice||($s['synthesis_profile']??null)!==$profile)))return false;
        if(($e['task']??'')==='voice:'.$lang.':'.$voice)return true;
        if(($e['task']??'')!=='voice:'.$lang)return false;
        return $samples&&count(array_filter($samples,static fn($s)=>($s['voice']??null)===$voice))===count($samples);
    }));
}
function model_speech_summary(array $evaluations,array $profiles=[]):array {
    $keys=[];$per=[];
    foreach(SPEECH_VOICES as $id=>$v){$keys[$id]=$v[1].' ('.$v[0].')';$per[$id]=model_speech_voice_evidence($evaluations,$id,$profiles[$id]??null);}
    return model_evidence_summary($keys,$per,'roundtrip_wer_v4');
}

/** Configuration and billing are independent from a successful inference. Use
 * the actual first-priority endpoint, as the job admission path does. */
function model_gpu_primary_readiness(array $rows,bool $free,bool $key,array $account,bool $stopped,?array $profile):array {
    $enabled=array_values(array_filter($rows,static fn($r)=>!empty($r['enabled'])));
    $primary=$enabled[0]??null;
    $why=[];
    if(!$rows)$why[]='Registrar endpoint';
    elseif(!$primary)$why[]='Habilitar endpoint principal';
    if(!$key)$why[]='Configurar credencial RunPod';
    if($free)$why[]='Desactivar modo exclusivamente gratuito solo si se autoriza GPU de pago';
    if($stopped)$why[]='Parada de emergencia activa';
    if(($account['cap']??null)===null)$why[]='Configurar techo de cuenta';
    elseif(empty($account['verified']))$why[]='Verificar saldo y recarga automática desactivada';
    elseif(($account['remaining']??0)<=0)$why[]='Techo mensual agotado';
    elseif(($account['balance_after_verification']??0)<=0)$why[]='Saldo disponible agotado';
    if($primary){
        if(!preg_match('/^[a-z0-9]{6,40}$/D',(string)($primary['endpoint_ref']??'')))$why[]='Identificador de endpoint inválido';
        if($profile===null)$why[]='Guardar tarifa verificada vigente del endpoint principal';
        else{
            try{spend_profile_validate($profile);if($profile['currency']!=='USD'||$profile['unit']!=='second'||$profile['micros_per_munit']<1)throw new RuntimeException('Tarifa incompatible');}
            catch(Throwable){$why[]='Corregir perfil de tarifa GPU';}
            if((int)($primary['price_micros_per_second']??0)<=0)$why[]='Sincronizar precio del catálogo con tarifa verificada';
        }
    }
    return ['ok'=>!$why,'state'=>!$rows?'not_configured':($why?'protected':'configured'),'detail'=>$why?implode(' · ',$why):'Endpoint principal y requisitos económicos configurados; conexión e inferencia real pendientes de comprobación','blockers'=>$why];
}
function model_runtime_health(PDO $db, array $config, ?callable $get = null): array {
    $get ??= static function (string $url, array $headers = []): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => false]);
        $body = curl_exec($ch); $status = $body === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        return [$status, is_string($body) ? $body : ''];
    };
    $out = [];
    $evaluations=model_latest_evaluations($db);
    $speechProfiles=[];
    try { $svc = speech_service($config); } catch (RuntimeException $e) { $svc = null; $out['speech'] = ['ok' => false, 'state'=>'error','detail' => $e->getMessage()]; }
    if ($svc) {
        [$st, $body] = $get($svc['url'].'/health',['Authorization: Bearer '.$svc['token']]);
        $out['speech'] = ['ok' => $st === 200, 'state'=>$st===200?'configured':'error','detail' => $st === 200 ? 'Voces y Whisper instalados' : 'HTTP '.$st];
        if($st===200){
            $metadata=json_decode($body,true);
            foreach(SPEECH_VOICES as $id=>$v){
                $profile=speech_profile_id($metadata['voices'][$id]['synthesis_profile']??null);
                if($profile!==null)$speechProfiles[$id]=$profile;
            }
        }
    }
    elseif (!isset($out['speech'])) $out['speech'] = ['ok' => false, 'state'=>'not_configured', 'detail' => 'Falta STUDIO_SPEECH_URL o STUDIO_SPEECH_TOKEN'];
    require_once __DIR__.'/CatalanVoiceAccess.php';
    $zip = catalan_voice_service();
    if ($zip) {
        [$st, $body] = $get($zip['url'].'/health', ['Authorization: Bearer '.$zip['token']]);
        $out['zipvoice'] = ['ok' => $st === 200, 'state'=>$st===200?'configured':'error','detail' => $st === 200 ? 'Pesos disponibles; inferencia real pendiente de verificar' : 'HTTP '.$st];
    } else $out['zipvoice'] = ['ok' => false, 'state'=>'not_configured', 'detail' => 'Falta STUDIO_ZIPVOICE_URL o STUDIO_ZIPVOICE_TOKEN'];
    if(!empty($out['speech']['ok'])){
        $ev=model_speech_summary($evaluations,$speechProfiles);
        $out['speech']['state']=$ev['state'];$out['speech']['detail'].=' · '.$ev['detail'].' (síntesis + Whisper, por voz)';
        $out['speech']['voice_evidence']=[];
        foreach(SPEECH_VOICES as $id=>$v){
            $rows=model_speech_voice_evidence($evaluations,$id,$speechProfiles[$id]??null);
            usort($rows,static fn($a,$b)=>(int)$b['id']<=>(int)$a['id']);
            $state=model_evidence_state($rows,'roundtrip_wer_v4');
            if(!$rows&&isset($speechProfiles[$id])&&model_speech_voice_evidence($evaluations,$id))$state='profile_changed';
            $out['speech']['voice_evidence'][$id]=['label'=>$v[1].' ('.$v[0].')','state'=>$state,'wer'=>isset($rows[0]['value'])?(float)$rows[0]['value']:null,'evaluated_at'=>$rows[0]['created_at']??null,'synthesis_profile'=>$speechProfiles[$id]??null];
        }
    }
    if(!empty($out['zipvoice']['ok'])){
        $zipEvidence=$evaluations['zipvoice-ca']??[];
        if(isset($speechProfiles['ca-ona'])){
            $zipEvidence=array_values(array_filter($zipEvidence,static function($row)use($speechProfiles){
                $detail=json_decode((string)($row['detail']??''),true);
                // Current failures are still visible. Successful evidence must
                // have been generated using the active synthetic reference profile.
                return isset($detail['stage'])||($detail['reference_profile']??null)===$speechProfiles['ca-ona'];
            }));
        }
        $ev=model_evidence_summary(['zipvoice-ca'=>'ZipVoice-CA'],['zipvoice-ca'=>$zipEvidence],'synthetic_reference_wer_v2');
        $out['zipvoice']['state']=$ev['state'];$out['zipvoice']['detail']=$ev['detail'].' · inteligibilidad con referencia sintética; no verifica parecido';
        $latest=array_values(array_filter($zipEvidence,static fn($e)=>$e['metric']==='synthetic_reference_wer_v2'));
        usort($latest,static fn($a,$b)=>(int)$b['id']<=>(int)$a['id']);
        $last=json_decode((string)($latest[0]['detail']??''),true);
        if($ev['state']==='error'&&is_array($last)&&in_array($last['stage']??null,['reference','clone','transcription'],true)){
            $reason=$last['reason']??'';
            if($reason==='HTTP 503 · busy'){
                $out['zipvoice']['state']='configured';
                $out['zipvoice']['detail']='ZipVoice-CA: servicio ocupado en la última prueba · etapa '.$last['stage'].' · sin nuevo WER acreditado';
            }elseif(speech_safe_recorded_failure($reason))$out['zipvoice']['detail'].=' · etapa '.$last['stage'].' · '.$reason;
        }elseif(isset($latest[0]['value']))$out['zipvoice']['detail'].=' · WER '.round((float)$latest[0]['value']*100,1).' %';
    }
    $ollama = rtrim((string)($config['ollama_url'] ?? ''), '/');
    if ($ollama !== '') {
        $headers=[];if(!empty($config['ollama_gateway_token']))$headers[]='Authorization: Bearer '.$config['ollama_gateway_token'];
        [$st, $body] = $get($ollama.'/api/tags',$headers);
        $models = $st === 200 ? array_column((array)(json_decode($body, true)['models'] ?? []), 'name') : [];
        $out['ollama'] = ['ok' => $st === 200 && $models, 'state'=>$st===200&&$models?'configured':'error','detail' => $st === 200 ? ($models ? implode(', ', $models) : 'sin modelos descargados') : 'HTTP '.$st];
        if(!empty($out['ollama']['ok'])){
            require_once __DIR__.'/ComputeSafety.php';
            if(!studio_free_model_allowed(['provider'=>'ollama','cost_class'=>'self_hosted'],$config)){
                $out['ollama']['state']='protected';$out['ollama']['ok']=false;$out['ollama']['detail']='Ollama accesible, pero falta autorización de infraestructura propia (STUDIO_OLLAMA_CONFIRMED=1 en Coolify).';
            }else{
                $ev=model_ollama_evidence_summary($models,$evaluations);
                $out['ollama']=array_replace($out['ollama'],$ev);
                if(!empty($config['ollama_require_acceptance'])){
                    $latest=ollama_latest_evidence($db);
                    $held=[];foreach($ev['installed_tags'] as $tag)if(!str_starts_with($tag,'qwen3-embedding:')&&!ollama_model_allowed($tag,$latest,true))$held[]=$tag;
                    if($held)$out['ollama']['detail'].=' · Excluidos de generación de texto hasta superar la prueba: '.implode(', ',$held);
                }
            }
        }
    } else $out['ollama'] = ['ok' => false, 'state'=>'not_configured','detail' => 'No configurado'];
    if (function_exists('image_engine_blocker')) foreach (['cloudflare', 'worker'] as $e) {
        try { $why = image_engine_blocker($db, $config, $e); } catch (Throwable $t) { $why = $t->getMessage(); }
        $test=image_engine_state($db,$e)['last_test']??null;
        $detail=$why??'Configurado y autorizado';
        $state=$why===null?'configured':'protected';
        if(is_array($test)){
            $detail.=' · última prueba: '.(!empty($test['ok'])?'superada':'fallida').' ('.substr((string)($test['at']??''),0,10).')';
            $keys=array_values(array_filter((array)($test['model_keys']??[]),static fn($k)=>is_string($k)&&isset(MODEL_REGISTRY[$k])));
            if($keys)$detail.=' · '.implode(', ',array_map(static fn($k)=>MODEL_REGISTRY[$k]['label'],$keys));
            $at=strtotime((string)($test['at']??''));
            if($why===null){
                if(empty($test['ok']))$state='error';
                elseif($keys&&$at!==false&&$at<=time())$state='verified';
            }
            if($state==='verified')$detail.=' · última evidencia técnica conservada; no certifica calidad artística ni los demás modelos';
        }else $detail.=' · sin prueba registrada';
        if($why===null&&$e==='cloudflare'){
            $ev=model_evidence_summary(['flux2-klein-4b'=>'FLUX.2 Klein','flux1-schnell'=>'FLUX.1 Schnell'],$evaluations);
            // Older failures were only recorded at engine level; apply them to that model alone.
            $detail='Configurado y autorizado · '.$ev['detail'];
            if(is_array($test)&&empty($test['ok']))$detail.=' · última petición fallida: '.implode(', ',(array)($test['model_keys']??[]));
            $state=$ev['state'];
        }
        $out['image:'.$e] = ['ok' => $why === null, 'state'=>$state, 'detail'=>$detail];
    }
    $guard=new SpendGuard($db);
    $usage=$guard->accountUsage('runpod','USD');
    $free=studio_free_only($config);$stopped=$guard->stopped('runpod');
    $hasKey=false;try{$hasKey=service_key($db,$config,'runpod')!=='';}catch(Throwable $e){}
    foreach (['tts','sfx','music','video','video_av','lip_sync','speech_video','image','voice_finetune'] as $cap) {
        $rows=gpu_endpoints($db,$cap,false);
        $enabled=array_values(array_filter($rows,static fn($r)=>!empty($r['enabled'])));
        $primary=$enabled[0]??null;$profile=null;
        if($primary)try{$profile=$guard->profile('runpod',(string)$primary['model'],$cap)['profile'];}catch(Throwable){}
        $out['runpod:'.$cap]=model_gpu_primary_readiness($rows,$free,$hasKey,$usage,$stopped,$profile);
        if(in_array($cap,['speech_video','lip_sync'],true)){
            $missing=[];
            if(!$rows)$missing[]='Registrar endpoint GPU dedicado';
            elseif(!$primary)$missing[]='Endpoint deshabilitado';
            if($cap==='speech_video'){
                if(empty($config['avatar_speech_commercial_approved']))$missing[]='Revisar derechos comerciales';
                if(empty($config['avatar_speech_runtime_confirmed']))$missing[]='Validar inferencia del worker de actuación';
                if($primary&&(empty($config['avatar_speech_endpoint'])||!hash_equals((string)$config['avatar_speech_endpoint'],(string)$primary['endpoint_ref'])))$missing[]='Vincular endpoint de actuación en configuración';
            }elseif(getenv('STUDIO_MUSETALK_COMMERCIAL_APPROVED')!=='1')$missing[]='Revisar licencia de MuseTalk y pesos auxiliares';
            if($missing)$out['runpod:'.$cap]=['ok'=>false,'state'=>'protected','detail'=>implode(' · ',$missing).' · '.$out['runpod:'.$cap]['detail']];
        }
        if($cap==='voice_finetune'&&!empty($rows)&&empty($config['voice_finetune_runtime_confirmed']))$out['runpod:'.$cap]=['ok'=>false,'state'=>'protected','detail'=>$out['runpod:'.$cap]['detail'].' · worker de entrenamiento sin aceptación real'];
        if($cap==='image'&&$out['runpod:'.$cap]['state']==='not_configured')$out['runpod:'.$cap]=['ok'=>false,'state'=>'optional','detail'=>'Ruta adicional no instalada; no bloquea la generación de imágenes mediante FLUX'];
    }
    $readyCaps=[];$pendingCaps=[];foreach(['tts','sfx','music','video'] as $cap){if(!empty($out['runpod:'.$cap]['ok']))$readyCaps[]=$cap;else $pendingCaps[]=$cap;}
    $out['paid_generation']=['ok'=>!$free&&(bool)$readyCaps,'state'=>$free||!$readyCaps?'protected':'configured','detail'=>$free?'Bloqueada (modo gratuito)':('Preparación económica: '.count($readyCaps).'/4 rutas con configuración local y tarifa. '.($pendingCaps?'Pendientes: '.implode(', ',$pendingCaps).'. ':'').'Autorización y presupuesto por cliente se comprueban antes del envío.')];
    require_once __DIR__.'/RuntimeHealth.php';
    $worker=runtime_health_status('worker');$out['worker']=['ok'=>$worker['state']==='recent','state'=>$worker['state']==='recent'?'ready':'protected','detail'=>$worker['detail']];
    return $out;
}

/** Compare pinned revisions with the current Hugging Face revision (read-only, free API). */
function model_check_updates(PDO $db, ?callable $get = null): array {
    $get ??= static function (string $url): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
        $body = curl_exec($ch); $status = $body === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        return [$status, is_string($body) ? $body : ''];
    };
    $results = [];
    $up = $db->prepare('INSERT INTO model_checks(model_key,latest_revision,latest_license,update_available,checked_at,error) VALUES(?,?,?,?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE latest_revision=VALUES(latest_revision),latest_license=VALUES(latest_license),update_available=VALUES(update_available),checked_at=VALUES(checked_at),error=VALUES(error)');
    foreach (model_registry() as $key => $m) {
        if (!$m['repo'] || !preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~D', $m['repo']) || !preg_match('/^[0-9a-f]{12,40}$/D', (string)$m['revision'])) continue;
        [$st, $body] = $get('https://huggingface.co/api/models/'.$m['repo']);
        $d = $st === 200 ? json_decode($body, true) : null;
        if (!is_array($d) || !is_string($d['sha'] ?? null)) { $up->execute([$key, null, null, 0, 'HTTP '.$st]); $results[$key] = ['error' => 'HTTP '.$st]; continue; }
        $license = (string)($d['cardData']['license_name'] ?? $d['cardData']['license'] ?? '');
        $update = !str_starts_with($d['sha'], (string)$m['revision']);
        $up->execute([$key, substr($d['sha'], 0, 40), mb_substr($license, 0, 120), $update ? 1 : 0, null]);
        $results[$key] = ['latest' => substr($d['sha'], 0, 12), 'update' => $update, 'license' => $license];
    }
    return $results;
}

/**
 * Real evaluation of the speech stack: Piper narration in ca/es/en and Whisper round trip.
 * Metric: word recall of the reference sentence in the transcription (0–1) and synthesis time.
 */
function model_evaluate_speech(PDO $db,array $config,int $actor,?callable $http=null,?string $only=null,?string $voice=null,?callable $progress=null):array {
    $svc=speech_service($config)??throw new RuntimeException('Servicio de voz no configurado');
    $refs=speech_eval_corpus();
    if($voice!==null&&($only===null||(SPEECH_VOICES[$voice][0]??null)!==$only))throw new InvalidArgumentException('Voz no compatible con idioma');
    if($only!==null){if(!isset($refs[$only]))throw new InvalidArgumentException('Idioma no válido');$refs=[$only=>$refs[$only]];}
    $ins=$db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,?)');
    $report=[];
    foreach($refs as $lang=>$texts){
        $samples=[];$words=0;$edits=0;$rawEdits=0;$rawWords=0;$duration=0.0;$synth=0.0;
        foreach($texts as $text){
            if($progress)$progress('tts',count($samples));
            $t0=hrtime(true);$r=speech_tts($svc,$text,$lang,1.0,$http,$voice);$elapsed=(hrtime(true)-$t0)/1e9;
            if($progress)$progress('transcribe',count($samples));
            $tmp=tempnam(sys_get_temp_dir(),'eval-');if($tmp===false)throw new RuntimeException('No se pudo crear audio temporal');
            try{if(file_put_contents($tmp,$r['wav'])!==strlen($r['wav']))throw new RuntimeException('Audio temporal incompleto');$tr=speech_transcribe($svc,$tmp,$lang,$http);}finally{@unlink($tmp);}
            $heard=implode(' ',array_column($tr['segments'],'text'));$raw=speech_eval_distance($text,$heard);$d=speech_eval_distance($text,$heard,$lang);$rawEdits+=$raw['edits'];$rawWords+=$raw['words'];
            $words+=$d['words'];$edits+=$d['edits'];$duration+=$r['duration'];$synth+=$elapsed;
            $samples[]=['reference'=>$text,'heard'=>$heard,'voice'=>$r['voice'],'synthesis_profile'=>$r['synthesis_profile'],'quality_check'=>$r['quality_check']??null,'raw_edits'=>$raw['edits']]+$d;
            if($progress)$progress('transcribe',count($samples));
        }
        $wer=$edits/max(1,$words);$accuracy=max(0.0,1.0-$wer);$rtf=$duration>0?$synth/$duration:null;
        $detail=json_encode(['protocol'=>'roundtrip-v4','samples'=>$samples,'words'=>$words,'edits'=>$edits,'raw_edits'=>$rawEdits,'raw_words'=>$rawWords,'raw_wer'=>$rawEdits/max(1,$rawWords),'normalization'=>'spoken-integers-v2','audio_seconds'=>$duration],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $task='voice:'.$lang.($voice!==null?':'.$voice:'');
        $db->beginTransaction();try{
            foreach(['piper','faster-whisper'] as $model)$ins->execute([$model,$task,'roundtrip_wer_v4',round($wer,3),'ratio',$wer<=0.05?1:0,$detail,$actor]);
            if($rtf!==null)$ins->execute(['piper',$task,'synthesis_real_time_factor',round($rtf,3),'x',$rtf<1.5?1:0,$detail,$actor]);
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        $report[$lang]=['passed'=>$wer<=0.05,'wer'=>round($wer,3),'recall'=>round($accuracy,3),'rtf'=>$rtf===null?null:round($rtf,3),'heard'=>implode(' | ',array_column($samples,'heard')),'samples'=>$samples];
    }
    return $report;
}

function model_latest_evaluations(PDO $db): array {
    $rows = $db->query('SELECT e.* FROM model_evaluations e JOIN (SELECT model_key,task,metric,MAX(id) id FROM model_evaluations GROUP BY model_key,task,metric) l ON l.id=e.id ORDER BY e.model_key,e.task,e.metric')->fetchAll();
    $out = [];
    foreach ($rows as $r) $out[$r['model_key']][] = $r;
    return $out;
}

/** Technical acceptance using a synthetic Piper reference, never a customer's recording.
 * Intelligibility is measured jointly with Whisper; this is not a speaker similarity test.
 */
function model_evaluate_zipvoice(PDO $db,array $config,int $actor,?callable $http=null):array {
    require_once __DIR__.'/CatalanVoiceAccess.php';
    require_once __DIR__.'/MediaTools.php';
    $svc=speech_service($config)??throw new RuntimeException('Falta el servicio propio de Piper y Whisper');
    $zip=catalan_voice_service()??throw new RuntimeException('Falta configurar ZipVoice-CA');
    $prompt='Bon dia. Avui preparem un projecte nou amb molta il·lusió.';
    $text='En aquest vídeo veurem com funciona una pàgina web. Gràcies per escoltar-nos.';
    $ref=null;$out=null;$stage='reference';
    try{
        $ref=tempnam(sys_get_temp_dir(),'zv-ref-');$out=tempnam(sys_get_temp_dir(),'zv-out-');
        if($ref===false||$out===false)throw new RuntimeException('No se pudo crear audio temporal');
        $r=speech_tts($svc,$prompt,'ca',1.0,$http,'ca-ona');
        if($r['duration']<1||$r['duration']>25||strlen($r['wav'])>5*1024*1024)throw new RuntimeException('Referencia sintética no válida');
        if(file_put_contents($ref,$r['wav'])!==strlen($r['wav']))throw new RuntimeException('Referencia temporal incompleta');
        $stage='clone';$start=microtime(true);
        $d=speech_call($zip,'/clone',['text'=>$text,'prompt_text'=>$prompt,'file'=>new CURLFile($ref,'audio/wav','reference.wav')],false,610,$http);
        $elapsed=microtime(true)-$start;
        $wav=base64_decode((string)($d['audio_b64']??''),true);
        if(!is_string($wav)||strlen($wav)>20*1024*1024||!str_starts_with($wav,'RIFF')||substr($wav,8,4)!=='WAVE'||($d['model']??'')!=='ebellob/ZipVoice-CA')throw new RuntimeException('ZipVoice no devolvió un WAV válido del modelo esperado');
        if(file_put_contents($out,$wav)!==strlen($wav))throw new RuntimeException('Audio temporal incompleto');
        $streams=media_streams('/usr/bin/ffprobe',$out);
        $duration=$streams['duration'];
        if(!$streams['audio']||$streams['video']||$duration<0.5||$duration>120)throw new RuntimeException('Duración o formato incorrectos');
        $stage='transcription';$tr=speech_transcribe($svc,$out,'ca',$http);$heard=implode(' ',array_column($tr['segments'],'text'));
        $raw=speech_eval_distance($text,$heard);$distance=speech_eval_distance($text,$heard,'ca');$wer=$distance['edits']/max(1,$distance['words']);
        $detail=['protocol'=>'synthetic-reference-v2','reference_voice'=>'ca-ona (sintética)','reference_profile'=>$r['synthesis_profile'],'samples'=>[['reference'=>$text,'heard'=>$heard,'raw_edits'=>$raw['edits']]+$distance],'raw_wer'=>$raw['edits']/max(1,$raw['words']),'duration'=>$duration,'similarity_tested'=>false];
        $ins=$db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,?)');
        $json=json_encode($detail,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $db->beginTransaction();try{
            $ins->execute(['zipvoice-ca','voice:ca','technical_inference_v1',1,'ratio',1,$json,$actor]);
            $ins->execute(['zipvoice-ca','voice:ca','synthetic_reference_wer_v2',round($wer,3),'ratio',$wer<=0.05?1:0,$json,$actor]);
            $ins->execute(['zipvoice-ca','voice:ca','synthesis_real_time_factor',round($elapsed/$duration,3),'x',$elapsed/$duration<=1.5?1:0,$json,$actor]);
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        return ['wer'=>$wer,'rtf'=>$elapsed/$duration,'duration'=>$duration,'heard'=>$heard,'passed'=>$wer<=0.05,'similarity_tested'=>false];
    }catch(Throwable $e){
        $reason=speech_safe_failure($e);
        // A shared CPU slot rejection is not a measured WER failure. Preserve
        // earlier real evidence; the queue records and reschedules this attempt.
        if(speech_runtime_busy($e))throw new RuntimeException('ZipVoice-CA: '.$stage.' · '.$reason,0,$e);
        $detail=json_encode(['protocol'=>'synthetic-reference-v2','stage'=>$stage,'reason'=>$reason,'similarity_tested'=>false],JSON_THROW_ON_ERROR);
        if(!$db->inTransaction())try{$db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,?)')->execute(['zipvoice-ca','voice:ca','synthetic_reference_wer_v2',1,'ratio',0,$detail,$actor]);}catch(Throwable){}
        throw new RuntimeException('ZipVoice-CA: '.$stage.' · '.$reason,0,$e);
    }finally{foreach([$ref,$out] as $path)if(is_string($path)&&is_file($path))@unlink($path);}
}
