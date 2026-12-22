<?php
declare(strict_types=1);
require_once __DIR__.'/ImageEngine.php';
require_once __DIR__.'/MediaGeneration.php';
require_once __DIR__.'/LicenseRegistry.php';

/** Fixed internal endpoint; never accept an endpoint or token from the browser. */
function scene_request(string $operation,array $input):array {
 if(!in_array($operation,['segment','manual','render','neural-reference'],true))throw new InvalidArgumentException('Operación no válida');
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
