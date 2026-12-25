<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/MediaTools.php';
function screen_capture_store(PDO $db,int $tenant,int $brand,int $actor,string $input):int{
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no disponible.');
 $q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 $size=filesize($input);if(!$size||$size>52428800)throw new InvalidArgumentException('Máximo 50 MiB.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($input);if(!in_array($mime,['image/png','video/webm','video/mp4'],true))throw new InvalidArgumentException('Formato de captura no admitido.');
 asset_require_space(160*1024*1024);
 $converted=null;$target=null;$committed=false;$locked=false;
 try{
  if($mime==='image/png'){asset_type($input);$file=$input;$extension='png';}
  else{
   $q=$db->query("SELECT GET_LOCK('studio_capture_convert',0)");if((int)$q->fetchColumn()!==1)throw new InvalidArgumentException('Hay otra conversión en curso. Descarga el archivo o vuelve a intentar guardarlo.');$locked=true;
   $probe=media_streams('/usr/bin/ffprobe',$input);if(!$probe['video']||$probe['duration']<=0||$probe['duration']>301||$probe['video']['width']*$probe['video']['height']>16777216)throw new InvalidArgumentException('Captura de vídeo inválida o superior a cinco minutos.');
   $converted=tempnam(sys_get_temp_dir(),'studio-capture-');if(!$converted)throw new RuntimeException('Almacenamiento temporal no disponible.');
   media_ffmpeg('/usr/bin/ffmpeg',['-protocol_whitelist','file,pipe','-i',$input,'-map','0:v:0','-map','0:a:0?','-vf',"scale='min(1920,iw)':'min(1080,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2",'-r','30','-c:v','libx264','-preset','veryfast','-threads','2','-crf','25','-pix_fmt','yuv420p','-c:a','aac','-b:a','128k','-fs','52428800','-movflags','+faststart','-f','mp4',$converted],110);
   $file=$converted;$mime=asset_type($file);$extension='mp4';$out=media_streams('/usr/bin/ffprobe',$file);if($mime!=='video/mp4'||($out['video']['codec']??'')!=='h264'||abs($out['duration']-$probe['duration'])>1.5)throw new InvalidArgumentException('Conversión incompleta. Descarga la grabación original.');
  }
  clearstatcache(true,$file);$size=filesize($file);if(!$size||$size>52428800)throw new InvalidArgumentException('La captura supera 50 MiB.');
  $db->beginTransaction();$q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
  if(!is_dir(asset_root())&&!mkdir(asset_root(),0700,true))throw new RuntimeException('Almacenamiento no disponible.');
  $name=bin2hex(random_bytes(24));$target=asset_root().'/'.$name;if(!copy($file,$target)||!chmod($target,0600))throw new RuntimeException('No se pudo almacenar.');
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,'captura-'.gmdate('Ymd-His').'.'.$extension,$mime,$size,json_encode(['origin'=>'manual_upload','capture_source'=>'screen','library_keep'=>true,'rights_review_required'=>true,'captured_by'=>$actor],JSON_THROW_ON_ERROR)]);
  $id=(int)$db->lastInsertId();audit($db,$actor,$tenant,'resource.screen_capture','resource:'.$id);$db->commit();$committed=true;return $id;
 }finally{if($db->inTransaction())$db->rollBack();if(!$committed&&$target&&is_file($target))unlink($target);if($converted&&is_file($converted))unlink($converted);if($locked)$db->query("SELECT RELEASE_LOCK('studio_capture_convert')");}
}
