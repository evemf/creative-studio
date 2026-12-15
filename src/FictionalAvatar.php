<?php
declare(strict_types=1);
/** Original fictional adults: deliberately separate from personal identity/consent records. */
require_once __DIR__.'/ImageEngine.php';
function fictional_avatar_request(string $description,string $format,int $reference=0):array {
 $description=trim($description);
 if(!preg_match('//u',$description)||mb_strlen($description)<3||mb_strlen($description)>1100)throw new InvalidArgumentException('Describe el personaje o la escena (3–1100 caracteres).');
 $sizes=['portrait'=>[1024,1280],'story'=>[720,1280],'square'=>[1024,1024]];
 if(!isset($sizes[$format]))throw new InvalidArgumentException('Formato no válido.');
 [$w,$h]=$sizes[$format];
 $prompt=$reference?'Photorealistic commercial photograph of the same original fictional adult shown in the supplied synthetic portrait. Preserve face shape, proportions, age and distinctive facial features. Change the setting, clothes or expression only as requested.':'Create an original fictional adult human character, not based on a real or recognizable person. Photorealistic portrait, natural skin texture, plausible anatomy, distinct coherent facial features, natural expression, professional lighting.';
 $req=['operation'=>$reference?'reference':'generate','prompt'=>$prompt.' No text, logo or watermark. Art direction: '.$description,'width'=>$w,'height'=>$h,'slot'=>$reference?'avatar-fiction-scene':'avatar-fiction'];
 if($reference)$req['references']=[$reference];
 return $req;
}
function fictional_avatar_enqueue(PDO $db,array $config,int $tenant,int $brand,int $actor,string $description,string $format,int $reference,bool $confirmed):int {
 if(!$confirmed)throw new InvalidArgumentException('Confirma que se trata de un personaje ficticio adulto, sin imitar a una persona real.');
 if($reference){
  $q=$db->prepare("SELECT 1 FROM image_jobs WHERE tenant_id=? AND brand_id=? AND user_id=? AND slot='avatar-fiction' AND status='completed' AND result_resource_id=?");
  $q->execute([$tenant,$brand,$actor,$reference]);
  if(!$q->fetchColumn())throw new InvalidArgumentException('Selecciona uno de tus retratos ficticios generados en esta marca.');
 }
 return image_job_enqueue($db,$config,$tenant,$brand,$actor,fictional_avatar_request($description,$format,$reference));
}
function fictional_avatar_jobs(PDO $db,int $tenant,int $brand,int $actor):array {
 $q=$db->prepare("SELECT id,slot,status,error,result_resource_id,prompt FROM image_jobs WHERE tenant_id=? AND brand_id=? AND user_id=? AND slot IN ('avatar-fiction','avatar-fiction-scene') ORDER BY id DESC LIMIT 40");
 $q->execute([$tenant,$brand,$actor]);return $q->fetchAll();
}
function fictional_avatar_roots(PDO $db,int $tenant,int $brand,int $actor):array {
 $q=$db->prepare("SELECT j.id,j.result_resource_id FROM image_jobs j JOIN brand_resources r ON r.id=j.result_resource_id AND r.tenant_id=j.tenant_id AND r.brand_id=j.brand_id WHERE j.tenant_id=? AND j.brand_id=? AND j.user_id=? AND j.slot='avatar-fiction' AND j.status='completed' ORDER BY j.id DESC LIMIT 100");
 $q->execute([$tenant,$brand,$actor]);return $q->fetchAll();
}
