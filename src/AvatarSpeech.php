<?php
declare(strict_types=1);
require_once __DIR__.'/AvatarVideo.php';
require_once __DIR__.'/SpeechService.php';
require_once __DIR__.'/CreativeProject.php';
const AVATAR_SPEECH_ENGINE='avatar_speech_v1';
const AVATAR_SPEECH_TIMEOUT=900;
const AVATAR_SPEECH_MODELS=['echo'=>'EchoMimicV3 Flash','wan'=>'Wan 2.2 S2V 14B'];
const AVATAR_SPEECH_CONSENT='Autorizo procesar mi identidad adulta o personaje ficticio autorizado y la locución seleccionada en el endpoint GPU de RunPod. Tengo derechos sobre imagen y voz. El resultado es sintético y requiere revisión.';
function avatar_speech_model(array $cfg):string {
 $model=$cfg['avatar_speech_model']??'echo';
 if(!is_string($model)||!isset(AVATAR_SPEECH_MODELS[$model]))throw new InvalidArgumentException('Motor de actuación no válido.');
 return $model;
}
function avatar_speech_duration(string $engine,float $duration):float {
 $max=$engine==='echo'?8:12;
 if(!isset(AVATAR_SPEECH_MODELS[$engine])||!is_finite($duration)||$duration<1.5||$duration>$max)throw new InvalidArgumentException('Selecciona una locución entre 1,5 y '.$max.' segundos. Para vídeos largos, prepara varias tomas.');
 return $duration;
}
function avatar_speech_blocker(PDO $db,array $cfg):?string {
 if(empty($cfg['avatar_speech_commercial_approved'])||empty($cfg['avatar_speech_runtime_confirmed']))return 'Pendiente de revisión comercial y despliegue verificado del motor de actuación.';
 try{avatar_speech_model($cfg);}catch(InvalidArgumentException $e){return $e->getMessage();}
 $ep=neural_endpoint($db,AVATAR_SPEECH_ENGINE);
 if($ep&&($ep['commercial_use']??'')!=='yes')return 'Falta verificar el uso comercial del endpoint de actuación.';
 if(!$ep||!is_string($cfg['avatar_speech_endpoint']??null)||!hash_equals($cfg['avatar_speech_endpoint'],(string)$ep['endpoint_ref']))return 'Registra y verifica un endpoint exclusivo para actuación con voz.';
 return null;
}
function avatar_speech_audio(PDO $db,array $cfg,int $tenant,int $brand,int $actor,int $id,string $engine):array {
 $s=$db->prepare("SELECT * FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime IN ('audio/mpeg','audio/wav','audio/x-wav','audio/mp4','audio/x-m4a','audio/aac','audio/ogg','audio/webm')");
 $s->execute([$tenant,$brand,$id]);$r=$s->fetch(PDO::FETCH_ASSOC);
 if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=asset_root().'/'.$r['filename'])||filesize($path)!==(int)$r['bytes']||$r['bytes']<100||$r['bytes']>4*1024*1024)throw new InvalidArgumentException('Locución privada no disponible o superior a 4 MB.');
 $prov=json_decode($r['provenance']??'{}',true)?:[];
 require_once __DIR__.'/LicenseRegistry.php';studio_license_assert_sources([studio_license_resource($r)]);
 if(!empty($prov['consent_profile'])){
  $s=$db->prepare("SELECT 1 FROM voice_profiles WHERE tenant_id=? AND brand_id=? AND id=? AND status='active'");$s->execute([$tenant,$brand,(int)$prov['consent_profile']]);if(!$s->fetchColumn())throw new InvalidArgumentException('Autorización de voz revocada.');
 }
 if(str_starts_with((string)($prov['voice']??''),'ca-private:')){
  require_once __DIR__.'/PrivateVoice.php';
  if(!private_voice_model($db,$tenant,$brand,$actor,private_voice_id($prov['voice'])))throw new InvalidArgumentException('Voz privada revocada o no disponible para ti.');
 }elseif(($prov['voice']??'')==='ca-personal'){
  require_once __DIR__.'/CatalanVoiceAccess.php';
  if(!catalan_voice_job_allowed($db,$tenant,$actor))throw new InvalidArgumentException('Permiso de voz personal no vigente.');
 }
 $p=media_streams((string)($cfg['ffprobe_binary']??'/usr/bin/ffprobe'),$path);
 if(!$p['audio']||$p['video'])throw new InvalidArgumentException('Selecciona un archivo de audio sin vídeo.');
 return ['path'=>$path,'sha'=>hash_file('sha256',$path),'duration'=>avatar_speech_duration($engine,$p['duration']),'segments'=>$prov['segments']??[]];
}
function avatar_speech_reference(PDO $db,int $tenant,int $brand,int $actor,int $avatar,int $fictional,?string $sha=null):array {
 if(($avatar>0)===($fictional>0))throw new InvalidArgumentException('Elige una sola identidad.');
 if($avatar)return avatar_video_reference($db,$tenant,$brand,$avatar,$actor,$sha);
 require_once __DIR__.'/FictionalAvatar.php';return fictional_avatar_reference($db,$tenant,$brand,$actor,$fictional,$sha);
}
function avatar_speech_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $actor,int $avatar,int $fictional,int $audio,string $direction,string $style,bool $consent,string $nonce,int $scene=0):int {
 require_once __DIR__.'/NeuralJobs.php';
 if(!$consent||!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new InvalidArgumentException('Confirma derechos, identidad y transferencia a GPU.');
 if($why=neural_video_blocker($db,$cfg,'standard',AVATAR_SPEECH_ENGINE))throw new InvalidArgumentException($why);
 $engine=avatar_speech_model($cfg);$ref=avatar_speech_reference($db,$tenant,$brand,$actor,$avatar,$fictional);
 if($scene&&!$avatar)throw new InvalidArgumentException('La escena debe pertenecer a tu identidad.');
 $sceneRef=$scene?avatar_scene_reference($db,$tenant,$brand,$avatar,$actor,$scene):null;
 $a=avatar_speech_audio($db,$cfg,$tenant,$brand,$actor,$audio,$engine);
 $prompt=avatar_performance_prompt($direction,$style);
 $db->beginTransaction();try{
 $s=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
 $s=$db->prepare("SELECT COUNT(*) FROM neural_jobs WHERE tenant_id=? AND workflow=? AND status IN ('queued','running','authorization')");$s->execute([$tenant,AVATAR_SPEECH_ENGINE]);if((int)$s->fetchColumn()>=3)throw new InvalidArgumentException('Hay tres actuaciones pendientes en este espacio.');
 $id=neural_job_enqueue($db,$tenant,$brand,$actor,$prompt,'standard',($scene?:$fictional)?:null,'speech:'.$actor.':'.$avatar.':'.$fictional.':'.$scene.':'.$audio.':'.$engine.':'.$nonce,AVATAR_SPEECH_ENGINE);
 $s=$db->prepare('UPDATE neural_jobs SET avatar_id=?,avatar_reference_sha=?,avatar_scene_sha=?,fictional_reference_id=?,fictional_reference_sha=?,avatar_audio_id=?,avatar_audio_sha=?,avatar_video_consent_at=UTC_TIMESTAMP(),speech_engine=? WHERE id=? AND tenant_id=? AND brand_id=? AND user_id=? AND speech_engine IS NULL');
 $s->execute([$avatar?:null,$avatar?$ref['sha']:null,$sceneRef['sha']??null,$fictional?:null,$fictional?$ref['sha']:null,$audio,$a['sha'],$engine,$id,$tenant,$brand,$actor]);
 if($s->rowCount())audit($db,$actor,$tenant,'avatar.speech_consent','neural_job:'.$id,['avatar'=>$avatar,'fictional'=>$fictional,'scene'=>$scene,'audio'=>$audio,'engine'=>$engine,'consent'=>AVATAR_SPEECH_CONSENT]);
 $db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function avatar_speech_job_assets(PDO $db,array $cfg,array $j,bool $dispatch=false):array {
 if(empty($j['avatar_video_consent_at'])||!isset(AVATAR_SPEECH_MODELS[$j['speech_engine']??'']))throw new InvalidArgumentException('Falta autorización vigente.');
 if($dispatch&&avatar_speech_model($cfg)!==$j['speech_engine'])throw new InvalidArgumentException('El motor cambió. Crea un encargo nuevo.');
 $tenant=(int)$j['tenant_id'];$brand=(int)$j['brand_id'];$actor=(int)$j['user_id'];$avatar=(int)($j['avatar_id']??0);$fictional=(int)($j['fictional_reference_id']??0);
 $ref=avatar_speech_reference($db,$tenant,$brand,$actor,$avatar,$fictional,(string)($avatar?$j['avatar_reference_sha']:$j['fictional_reference_sha']));
 if(!empty($j['avatar_scene_sha']))$ref=avatar_scene_reference($db,$tenant,$brand,$avatar,$actor,(int)$j['reference_resource_id'],(string)$j['avatar_scene_sha']);
 $a=avatar_speech_audio($db,$cfg,$tenant,$brand,$actor,(int)$j['avatar_audio_id'],$j['speech_engine']);
 if(!hash_equals((string)$j['avatar_audio_sha'],$a['sha']))throw new InvalidArgumentException('La locución autorizada ha cambiado.');
 return ['image'=>$ref,'audio'=>$a,'duration'=>$a['duration']];
}
function avatar_speech_payload(array $a,array $j):array {
 $out=['engine'=>$j['speech_engine'],'prompt'=>$j['prompt'],'seed'=>(int)$j['seed']];
 foreach(['image','audio'] as $k){$bytes=file_get_contents($a[$k]['path']);if(!is_string($bytes)||!hash_equals($a[$k]['sha'],hash('sha256',$bytes)))throw new RuntimeException('Archivo alterado.');$out[$k]=base64_encode($bytes);}
 avatar_speech_assert_transport($out);
 return $out;
}
function avatar_speech_assert_transport(array $payload):void {
 if(strlen(json_encode(['input'=>$payload],JSON_THROW_ON_ERROR))>9*1024*1024)throw new InvalidArgumentException('La imagen y la voz exceden el límite de envío; utiliza archivos optimizados.');
}
/** Reuse the original authorized audio, rather than a new voice generated by the video model. */
function avatar_speech_result_quality(array $cfg,string $path,array $a,array $out,string $engine):array {
 if(($out['engine']??'')!==$engine)throw new RuntimeException('El worker no acredita el motor solicitado.');
 $ff=(string)($cfg['ffmpeg_binary']??'/usr/bin/ffmpeg');$probe=(string)($cfg['ffprobe_binary']??'/usr/bin/ffprobe');
 $p=media_streams($probe,$path);
 if(!$p['video']||!$p['audio']||$p['audio']['codec']!=='aac'||abs($p['duration']-$a['duration'])>.25)throw new RuntimeException('La duración no coincide con la locución.');
 $q=neural_quality_inspect($cfg,$path,'video',['require_local_motion'=>true,'camera_motion_check'=>true]);
 $pcm=static function(string $source)use($ff):array{$tmp=tempnam(sys_get_temp_dir(),'avatar-voice-');if(!$tmp)throw new RuntimeException('Temporal no disponible.');try{media_ffmpeg($ff,['-protocol_whitelist','file,pipe','-i',$source,'-map','0:a:0','-vn','-t','12.3','-ac','1','-ar','8000','-c:a','pcm_s16le','-f','s16le',$tmp],25);$raw=file_get_contents($tmp);if(!is_string($raw)||strlen($raw)<16000)throw new RuntimeException('Audio inválido');return array_values(unpack('v*',$raw));}finally{@unlink($tmp);}};
 require_once __DIR__.'/AvatarLipSync.php';$match=avatar_lip_audio_match($pcm($a['audio']['path']),$pcm($path));
 if($match<.80)throw new RuntimeException('La voz del vídeo no coincide con la locución original.');
 return $q+['audio_waveform_match'=>round($match,3),'audio_stream_verified'=>true,'lip_sync_assessment'=>'human_review_required'];
}
/** Translate timed speech to contiguous, editable half-second timeline scenes.
 * Gaps remain uncaptioned. This does not pretend word-level alignment. */
function avatar_speech_document(int $resource,float $duration,array $segments,string $platform):array {
 if(!in_array($platform,['instagram','tiktok','facebook','linkedin'],true)||!is_finite($duration)||$duration<1.5||$duration>12.3)throw new InvalidArgumentException('Vídeo no válido.');
 $end=floor($duration*2)/2;$at=0.;$scenes=[];$script=[];
 $add=static function(float $a,float $b,string $text)use(&$scenes,$resource){if($b-$a<.5)return;$scenes[]=['asset'=>$resource,'sourceStart'=>$a,'duration'=>$b-$a,'clipVolume'=>1,'text'=>$text,'textStyle'=>$text===''?'none':'subtitle','textPos'=>'bottom','motion'=>'none','transition'=>'cut','fit'=>'contain'];};
 foreach(array_slice($segments,0,60) as $s){
  if(!is_array($s)||!is_numeric($s['start']??null)||!is_numeric($s['end']??null)||!is_string($s['text']??null))continue;
  $a=(float)$s['start'];$b=(float)$s['end'];if(!is_finite($a)||!is_finite($b)||$b<=$a||$b<=0||$a>=$end)continue;
  $a=max($at,min($end,round($a*2)/2));$b=max($a,min($end,round($b*2)/2));if($b-$a<.5)continue;
  $text=mb_substr(trim(preg_replace('/\s+/u',' ',strip_tags($s['text']))??''),0,160);
  if($a>$at)$add($at,$a,'');$add($a,$b,$text);if($text!=='')$script[]=$text;$at=$b;
 }
 if($end>$at)$add($at,$end,'');
 return creative_project(['aspect'=>'9:16','platform'=>$platform,'script'=>implode("\n",$script),'subtitles'=>(bool)$script,'scenes'=>$scenes],[$resource]);
}
function avatar_speech_editor(PDO $db,array $cfg,int $tenant,int $brand,int $actor,int $id,string $platform,bool $transcribe,string $format='reel'):int {
 if(!in_array($format,['reel','story'],true)||($format==='story'&&!in_array($platform,['instagram','facebook'],true)))throw new InvalidArgumentException('Formato no compatible con esta red.');
 $s=$db->prepare("SELECT * FROM neural_jobs WHERE id=? AND tenant_id=? AND brand_id=? AND user_id=? AND workflow=? AND status='done'");$s->execute([$id,$tenant,$brand,$actor,AVATAR_SPEECH_ENGINE]);$j=$s->fetch(PDO::FETCH_ASSOC);if(!$j)throw new InvalidArgumentException('Actuación no disponible.');
 $a=avatar_speech_job_assets($db,$cfg,$j);
 // An existing editor is authoritative; opening it again never retranscribes or overwrites edits.
 $existing=$db->prepare('SELECT e.job_id FROM avatar_speech_editors e JOIN jobs j ON j.id=e.job_id AND j.tenant_id=e.tenant_id WHERE e.neural_job_id=? AND e.tenant_id=? AND e.platform=? AND e.format=? AND j.brand_id=?');
 $existing->execute([$id,$tenant,$platform,$format,$brand]);if($job=(int)$existing->fetchColumn())return $job;
 $rid=(int)$j['result_resource_id'];$s=$db->prepare("SELECT filename FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime='video/mp4'");$s->execute([$rid,$tenant,$brand]);$name=$s->fetchColumn();if(!is_string($name)||!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file($path=asset_root().'/'.$name))throw new InvalidArgumentException('Vídeo no disponible.');
 $p=media_streams((string)($cfg['ffprobe_binary']??'/usr/bin/ffprobe'),$path);$segments=is_array($a['audio']['segments'])?$a['audio']['segments']:[];
 require_once __DIR__.'/ActorCaptions.php';
 if($transcribe)$segments=actor_caption_prepare($db,$cfg,$tenant,$brand,$actor,$id);
 else $segments=actor_caption_cached($db,$tenant,$id,$a['audio']['sha'])??$segments;
 $doc=avatar_speech_document($rid,(float)$p['duration'],$segments,$platform);
 $db->beginTransaction();try{
 $s=$db->prepare('SELECT id FROM neural_jobs WHERE id=? AND tenant_id=? AND user_id=? FOR UPDATE');$s->execute([$id,$tenant,$actor]);if(!$s->fetchColumn())throw new InvalidArgumentException('Actuación no disponible.');
 $s=$db->prepare('SELECT job_id FROM avatar_speech_editors WHERE neural_job_id=? AND tenant_id=? AND platform=? AND format=?');$s->execute([$id,$tenant,$platform,$format]);if($existing=(int)$s->fetchColumn()){$db->commit();return $existing;}
 $meta=['presenter_format'=>$format,'presenter_ai'=>true,'caption_source'=>$segments?'timed_voice_segments':'none'];$doc['caption']='Vídeo generado con IA.';
 $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,?,'manual',9)")->execute([$tenant,$brand,'Actuación digital #'.$id,json_encode($meta,JSON_THROW_ON_ERROR)]);$job=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$job,$tenant,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
 $db->prepare('INSERT INTO avatar_speech_editors(neural_job_id,tenant_id,platform,format,job_id) VALUES(?,?,?,?,?)')->execute([$id,$tenant,$platform,$format,$job]);
 audit($db,$actor,$tenant,'avatar.speech_editor','job:'.$job,['neural_job'=>$id,'caption_segments'=>count($segments)]);$db->commit();return $job;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
