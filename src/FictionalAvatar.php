<?php
declare(strict_types=1);
/** Original fictional adults: deliberately separate from personal identity/consent records. */
require_once __DIR__.'/ImageEngine.php';
function fictional_avatar_request(string $description,string $format,int $reference=0,array $direction=[]):array {
 $description=trim($description);
 if(!preg_match('//u',$description)||mb_strlen($description)<3||mb_strlen($description)>1100)throw new InvalidArgumentException('Describe el personaje o la escena (3–1100 caracteres).');
 $sizes=['portrait'=>[1024,1280],'story'=>[720,1280],'square'=>[1024,1024]];
 if(!isset($sizes[$format]))throw new InvalidArgumentException('Formato no válido.');
 [$w,$h]=$sizes[$format];
 $direction=fictional_avatar_art_direction($direction);
 $prompt=$reference?'Photorealistic commercial photograph of the same original fictional adult shown in the supplied synthetic portrait. Preserve facial geometry, body proportions, age, hair, eye color and distinctive features. Change only requested elements; preserve unchanged camera perspective, lighting, background geometry and clothing.':'Create an original fictional adult human character, not based on a real or recognizable person. Photorealistic portrait, natural skin texture, plausible anatomy, distinct coherent facial features, natural expression, professional lighting, realistic skin pores, plausible hands and clothing texture.';
 $req=['operation'=>$reference?'reference':'generate','prompt'=>$prompt.' No text, logo or watermark. Art direction: '.$description.$direction,'width'=>$w,'height'=>$h,'slot'=>$reference?'avatar-fiction-scene':'avatar-fiction'];
 if(mb_strlen($req['prompt'])>2000)throw new InvalidArgumentException('Reduce la descripción o la dirección artística para no superar los 2000 caracteres del motor.');
 if($reference)$req['references']=[$reference];
 return $req;
}
/** Structured camera and styling direction shared by new characters and wardrobe variants. */
function fictional_avatar_art_direction(array $direction):string {
 $frames=['auto'=>'','close'=>'Head and shoulders portrait, face fully visible','medium'=>'Waist-up shot with hands visible','full'=>'Full-length head-to-toe shot, both shoes visible, generous headroom and floor margin, natural perspective'];
 $frame=$direction['framing']??'auto';
 if(!is_string($frame)||!isset($frames[$frame]))throw new InvalidArgumentException('Encuadre no válido.');
 $parts=[];if($frames[$frame]!=='')$parts[]=$frames[$frame];
 foreach(['setting'=>'Fixed set and lighting','wardrobe'=>'Wardrobe and accessories'] as $key=>$label){
  $value=$direction[$key]??'';
  if(!is_string($value)||!preg_match('//u',$value)||mb_strlen($value)>200)throw new InvalidArgumentException('Dirección artística no válida.');
  if(trim($value)!=='')$parts[]=$label.': '.trim($value);
 }
 return $parts?'. '.implode('. ',$parts).'. Keep the same identity and retain every unspecified visual element. Natural fabric drape, plausible anatomy, no beauty-filter smoothing.':'';
}
function fictional_avatar_enqueue(PDO $db,array $config,int $tenant,int $brand,int $actor,string $description,string $format,int $reference,bool $confirmed,array $direction=[],int $priorScene=0):int {
 if(!$confirmed)throw new InvalidArgumentException('Confirma que se trata de un personaje ficticio adulto, sin imitar a una persona real.');
 if($reference){
  $q=$db->prepare("SELECT 1 FROM image_jobs WHERE tenant_id=? AND brand_id=? AND user_id=? AND slot='avatar-fiction' AND status='completed' AND result_resource_id=?");
  $q->execute([$tenant,$brand,$actor,$reference]);
  if(!$q->fetchColumn())throw new InvalidArgumentException('Selecciona uno de tus retratos ficticios generados en esta marca.');
 }
 $req=fictional_avatar_request($description,$format,$reference,$direction);
 if($priorScene){
  if(!$reference||$priorScene===$reference||fictional_avatar_root_id($db,$tenant,$brand,$actor,$priorScene)!==$reference)throw new InvalidArgumentException('La escena anterior debe pertenecer al mismo personaje.');
  $req['references']=[$reference,$priorScene];
  $req['prompt'].=' The first image defines identity; the second defines the existing scene, exact camera, background and lighting. Make only the requested change.';
  if(mb_strlen($req['prompt'])>2000)throw new InvalidArgumentException('Reduce la descripción para reutilizar la escena.');
 }
 return image_job_enqueue($db,$config,$tenant,$brand,$actor,$req);
}
function fictional_avatar_jobs(PDO $db,int $tenant,int $brand,int $actor):array {
 $q=$db->prepare("SELECT id,slot,status,error,result_resource_id,prompt FROM image_jobs WHERE tenant_id=? AND brand_id=? AND user_id=? AND slot IN ('avatar-fiction','avatar-fiction-scene') ORDER BY id DESC LIMIT 40");
 $q->execute([$tenant,$brand,$actor]);return $q->fetchAll();
}
function fictional_avatar_roots(PDO $db,int $tenant,int $brand,int $actor):array {
 $q=$db->prepare("SELECT j.id,j.result_resource_id FROM image_jobs j JOIN brand_resources r ON r.id=j.result_resource_id AND r.tenant_id=j.tenant_id AND r.brand_id=j.brand_id WHERE j.tenant_id=? AND j.brand_id=? AND j.user_id=? AND j.slot='avatar-fiction' AND j.status='completed' ORDER BY j.id DESC LIMIT 100");
 $q->execute([$tenant,$brand,$actor]);return $q->fetchAll();
}

