<?php
declare(strict_types=1);
/** Connect the agent runtime to the existing multimedia queues. No separate GPU client or billing path. */
function agent_media_brand(array $ctx): int {
    $brand=(int)($ctx['brand']??0);
    $s=$ctx['db']->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');
    $s->execute([$brand,$ctx['tenant']]);
    if(!$s->fetchColumn())throw new InvalidArgumentException('Marca no disponible en este encargo');
    return $brand;
}
function agent_media_owned_job(array $ctx,string $tool,int $id,string $table): void {
    if(!in_array($table,['image_jobs','neural_jobs','audio_jobs','podcasts','presentations'],true))throw new InvalidArgumentException('Cola no válida');
    $brand=agent_media_brand($ctx);
    $s=$ctx['db']->prepare("SELECT 1 FROM $table WHERE id=? AND tenant_id=? AND brand_id=?");
    $s->execute([$id,$ctx['tenant'],$brand]);
    if(!$s->fetchColumn())throw new InvalidArgumentException('Trabajo no disponible en este encargo');
    $s=$ctx['db']->prepare("SELECT output FROM agent_run_steps WHERE run_id=? AND tenant_id=? AND kind='tool_result' AND tool=? AND ok=1 ORDER BY n DESC");
    $s->execute([$ctx['run'],$ctx['tenant'],$tool]);
    $resultKey=match($table){'podcasts'=>'podcast_id','presentations'=>'presentation_id',default=>'job_id'};
    foreach($s->fetchAll(PDO::FETCH_COLUMN) as $raw){
        $r=json_decode((string)$raw,true);
        if((int)($r['result'][$resultKey]??0)===$id)return;
    }
    throw new InvalidArgumentException('El trabajo no fue creado por este encargo');
}
function agent_tool_create_video(array $ctx,array $in):array {
    require_once __DIR__.'/NeuralJobs.php';
    $brand=agent_media_brand($ctx);$preset=$in['preset']??'draft';
    $direction=neural_direction(array_filter(['camera'=>$in['camera']??null,'motion'=>$in['scene_motion']??null,'duration'=>$in['duration']??null],fn($v)=>$v!==null),$preset);
    if($why=neural_video_blocker($ctx['db'],$ctx['config'],$preset,'wan22_ti2v',$direction))throw new RuntimeException($why);
    $id=neural_job_enqueue($ctx['db'],$ctx['tenant'],$brand,(int)$ctx['user'],$in['prompt'],$preset,$in['reference']??null,'agent_run:'.$ctx['run'],'wan22_ti2v',$direction);
    $quote=neural_video_quote($ctx['db'],$preset,'wan22_ti2v',$direction);
    return ['result'=>['job_id'=>$id,'status'=>'queued','model'=>NEURAL_VIDEO_PROFILES[$preset]['engine']==='wan22_a14b'?'Wan 2.2 A14B':'Wan 2.2 TI2V 5B','direction'=>$direction,'max_estimated_micros'=>$quote['max_total']??null,'currency'=>$quote['currency']??null,'note'=>'En cola; no es un vídeo terminado. El worker exige autorización económica antes de enviar a la GPU.']];
}
function agent_tool_video_status(array $ctx,array $in):array {
    require_once __DIR__.'/NeuralJobs.php';
    agent_media_owned_job($ctx,'create_video',(int)$in['job_id'],'neural_jobs');
    return ['result'=>neural_job_view($ctx['db'],$ctx['tenant'],(int)$in['job_id'])??throw new InvalidArgumentException('Vídeo no disponible')];
}
function agent_tool_create_audio(array $ctx,array $in):array {
    require_once __DIR__.'/AudioGeneration.php';
    $brand=agent_media_brand($ctx);$engine=$in['engine'];
    if(studio_free_only($ctx['config']))throw new RuntimeException('GPU de pago bloqueada por la configuración');
    if($why=audio_engine_blocker($ctx['db'],$ctx['config'],$engine))throw new RuntimeException($why);
    $id=audio_job_enqueue($ctx['db'],$ctx['tenant'],$brand,(int)$ctx['user'],$engine,$in['prompt'],(float)$in['seconds'],$in['lyrics']??null,'agent_run:'.$ctx['run']);
    return ['result'=>['job_id'=>$id,'status'=>'queued','model'=>AUDIO_ENGINES[$engine]['model'],'note'=>'En cola; el audio todavía no está generado. El worker aplica los límites económicos.']];
}
function agent_tool_audio_status(array $ctx,array $in):array {
    require_once __DIR__.'/AudioGeneration.php';
    agent_media_owned_job($ctx,'create_audio',(int)$in['job_id'],'audio_jobs');
    return ['result'=>audio_job_view($ctx['db'],$ctx['tenant'],(int)$in['job_id'])??throw new InvalidArgumentException('Audio no disponible')];
}
function agent_tool_create_narration(array $ctx,array $in):array {
    require_once __DIR__.'/LocalNarration.php';
    $brand=agent_media_brand($ctx);
    if(($in['voice']??'default')==='personal'){
        // Owner's personal Catalan voice: only where she authorised it; never replaced by another voice.
        $id=local_narration_resource($ctx['db'],$ctx['tenant'],$brand,'ca',$in['text'],'personal',(float)($in['speed']??1.0),(int)$ctx['user']);
        return ['result'=>['resource'=>$id,'status'=>'done','engine'=>'ZipVoice-CA (veu personal)','language'=>'ca','note'=>'Locució amb la veu personal autoritzada per la titular; WAV i MP3 amb subtítols a la procedència.']];
    }
    if(empty($ctx['config']['allow_local_narration']))throw new RuntimeException('Locución local desactivada');
    if(!speech_service($ctx['config']))throw new RuntimeException('Piper no configurado; no se sustituye por una voz básica');
    $id=local_narration_resource($ctx['db'],$ctx['tenant'],$brand,$in['language'],$in['text'],'piper');
    return ['result'=>['resource'=>$id,'status'=>'done','engine'=>'Piper','language'=>$in['language'],'note'=>'Locución neuronal predefinida; no es una clonación personal.']];
}
function agent_tool_media_library(array $ctx,array $in):array {
    $brand=agent_media_brand($ctx);
    require_once __DIR__.'/CreativeMaterialManifest.php';
    return ['result'=>['resources'=>creative_material_manifest($ctx['db'],(int)$ctx['tenant'],$brand,min(20,(int)($in['limit']??12))),'note'=>'Metadatos, no análisis visual. Verifica los archivos y derechos antes de usarlos.'],'untrusted'=>true];
}

