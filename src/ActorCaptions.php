<?php
declare(strict_types=1);
require_once __DIR__.'/AvatarSpeech.php';

/** Exact measured word intervals when available; segment fallback without invented timing. */
function actor_caption_cues(array $segments,float $duration,string $mode='phrase'):array {
 if(!in_array($mode,['phrase','word'],true)||!is_finite($duration)||$duration<1.5||$duration>15.5)throw new InvalidArgumentException('Subtítulos no válidos.');
 $out=[];$last=0.0;
 $add=static function($a,$b,$text)use(&$out,&$last,$duration){
  if(!is_numeric($a)||!is_numeric($b)||!is_string($text))return;
  $a=(float)$a;$b=(float)$b;if(!is_finite($a)||!is_finite($b)||$a<0||$b<=$a)return;
  $a=max($last,$a);$b=min($duration,$b);
  $text=trim(preg_replace('/[\s\x00-\x1f\x7f]+/u',' ',strip_tags($text))??'');
  if($b-$a<.015||$text==='')return;
  $out[]=['start'=>round($a,3),'end'=>round($b,3),'text'=>mb_substr($text,0,180)];$last=$b;
 };
 foreach(array_slice($segments,0,100) as $s){
  if(!is_array($s)||!is_numeric($s['start']??null)||!is_numeric($s['end']??null)||!is_string($s['text']??null))continue;
  $words=$s['words']??[];$valid=[];
  if($mode==='word'&&is_array($words)){
   foreach(array_slice($words,0,200) as $w){
    if(!is_array($w)||!is_numeric($w['start']??null)||!is_numeric($w['end']??null)||!is_string($w['word']??null))continue;
    $a=(float)$w['start'];$b=(float)$w['end'];
    if(is_finite($a)&&is_finite($b)&&$a>=max(0,(float)$s['start']-.1)&&$b<= (float)$s['end']+.1&&$b>$a)$valid[]=$w;
   }
  }
  // Incomplete word timing must not remove speech from the subtitle.
  $normalize=static fn(string $t)=>mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u','',$t)??'');
  if($valid&&$normalize(implode(' ',array_column($valid,'word')))===$normalize($s['text'])){
   foreach($valid as $w)$add($w['start'],$w['end'],$w['word']);
  }else $add($s['start'],$s['end'],$s['text']);
 }
 return array_slice($out,0,300);
}
function actor_caption_render(array $cues,string $format):string {
 if(!in_array($format,['srt','vtt'],true))throw new InvalidArgumentException('Formato no válido.');
 $out=$format==='vtt'?["WEBVTT\n"]:[];
 foreach($cues as $i=>$c){
  $a=speech_srt_time($c['start']);$b=speech_srt_time($c['end']);
  // WebVTT markup is not trusted HTML. Escape text; SRT strips tag delimiters.
  $t=$format==='vtt'?htmlspecialchars($c['text'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'):str_replace(['<','>'],'',$c['text']);
  $out[]=($format==='srt'?($i+1)."\n":'').($format==='vtt'?str_replace(',','.',$a.' --> '.$b):$a.' --> '.$b)."\n".$t."\n";
 }
 return implode("\n",$out);
}
function actor_caption_job(PDO $db,array $cfg,int $tenant,int $brand,int $actor,int $id):array {
 $q=$db->prepare("SELECT * FROM neural_jobs WHERE id=? AND tenant_id=? AND brand_id=? AND user_id=? AND workflow=? AND status='done'");
 $q->execute([$id,$tenant,$brand,$actor,AVATAR_SPEECH_ENGINE]);$j=$q->fetch(PDO::FETCH_ASSOC);
 if(!$j)throw new InvalidArgumentException('Actuación no disponible.');
 $a=avatar_speech_job_assets($db,$cfg,$j);
 return ['job'=>$j,'assets'=>$a];
}
function actor_caption_cached(PDO $db,int $tenant,int $id,string $sha):?array {
 $q=$db->prepare('SELECT segments FROM actor_caption_cache WHERE tenant_id=? AND neural_job_id=? AND audio_sha=?');
 $q->execute([$tenant,$id,$sha]);$v=$q->fetchColumn();
 if(!is_string($v))return null;$r=json_decode($v,true,32,JSON_THROW_ON_ERROR);
 return is_array($r)&&$r?$r:null;
}
/** Reuse one CPU transcription for all formats/exports. Never submit to GPU. */
function actor_caption_prepare(PDO $db,array $cfg,int $tenant,int $brand,int $actor,int $id):array {
 $data=actor_caption_job($db,$cfg,$tenant,$brand,$actor,$id);$a=$data['assets'];
 if($cached=actor_caption_cached($db,$tenant,$id,$a['audio']['sha']))return $cached;
 if(empty($cfg['viral_speech_owned_confirmed'])||!($svc=speech_service($cfg)))throw new InvalidArgumentException('Configura primero Whisper privado.');
 $lock='studio:actor-caption:'.$tenant.':'.$id;
 $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new InvalidArgumentException('Ya se está transcribiendo esta actuación.');
 try{
  if($cached=actor_caption_cached($db,$tenant,$id,$a['audio']['sha']))return $cached;
  $http=speech_http();$bounded=static fn($method,$url,$headers,$body,$timeout)=>$http($method,$url,$headers,$body,min(45,$timeout));
  $r=speech_transcribe($svc,$a['audio']['path'],null,$bounded);$segments=$r['segments'];
  if(!actor_caption_cues($segments,$a['duration']))throw new InvalidArgumentException('No se obtuvo texto temporizado.');
  // Recheck identity, voice permission and file integrity after the remote CPU call.
  $current=actor_caption_job($db,$cfg,$tenant,$brand,$actor,$id);
  if(!hash_equals($a['audio']['sha'],$current['assets']['audio']['sha']))throw new InvalidArgumentException('La locución ha cambiado.');
  $json=json_encode($segments,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(strlen($json)>200000)throw new RuntimeException('Transcripción demasiado grande.');
  $q=$db->prepare('INSERT INTO actor_caption_cache(tenant_id,neural_job_id,audio_sha,segments) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE audio_sha=VALUES(audio_sha),segments=VALUES(segments),updated_at=UTC_TIMESTAMP()');
  $q->execute([$tenant,$id,$a['audio']['sha'],$json]);return $segments;
 }finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
}