/** Trace a generated scene to its original fictional identity using stored job references. */
function fictional_avatar_root_id(PDO $db,int $tenant,int $brand,int $actor,int $resource):int {
 fictional_avatar_reference($db,$tenant,$brand,$actor,$resource);
 $q=$db->prepare("SELECT slot,params FROM image_jobs WHERE result_resource_id=? AND tenant_id=? AND brand_id=? AND user_id=? AND status='completed' AND slot IN ('avatar-fiction','avatar-fiction-scene') ORDER BY id DESC LIMIT 1");
 $q->execute([$resource,$tenant,$brand,$actor]);$row=$q->fetch(PDO::FETCH_ASSOC);
 if(!$row)throw new InvalidArgumentException('Personaje no disponible.');
 if($row['slot']==='avatar-fiction')return $resource;
 $params=json_decode($row['params'],true,32,JSON_THROW_ON_ERROR);
 $root=(int)($params['references'][0]??0);
 if($root<1||$root===$resource)throw new InvalidArgumentException('No se puede verificar el personaje original.');
 $q->execute([$root,$tenant,$brand,$actor]);$origin=$q->fetch(PDO::FETCH_ASSOC);
 if(!$origin||$origin['slot']!=='avatar-fiction')throw new InvalidArgumentException('No se puede verificar el personaje original.');
 fictional_avatar_reference($db,$tenant,$brand,$actor,$root);
 return $root;
}

/** A fictional identity must originate from the actor's completed fictional-image job. */
function fictional_avatar_reference(PDO $db,int $tenant,int $brand,int $actor,int $resource,?string $expected=null):array {
 $q=$db->prepare("SELECT r.filename,r.bytes,r.mime FROM brand_resources r JOIN image_jobs j ON j.result_resource_id=r.id AND j.tenant_id=r.tenant_id AND j.brand_id=r.brand_id JOIN users u ON u.id=j.user_id AND u.tenant_id=j.tenant_id AND u.active=1 JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE r.id=? AND r.tenant_id=? AND r.brand_id=? AND j.user_id=? AND j.slot IN ('avatar-fiction','avatar-fiction-scene') AND j.status='completed' AND r.mime IN ('image/png','image/jpeg')");
 $q->execute([$resource,$tenant,$brand,$actor]);$r=$q->fetch();
 if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=asset_root().'/'.$r['filename']))throw new InvalidArgumentException('Referencia ficticia no disponible.');
 $sha=hash_file('sha256',$path);if(!$sha||($expected!==null&&!hash_equals($expected,$sha))||filesize($path)!==(int)$r['bytes']||filesize($path)>12*1024*1024)throw new InvalidArgumentException('Referencia alterada o demasiado grande.');
 return ['path'=>$path,'sha'=>$sha];
}
function fictional_avatar_video_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $actor,int $reference,string $action,string $style,string $preset,bool $consent,string $nonce):int {
 require_once __DIR__.'/NeuralJobs.php';require_once __DIR__.'/AvatarVideo.php';
 if(!$consent||!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new InvalidArgumentException('Autoriza la animación del personaje ficticio.');
 $ref=fictional_avatar_reference($db,$tenant,$brand,$actor,$reference);
 if($why=neural_video_blocker($db,$cfg,$preset))throw new InvalidArgumentException($why);
 $prompt=avatar_performance_prompt($action,$style);
 $db->beginTransaction();try{
 $id=neural_job_enqueue($db,$tenant,$brand,$actor,$prompt,$preset,$reference,'fictional-video:'.$actor.':'.$nonce);
 $db->prepare('UPDATE neural_jobs SET fictional_reference_id=?,fictional_reference_sha=?,avatar_video_consent_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND brand_id=? AND user_id=? AND fictional_reference_id IS NULL')->execute([$reference,$ref['sha'],$id,$tenant,$brand,$actor]);
 audit($db,$actor,$tenant,'avatar.fictional_video_consent','resource:'.$reference,['job'=>$id]);$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function fictional_avatar_video_jobs(PDO $db,int $tenant,int $brand,int $actor):array {
 $q=$db->prepare("SELECT id,status,error,result_resource_id,workflow,fictional_reference_id FROM neural_jobs WHERE tenant_id=? AND brand_id=? AND user_id=? AND fictional_reference_id IS NOT NULL ORDER BY id DESC LIMIT 40");$q->execute([$tenant,$brand,$actor]);return $q->fetchAll();
}
