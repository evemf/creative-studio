<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';require __DIR__.'/../src/Assets.php';require __DIR__.'/../src/MediaTools.php';require_once __DIR__.'/../src/LicenseRegistry.php';require_once __DIR__.'/../src/BrandKit.php';
session_boot();if(($_SERVER['REQUEST_METHOD']??'GET')==='POST')auth_require_role(db(),'editor');header('Content-Type: application/json');
function export_reply(int $status,array $body):never{http_response_code($status);echo json_encode($body);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'||empty($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??'')))export_reply(403,['error'=>'Solicitud no autorizada']);
$db=db();$s=$db->prepare('SELECT j.id,j.tenant_id,j.brand_id,j.results FROM jobs j JOIN (SELECT id, id AS tenant_id FROM tenants) u ON u.tenant_id=j.tenant_id JOIN tenants t ON t.id=u.tenant_id AND t.active=1 WHERE j.id=? AND u.id=?');$s->execute([(int)($_POST['job']??0),auth_effective_tenant($db)]);$job=$s->fetch();if(!$job)export_reply(404,['error'=>'Proyecto no disponible']);$actor=(int)(auth_context($db)['user']['id']??0);session_write_close();
$f=$_FILES['video']??[];$tmp=$f['tmp_name']??'';if(($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($tmp)||filesize($tmp)>52428800)export_reply(400,['error'=>'Vídeo inválido o superior a 50 MB']);
$caption=trim((string)($_POST['caption']??''));if($caption===''||mb_strlen($caption)>2200)export_reply(400,['error'=>'Introduce un texto de publicación válido']);
$platform=$_POST['platform']??'instagram';if(!in_array($platform,['instagram','facebook','tiktok','linkedin'],true))export_reply(400,['error'=>'Red de destino inválida']);
$q=$db->prepare('SELECT document,revision FROM creative_projects WHERE job_id=? AND tenant_id=?');$q->execute([$job['id'],$job['tenant_id']]);$snapshot=$q->fetch();
if(!$snapshot||(int)$snapshot['revision']!==(int)($_POST['revision']??-1))export_reply(409,['error'=>'Guarda el proyecto y vuelve a exportar.']);
$aspect=json_decode($snapshot['document'],true)['aspect']??'9:16';
$c=studio_config();
$root=asset_root();$path=null;$out=null;$lock=null;try{
 if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible');
 $lock=fopen($root.'/.convert-'.(int)$job['tenant_id'],'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Ya hay una conversión activa para este cliente');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);if(!in_array($mime,['video/mp4','video/webm'],true))throw new RuntimeException('Formato no admitido');
 $out=$root.'/'.bin2hex(random_bytes(24)).'.mp4';if($c['allow_media_conversion']??false){media_convert_mp4($c['ffmpeg_binary']??'/usr/bin/ffmpeg',$tmp,$out,$aspect);}elseif($mime==='video/mp4'){if(!move_uploaded_file($tmp,$out))throw new RuntimeException('No se pudo guardar MP4');}else{export_reply(503,['error'=>'WebM necesita conversión FFmpeg. Descarga el vídeo o activa la conversión.']);}$size=filesize($out);if(!$size||$size>52428800||asset_type($out)!=='video/mp4')throw new RuntimeException('MP4 final inválido o superior a 50 MB');
 $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;if(!rename($out,$path))throw new RuntimeException('No se pudo guardar');
 $db->beginTransaction();$s=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$s->execute([$job['tenant_id']]);if(!$s->fetchColumn())throw new RuntimeException('Cliente no disponible');
 $s=$db->prepare('SELECT document,revision FROM creative_projects WHERE job_id=? AND tenant_id=? FOR UPDATE');$s->execute([$job['id'],$job['tenant_id']]);$project=$s->fetch();
 if(!$project||(int)$project['revision']!==(int)($_POST['revision']??-1))throw new RuntimeException('Guarda el proyecto y vuelve a exportar.');
 $doc=json_decode($project['document'],true,512,JSON_THROW_ON_ERROR);
 if(($doc['platform']??'instagram')!==$platform)throw new RuntimeException('El destino ha cambiado. Guarda el proyecto.');
 $sourceIds=array_map(fn($scene)=>(int)($scene['asset']??0),$doc['scenes']??[]);
 foreach(['music','narration'] as $kind)if(($doc[$kind]['source']??'')==='resource')$sourceIds[]=(int)$doc[$kind]['id'];
 if(!empty($doc['logo'])){ $defaultLogo=(int)(brand_kit($db,(int)$job['tenant_id'],(int)$job['brand_id'])['logo']??0);foreach($doc['scenes']??[] as $scene)if(($scene['logoPlacement']??'default')!=='hidden')$sourceIds[]=(int)(($scene['logoResource']??0)?:$defaultLogo); }
 foreach($doc['effects']??[] as $effect)$sourceIds[]=(int)$effect['id'];
 foreach($doc['scenes']??[] as $scene)foreach($scene['overlays']??[] as $layer)$sourceIds[]=(int)$layer['asset'];
 $sourceIds=array_values(array_unique(array_filter($sourceIds)));$sources=[];
 if($sourceIds){$s=$db->prepare('SELECT id,original_name,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id IN ('.implode(',',array_fill(0,count($sourceIds),'?')).')');$s->execute([$job['tenant_id'],$job['brand_id'],...$sourceIds]);foreach($s as $source)$sources[]=studio_license_resource($source);if(count($sources)!==count($sourceIds))throw new RuntimeException('Falta un recurso original');}
 studio_license_assert_sources($sources);
 $s=$db->prepare('SELECT publication_id FROM publication_video_projects WHERE job_id=? AND tenant_id=?');$s->execute([$job['id'],$job['tenant_id']]);$id=(int)$s->fetchColumn();if($id){$s=$db->prepare("SELECT id FROM publications WHERE id=? AND tenant_id=? AND brand_id=? AND status='draft' FOR UPDATE");$s->execute([$id,$job['tenant_id'],$job['brand_id']]);if(!$s->fetchColumn())throw new RuntimeException('El borrador ya no es editable');$s=$db->prepare('SELECT COUNT(*) FROM publication_assets WHERE publication_id=? AND tenant_id=?');$s->execute([$id,$job['tenant_id']]);if($s->fetchColumn())throw new RuntimeException('Retira los adjuntos anteriores antes de exportar');$db->prepare('UPDATE publications SET caption=?,platform=?,format=\'feed\' WHERE id=? AND tenant_id=?')->execute([$caption,$platform,$id,$job['tenant_id']]);}else{$db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) VALUES(?,?,?,?,'feed','draft')")->execute([$job['tenant_id'],$job['brand_id'],$caption,$platform]);$id=(int)$db->lastInsertId();}$db->prepare("INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,'video/mp4',?,1)")->execute([$id,$job['tenant_id'],$name,$size]);audit($db,$actor,(int)$job['tenant_id'],'publication.delivery_origin','publication:'.$id,['sources'=>$sources,'video_project'=>(int)$job['id'],'revision'=>(int)$project['revision']]);$db->commit();$path=null;export_reply(200,['publication'=>$id]);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($path&&is_file($path))unlink($path);if($out&&is_file($out))unlink($out);error_log('Reel export: '.$e->getMessage());export_reply(422,['error'=>'No se pudo preparar el borrador MP4. Comprueba FFmpeg, formato, cuota y registro del servidor.']);}
