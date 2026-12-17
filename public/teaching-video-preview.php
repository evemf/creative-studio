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
try{
 $bytes=teaching_preview_cached($id,$lang);
 header('Content-Type: video/mp4');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, max-age=3600');header('Content-Length: '.strlen($bytes));
 studio_mp4_preview_response($bytes);
}catch(Throwable $e){error_log('Teaching video preview: '.get_class($e));http_response_code(503);header('Retry-After: 5');}
