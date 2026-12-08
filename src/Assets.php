<?php
declare(strict_types=1);
function asset_root():string {$c=function_exists('studio_setting')?studio_setting('asset_root',''):'';return is_string($c)&&$c!==''?rtrim($c,'/'):dirname(__DIR__).'/private-assets';}
// Local filesystem, no external storage service or per-tenant byte quota.
function asset_require_space(int $bytes):void {
 if($bytes<=0)throw new InvalidArgumentException('Archivo vacío');
 $root=asset_root(); $free=disk_free_space(is_dir($root)?$root:dirname($root));
 if($free===false||$free<$bytes+104857600)throw new RuntimeException('Espacio insuficiente en el servidor (reserva de seguridad: 100 MB)');
}
function asset_type(string $path):string {$mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);if(!in_array($mime,['image/jpeg','image/png','video/mp4'],true))throw new InvalidArgumentException('Solo JPEG, PNG y MP4');if(str_starts_with($mime,'image/')){$dim=@getimagesize($path);if(!$dim||$dim[0]<1||$dim[1]<1||$dim[0]*$dim[1]>40000000)throw new InvalidArgumentException('Imagen inválida o demasiado grande');}return $mime;}
function library_asset_type(string $path):string { $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path); if(in_array($mime,['audio/mpeg','audio/wav','audio/x-wav','audio/mp4','audio/x-m4a','audio/ogg','audio/webm','audio/aac'],true))return $mime;return asset_type($path); }
function asset_upload(PDO $db,int $tenant,int $post,array $files):void {
 $db->beginTransaction();$written=[];try{
 $s=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Cliente no disponible');
 $s=$db->prepare("SELECT id FROM publications WHERE id=? AND tenant_id=? AND status='draft' FOR UPDATE");$s->execute([$post,$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Solo borradores propios');
 
 $s=$db->prepare('SELECT COALESCE(MAX(position),0),COUNT(*) FROM publication_assets WHERE publication_id=?');$s->execute([$post]);[$pos,$count]=$s->fetch(PDO::FETCH_NUM);
 $root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible');
 foreach($files['tmp_name']??[] as $i=>$tmp){if(($files['error'][$i]??1)!==UPLOAD_ERR_OK||!is_uploaded_file($tmp))throw new InvalidArgumentException('Subida incompleta');$size=filesize($tmp);if(!$size||$size>50*1024*1024||++$count>10)throw new InvalidArgumentException('Límite de archivos o almacenamiento');asset_require_space($size);$mime=asset_type($tmp);$name=bin2hex(random_bytes(24));$path=$root.'/'.$name;if(!move_uploaded_file($tmp,$path))throw new RuntimeException('No se pudo guardar');$written[]=$path;$db->prepare('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,?)')->execute([$post,$tenant,$name,$mime,$size,++$pos]);}
 $db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();foreach($written as $p)unlink($p);throw $e;}}
function asset_list(PDO $db,int $tenant,int $post):array {$s=$db->prepare('SELECT * FROM publication_assets WHERE tenant_id=? AND publication_id=? ORDER BY position,id');$s->execute([$tenant,$post]);return $s->fetchAll();}
function asset_attach_library(PDO $db,int $tenant,int $post,int $resource):void {$db->beginTransaction();try{$s=$db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);$s=$db->prepare("SELECT r.* FROM brand_resources r JOIN publications p ON p.brand_id=r.brand_id AND p.tenant_id=r.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.status='draft' AND r.id=? FOR UPDATE");$s->execute([$post,$tenant,$resource]);$r=$s->fetch();if(!$r||!in_array($r['mime'],['image/jpeg','image/png','video/mp4'],true)||!is_file(asset_root().'/'.$r['filename']))throw new InvalidArgumentException('Recurso no disponible');$s=$db->prepare('SELECT COUNT(*),COALESCE(MAX(position),0) FROM publication_assets WHERE publication_id=?');$s->execute([$post]);[$count,$pos]=$s->fetch(PDO::FETCH_NUM);if($count>=10)throw new InvalidArgumentException('Máximo 10 recursos');$db->prepare('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,?)')->execute([$post,$tenant,$r['filename'],$r['mime'],$r['bytes'],$pos+1]);$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}}
