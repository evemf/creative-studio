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
 'product'=>'Natural demonstrator, eyes alternate between the object and camera, purposeful gestures, accurate object handling.',
 'fashion'=>'Full-body fashion presenter, balanced stance, subtle weight shifts, relaxed shoulders, intentional hand gestures showing the outfit, occasional natural glance and return to camera. Preserve garments, seams, accessories, hands and feet; no spontaneous wardrobe changes within the shot.'];
 $action=trim($action);if(!isset($styles[$style])||!preg_match('//u',$action)||mb_strlen($action)<3||mb_strlen($action)>1000)throw new InvalidArgumentException('Describe la actuación y elige una interpretación válida.');
 return 'Preserve the adult subject identity, face and body proportions from the reference. '.$styles[$style].' Natural physically plausible motion, consistent appearance, stable framing and temporal anatomy. Keep the whole face visible, lips unobstructed. Retain the reference framing, camera position, background geometry, lighting direction, wardrobe and accessories throughout the take unless explicitly directed otherwise. Do not zoom or crop the body to simulate motion. Avoid frozen expression, repetitive nodding, exaggerated gestures, rubber-like anatomy, duplicated features and camera-only motion. Performance direction: '.$action;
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

/** A generated still belongs to this identity and actor, not just to the tenant. */
function avatar_scene_reference(PDO $db,int $tenant,int $brand,int $avatar,int $actor,int $resource,?string $expected=null):array {
 avatar_video_reference($db,$tenant,$brand,$avatar,$actor);
 $q=$db->prepare("SELECT r.*,j.params FROM brand_resources r JOIN image_jobs j ON j.result_resource_id=r.id AND j.tenant_id=r.tenant_id AND j.brand_id=r.brand_id WHERE r.id=? AND r.tenant_id=? AND r.brand_id=? AND j.user_id=? AND j.status='completed' AND JSON_UNQUOTE(JSON_EXTRACT(j.params,'$.avatar_id'))=? AND r.mime IN ('image/jpeg','image/png')");
 $q->execute([$resource,$tenant,$brand,$actor,(string)$avatar]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=asset_root().'/'.$r['filename'])||filesize($path)!==(int)$r['bytes']||filesize($path)>12*1024*1024)throw new InvalidArgumentException('Escena de esta identidad no disponible.');
 $params=json_decode($r['params'],true,32,JSON_THROW_ON_ERROR);
 avatar_job_references($db,$tenant,$brand,$avatar,$params['avatar_hashes']??[]);
 $prov=json_decode($r['provenance']??'{}',true)?:[];
 if((int)($prov['avatar_id']??0)!==$avatar||(($prov['identity_check']['status']??'')==='checked'&&($prov['identity_check']['match']??false)!==true))throw new InvalidArgumentException('El resultado no supera la comprobación de identidad.');
 $sha=hash_file('sha256',$path);
 if($expected!==null&&!hash_equals($expected,$sha))throw new InvalidArgumentException('La escena autorizada ha cambiado.');
 return ['path'=>$path,'sha'=>$sha,'mime'=>$r['mime']];
}
function avatar_scene_prompt(string $setting,string $framing,string $wardrobe):string {
 $setting=trim($setting);$wardrobe=trim($wardrobe);
 $frames=['medium'=>'Medium shot, waist up','close'=>'Natural close-up, shoulders and head','seated'=>'Seated medium shot with hands visible','standing'=>'Standing three-quarter body shot','full'=>'Full-length head-to-toe portrait, both shoes and hands visible, comfortable headroom and floor margin'];
 if(!isset($frames[$framing])||!preg_match('//u',$setting.$wardrobe)||mb_strlen($setting)<3||mb_strlen($setting)>500||mb_strlen($wardrobe)>200)throw new InvalidArgumentException('Describe el escenario y elige un plano.');
 return 'Photorealistic cinematic vertical frame of the exact consenting adult in the reference portraits. Preserve facial identity, hair, age, body proportions and skin texture. '.$frames[$framing].', clear unobstructed face looking toward camera, realistic hands, natural lighting and depth of field. Retain the specified camera, set geometry, lens perspective and lighting for subsequent takes; realistic clothing drape, contact shadows and fabric detail. Scene: '.$setting.'. Wardrobe: '.($wardrobe?:'consistent with reference').'. No lettering, no captions or watermark.';
}
function avatar_scene_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $avatar,int $actor,string $setting,string $framing,string $wardrobe,bool $consent):int {
 if(!$consent)throw new InvalidArgumentException('Confirma la autorización de imagen.');
 avatar_video_reference($db,$tenant,$brand,$avatar,$actor);
 require_once __DIR__.'/ImageEngine.php';
 return image_job_enqueue($db,$cfg,$tenant,$brand,$actor,['operation'=>'reference','prompt'=>avatar_scene_prompt($setting,$framing,$wardrobe),'width'=>720,'height'=>1280],$avatar);
}
function avatar_scene_motion_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $avatar,int $actor,int $scene,string $action,string $style,bool $consent,string $nonce):int {
 require_once __DIR__.'/NeuralJobs.php';
 if(!$consent||!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new InvalidArgumentException('Confirma que has revisado la escena y autorizas su animación.');
 $front=avatar_video_reference($db,$tenant,$brand,$avatar,$actor);$ref=avatar_scene_reference($db,$tenant,$brand,$avatar,$actor,$scene);
 if($why=neural_video_blocker($db,$cfg,'standard'))throw new InvalidArgumentException($why);
 $db->beginTransaction();try{
 $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
 $id=neural_job_enqueue($db,$tenant,$brand,$actor,avatar_performance_prompt($action,$style),'standard',$scene,'avatar-scene:'.$actor.':'.$avatar.':'.$scene.':'.$nonce);
 $q=$db->prepare('UPDATE neural_jobs SET avatar_id=?,avatar_reference_sha=?,avatar_scene_sha=?,avatar_video_consent_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND brand_id=? AND user_id=? AND avatar_id IS NULL');
 $q->execute([$avatar,$front['sha'],$ref['sha'],$id,$tenant,$brand,$actor]);
 if($q->rowCount())audit($db,$actor,$tenant,'avatar.scene_motion','avatar:'.$avatar,['job'=>$id,'scene'=>$scene,'consent'=>AVATAR_VIDEO_CONSENT]);
 $db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
