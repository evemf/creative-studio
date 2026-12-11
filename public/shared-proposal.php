<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AutoProposals.php';
session_boot();$db=db();if(!auth_context($db)){http_response_code(403);exit;}
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);$r=$id?shared_proposal_rows($db,$id)[0]??null:null;
if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path=asset_root().'/'.$r['filename'])||!hash_equals($r['result_sha256'],hash_file('sha256',$path))){http_response_code(404);exit;}
session_write_close();$size=filesize($path);if(!$size){http_response_code(404);exit;}
header('Content-Type: '.$r['mime']);header('X-Content-Type-Options: nosniff');header('Cache-Control: private, max-age=300');header('Accept-Ranges: bytes');
$start=0;$end=$size-1;
if(isset($_SERVER['HTTP_RANGE'])){
 if(!preg_match('/^bytes=(\d+)-(\d*)$/D',$_SERVER['HTTP_RANGE'],$m)||(int)$m[1]>=$size){header('Content-Range: bytes */'.$size);http_response_code(416);exit;}
 $start=(int)$m[1];$end=$m[2]===''?$end:min($end,(int)$m[2]);
 if($end<$start){header('Content-Range: bytes */'.$size);http_response_code(416);exit;}
 http_response_code(206);header("Content-Range: bytes $start-$end/$size");
}
$left=$end-$start+1;header('Content-Length: '.$left);
if(($_SERVER['REQUEST_METHOD']??'GET')==='HEAD')exit;
$f=fopen($path,'rb');if(!$f)exit;fseek($f,$start);
while($left>0&&!feof($f)&&!connection_aborted()){$chunk=fread($f,min($left,65536));if($chunk===false||$chunk==='')break;echo $chunk;$left-=strlen($chunk);}
fclose($f);
