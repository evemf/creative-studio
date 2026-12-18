<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SharedLibrary.php';
require_once __DIR__.'/../src/MediaStream.php';
session_boot();$db=db();auth_require_platform_admin($db);
try{$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);$part=$_GET['part']??'composition';if(!$id||!is_string($part))throw new InvalidArgumentException('No disponible');$a=shared_library_resolve($db,studio_config(),$id,$part);}catch(InvalidArgumentException $e){http_response_code(404);exit;}catch(Throwable $e){error_log('Shared library media failure: '.get_class($e));http_response_code(503);exit;}
session_write_close();header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
if(isset($_GET['poster'])&&$a['mime']==='video/mp4'){media_video_poster($a['path'],$a['sha'],(string)studio_setting('ffmpeg_binary','/usr/bin/ffmpeg'));exit;}
header('Content-Type: '.$a['mime']);if($a['mime']==='video/mp4')header('Content-Disposition: '.media_mp4_disposition('recurso-'.$id,isset($_GET['download'])));media_stream_file($a['path']);
