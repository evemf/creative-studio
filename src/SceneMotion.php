<?php
declare(strict_types=1);
require_once __DIR__.'/ImageEngine.php';
require_once __DIR__.'/MediaGeneration.php';
require_once __DIR__.'/LicenseRegistry.php';

/** Fixed internal endpoint; never accept an endpoint or token from the browser. */
function scene_request(string $operation,array $input):array {
 if(!in_array($operation,['segment','manual','render','neural-reference','cutout'],true))throw new InvalidArgumentException('Operación no válida');
 $token=(string)getenv('STUDIO_SCENE_MOTION_TOKEN');
 if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new RuntimeException('Configura el motor privado de segmentación.');
 $body=json_encode($input,JSON_THROW_ON_ERROR);
 if(strlen($body)>24*1024*1024)throw new InvalidArgumentException('Escena demasiado grande.');
 $ch=curl_init('http://eveliax-scene-motion:7860/'.$operation);$out='';
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$token],CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>240,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_WRITEFUNCTION=>static function($ch,$data)use(&$out){if(strlen($out)+strlen($data)>48*1024*1024)return 0;$out.=$data;return strlen($data);}]);
 try{$ok=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);}finally{curl_close($ch);}
 if(!$ok||$code!==200)throw new RuntimeException($code===400?'Imagen o máscaras no válidas.':'Motor de escenas ocupado o no disponible. Reintenta o usa una selección manual.');
 return json_decode($out,true,512,JSON_THROW_ON_ERROR);
}
function scene_source(PDO $db,int $tenant,int $brand,int $id):array {
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no disponible.');
 $q=$db->prepare("SELECT * FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime IN ('image/png','image/jpeg')");
 $q->execute([$tenant,$brand,$id]);$r=$q->fetch();
 if(!$r)throw new InvalidArgumentException('Imagen no disponible.');
 studio_license_assert_sources([studio_license_resource($r)]);
 $path=image_resource_path($db,$tenant,$brand,$id);$dim=getimagesize($path);
 if(!$dim||min($dim[0],$dim[1])<64||max($dim[0],$dim[1])>1920||filesize($path)>12*1024*1024)throw new InvalidArgumentException('Usa una imagen de 64 a 1920 píxeles por lado, máximo 12 MB.');
 return ['image'=>base64_encode(file_get_contents($path)),'width'=>$dim[0],'height'=>$dim[1],'hash'=>hash_file('sha256',$path)];
}
function scene_store_video(PDO $db,int $tenant,int $brand,int $source,string $encoded,array $layers):int {
 $bytes=base64_decode($encoded,true);
 if(!$bytes||strlen($bytes)>32*1024*1024)throw new RuntimeException('Vídeo inválido.');
 asset_require_space(strlen($bytes));$name=bin2hex(random_bytes(24));$path=asset_root().'/'.$name;
 if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($path,0600)){@unlink($path);throw new RuntimeException('No se pudo guardar el vídeo.');}
 try{
  if(asset_type($path)!=='video/mp4')throw new RuntimeException('Formato incorrecto.');
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,'Escena-'.$source.'.mp4','video/mp4',strlen($bytes),json_encode(['engine'=>'opencv-affine','generated'=>true,'neural'=>false,'reference_resource_id'=>$source,'rights_review_required'=>true,'motions'=>array_map(static fn($l)=>array_intersect_key($l,array_flip(['dx','dy','angle'])),$layers)],JSON_THROW_ON_ERROR)]);
  return (int)$db->lastInsertId();
 }catch(Throwable $e){@unlink($path);throw $e;}
}

/** Only same-capability, authorized VACE routes, sorted by aspect then quality.
 * Preflight failures are safe to fail over: no generation has been submitted. */
function scene_neural_route(array $cfg,int $w,int $h,array $excluded=[]):string {
 $candidates=[];
 foreach($cfg['media_routes']??[] as $id=>$r){
  if(empty($r['mask_conditioned'])||($r['workflow_builder']??'')!=='wan_vace'||in_array($id,$excluded,true))continue;
  try{$r=media_generation_config($cfg,'video',$id);compute_require_zero_charge($r);}catch(Throwable){continue;}
  $candidates[$id]=['kind'=>'video','reference'=>true,'authorized'=>true,'available'=>true,'cost_class'=>'self_hosted','capabilities'=>['mask_motion'],'quality'=>$r['quality_score']??50,'speed'=>$r['speed_score']??50,'fit_penalty'=>3000*abs(log(($r['width']/$r['height'])/($w/$h)))];
 }
 $ranked=creative_route_rank($candidates,'video',true,'quality','self_hosted',['mask_motion'],$excluded);
 $route=creative_route_preflight($ranked,static fn($id)=>media_neural_preflight($cfg,'video',$id)['ready_for_test']);
 if($route!==null)return $route;
 throw new RuntimeException('No hay ruta VACE compatible y verificada. La animación por capas sigue disponible; no se sustituirá por vídeo neuronal sin máscara.');
}
function scene_store_png(PDO $db,int $tenant,int $brand,int $source,string $encoded,string $purpose):int {
 $bytes=base64_decode($encoded,true);
 if(!$bytes||strlen($bytes)>12*1024*1024||(@getimagesizefromstring($bytes)['mime']??'')!=='image/png')throw new RuntimeException('PNG inválido.');
 return image_store_resource($db,$tenant,$brand,$bytes,'Escena-'.$source.'-'.$purpose,['engine'=>'scene-motion','generated'=>true,'purpose'=>$purpose,'reference_resource_id'=>$source,'rights_review_required'=>true]);
}

function scene_project_load(PDO $db,int $tenant,int $brand,int $user,int $source):array {
 if(!$source||!brand_access_allows($brand,'editor'))return [];
 $s=$db->prepare('SELECT document FROM scene_motion_projects WHERE tenant_id=? AND brand_id=? AND user_id=? AND source_id=?');$s->execute([$tenant,$brand,$user,$source]);
 $doc=$s->fetchColumn();
 return is_string($doc)?json_decode($doc,true,512,JSON_THROW_ON_ERROR):[];
}
function scene_project_save(PDO $db,int $tenant,int $brand,int $user,int $source,array $doc):void {
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no disponible.');
 $json=json_encode($doc,JSON_THROW_ON_ERROR);
 if(strlen($json)>9*1024*1024)throw new RuntimeException('Proyecto demasiado grande.');
 $db->prepare('INSERT INTO scene_motion_projects(tenant_id,brand_id,user_id,source_id,document) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)')->execute([$tenant,$brand,$user,$source,$json]);
}
