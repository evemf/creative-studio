<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
function office_avatar_names():array{return [1=>'Eve',2=>'Gina',3=>'Miriam',4=>'Laura',5=>'Laia',6=>'Eloy',7=>'Aleix',8=>'Toni',9=>'Sergi',10=>'Gerard',11=>'Neutro',12=>'Neutro azul',13=>'Tyshae'];}
function office_avatar_slots():array{return ['portrait'=>'Retrato','standing'=>'De pie','seat1'=>'Sentado 1','seat2'=>'Sentado 2','seat3'=>'Sentado 3','seat4'=>'Sentado 4','walking'=>'Caminando','rest'=>'Descanso','smile'=>'Sonrisa','focused'=>'Concentración','surprise'=>'Sorpresa','outfit1'=>'Vestuario 1','outfit2'=>'Vestuario 2'];}
function office_avatar_required():array{return ['portrait','standing','seat1','seat2','seat3','seat4'];}
function office_avatar_key(int $id,string $slot):void{if(!isset(office_avatar_names()[$id],office_avatar_slots()[$slot]))throw new InvalidArgumentException('Personaje o pose no válidos');}
function office_avatar_path(string $hash):string{if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new InvalidArgumentException('Imagen inválida');return asset_root().'/office-avatar-assets/'.$hash.'.png';}
function office_avatar_manifest(PDO $db,string $column='active_hash'):array {
 if(!in_array($column,['active_hash','draft_hash'],true))throw new InvalidArgumentException('Versión inválida');
 $out=[];foreach($db->query("SELECT avatar_id,slot,$column AS hash FROM office_avatar_assets WHERE $column IS NOT NULL") as $r){
  if(isset(office_avatar_names()[(int)$r['avatar_id']],office_avatar_slots()[$r['slot']])&&preg_match('/^[a-f0-9]{64}$/D',$r['hash']))$out[(int)$r['avatar_id']][$r['slot']]=$r['hash'];
 }return $out;
}
/** Tyshae joined later: collections of the original twelve stay valid and fall back to her shipped artwork. */
function office_avatar_complete(array $manifest):bool{foreach(office_avatar_names() as $id=>$name)if($id!==13||!empty($manifest[13]))foreach(office_avatar_required() as $slot)if(empty($manifest[$id][$slot]))return false;return true;}
function office_avatar_upload(PDO $db,int $id,string $slot,array $file):void{
 office_avatar_key($id,$slot);$tmp=$file['tmp_name']??'';
 if(($file['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($tmp)||filesize($tmp)>4*1024*1024)throw new InvalidArgumentException('Sube un PNG de hasta 4 MB.');
 $dim=@getimagesize($tmp);if(!$dim||$dim['mime']!=='image/png'||min($dim[0],$dim[1])<128||max($dim[0],$dim[1])>1600)throw new InvalidArgumentException('PNG válido de 128–1600 px por lado.');
 $im=@imagecreatefrompng($tmp);if(!$im)throw new InvalidArgumentException('PNG no legible.');
 $canvas=imagecreatetruecolor($dim[0],$dim[1]);imagealphablending($canvas,false);imagesavealpha($canvas,true);imagecopy($canvas,$im,0,0,0,0,$dim[0],$dim[1]);imagedestroy($im);
 $transparent=0;$visible=0;for($y=0;$y<$dim[1];$y+=max(1,(int)floor($dim[1]/100)))for($x=0;$x<$dim[0];$x+=max(1,(int)floor($dim[0]/100))){$a=(imagecolorat($canvas,$x,$y)>>24)&127;if($a>=120)$transparent++;if($a<110)$visible++;}
 if($transparent<10||$visible<10){imagedestroy($canvas);throw new InvalidArgumentException('La imagen debe tener fondo realmente transparente y un personaje visible.');}
 ob_start();imagepng($canvas);$bytes=ob_get_clean();imagedestroy($canvas);if(!is_string($bytes)||$bytes==='')throw new RuntimeException('No se pudo preparar la imagen');
 asset_require_space(strlen($bytes));$hash=hash('sha256',$bytes);$path=office_avatar_path($hash);$dir=dirname($path);if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Almacenamiento no disponible');
 if(!is_file($path)){ $temp=tempnam($dir,'upload-');if(!$temp)throw new RuntimeException('Temporal no disponible');try{if(file_put_contents($temp,$bytes)!==strlen($bytes)||!rename($temp,$path))throw new RuntimeException('No se pudo guardar');}finally{if(is_file($temp))unlink($temp);}}
 $db->prepare('INSERT INTO office_avatar_assets(avatar_id,slot,draft_hash) VALUES(?,?,?) ON DUPLICATE KEY UPDATE draft_hash=VALUES(draft_hash)')->execute([$id,$slot,$hash]);
}
function office_avatar_release(PDO $db):void{
 $db->beginTransaction();try{
 $db->query('SELECT avatar_id,slot FROM office_avatar_assets FOR UPDATE')->fetchAll();$m=office_avatar_manifest($db,'draft_hash');
 if(!office_avatar_complete($m))throw new InvalidArgumentException('Completa las seis poses esenciales de cada personaje antes de activar la colección.');
 foreach($m as $slots)foreach($slots as $hash)if(!is_file(office_avatar_path($hash)))throw new InvalidArgumentException('Falta un archivo de la colección');
 $db->exec('UPDATE office_avatar_assets SET active_hash=draft_hash');$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** Inventory of shipped artwork, independent of the database upload collection.
 * Filenames are discovered only in the known avatar asset directories. */
function office_avatar_inventory(?string $root=null):array {
 $root=$root??dirname(__DIR__).'/public/visual';$out=[];
 foreach(office_avatar_names() as $id=>$name){
  $paths=[];foreach(["avatars/$id/*.webp","avatars/$id/wardrobe/*/*.webp"] as $pattern)foreach(glob($root.'/'.$pattern)?:[] as $path){
   $relative=substr($path,strlen($root)+1);
   if(!is_file($path)||!preg_match('~^(?:[a-z0-9-]+/)*[a-z0-9-]+\.(?:png|webp|gif|jpe?g|svg)$~D',$relative))continue;
   $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));$dim=@getimagesize($path);$animated=$ext==='gif';
   if($ext==='webp'){$head=@file_get_contents($path,false,null,0,21);$animated=is_string($head)&&strlen($head)===21&&substr($head,12,4)==='VP8X'&&(ord($head[20])&2)!==0;}
   $paths[$relative]=['url'=>'visual/'.$relative.'?v='.(int)filemtime($path),'file'=>$relative,'format'=>strtoupper($ext),'animated'=>$animated,'width'=>$dim?(int)$dim[0]:null,'height'=>$dim?(int)$dim[1]:null];
  }ksort($paths);$out[$id]=array_values($paths);
 }return $out;
}
