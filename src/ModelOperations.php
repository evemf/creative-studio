<?php
declare(strict_types=1);
require_once __DIR__.'/ModelRegistry.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/Voice.php';
require_once __DIR__.'/AudioGeneration.php';
require_once __DIR__.'/NeuralJobs.php';

/** Read-only operational diagnostics; never create a reservation, authorization or job.
 * Evidence is scoped to the current workspace and to the actual GPU endpoint used.
 */
const MODEL_TEST_VOICE_TEXT='Bienvenidos a Creative Studio. Esta es una prueba de voz.';
// Video acceptance measures the model itself: standard profile (5 s, 30 steps), a camera move and scene motion that
// must be visible, and no camera added in post. The old draft cup shot (73 frames, 16 steps, "slow push-in") could
// only prove connectivity (job #7). Technical and commercial results are reported separately.
const MODEL_TEST_VIDEO_PRESET='standard';
const MODEL_TEST_VIDEO_DIRECTION=['camera'=>'push_in','intensity'=>'medium','motion'=>'natural','duration'=>5,'camera_assist'=>false];
const MODEL_TEST_VIDEO_PROMPT='A barista pours steamed milk into a cup on a wooden café counter, the milk stream ripples and swirls into latte art, steam rises and drifts, a customer walks past the window behind, morning sunlight, shallow depth of field';
function model_operations_specs(): array {
    return [
        'tts'=>['label'=>'Locución neuronal','table'=>'voice_jobs','payer'=>'platform','url'=>'voice.php?mode=gpu','units'=>gpu_execution_timeout('kokoro',MODEL_TEST_VOICE_TEXT)],
        'sfx'=>['label'=>'Efectos y ambientes','table'=>'audio_jobs','payer'=>'client','url'=>'sound.php','units'=>audio_execution_timeout('sfx',3)],
        'music'=>['label'=>'Música original','table'=>'audio_jobs','payer'=>'client','url'=>'music.php','units'=>audio_execution_timeout('music',5)],
        'video'=>['label'=>'Vídeo neuronal','table'=>'neural_jobs','payer'=>'client','url'=>'video-director.php','units'=>neural_direction_timeout(MODEL_TEST_VIDEO_DIRECTION,MODEL_TEST_VIDEO_PRESET)],
        'video_av'=>['label'=>'Vídeo con sonido neuronal','table'=>'neural_jobs','payer'=>'client','url'=>'generate.php','units'=>NEURAL_KANDINSKY_TIMEOUT],
        'speech_video'=>['label'=>'Actor digital con voz','table'=>'neural_jobs','payer'=>'client','url'=>'digital-double.php','units'=>AVATAR_SPEECH_TIMEOUT],
        'lip_sync'=>['label'=>'Avatar con locución','table'=>'neural_jobs','payer'=>'client','url'=>'avatar.php','units'=>AVATAR_LIP_TIMEOUT],
        'voice_finetune'=>['label'=>'Entrenamiento de voz','table'=>null,'payer'=>'platform','url'=>'catalan-voice.php','units'=>null],
    ];
}
function model_operations_evidence(PDO $db,int $tenant,int $endpoint,string $cap):array {
    $spec=model_operations_specs()[$cap]??throw new InvalidArgumentException('Capacidad desconocida');
    if($spec['table']===null)return ['latest'=>null,'output'=>null];
    $table=$spec['table']; // fixed allowlist
    $filter=$table==='audio_jobs'?' AND j.engine=?':'';
    $params=[$tenant,$endpoint];if($filter!=='')$params[]=$cap;
    if($table==='neural_jobs'&&$cap==='speech_video'){$filter=' AND j.workflow=?';$params[]=AVATAR_SPEECH_ENGINE;}
    $extra=$table==='neural_jobs'?',j.quality_status,j.quality_note':'';
    $q=$db->prepare("SELECT j.id,j.status,j.updated_at,j.error,j.cost_micros$extra FROM $table j WHERE j.tenant_id=? AND j.model_id=?$filter ORDER BY j.id DESC LIMIT 1");
    $q->execute($params);$latest=$q->fetch(PDO::FETCH_ASSOC)?:null;
    // Acceptance jobs may not have a model_id until the worker claims them.
    $pending=$db->prepare("SELECT j.id,j.status,j.updated_at,j.error,j.cost_micros$extra FROM model_acceptance_runs a JOIN $table j ON j.id=a.job_id AND j.tenant_id=a.tenant_id WHERE a.tenant_id=? AND a.model_id=? AND a.capability=? AND a.job_table=? ORDER BY j.id DESC LIMIT 1");
    $pending->execute([$tenant,$endpoint,$cap,$table]);$attempt=$pending->fetch(PDO::FETCH_ASSOC);
    if($attempt&&(!$latest||(int)$attempt['id']>(int)$latest['id']))$latest=$attempt;
    if($table==='voice_jobs'){
        $q=$db->prepare("SELECT j.id,j.output_file filename,j.output_bytes bytes,j.updated_at,j.cost_micros,j.engine,j.library_resource_id FROM voice_jobs j WHERE j.tenant_id=? AND j.model_id=? AND j.status='done' AND j.remote_id IS NOT NULL AND j.spend_operation_id IS NOT NULL ORDER BY j.id DESC LIMIT 20");
    }else{
        $q=$db->prepare("SELECT j.id,r.id resource_id,r.filename,r.bytes,j.updated_at,j.cost_micros,r.mime FROM $table j JOIN brand_resources r ON r.id=j.result_resource_id AND r.tenant_id=j.tenant_id AND r.brand_id=j.brand_id WHERE j.tenant_id=? AND j.model_id=?$filter AND j.status='done' AND j.remote_id IS NOT NULL AND j.spend_operation_id IS NOT NULL ORDER BY j.id DESC LIMIT 20");
    }
    $q->execute($params);
    $output=null;
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        if(!preg_match('/^[a-f0-9]{48}$/D',(string)$r['filename']))continue;
        $path=($table==='voice_jobs'?voice_root().'/generated':asset_root()).'/'.$r['filename'];
        if(!is_file($path)||filesize($path)!==(int)$r['bytes']||(int)$r['bytes']<=0)continue;
        $inLibrary=$table!=='voice_jobs';
        if(!$inLibrary&&!empty($r['library_resource_id'])){
            $l=$db->prepare('SELECT r.filename,r.bytes FROM brand_resources r JOIN voice_jobs v ON v.library_resource_id=r.id AND v.tenant_id=r.tenant_id AND v.brand_id=r.brand_id WHERE v.id=? AND v.tenant_id=?');$l->execute([$r['id'],$tenant]);$lib=$l->fetch(PDO::FETCH_ASSOC);
            $inLibrary=$lib&&preg_match('/^[a-f0-9]{48}$/D',(string)$lib['filename'])&&is_file(asset_root().'/'.$lib['filename'])&&filesize(asset_root().'/'.$lib['filename'])===(int)$lib['bytes'];
        }
        $output=['job'=>(int)$r['id'],'at'=>$r['updated_at'],'cost'=>$r['cost_micros'],'url'=>$table==='voice_jobs'?'voice.php?output='.(int)$r['id']:'resources.php?file='.(int)$r['resource_id'],'library'=>$inLibrary];
        break;
    }
    return ['latest'=>$latest,'output'=>$output];
}
function model_operations_grant(PDO $db,int $tenant,string $payer,string $model,string $operation,?array $quote):bool {
    if($quote===null)return false;
    $q=$db->prepare("SELECT * FROM spend_grants WHERE status='approved' AND expires_at>UTC_TIMESTAMP() AND payer=? AND provider=? AND (tenant_id=? OR (tenant_id=0 AND payer='platform')) AND model IN ('*',?) AND operation IN ('*',?) ORDER BY tenant_id DESC, model='*', operation='*', id");
    $q->execute([$payer,(string)$quote['provider'],$tenant,$model,$operation]);
    // Match SpendGuard's first grant with remaining funds, rather than promising a different grant.
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $g){
        $left=(int)$g['max_total_micros']-(int)$g['spent_micros']-(int)$g['reserved_micros'];
        if($left<=0)continue;
        $max=(int)$quote['max_total'];
        return $g['currency']===$quote['currency']&&$max<=(int)$g['max_per_request_micros']&&$max<=$left;
    }
    return false;
}
function model_operations(PDO $db,array $cfg,int $tenant,array $health):array {
    $guard=new SpendGuard($db);$account=$guard->accountUsage('runpod','USD');
    $policy=(new CostEngine($db))->policy($tenant);
    $q=$db->prepare('SELECT tenant_id,limit_micros,reserved_micros,spent_micros FROM budgets WHERE tenant_id IN (0,?) AND period=?');
    $q->execute([$tenant,gmdate('Y-m')]);$budgets=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$budgets[(int)$r['tenant_id']]=max(0,(int)$r['limit_micros']-(int)$r['reserved_micros']-(int)$r['spent_micros']);
    $out=[];
    foreach(model_operations_specs() as $cap=>$spec){
        $rows=gpu_endpoints($db,$cap);$ep=$rows[0]??null;
        $quote=null;$tariff=false;$grant=false;$budget=false;$evidence=['latest'=>null,'output'=>null];
        if($ep){
            try{
                $guard->profile('runpod',(string)$ep['model'],$cap);$tariff=true;
                if($spec['units']!==null)$quote=$guard->quote('runpod',(string)$ep['model'],$cap,$spec['units']);
            }catch(RuntimeException $e){}
            if($quote!==null){
                $grant=model_operations_grant($db,$tenant,$spec['payer'],(string)$ep['model'],$cap,$quote);
                $max=(int)$quote['max_total'];
                $budget=$quote['currency']===(string)studio_setting('billing_currency','USD')&&$policy['paid_policy']!=='block'&&($budgets[0]??0)>=$max&&($budgets[$tenant]??0)>=$max;
            }
            $evidence=model_operations_evidence($db,$tenant,(int)$ep['id'],$cap);
        }
        $runtime=$health['runpod:'.$cap]??['state'=>'not_configured','detail'=>'Sin configurar'];
        $accountRoom=$quote!==null&&$quote['currency']==='USD'&&$account['verified']&&$account['autoreload_confirmed']&&!$guard->stopped('runpod')&&!studio_free_only($cfg)&&($account['remaining']??0)>=(int)$quote['max_total']&&($account['balance_after_verification']??0)>=(int)$quote['max_total'];
        $blockers=[];if(studio_free_only($cfg))$blockers[]='Modo exclusivamente gratuito activo';if($guard->stopped('runpod'))$blockers[]='Parada de emergencia activa';if(!$account['verified'])$blockers[]='Saldo sin verificar';if(!$account['autoreload_confirmed'])$blockers[]='Recarga automática desactivada sin confirmación vigente';if(!$ep)$blockers[]='Endpoint no registrado';elseif(!$tariff)$blockers[]='Tarifa sin verificar';if($quote!==null){if(!$accountRoom&&!$blockers)$blockers[]='Saldo o límite de cuenta insuficiente';if(!$grant)$blockers[]='Falta autorización del pagador: '.$spec['payer'];if(!$budget)$blockers[]='Presupuesto o política del espacio insuficiente';}if(empty($runtime['ok']))$blockers[]='Conexión al servicio sin confirmar';
        $out[$cap]=['blockers'=>$blockers,'account_room'=>$accountRoom,'spec'=>$spec,'endpoint'=>$ep?['id'=>(int)$ep['id'],'label'=>$ep['label']]:null,'runtime'=>$runtime,'tariff'=>$tariff,'quote'=>$quote,'grant'=>$grant,'budget'=>$budget,'policy'=>$policy['paid_policy'],'account'=>$account,'evidence'=>$evidence];
    }
    return $out;
}
