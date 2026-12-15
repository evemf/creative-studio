<?php
declare(strict_types=1);
require_once __DIR__.'/ViralProjects.php';
require_once __DIR__.'/CreativeProject.php';

/** Divide long beats into distinct shots within the engine's native duration.
 * No frame repetition or fake extension. Keep exact integer duration. */
function viral_scene_shots(array $scenes,int $maxSeconds):array {
 if($maxSeconds<3||$maxSeconds>15||count($scenes)<2||count($scenes)>6)throw new InvalidArgumentException('Capacidad de escena no válida.');
 $shots=[];$time=0;
 foreach(array_values($scenes) as $i=>$scene){
  $n=$scene['seconds']??null;if(!is_int($n)||$n<2||$n>15)throw new InvalidArgumentException('Duración de escena inválida.');
  $parts=(int)ceil($n/$maxSeconds);$q=intdiv($n,$parts);$r=$n%$parts;
  for($j=0;$j<$parts;$j++){
   $seconds=$q+($j<$r?1:0);
   $shots[]=['scene'=>$i,'part'=>$j,'parts'=>$parts,'start'=>$time,'seconds'=>$seconds,'visual'=>viral_text($scene['visual']??null,300),'motion'=>viral_text($scene['motion']??null,200),'overlay'=>$j===0?viral_text($scene['overlay']??'',100,false):'','narration'=>$j===0?viral_text($scene['narration']??'',250,false):''];
   $time+=$seconds;
  }
 }
 if($time>30||count($shots)>15)throw new InvalidArgumentException('El montaje supera el límite de 30 segundos o 15 tomas.');
 return $shots;
}
function viral_make_production_plan(PDO $db,array $cfg,int $tenant,int $brand,int $project,array $input,array $p):array {
 $duration=(int)$input['duration'];$language=$input['language'];
 $request='Crea un reel de '.$duration.' segundos en '.['ca'=>'catalán','es'=>'castellano','en'=>'inglés','fr'=>'francés'][$language].'.';
 $plan=production_plan($db,$cfg,$tenant,$brand,$request,static fn($unused)=>['items'=>[['image_prompt'=>$p['image_prompt'],'video_prompt'=>$p['video_prompt'],'social_caption'=>$p['caption']]]]);
 $template=$plan['items'][0];$preset=null;$quote=null;
 if($template['motion']==='neural'){
  $r=media_generation_config($cfg,'video',$template['video_route']);$max=(int)floor((int)($r['frames']??0)/max(1,(int)($r['fps']??24)));
  if($max<3)throw new InvalidArgumentException('El motor propio necesita una duración nativa de al menos tres segundos.');
  $max=min(5,$max);
 }elseif($template['motion']==='neural_runpod'){
  $preset=neural_video_blocker($db,$cfg,'standard')===null?'standard':'draft';
  $why=neural_video_blocker($db,$cfg,$preset);if($why!==null)throw new InvalidArgumentException($why);
  $max=(int)floor(NEURAL_PRESETS[$preset]['frames']/NEURAL_PRESETS[$preset]['fps']);
  $quote=neural_video_quote($db,$preset);if(!$quote)throw new InvalidArgumentException('No hay cotización GPU verificable.');
 }else throw new InvalidArgumentException('No hay motor de vídeo neuronal autorizado. El guion sigue guardado.');
 $shots=viral_scene_shots($p['scenes'],$max);
 if(array_sum(array_column($shots,'seconds'))!==$duration)throw new InvalidArgumentException('La duración no coincide con el guion.');
 $items=[];
 foreach($shots as $i=>$shot){
  $item=$template;$item['position']=$i;$item['seconds']=$shot['seconds'];$item['label']='Toma '.($i+1).' · escena '.($shot['scene']+1);$item['subject']=$shot['visual'];
  $anchor='Original visual identity and recurring characters: '.$p['image_prompt'].'. Consistent lighting, palette, materials and costumes. No reference footage, text or watermark. ';
  $part=$shot['parts']>1?' Shot '.($shot['part']+1).' of '.$shot['parts'].' within this beat; choose a different motivated framing and advance the action, not a replay.':'';
  $item['image_prompt']=mb_substr('Scene: '.$shot['visual'].'. '.$part.' '.$anchor.' Art direction: '.$p['direction'],0,1800);
  $item['video_prompt']=mb_substr('Animate this exact original scene: '.$shot['visual'].'. Movement and camera: '.$shot['motion'].'. '.$part.' Preserve subject identity and scene continuity, stable geometry and natural motion. One coherent shot, no abrupt cuts, no subtitles or watermarks.',0,1600);
  $item['social_caption']=$p['caption'];$item['viral_project_id']=$project;$item['viral_shot']=$shot;$item['require_neural_video']=true;$item['neural_only']=true;$item['material']=['mode'=>'original'];$item['audio_declined']=true;
  unset($item['audio'],$item['audio_spec'],$item['visual_hook']);
  if($preset!==null)$item['neural_preset']=$preset;
  $items[]=$item;
 }
 $plan['items']=$items;$plan['request']=$request.' '.$p['concept'];$plan['viral_project_id']=$project;$plan['viral_snapshot']=['caption'=>$p['caption'],'concept'=>$p['concept'],'language'=>$language,'scenes'=>$p['scenes'],'shots'=>$shots];
 $plan['notes'][]=count($items).' tomas originales · '.$duration.' segundos previstos. Cada toma se genera por separado. Tras completarlas, el Radar permite abrir el montaje editable con textos y guion.';
 if($quote)$plan['notes'][]='Máximo GPU estimado para todas las tomas: '.number_format((int)$quote['max_total']*count($items)/1000000,6,'.','').' '.$quote['currency'].' (sin otros servicios). Cada trabajo sigue sujeto a su autorización, saldo y tarifa vigentes.';
 return $plan;
}
function viral_orders(PDO $db,int $tenant,int $project):array {
 $s=$db->prepare("SELECT o.id,o.status,o.created_at,COUNT(i.id) total,SUM(i.status IN ('review','approved','published')) ready,SUM(i.status IN ('blocked','failed','authorization')) blocked FROM production_orders o JOIN production_items i ON i.order_id=o.id AND i.tenant_id=o.tenant_id AND i.brand_id=o.brand_id JOIN viral_projects v ON v.id=? AND v.tenant_id=o.tenant_id AND v.brand_id=o.brand_id WHERE o.tenant_id=? AND JSON_UNQUOTE(JSON_EXTRACT(o.plan,'$.viral_project_id'))=? GROUP BY o.id,o.status,o.created_at ORDER BY o.id DESC LIMIT 20");
 $s->execute([$project,$tenant,(string)$project]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
/** Atomically open a single editable timeline for a verified production snapshot.
 * Resources and captions are copied, not third-party source media. */
function viral_open_editor(PDO $db,array $cfg,int $tenant,int $project,int $order,int $user):int {
 $db->beginTransaction();try{
  $s=$db->prepare('SELECT o.* FROM production_orders o JOIN viral_projects v ON v.id=? AND v.tenant_id=o.tenant_id AND v.brand_id=o.brand_id WHERE o.id=? AND o.tenant_id=? FOR UPDATE');$s->execute([$project,$order,$tenant]);$o=$s->fetch(PDO::FETCH_ASSOC);
  if(!$o)throw new InvalidArgumentException('Producción no disponible.');
  $p=json_decode($o['plan'],true,32,JSON_THROW_ON_ERROR);if((int)($p['viral_project_id']??0)!==$project)throw new InvalidArgumentException('Producción no disponible.');
  $s=$db->prepare('SELECT job_id FROM viral_editor_links WHERE tenant_id=? AND order_id=?');$s->execute([$tenant,$order]);if($job=(int)$s->fetchColumn()){$db->commit();return $job;}
  $snap=$p['viral_snapshot']??[];$shots=$snap['shots']??[];if(!$shots)throw new InvalidArgumentException('Este encargo no contiene una secuencia por tomas.');
  $s=$db->prepare("SELECT i.*,r.filename,r.mime,r.provenance FROM production_items i LEFT JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id WHERE i.order_id=? AND i.tenant_id=? AND i.brand_id=? ORDER BY i.position FOR UPDATE");$s->execute([$order,$tenant,$o['brand_id']]);$items=$s->fetchAll(PDO::FETCH_ASSOC);
  if(count($items)!==count($shots))throw new InvalidArgumentException('Faltan tomas de la producción.');
  $scenes=[];$ids=[];foreach($items as $i=>$row){
   $shot=$shots[$i];$spec=json_decode($row['spec'],true)?:[];$prov=json_decode($row['provenance']??'{}',true)?:[];
   if((int)$row['position']!==$i||!in_array($row['status'],['review','approved','published'],true)||$row['mime']!=='video/mp4'||(int)($spec['viral_project_id']??0)!==$project||!in_array($prov['motion']??null,['neural','neural_runpod'],true)||empty($prov['generated'])||empty($prov['video_resource']))throw new InvalidArgumentException('La toma '.($i+1).' no contiene vídeo neuronal terminado.');
   $rid=(int)$row['result_resource_id'];[$path]=production_resource_file($db,$tenant,(int)$o['brand_id'],$rid,['video/mp4']);
   if(!hash_equals((string)$row['result_sha256'],(string)hash_file('sha256',$path)))throw new InvalidArgumentException('El archivo de la toma '.($i+1).' ha cambiado.');
   $info=media_streams(production_ffprobe($cfg),$path);
   if(!$info['video']||$info['duration']+0.08<$shot['seconds'])throw new InvalidArgumentException('La toma '.($i+1).' es demasiado corta para el guion. Revisa el clip antes de montar.');
   $ids[]=$rid;$scenes[]=['asset'=>$rid,'duration'=>$shot['seconds'],'text'=>$shot['overlay'],'visual'=>$shot['visual'].' · '.$shot['motion'],'textStyle'=>'caption','textPos'=>'bottom','motion'=>'none','transition'=>'cut','clipVolume'=>0,'fit'=>'cover'];
  }
  $script=implode("\n",array_filter(array_column($snap['scenes'],'narration')));
  $doc=creative_project(['aspect'=>'9:16','caption'=>$snap['caption'],'script'=>$script,'scenes'=>$scenes,'logo'=>false,'subtitles'=>true],array_values(array_unique($ids)));
  $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,'{}','manual',9)")->execute([$tenant,$o['brand_id'],mb_substr('Radar viral · '.$snap['concept'],0,200)]);$job=(int)$db->lastInsertId();
  $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$job,$tenant,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  $db->prepare('INSERT INTO viral_editor_links(tenant_id,order_id,job_id) VALUES(?,?,?)')->execute([$tenant,$order,$job]);
  audit($db,$user,$tenant,'viral.editor','job:'.$job,['project'=>$project,'order'=>$order,'shots'=>count($shots)]);$db->commit();return $job;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