/** Return only stored results from the same run and brand; never claim an unfinished export is ready. */
function agent_tool_podcast_status(array $ctx,array $in):array {
    $id=(int)$in['podcast_id'];
    agent_media_owned_job($ctx,'create_podcast',$id,'podcasts');
    $s=$ctx['db']->prepare('SELECT status,resource_id,duration_seconds,error FROM podcasts WHERE id=? AND tenant_id=? AND brand_id=?');
    $s->execute([$id,$ctx['tenant'],$ctx['brand']]);$r=$s->fetch()?:throw new InvalidArgumentException('Pódcast no disponible');
    return ['result'=>['podcast_id'=>$id,'status'=>$r['status'],'resource'=>$r['status']==='done'?(int)$r['resource_id']:null,'duration_seconds'=>$r['status']==='done'?(float)$r['duration_seconds']:null,'error'=>$r['error']]];
}
function agent_tool_presentation_status(array $ctx,array $in):array {
    $id=(int)$in['presentation_id'];
    agent_media_owned_job($ctx,'create_presentation',$id,'presentations');
    $s=$ctx['db']->prepare('SELECT status,pdf_resource_id,pptx_resource_id,error FROM presentations WHERE id=? AND tenant_id=? AND brand_id=?');
    $s->execute([$id,$ctx['tenant'],$ctx['brand']]);$r=$s->fetch()?:throw new InvalidArgumentException('Presentación no disponible');
    return ['result'=>['presentation_id'=>$id,'status'=>$r['status'],'pdf'=>$r['status']==='done'?(int)$r['pdf_resource_id']:null,'pptx'=>$r['status']==='done'?(int)$r['pptx_resource_id']:null,'error'=>$r['error']]];
}

