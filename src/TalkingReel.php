<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeProject.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/SpeechService.php';

const TALKING_REEL_MAX_BYTES=50*1024*1024;
const TALKING_REEL_MAX_SECONDS=90;
function talking_reel_script(string $script):string {
 $script=trim(str_replace(["\r\n","\r"],"\n",$script));
 if(!preg_match('//u',$script)||mb_strlen($script)>2200||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$script))throw new InvalidArgumentException('Guion no válido (máximo 2200 caracteres).');
 return $script;
}
/** Use actual clip duration, not reading estimates; the editor accepts half-second scenes. */
function talking_reel_format(string $platform,string $aspect):array {
 $sizes=['9:16'=>[720,1280],'4:5'=>[864,1080],'1:1'=>[960,960],'16:9'=>[1280,720]];
 if(!in_array($platform,['instagram','facebook','tiktok','linkedin'],true)||!isset($sizes[$aspect]))throw new InvalidArgumentException('Red o proporción no válida.');
 if($platform==='tiktok'&&$aspect!=='9:16')throw new InvalidArgumentException('Selecciona el formato vertical para este flujo de TikTok.');
 return $sizes[$aspect];
}
function talking_reel_document(string $script,int $resource=0,float $duration=0,string $platform='instagram',string $aspect='9:16',bool $keyed=false):array {
 talking_reel_format($platform,$aspect);
 $script=talking_reel_script($script);$scenes=[];
 if($resource){
  if(!is_finite($duration)||$duration<0.5||$duration>TALKING_REEL_MAX_SECONDS+0.1)throw new InvalidArgumentException('La grabación debe durar entre 0,5 y 90 segundos.');
  $remaining=floor($duration*2)/2;$offset=0;
  while($remaining>=0.5){$d=min(30,$remaining);$scenes[]=['asset'=>$resource,'duration'=>$d,'sourceStart'=>$offset,'clipVolume'=>1,'textStyle'=>'none','motion'=>'none','transition'=>'cut','fit'=>'contain'];if($keyed){$i=count($scenes)-1;$scenes[$i]['asset']=0;$scenes[$i]['clipVolume']=0;$scenes[$i]['overlays']=[['asset'=>$resource,'x'=>50,'y'=>50,'scale'=>100,'opacity'=>1,'rotation'=>0,'sourceStart'=>$offset,'volume'=>1,'background'=>'green','keyStrength'=>30]];}$offset+=$d;$remaining-=$d;}
 }else{
  $lines=array_values(array_filter(array_map('trim',explode("\n",$script)),fn($x)=>$x!==''));
  if(!$lines||count($lines)>30)throw new InvalidArgumentException('Escribe entre 1 y 30 bloques de guion.');
  foreach($lines as $line)$scenes[]=['duration'=>max(2,min(6,round(mb_strlen($line)/14*2)/2)),'text'=>$line,'textStyle'=>'subtitle','motion'=>'none','transition'=>'cut'];
 }
 return creative_project(['aspect'=>$aspect,'platform'=>$platform,'script'=>$script,'caption'=>$script,'subtitles'=>!$resource,'scenes'=>$scenes],$resource?[$resource]:[]);
}
/** Convert browser or phone video locally. No network, no paid inference, no silent audio replacement. */
function talking_reel_convert(string $input,string $output,array $cfg,string $aspect='9:16',bool $keyed=false):array {
 [$w,$h]=talking_reel_format('instagram',$aspect);
 if(!is_file($input)||!filesize($input)||filesize($input)>TALKING_REEL_MAX_BYTES)throw new InvalidArgumentException('Vídeo vacío o superior a 50 MB.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($input);
 if(!in_array($mime,['video/webm','video/mp4','video/quicktime'],true))throw new InvalidArgumentException('Usa un vídeo WebM, MP4 o MOV.');
 $probe=$cfg['ffprobe_binary']??'/usr/bin/ffprobe';$ffmpeg=$cfg['ffmpeg_binary']??'/usr/bin/ffmpeg';
 $info=media_streams($probe,$input);$v=$info['video'];
 if(!$v||!$info['audio']||!is_finite($info['duration'])||$info['duration']<0.5||$info['duration']>TALKING_REEL_MAX_SECONDS+0.1||$v['width']<1||$v['height']<1||$v['width']*$v['height']>9000000)throw new InvalidArgumentException('Se requiere vídeo con voz, de hasta 90 s y resolución máxima 4K.');
 media_ffmpeg($ffmpeg,['-protocol_whitelist','file,pipe','-i',$input,'-t','90','-map','0:v:0','-map','0:a:0','-vf','scale='.$w.':'.$h.':force_original_aspect_ratio=decrease:force_divisible_by=2,pad='.$w.':'.$h.':(ow-iw)/2:(oh-ih)/2'.($keyed?':color=0x00ff00':'').',setsar=1','-r','30','-c:v','libx264','-preset','veryfast','-crf','24','-threads','2','-pix_fmt','yuv420p','-c:a','aac','-b:a','128k','-movflags','+faststart','-f','mp4',$output],120);
 clearstatcache(true,$output);$out=media_streams($probe,$output);
 if(!$out['video']||!$out['audio']||$out['video']['codec']!=='h264'||$out['audio']['codec']!=='aac'||!filesize($output)||filesize($output)>TALKING_REEL_MAX_BYTES)throw new RuntimeException('No se pudo preparar un MP4 compatible.');
 return $out;
}
/** New project is committed atomically with the private source resource. */
function talking_reel_create(PDO $db,int $tenant,int $brand,int $actor,string $title,string $script,?array $upload,array $cfg,string $platform='instagram',string $aspect='9:16',string $capture='talking_reel',bool $keyed=false,int $targetJob=0):int {
 talking_reel_format($platform,$aspect);
 if(!in_array($capture,['talking_reel','local_avatar_performance'],true))throw new InvalidArgumentException('Origen no válido.');
 $title=trim($title);$script=talking_reel_script($script);
 if($title===''||mb_strlen($title)>200)throw new InvalidArgumentException('Escribe un título de hasta 200 caracteres.');
 $q=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 $path=null;$resource=0;$lock=null;
 try{
  if($upload!==null){
   if(($upload['error']??1)!==UPLOAD_ERR_OK||!is_string($upload['tmp_name']??null)||!is_uploaded_file($upload['tmp_name']))throw new InvalidArgumentException('No llegó la grabación. Comprueba el límite de subida.');
   $root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible.');
   asset_require_space(TALKING_REEL_MAX_BYTES*2);$lock=fopen($root.'/.talking-reel-conversion','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new InvalidArgumentException('Hay otra conversión en curso. Inténtalo de nuevo.');
   $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;
   $out=talking_reel_convert($upload['tmp_name'],$path,$cfg,$aspect,$keyed);if(!chmod($path,0600))throw new RuntimeException('No se pudo proteger el vídeo.');
  }
  $db->beginTransaction();
  $q=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  if($path){
   $prov=['origin'=>'manual_upload','capture'=>$capture,'synthetic_character'=>$capture==='local_avatar_performance','chroma_key'=>$keyed?'green':'original','rights_review_required'=>true,'origin_confirmed_by'=>$actor,'origin_confirmed_at'=>gmdate('c')];
   $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,mb_substr($title,0,180).'.mp4','video/mp4',filesize($path),json_encode($prov,JSON_THROW_ON_ERROR)]);
   $resource=(int)$db->lastInsertId();
  }
  $doc=talking_reel_document($script,$resource,$out['duration']??0,$platform,$aspect,$keyed);
  if($targetJob){
   if(!$resource)throw new InvalidArgumentException('Graba una toma antes de añadirla al proyecto.');
   $q=$db->prepare('SELECT p.document,p.revision FROM creative_projects p JOIN jobs j ON j.id=p.job_id AND j.tenant_id=p.tenant_id WHERE p.job_id=? AND p.tenant_id=? AND j.brand_id=? FOR UPDATE');
   $q->execute([$targetJob,$tenant,$brand]);$existing=$q->fetch();if(!$existing)throw new InvalidArgumentException('Proyecto de destino no disponible.');
   $current=json_decode((string)$existing['document'],true,512,JSON_THROW_ON_ERROR);
   if(($current['aspect']??'9:16')!==$aspect||($current['platform']??'instagram')!==$platform)throw new InvalidArgumentException('La toma debe usar el mismo destino y formato que el vídeo. Vuelve a abrir el proyecto.');
   $q=$db->prepare("SELECT id FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png','image/webp','video/mp4')");$q->execute([$tenant,$brand]);$allowed=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
   $q=$db->prepare("SELECT id FROM voice_jobs WHERE tenant_id=? AND brand_id=? AND status='done'");$q->execute([$tenant,$brand]);$voiceIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
   $q=$db->prepare("SELECT id FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime LIKE 'audio/%'");$q->execute([$tenant,$brand]);$audioIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
   $current['scenes']=array_merge($current['scenes'],$doc['scenes']);$current=creative_project($current,$allowed,$voiceIds,$audioIds);
   $db->prepare('UPDATE creative_projects SET document=?,revision=revision+1 WHERE job_id=? AND tenant_id=?')->execute([json_encode($current,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$targetJob,$tenant]);
   audit($db,$actor,$tenant,'reel.avatar_append','job:'.$targetJob,['resource'=>$resource]);$db->commit();return $targetJob;
  }
  $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,'{}','manual',9)")->execute([$tenant,$brand,$title]);$id=(int)$db->lastInsertId();
  $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$id,$tenant,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  audit($db,$actor,$tenant,'reel.talking_create','job:'.$id,['recorded'=>(bool)$resource]);
  $db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($path&&is_file($path))@unlink($path);throw $e;}
 finally{if(is_resource($lock))fclose($lock);}
}
/** Explicitly selected generic Catalan voice, not a clone. Private CPU endpoint only. */
function talking_reel_piper(PDO $db,array $cfg,int $tenant,int $brand,int $actor,string $text,string $voice):array {
 $text=talking_reel_script($text);
 if($text===''||mb_strlen($text)>500||!in_array($voice,['ca-ona','ca-pau'],true))throw new InvalidArgumentException('Elige Ona o Pau y escribe hasta 500 caracteres.');
 $svc=speech_service($cfg);if(!$svc)throw new InvalidArgumentException('El servicio de voz propio no está configurado.');
 if(!$db->query("SELECT GET_LOCK('studio_talking_piper',0)")->fetchColumn())throw new InvalidArgumentException('Servicio de locución ocupado.');
 $path=null;
 try{
  $r=speech_tts($svc,$text,'ca',1.0,null,$voice);
  if($r['voice']!==$voice||!is_finite($r['duration'])||$r['duration']<=0||$r['duration']>180||strlen($r['wav'])>20*1024*1024)throw new RuntimeException('La respuesta del servicio de voz no corresponde a la voz seleccionada.');
  $root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible.');
  asset_require_space(strlen($r['wav']));$name=bin2hex(random_bytes(24));$path=$root.'/'.$name;
  if(file_put_contents($path,$r['wav'])!==strlen($r['wav'])||!chmod($path,0600))throw new RuntimeException('No se pudo guardar la locución.');
  $engine=$r['engine']??'voz propia';$label=($voice==='ca-ona'?'Ona':'Pau').' · '.$engine.' · '.gmdate('Y-m-d H-i-s').'.wav';
  $prov=['generated'=>true,'ai_generated'=>true,'engine'=>$engine,'voice'=>$voice,'license'=>$r['licence'],'synthesis_profile'=>$r['synthesis_profile']??null,'quality_check'=>$r['quality_check']??null,'rights_review_required'=>true,'segments'=>$r['segments']];
  $db->beginTransaction();$q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,$label,'audio/wav',strlen($r['wav']),json_encode($prov,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  $id=(int)$db->lastInsertId();audit($db,$actor,$tenant,'reel.piper_voice','resource:'.$id,['voice'=>$voice]);$db->commit();
  return ['id'=>$id,'original_name'=>$label,'duration'=>$r['duration']];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($path&&is_file($path))@unlink($path);throw $e;}
 finally{$db->query("SELECT RELEASE_LOCK('studio_talking_piper')");}
}
