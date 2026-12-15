<?php
declare(strict_types=1);
require_once __DIR__.'/AvatarVideo.php';
require_once __DIR__.'/AvatarMotionSource.php';
require_once __DIR__.'/LicenseRegistry.php';
const AVATAR_LIP_CONSENT='Autorizo procesar mi clip sintético y esta locución mediante RunPod. Tengo derecho a utilizar la voz. El resultado es sintético y requiere revisión antes de publicar.';
const AVATAR_LIP_ENGINE='musetalk_v15';
const AVATAR_LIP_TIMEOUT=420;
function avatar_lip_enabled():bool {return getenv('STUDIO_MUSETALK_COMMERCIAL_APPROVED')==='1';}
function avatar_lip_assets(PDO $db,array $cfg,int $tenant,int $brand,int $avatar,int $actor,int $clip,int $audio,?int $fictional=null,?int $motion=null):array {
 if($fictional!==null){require_once __DIR__.'/FictionalAvatar.php';fictional_avatar_reference($db,$tenant,$brand,$actor,$fictional);}else avatar_video_reference($db,$tenant,$brand,$avatar,$actor);
 if($motion!==null&&($fictional!==null||$clip!==0))throw new InvalidArgumentException('Referencia de actuación inválida.');
 $v=null;if($motion===null){
 $q=$db->prepare("SELECT r.*,j.avatar_scene_sha,j.reference_resource_id AS avatar_scene_id FROM brand_resources r JOIN neural_jobs j ON j.result_resource_id=r.id AND j.tenant_id=r.tenant_id AND j.brand_id=r.brand_id WHERE r.id=? AND r.tenant_id=? AND r.brand_id=? AND r.mime='video/mp4' AND ".($fictional!==null?'j.fictional_reference_id=? AND j.avatar_id IS NULL':'j.avatar_id=?')." AND j.user_id=? AND j.status='done' AND j.workflow='wan22_ti2v'");
 $q->execute([$clip,$tenant,$brand,$fictional??$avatar,$actor]);$v=$q->fetch(PDO::FETCH_ASSOC);if($v&&!empty($v['avatar_scene_sha']))avatar_scene_reference($db,$tenant,$brand,$avatar,$actor,(int)$v['avatar_scene_id'],(string)$v['avatar_scene_sha']);}
 $q=$db->prepare("SELECT * FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('audio/mpeg','audio/wav','audio/x-wav','audio/mp4','audio/x-m4a','audio/aac','audio/ogg','audio/webm')");
 $q->execute([$audio,$tenant,$brand]);$a=$q->fetch(PDO::FETCH_ASSOC);
 if($a)studio_license_assert_sources([studio_license_resource($a)]);
 $asset=static function($r,int $limit):array{
  if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=asset_root().'/'.$r['filename']))throw new InvalidArgumentException('Archivo privado no disponible.');
  $size=filesize($path);if(!$size||$size>$limit||$size!==(int)$r['bytes'])throw new InvalidArgumentException('Archivo alterado o demasiado grande.');
  return ['path'=>$path,'sha'=>hash_file('sha256',$path),'bytes'=>$size];
 };
 $v=$motion!==null?avatar_motion_source($db,$tenant,$brand,$avatar,$actor,$motion):$asset($v,8*1024*1024);$a=$asset($a,2*1024*1024);
 $ffprobe=(string)($cfg['ffprobe_binary']??'/usr/bin/ffprobe');
 $vp=media_streams($ffprobe,$v['path']);$ap=media_streams($ffprobe,$a['path']);
 avatar_lip_durations($vp,$ap,$motion!==null);
 return ['clip'=>$v,'audio'=>$a,'duration'=>$ap['duration']];
}
function avatar_lip_durations(array $vp,array $ap,bool $recorded):void {
 $max=$recorded?15.1:5.1;$clipMax=$recorded?16.1:5.5;
 if(!$vp['video']||!$ap['audio']||$ap['video']||!is_finite($vp['duration'])||!is_finite($ap['duration'])||$ap['duration']<1.5||$ap['duration']>$max||$vp['duration']>$clipMax||$ap['duration']>$vp['duration']-.04)throw new InvalidArgumentException('La locución debe durar entre 1,5 y '.($recorded?'15':'5').' segundos y ser algo más corta que la actuación. No se repiten fotogramas.');
}
function avatar_motion_lip_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $avatar,int $actor,int $motion,int $audio,bool $consent,string $nonce):int {
 if(!$consent||!preg_match('/^[a-f0-9]{32}$/D',$nonce)||!avatar_lip_enabled())throw new InvalidArgumentException('Falta consentimiento o autorización comercial del motor.');
 $ref=avatar_video_reference($db,$tenant,$brand,$avatar,$actor);$assets=avatar_lip_assets($db,$cfg,$tenant,$brand,$avatar,$actor,0,$audio,null,$motion);
 if($why=neural_video_blocker($db,$cfg,'standard',AVATAR_LIP_ENGINE))throw new InvalidArgumentException($why);
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
  $id=neural_job_enqueue($db,$tenant,$brand,$actor,'Lip animation on an authorized real performance. Preserve actual body and head motion.','standard',null,'motion-lip:'.$actor.':'.$avatar.':'.$motion.':'.$audio.':'.$nonce,AVATAR_LIP_ENGINE);
  $q=$db->prepare('UPDATE neural_jobs SET avatar_id=?,avatar_reference_sha=?,avatar_video_consent_at=UTC_TIMESTAMP(),avatar_motion_source_id=?,avatar_audio_id=?,avatar_clip_sha=?,avatar_audio_sha=? WHERE id=? AND tenant_id=? AND brand_id=? AND user_id=? AND avatar_id IS NULL');
  $q->execute([$avatar,$ref['sha'],$motion,$audio,$assets['clip']['sha'],$assets['audio']['sha'],$id,$tenant,$brand,$actor]);
  if($q->rowCount())audit($db,$actor,$tenant,'avatar.motion_lip_consent','avatar:'.$avatar,['job'=>$id,'source'=>$motion,'audio'=>$audio,'consent'=>AVATAR_MOTION_CONSENT.' Autorizo enviar también la locución seleccionada a RunPod.']);
  $db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function avatar_lip_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $avatar,int $actor,int $clip,int $audio,bool $consent,string $nonce):int {
 if(!$consent||!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new InvalidArgumentException('Confirma los derechos y la autorización de animación.');
 if(!avatar_lip_enabled())throw new InvalidArgumentException('Motor labial pendiente de autorización comercial.');
 $ref=avatar_video_reference($db,$tenant,$brand,$avatar,$actor);
 $assets=avatar_lip_assets($db,$cfg,$tenant,$brand,$avatar,$actor,$clip,$audio);
 if($why=neural_video_blocker($db,$cfg,'standard',AVATAR_LIP_ENGINE))throw new InvalidArgumentException($why);
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible');
  $id=neural_job_enqueue($db,$tenant,$brand,$actor,'Audio-driven mouth animation preserving original head and body movement.','standard',null,'lip:'.$avatar.':'.$clip.':'.$audio.':'.$nonce,AVATAR_LIP_ENGINE);
  $db->prepare('UPDATE neural_jobs SET avatar_id=?,avatar_reference_sha=?,avatar_video_consent_at=UTC_TIMESTAMP(),avatar_clip_id=?,avatar_audio_id=?,avatar_clip_sha=?,avatar_audio_sha=? WHERE id=? AND tenant_id=? AND brand_id=? AND avatar_id IS NULL')->execute([$avatar,$ref['sha'],$clip,$audio,$assets['clip']['sha'],$assets['audio']['sha'],$id,$tenant,$brand]);
  audit($db,$actor,$tenant,'avatar.lip_consent','avatar:'.$avatar,['job'=>$id,'clip'=>$clip,'audio'=>$audio,'consent'=>AVATAR_LIP_CONSENT]);
  $db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function fictional_avatar_lip_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $actor,int $reference,int $clip,int $audio,bool $consent,string $nonce):int {
 require_once __DIR__.'/FictionalAvatar.php';require_once __DIR__.'/NeuralJobs.php';
 if(!$consent||!preg_match('/^[a-f0-9]{32}$/D',$nonce)||!avatar_lip_enabled())throw new InvalidArgumentException('Confirma los derechos de la voz y la autorización del motor labial.');
 $ref=fictional_avatar_reference($db,$tenant,$brand,$actor,$reference);
 $assets=avatar_lip_assets($db,$cfg,$tenant,$brand,0,$actor,$clip,$audio,$reference);
 if($why=neural_video_blocker($db,$cfg,'standard',AVATAR_LIP_ENGINE))throw new InvalidArgumentException($why);
 $db->beginTransaction();try{
 $id=neural_job_enqueue($db,$tenant,$brand,$actor,'Audio-driven mouth animation preserving original head and body movement.','standard',null,'fictional-lip:'.$actor.':'.$clip.':'.$audio.':'.$nonce,AVATAR_LIP_ENGINE);
 $db->prepare('UPDATE neural_jobs SET fictional_reference_id=?,fictional_reference_sha=?,avatar_video_consent_at=UTC_TIMESTAMP(),avatar_clip_id=?,avatar_audio_id=?,avatar_clip_sha=?,avatar_audio_sha=? WHERE id=? AND tenant_id=? AND brand_id=? AND user_id=? AND fictional_reference_id IS NULL')->execute([$reference,$ref['sha'],$clip,$audio,$assets['clip']['sha'],$assets['audio']['sha'],$id,$tenant,$brand,$actor]);
 audit($db,$actor,$tenant,'avatar.fictional_lip_consent','resource:'.$reference,['job'=>$id,'clip'=>$clip,'audio'=>$audio]);$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function avatar_lip_job_assets(PDO $db,array $cfg,array $j):array {
 if(!avatar_lip_enabled()||empty($j['avatar_video_consent_at']))throw new InvalidArgumentException('Falta autorización vigente.');
 $fictional=(int)($j['fictional_reference_id']??0)?:null;
 if($fictional!==null){require_once __DIR__.'/FictionalAvatar.php';fictional_avatar_reference($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['user_id'],$fictional,(string)$j['fictional_reference_sha']);}else avatar_video_reference($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['avatar_id'],(int)$j['user_id'],(string)$j['avatar_reference_sha']);
 $a=avatar_lip_assets($db,$cfg,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['avatar_id'],(int)$j['user_id'],(int)$j['avatar_clip_id'],(int)$j['avatar_audio_id'],$fictional,(int)($j['avatar_motion_source_id']??0)?:null);
 foreach(['clip','audio'] as $k)if(!hash_equals((string)$j['avatar_'.$k.'_sha'],$a[$k]['sha']))throw new InvalidArgumentException('El archivo autorizado ha cambiado.');
 return $a;
}
function avatar_lip_payload(array $a):array {
 $out=['engine'=>AVATAR_LIP_ENGINE];
 foreach(['clip','audio'] as $k){
  $bytes=file_get_contents($a[$k]['path']);if(!is_string($bytes)||!hash_equals($a[$k]['sha'],hash('sha256',$bytes)))throw new RuntimeException('Archivo modificado.');
  $out[$k]=base64_encode($bytes);
 }
 return $out;
}
/** Original speech preservation, NOT a measurement of lip alignment. */
function avatar_lip_pcm(string $ffmpeg,string $path):array {
 $tmp=tempnam(sys_get_temp_dir(),'studio-lip-pcm-');if(!$tmp)throw new RuntimeException('Temporal no disponible.');
 try{
  media_ffmpeg($ffmpeg,['-i',$path,'-map','0:a:0','-vn','-t','15.3','-ac','1','-ar','8000','-c:a','pcm_s16le','-f','s16le',$tmp],20);
  $raw=file_get_contents($tmp);if(!is_string($raw)||strlen($raw)<16000)throw new RuntimeException('Locución no disponible.');
  return array_values(unpack('v*',$raw));
 }finally{@unlink($tmp);}
}
function avatar_lip_audio_match(array $a,array $b):float {
 $n=min(count($a),count($b));if($n<8000||abs(count($a)-count($b))>2400)return 0;
 $best=0.0;
 for($shift=-400;$shift<=400;$shift+=16){
  $xy=0.0;$xx=0.0;$yy=0.0;$start=max(0,-$shift);$end=min(count($a),count($b)-$shift);
  for($i=$start;$i<$end;$i+=8){$x=$a[$i];$y=$b[$i+$shift];if($x>32767)$x-=65536;if($y>32767)$y-=65536;$xy+=$x*$y;$xx+=$x*$x;$yy+=$y*$y;}
  if($xx>1e8&&$yy>1e8)$best=max($best,$xy/sqrt($xx*$yy));
 }
 return $best;
}
function avatar_lip_result_quality(array $cfg,string $path,array $a,array $out):array {
 if(($out['engine']??'')!==AVATAR_LIP_ENGINE)throw new RuntimeException('El worker no acredita el motor solicitado.');
 $streams=media_streams((string)($cfg['ffprobe_binary']??'/usr/bin/ffprobe'),$path);
 if(($streams['audio']['codec']??'')!=='aac'||abs($streams['duration']-$a['duration'])>.25)throw new RuntimeException('El vídeo no conserva la duración de la locución.');
 $q=neural_quality_inspect($cfg,$path,'video',['camera_motion_check'=>true]);
 $ffmpeg=(string)($cfg['ffmpeg_binary']??'/usr/bin/ffmpeg');
 $match=avatar_lip_audio_match(avatar_lip_pcm($ffmpeg,$a['audio']['path']),avatar_lip_pcm($ffmpeg,$path));
 if($match<.80)throw new RuntimeException('La locución del resultado no coincide con el original.');
 return $q+['audio_waveform_match'=>round($match,3),'audio_stream_verified'=>true,'lip_sync_assessment'=>'human_review_required'];
}
