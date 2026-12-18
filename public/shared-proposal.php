<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AutoProposals.php';
require_once __DIR__.'/../src/MediaStream.php';
session_boot();$db=db();if(!auth_context($db)){http_response_code(403);exit;}
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);$r=$id?shared_proposal_rows($db,$id)[0]??null:null;
try{if(!$r)throw new InvalidArgumentException('No disponible');$path=studio_verified_digest(asset_root(),$r['filename'],'/^[a-f0-9]{48}$/D',$r['result_sha256']);}catch(Throwable $e){http_response_code(404);exit;}
session_write_close();if(isset($_GET['poster'])&&$r['mime']==='video/mp4'){media_video_poster($path,(string)$r['result_sha256'],(string)studio_setting('ffmpeg_binary','/usr/bin/ffmpeg'));exit;}
if(!in_array($r['mime'],['image/png','image/jpeg','image/webp','video/mp4'],true)){http_response_code(404);exit;}header('Content-Type: '.$r['mime']);header('X-Content-Type-Options: nosniff');header('Cache-Control: private, max-age=300');
if($r['mime']==='video/mp4')header('Content-Disposition: '.media_mp4_disposition('propuesta-'.$id,isset($_GET['download'])));
media_stream_file($path);
