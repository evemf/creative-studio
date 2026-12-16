<?php
declare(strict_types=1);
require_once __DIR__.'/NeuralJobs.php';
require_once __DIR__.'/CreativeProject.php';
require_once __DIR__.'/SpeechService.php';
require_once __DIR__.'/LicenseRegistry.php';
/** Map measured speech segments to the editor's half-second grid. No invented words or timings. */
function avatar_presenter_scenes(int $resource,float $duration,array $segments):array {
 if($resource<1||!is_finite($duration)||$duration<1.5||$duration>15.5||count($segments)>100)throw new InvalidArgumentException('Toma no válida.');
 $ticks=(int)ceil($duration*2);$slots=array_fill(0,$ticks,'');$last=0;
 foreach($segments as $s){
  if(!is_array($s)||!is_numeric($s['start']??null)||!is_numeric($s['end']??null)||!is_string($s['text']??null))throw new InvalidArgumentException('Subtítulos no válidos.');
  $a=(float)$s['start'];$b=(float)$s['end'];$text=trim(preg_replace('/\s+/u',' ',strip_tags($s['text']))??'');
  if(!is_finite($a)||!is_finite($b)||$a<0||$b<=$a||$b>$duration+.5||$a<$last-.1||mb_strlen($text)>240)throw new InvalidArgumentException('Tiempos de subtítulos no válidos.');
  $last=$b;if($text==='')continue;
  $start=max(0,min($ticks-1,(int)round($a*2)));$end=max($start+1,min($ticks,(int)round($b*2)));
  for($i=$start;$i<$end;$i++)$slots[$i]=trim($slots[$i].' '.$text);
 }
 $out=[];$start=0;
 for($i=1;$i<=$ticks;$i++){
  if($i<$ticks&&$slots[$i]===$slots[$start])continue;
  $out[]=['asset'=>$resource,'sourceStart'=>$start/2,'duration'=>($i-$start)/2,'clipVolume'=>1,'text'=>$slots[$start],'textStyle'=>$slots[$start]===''?'none':'subtitle','textPos'=>'bottom','motion'=>'none','transition'=>'cut','fit'=>'contain','textAnimation'=>'none'];
  $start=$i;
 }
 return $out;
}
function avatar_presenter_take(PDO $db,array $cfg,int $tenant,int $brand,int $avatar,int $actor,int $id,bool $fictional=false):array {
 $q=$db->prepare("SELECT j.*,r.filename,r.bytes,r.original_name,r.provenance,r.source_license,r.source_provider,r.source_author,r.source_url FROM neural_jobs j JOIN brand_resources r ON r.id=j.result_resource_id AND r.tenant_id=j.tenant_id AND r.brand_id=j.brand_id WHERE j.id=? AND j.tenant_id=? AND j.brand_id=? AND ".($fictional?'j.avatar_id IS NULL AND j.fictional_reference_id IS NOT NULL':'j.avatar_id=?')." AND j.user_id=? AND j.workflow IN (?,?) AND j.status='done' AND r.mime='video/mp4'");
 $q->execute(array_merge([$id,$tenant,$brand],$fictional?[]:[$avatar],[$actor,AVATAR_LIP_ENGINE,AVATAR_SPEECH_ENGINE]));$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=asset_root().'/'.$r['filename'])||filesize($path)!==(int)$r['bytes'])throw new InvalidArgumentException('Toma no disponible.');
 if($fictional){require_once __DIR__.'/FictionalAvatar.php';if(fictional_avatar_root_id($db,$tenant,$brand,$actor,(int)$r['fictional_reference_id'])!==$avatar)throw new InvalidArgumentException('Las tomas deben pertenecer al mismo personaje.');fictional_avatar_reference($db,$tenant,$brand,$actor,(int)$r['fictional_reference_id'],(string)$r['fictional_reference_sha']);if($r['workflow']===AVATAR_LIP_ENGINE)avatar_lip_job_assets($db,$cfg,$r);}
 else avatar_video_reference($db,$tenant,$brand,$avatar,$actor,(string)$r['avatar_reference_sha']);
 $segments=[];if($r['workflow']===AVATAR_SPEECH_ENGINE){$a=avatar_speech_job_assets($db,$cfg,$r);$segments=is_array($a['audio']['segments'])?$a['audio']['segments']:[];}
 if(!empty($r['avatar_motion_source_id']))avatar_motion_source($db,$tenant,$brand,$avatar,$actor,(int)$r['avatar_motion_source_id']);
 $p=media_streams($cfg['ffprobe_binary']??'/usr/bin/ffprobe',$path);
 if(!$p['video']||!$p['audio']||!is_finite($p['duration'])||$p['duration']<1.5||$p['duration']>15.5)throw new InvalidArgumentException('La toma no contiene vídeo y voz válidos.');
 return ['resource'=>(int)$r['result_resource_id'],'path'=>$path,'duration'=>$p['duration'],'segments'=>$segments];
}
function avatar_presenter_transcribe(array $cfg,array $take,string $language):array {
 // Use only the operator's explicitly confirmed private speech service, and send audio only.
 if(($cfg['viral_speech_owned_confirmed']??false)!==true&&getenv('STUDIO_PRESENTER_PRIVATE_SPEECH')!=='1')throw new InvalidArgumentException('El administrador debe confirmar el servicio privado de transcripción.');
 $svc=speech_service($cfg);if(!$svc)throw new InvalidArgumentException('El servicio de subtítulos no está configurado.');
 $tmp=tempnam(sys_get_temp_dir(),'studio-presenter-');if(!$tmp)throw new RuntimeException('Temporal no disponible.');
 try{
  media_ffmpeg($cfg['ffmpeg_binary']??'/usr/bin/ffmpeg',['-i',$take['path'],'-vn','-t','16','-ac','1','-ar','16000','-c:a','pcm_s16le','-f','wav',$tmp],20);
  $http=speech_http();$bounded=static fn($method,$url,$headers,$body,$timeout)=>$http($method,$url,$headers,$body,min(45,$timeout));
  $r=speech_transcribe($svc,$tmp,$language,$bounded);
  if(!$r['segments'])throw new InvalidArgumentException('No se ha reconocido voz. Revisa la toma o crea el proyecto sin subtítulos.');
  return $r['segments'];
 }finally{@unlink($tmp);}
}
function avatar_presenter_create(PDO $db,array $cfg,int $tenant,int $brand,int $avatar,int $actor,array $ids,string $title,string $platform,string $format,string $language,bool $captions,bool $fictional=false):int {
 $title=trim($title);if($title===''||mb_strlen($title)>200||!in_array($platform,['instagram','facebook','tiktok','linkedin'],true)||!in_array($format,['reel','story'],true)||($format==='story'&&!in_array($platform,['instagram','facebook'],true))||!in_array($language,['ca','es','en'],true))throw new InvalidArgumentException('Selecciona título, idioma y formato compatibles.');
 if(count($ids)>3)throw new InvalidArgumentException('Máximo tres tomas.');
 foreach($ids as $v)if(!is_string($v)&&!is_int($v))throw new InvalidArgumentException('Toma no válida.');
 $ids=array_values(array_filter(array_map('strval',$ids),static fn($v)=>$v!==''&&$v!=='0'));
 if(!$ids||count($ids)>3||count(array_unique($ids))!==count($ids))throw new InvalidArgumentException('Elige de una a tres tomas distintas, en orden.');
 $scenes=[];$resources=[];$script=[];$takes=[];
 foreach($ids as $id){
  if(!ctype_digit((string)$id))throw new InvalidArgumentException('Toma no válida.');
  $take=avatar_presenter_take($db,$cfg,$tenant,$brand,$avatar,$actor,(int)$id,$fictional);$takes[]=$take;
  $segments=$captions?($take['segments']?:avatar_presenter_transcribe($cfg,$take,$language)):[];
  $scenes=array_merge($scenes,avatar_presenter_scenes($take['resource'],$take['duration'],$segments));$resources[]=$take['resource'];
  foreach($segments as $s)$script[]=$s['text'];
 }
 if(count($scenes)>60)throw new InvalidArgumentException('Demasiados subtítulos para una edición. Divide el proyecto.');
 $label=['ca'=>'Vídeo generat amb IA.','es'=>'Vídeo generado con IA.','en'=>'AI-generated video.'][$language];
 $doc=creative_project(['aspect'=>'9:16','platform'=>$platform,'caption'=>$title."\n\n".$label,'script'=>mb_substr(implode(' ',$script),0,2200),'subtitles'=>$captions,'scenes'=>$scenes],$resources);
 $db->beginTransaction();try{
  if($fictional){require_once __DIR__.'/FictionalAvatar.php';$q=$db->prepare('SELECT id FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? FOR UPDATE');$q->execute([$avatar,$tenant,$brand]);if(!$q->fetchColumn()||fictional_avatar_root_id($db,$tenant,$brand,$actor,$avatar)!==$avatar)throw new InvalidArgumentException('Personaje no disponible.');}
  else{$q=$db->prepare('SELECT revoked_at FROM avatar_identities WHERE id=? AND tenant_id=? AND brand_id=? AND owner_user_id=? FOR UPDATE');$q->execute([$avatar,$tenant,$brand,$actor]);$a=$q->fetch();if(!$a||$a['revoked_at']!==null)throw new InvalidArgumentException('Identidad retirada.');}
  foreach($ids as $id)avatar_presenter_take($db,$cfg,$tenant,$brand,$avatar,$actor,(int)$id,$fictional);
  $meta=['presenter_format'=>$format,'presenter_ai'=>true,'presenter_language'=>$language,'caption_source'=>$captions?'speech_transcription_half_second_grid':'none'];
  $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,?,'manual',9)")->execute([$tenant,$brand,$title,json_encode($meta,JSON_THROW_ON_ERROR)]);$job=(int)$db->lastInsertId();
  $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$job,$tenant,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  audit($db,$actor,$tenant,'avatar.presenter_project','job:'.$job,['takes'=>array_map('intval',$ids),'captions'=>$captions,'format'=>$format]);$db->commit();return $job;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
