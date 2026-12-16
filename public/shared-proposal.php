<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AutoProposals.php';
require_once __DIR__.'/../src/MediaStream.php';
session_boot();$db=db();if(!auth_context($db)){http_response_code(403);exit;}
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);$r=$id?shared_proposal_rows($db,$id)[0]??null:null;
// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- file name comes from the database, validated as 48 hex chars under asset_root() and SHA-256 checked.
if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=asset_root().'/'.$r['filename'])||!hash_equals($r['result_sha256'],hash_file('sha256',$path))){http_response_code(404);exit;}
session_write_close();if(isset($_GET['poster'])&&$r['mime']==='video/mp4'){media_video_poster($path,(string)$r['result_sha256'],(string)studio_setting('ffmpeg_binary','/usr/bin/ffmpeg'));exit;}
header('Content-Type: '.$r['mime']);header('X-Content-Type-Options: nosniff');header('Cache-Control: private, max-age=300');
media_stream_file($path);
