<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CatalanVoiceAccess.php';session_boot();$db=db();$ctx=auth_context($db);
if(!catalan_voice_can_manage($db,$ctx)){http_response_code(403);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'||!hash_equals($_SESSION['csrf']??'',(string)($_POST['csrf']??''))||empty($_POST['consent'])){http_response_code(403);exit;}
$brand=(int)($_POST['brand']??0);$q=$db->prepare("SELECT s.id,s.transcript,s.filename,s.mime,s.bytes FROM voice_samples s JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE s.tenant_id=? AND s.brand_id=? AND s.language='ca' AND s.transcript IS NOT NULL ORDER BY s.id DESC");$q->execute([$ctx['tenant'],$brand]);$rows=[];$seen=[];foreach($q as $r){if(!in_array($r['transcript'],CATALAN_PROMPTS,true)||isset($seen[$r['transcript']])||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file(voice_root().'/'.$r['filename']))continue;$seen[$r['transcript']]=true;$rows[]=$r;}
if(!$rows){http_response_code(400);exit('No hi ha enregistraments.');}
// Stream a POSIX tar archive without holding audio in memory or requiring ext-zip.
function corpus_tar_header(string $name,int $size):string{$h=str_pad($name,100,"\0")."0000600\0"."0000000\0"."0000000\0".sprintf('%011o',$size)."\0".sprintf('%011o',time())."\0".str_repeat(' ',8).'0'.str_repeat("\0",100)."ustar\0".'00';$h=str_pad($h,512,"\0");$sum=array_sum(unpack('C*',$h));return substr_replace($h,sprintf('%06o',$sum)."\0 ",148,8);}
function corpus_pad(int $n):void{echo str_repeat("\0",(512-$n%512)%512);}
$manifest=[];foreach($rows as $r){$manifest[]=['file'=>'audio/'.$r['id'].'.'.(str_contains($r['mime'],'ogg')?'ogg':(str_contains($r['mime'],'wav')?'wav':(str_contains($r['mime'],'mp4')||str_contains($r['mime'],'m4a')?'m4a':(str_contains($r['mime'],'mpeg')?'mp3':'webm')))),'text'=>$r['transcript'],'language'=>'ca','sha256'=>hash_file('sha256',voice_root().'/'.$r['filename'])];}
$json=json_encode($manifest,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);session_write_close();header('Content-Type: application/x-tar');header('Content-Disposition: attachment; filename="corpus-catala.tar"');header('Cache-Control: no-store');echo corpus_tar_header('manifest.json',strlen($json)),$json;corpus_pad(strlen($json));foreach($rows as $i=>$r){$f=fopen(voice_root().'/'.$r['filename'],'rb');if(!$f)exit;$n=fstat($f)['size'];echo corpus_tar_header($manifest[$i]['file'],$n);fpassthru($f);fclose($f);corpus_pad($n);}echo str_repeat("\0",1024);
