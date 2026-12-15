<?php
declare(strict_types=1);
require_once __DIR__.'/AvatarIdentity.php';
require_once __DIR__.'/MediaTools.php';
const AVATAR_VIDEO_CONSENT='Confirmo que soy la persona adulta de la referencia y autorizo esta animación sintética para mi marca, incluido el envío de esta fotografía a RunPod para generar vídeo. Entiendo que no es una grabación real ni garantiza una identidad exacta.';
function avatar_video_reference(PDO $db,int $tenant,int $brand,int $avatar,int $actor,?string $expected=null):array {
 $q=$db->prepare("SELECT u.role,u.platform_admin FROM users u JOIN tenants t ON t.id=u.tenant_id AND t.active=1 WHERE u.id=? AND u.tenant_id=? AND u.active=1");
 $q->execute([$actor,$tenant]);$u=$q->fetch();
 if(!$u||(!$u['platform_admin']&&(ROLES[$u['role']]??0)<ROLES['editor']))throw new InvalidArgumentException('Usuario no autorizado.');
 $a=avatar_owned($db,$tenant,$brand,$avatar,$actor);
 if($a['revoked_at']!==null)throw new InvalidArgumentException('Identidad revocada.');
 $q=$db->prepare("SELECT * FROM avatar_references WHERE avatar_id=? AND pose='front'");$q->execute([$avatar]);$r=$q->fetch();
 if(!$r||($expected!==null&&!hash_equals($expected,(string)$r['sha256'])))throw new InvalidArgumentException('Falta la referencia frontal o ha cambiado.');
 return ['path'=>avatar_reference_file($r),'sha'=>(string)$r['sha256']];
}
function avatar_capture_video_frame(PDO $db,int $tenant,int $brand,int $avatar,int $actor,string $pose,array $upload,float $at,bool $consent):void {
 if(!$consent||!is_finite($at)||$at<0||$at>60)throw new InvalidArgumentException('Confirma que es tu imagen y selecciona un instante válido.');
 $a=avatar_owned($db,$tenant,$brand,$avatar,$actor);if($a['revoked_at']!==null)throw new InvalidArgumentException('Identidad revocada.');
 $input=$upload['tmp_name']??'';if(($upload['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($input)||filesize($input)>50*1024*1024)throw new InvalidArgumentException('Vídeo no válido (máximo 50 MB).');
 $info=media_streams('/usr/bin/ffprobe',$input);
 if(!$info['video']||!is_finite($info['duration'])||$info['duration']>60||$at>=$info['duration'])throw new InvalidArgumentException('Utiliza un vídeo de hasta 60 segundos y un instante dentro del clip.');
 if($info['video']['width']*$info['video']['height']>16000000)throw new InvalidArgumentException('Resolución excesiva.');
 $out=sys_get_temp_dir().'/studio-avatar-'.bin2hex(random_bytes(12)).'.jpg';
 try{
  media_ffmpeg('/usr/bin/ffmpeg',['-ss',(string)$at,'-i',$input,'-map','0:v:0','-frames:v','1','-an','-vf','scale=1600:1600:force_original_aspect_ratio=decrease','-q:v','2',$out],30);
  avatar_save_reference($db,$tenant,$brand,$avatar,$actor,$pose,$out);
 }finally{@unlink($out);}
}
function avatar_performance_prompt(string $action,string $style='natural'):string {
 $styles=['natural'=>'Relaxed, conversational delivery, soft breathing, occasional asynchronous blinks and small motivated gestures.',
 'teacher'=>'Warm, clear teacher-like delivery, a deliberate explanatory gesture, short natural pauses, attention to camera.',
 'story'=>'Engaged storytelling, subtle shifts of expression, a motivated glance and return to camera, controlled expressive hands.',
 'product'=>'Natural demonstrator, eyes alternate between the object and camera, purposeful gestures, accurate object handling.'];
 $action=trim($action);if(!isset($styles[$style])||!preg_match('//u',$action)||mb_strlen($action)<3||mb_strlen($action)>1000)throw new InvalidArgumentException('Describe la actuación y elige una interpretación válida.');
 return 'Preserve the adult subject identity, face and body proportions from the reference. '.$styles[$style].' Natural physically plausible motion, consistent appearance, stable framing and temporal anatomy. Keep the whole face visible, lips unobstructed. Avoid frozen expression, repetitive nodding, exaggerated gestures, rubber-like anatomy, duplicated features and camera-only motion. Performance direction: '.$action;
}
function avatar_video_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $avatar,int $actor,string $prompt,string $preset,bool $consent,string $style='natural'):int {
 require_once __DIR__.'/NeuralJobs.php';
 if(!$consent)throw new InvalidArgumentException('Autoriza expresamente la animación de tu imagen.');
 $ref=avatar_video_reference($db,$tenant,$brand,$avatar,$actor);
 $why=neural_video_blocker($db,$cfg,$preset);if($why!==null)throw new InvalidArgumentException($why);
 $prompt=trim($prompt);if(!preg_match('//u',$prompt)||mb_strlen($prompt)<3||mb_strlen($prompt)>1000)throw new InvalidArgumentException('Describe el movimiento (3–1000 caracteres).');
 $db->beginTransaction();try{
  $id=neural_job_enqueue($db,$tenant,$brand,$actor,avatar_performance_prompt($prompt,$style),$preset,null,'avatar:'.$avatar.':'.bin2hex(random_bytes(12)));
  $db->prepare('UPDATE neural_jobs SET avatar_id=?,avatar_reference_sha=?,avatar_video_consent_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND brand_id=?')->execute([$avatar,$ref['sha'],$id,$tenant,$brand]);
  audit($db,$actor,$tenant,'avatar.video_consent','avatar:'.$avatar,['job'=>$id,'consent'=>AVATAR_VIDEO_CONSENT,'sha256'=>$ref['sha']]);$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
