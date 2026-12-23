<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AutoProposals.php';
require_once __DIR__.'/../src/MediaStream.php';
session_boot();$db=db();$ctx=auth_context($db);
if(!$ctx||empty($ctx['user']['platform_admin'])){http_response_code(403);exit;}
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
$q=$db->prepare("SELECT i.id,i.tenant_id,i.brand_id,i.result_resource_id,i.result_sha256,r.filename,r.mime,r.provenance FROM auto_proposal_batches a JOIN brands b ON b.id=a.brand_id AND b.tenant_id=a.tenant_id JOIN production_items i ON i.order_id=a.order_id AND i.tenant_id=a.tenant_id AND i.brand_id=a.brand_id JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id WHERE a.shared=1 AND a.user_id=? AND b.context=? AND i.id=? AND i.status IN ('review','approved')");
$q->execute([(int)$ctx['user']['id'],AUTO_CATALOGUE_CONTEXT,$id?:0]);$r=$q->fetch();
if(!$r||!in_array($r['mime'],['image/jpeg','image/png','video/mp4'],true)||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=asset_root().'/'.$r['filename'])||!hash_equals((string)$r['result_sha256'],hash_file('sha256',$path))){http_response_code(404);exit;}
if(isset($_GET['original'])){
 try{
  $kind=$_GET['original'];if(!is_string($kind)||!in_array($kind,['image','video'],true))throw new InvalidArgumentException('Formato no válido');
  require_once __DIR__.'/../src/CatalogueAdmission.php';
  $prov=json_decode((string)$r['provenance'],true)?:[];$rid=(int)($prov[$kind.'_resource']??0);
  $source=catalogue_admission_source($db,studio_config(),$r,$rid,$kind);$path=$source['path'];
  $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
  if(!in_array($mime,$kind==='image'?['image/jpeg','image/png']:['video/mp4'],true))throw new InvalidArgumentException('Formato no válido');
  session_write_close();header('Content-Type: '.$mime);header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');media_stream_file($path);exit;
 }catch(Throwable $e){http_response_code(404);exit;}
}
session_write_close();if(isset($_GET['poster'])&&$r['mime']==='video/mp4'){media_video_poster($path,(string)$r['result_sha256'],(string)studio_setting('ffmpeg_binary','/usr/bin/ffmpeg'));exit;}header('Content-Type: '.$r['mime']);header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');media_stream_file($path);
