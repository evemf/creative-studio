<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/NeuralJobs.php';
require_once __DIR__.'/../src/ActorCaptions.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];$brand=(int)($_GET['brand']??0);$id=(int)($_GET['job']??0);$format=$_GET['format']??'vtt';$mode=$_GET['mode']??'phrase';
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
try{
 if(!in_array($format,['srt','vtt'],true)||!in_array($mode,['phrase','word'],true))throw new InvalidArgumentException('Formato no válido.');
 session_write_close();$d=actor_caption_job($db,studio_config(),$tenant,$brand,$actor,$id);$a=$d['assets'];
 $segments=actor_caption_cached($db,$tenant,$id,$a['audio']['sha'])??(is_array($a['audio']['segments'])?$a['audio']['segments']:[]);
 $cues=actor_caption_cues($segments,$a['duration'],$mode);
 header('Content-Type: '.($format==='vtt'?'text/vtt':'application/x-subrip').'; charset=utf-8');
 if($format==='srt')header('Content-Disposition: attachment; filename="subtitulos-'.$id.'.srt"');
// nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- SRT/VTT cue text sent as text/plain or text/vtt with nosniff (attachment for SRT); never rendered as HTML.
 echo actor_caption_render($cues,$format);
}catch(Throwable $e){http_response_code(404);header('Content-Type: text/plain; charset=utf-8');echo 'Subtítulos no disponibles.';}