function agent_tool_brand_artwork(array $ctx,array $in):array {
    require_once __DIR__.'/BrandArtwork.php';
    return ['result'=>brand_artwork_create($ctx['db'],$ctx['tenant'],agent_media_brand($ctx),(int)$ctx['user'],$in['format'],$in['background']??'transparent')];
}
function agent_tool_create_brand_mockup(array $ctx,array $in):array {
    require_once __DIR__.'/ImageEngine.php';
    $brand=agent_media_brand($ctx);
    $format=$in['format']??'square';
    [$w,$h]=['square'=>[1024,1024],'portrait'=>[1024,1280],'story'=>[768,1360],'wide'=>[1344,768]][$format];
    $ref=(int)$in['reference'];
    image_resource_path($ctx['db'],$ctx['tenant'],$brand,$ref);
    $id=image_job_enqueue($ctx['db'],$ctx['config'],$ctx['tenant'],$brand,(int)$ctx['user'],['operation'=>'reference','prompt'=>$in['prompt'],'references'=>[$ref],'width'=>$w,'height'=>$h,'idem'=>'agent_mockup:'.$ctx['run']]);
    $view=image_job_view($ctx['db'],$ctx['tenant'],$id);
    return ['result'=>['job_id'=>$id,'status'=>$view['status']??'queued','resource'=>$view['resource']??null,'note'=>'Mockup conceptual. Verifica fidelidad y derechos antes de utilizarlo comercialmente.']];
}
function agent_tool_brand_mockup_status(array $ctx,array $in):array {
    require_once __DIR__.'/ImageEngine.php';
    agent_media_owned_job($ctx,'create_brand_mockup',(int)$in['job_id'],'image_jobs');
    $view=image_job_view($ctx['db'],$ctx['tenant'],(int)$in['job_id'])??throw new InvalidArgumentException('Mockup no disponible');
    return ['result'=>['job_id'=>$view['id'],'status'=>$view['status'],'resource'=>$view['resource'],'error'=>$view['error']]];
}

function agent_tool_select_stock_media(array $ctx,array $in):array {
    require_once __DIR__.'/StockSelection.php';
    $brand=agent_media_brand($ctx);
    $r=stock_auto_select($ctx['db'],$ctx['config'],$ctx['tenant'],$brand,(int)$ctx['user'],$in['need'],['kind'=>$in['kind']??'image','orientation'=>$in['orientation']??'square','min_edge'=>1080]);
    $c=$r['chosen'];
    return ['result'=>['resource'=>$r['resource'],'title'=>$c['title']??null,'author'=>$c['author']??null,'license'=>$c['license']['label']??null,'obligations'=>$c['license']['obligations']??[],'attribution'=>$c?stock_attribution($c):null,
        'score'=>$c['score']??null,'reason'=>$c['reason']??null,'considered'=>$r['report']['considered'],'keywords'=>$r['report']['keywords'],
        'note'=>$r['resource']?'Recurso real incorporado a la biblioteca de la marca.':'Ningún recurso con licencia apta alcanzó la calidad mínima; considera generar una imagen.'],'untrusted'=>true];
}
function agent_tool_review_image(array $ctx,array $in):array {
    require_once __DIR__.'/VisionReview.php';
    $brand=agent_media_brand($ctx);
    $path=image_resource_path($ctx['db'],$ctx['tenant'],$brand,(int)$in['resource']);
    $r=vision_review($ctx['db'],$ctx['config'],$path,$in['intent'],['min_edge'=>1080,'review_anyway'=>true,'allow_slow'=>true]);
    return ['result'=>['accept'=>$r['accept'],'score'=>$r['score'],'issues'=>$r['issues'],'summary'=>$r['summary']??'','metrics'=>$r['metrics'],'reviewer'=>$r['model']['model']??null]];
}
function agent_tool_select_stock(array $ctx,array $in):array {
 require_once __DIR__.'/AutoStock.php';
 [$w,$h]=['portrait'=>[1080,1920],'landscape'=>[1920,1080],'square'=>[1080,1080]][$in['orientation']??'portrait'];
 $picked=auto_stock_select($ctx['db'],$ctx['config'],$ctx['tenant'],agent_media_brand($ctx),(int)$ctx['user'],$in['topic'],$in['kind'],$w,$h);
 return ['result'=>$picked?['status'=>'selected']+$picked:['status'=>'not_available','resource'=>null,'note'=>'No se encontró un recurso CC0 adecuado; genera uno original o solicita revisión.'],'untrusted'=>true];
}
