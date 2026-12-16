<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/TeachingPreviewVideo.php';
session_boot();$db=db();if(!auth_context($db)){http_response_code(403);exit;}session_write_close();
$id=is_string($_GET['id']??null)?$_GET['id']:'';
$lang=is_string($_GET['language']??null)&&in_array($_GET['language'],['es','ca','en'],true)?$_GET['language']:'es';
$presets=teaching_presets($lang);$p=$presets[$id]??null;
if(!$p||$p['kind']!=='reel'||$p['format']!=='story'){http_response_code(404);exit;}
$work=null;$lock=null;
try{
 $root=asset_root().'/teaching-preview-cache';
 if(is_link($root)||(!is_dir($root)&&!mkdir($root,0700,true)&&!is_dir($root)))throw new RuntimeException('Cache no disponible');
 $hash=hash('sha256','video-v1|'.$lang.'|'.json_encode($p,JSON_THROW_ON_ERROR).'|'.hash_file('sha256',__DIR__.'/../src/TeachingPresets.php').'|'.hash_file('sha256',__DIR__.'/../src/TeachingPreviewVideo.php').(isset(teaching_photo_catalog()[$p['style']])?hash_file('sha256',teaching_photo_path($p['style'])):''));
 $name=$hash.'.mp4';$file=$root.'/'.$name;
 if(is_link($file))throw new RuntimeException('Cache no disponible');
 if(!is_file($file)){
  // A single concurrent CPU render; cached files are shared, never customer data.
  if(is_link($root.'/render.lock'))throw new RuntimeException('Cache no disponible');
  $lock=fopen($root.'/render.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){http_response_code(503);header('Retry-After: 5');exit;}
  if(!is_file($file)){
   asset_require_space(32*1024*1024);
   $work=$root.'/work-'.bin2hex(random_bytes(12));if(!mkdir($work,0700))throw new RuntimeException('Temporal no disponible');
   teaching_preview_render($id,$lang,$work.'/result.mp4',$work);
   if(!rename($work.'/result.mp4',$file))throw new RuntimeException('No se pudo guardar la vista');
  }
 }
 $file=studio_existing_file($root,$name,'/^[a-f0-9]{64}\.mp4$/D');
 $bytes=filesize($file);if(!$bytes||$bytes>8*1024*1024)throw new RuntimeException('Archivo no válido');
 header('Content-Type: video/mp4');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, max-age=3600');header('Content-Length: '.$bytes);
 // The bounded, fast-start MP4 is served in full; no external streaming or user-selected files.
 readfile($file);
}catch(Throwable $e){error_log('Teaching video preview: '.get_class($e));http_response_code(503);}
finally{if($work&&is_dir($work)){foreach(glob($work.'/*')?:[] as $tmp)if(is_file($tmp)&&!is_link($tmp))unlink($tmp);rmdir($work);}if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
