<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
function reference_media_path(PDO $db,int $tenant,int $brand,int $id):string {
 $s=$db->prepare('SELECT filename FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN (\'image/jpeg\',\'image/png\')');$s->execute([$id,$tenant,$brand]);$name=$s->fetchColumn();
 if(!is_string($name)||basename($name)!==$name)throw new RuntimeException('Referencia no disponible');
 $path=asset_root().'/'.$name;if(!is_file($path)||filesize($path)>20*1024*1024||!str_starts_with(asset_type($path),'image/'))throw new RuntimeException('Referencia inválida');return $path;
}
function reference_media_graph(array $graph,string $name):array {
 if(!preg_match('/^studio-[a-f0-9]{32}\.png$/D',$name))throw new InvalidArgumentException('Nombre remoto inválido');$count=0;
 foreach($graph as &$node){foreach($node['inputs'] as &$value){if($value==='__REFERENCE_IMAGE__'){if(($node['class_type']??'')!=='LoadImage')throw new InvalidArgumentException('Referencia requiere LoadImage');$value=$name;$count++;}}unset($value);}unset($node);
 if(!$count)throw new InvalidArgumentException('Workflow sin referencia');return $graph;
}
function reference_media_upload(array $r,string $path):string {
 $name='studio-'.bin2hex(random_bytes(16)).'.png';
 // Normalize JPEG/PNG to PNG, stripping metadata before transmission.
 if(!function_exists('imagecreatefromstring'))throw new RuntimeException('GD requerido para referencias');
 asset_type($path);$dim=getimagesize($path);if(!$dim||$dim[0]*$dim[1]>12000000)throw new RuntimeException('Referencia: máximo 12 megapíxeles');$im=imagecreatefromstring(file_get_contents($path));if(!$im)throw new RuntimeException('Imagen inválida');$tmp=tempnam(sys_get_temp_dir(),'studio-ref-');if($tmp===false)throw new RuntimeException('Temporal no disponible');
 try{imagealphablending($im,false);imagesavealpha($im,true);if(!imagepng($im,$tmp))throw new RuntimeException('No se pudo preparar referencia');$ch=curl_init($r['url'].'/upload/image');curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>media_gateway_headers($r),CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>['image'=>new CURLFile($tmp,'image/png',$name),'type'=>'input','overwrite'=>'false'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>60]);$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);if($status!==200||!is_string($raw))throw new RuntimeException('No se pudo cargar referencia');$out=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(($out['name']??'')!==$name||($out['subfolder']??'')!==''||($out['type']??'')!=='input')throw new RuntimeException('Respuesta de referencia inválida');return $name;}finally{unlink($tmp);imagedestroy($im);}
}
