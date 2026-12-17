<?php
declare(strict_types=1);
require_once __DIR__.'/TeachingPresets.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/MediaStream.php';

/** Render only a bundled, fixed preset. No customer data, network inputs or paid inference. */
function teaching_preview_render(string $id,string $language,string $output,string $work):void {
 $preset=teaching_presets($language)[$id]??throw new InvalidArgumentException('Plantilla no disponible');
 if($preset['kind']!=='reel'||$preset['format']!=='story')throw new InvalidArgumentException('No es una plantilla de vídeo');
 $count=count($preset['steps']);if($count<2||$count>6)throw new InvalidArgumentException('Número de escenas no válido');
 $seconds=max(3,min(6,(int)$preset['seconds']));
 $args=[];$filter='';$inputs='';
 for($i=0;$i<$count;$i++){
  $svg=$work.'/scene-'.$i.'.svg';$png=$work.'/scene-'.$i.'.png';
  $bytes=teaching_preset_svg($id,$language,$i);
  if(file_put_contents($svg,$bytes)!==strlen($bytes))throw new RuntimeException('Escena no disponible');
  media_ffmpeg('/usr/bin/ffmpeg',['-protocol_whitelist','file,pipe','-i',$svg,'-frames:v','1','-vf','scale=540:960','-threads','1',$png],15);
  array_push($args,'-loop','1','-framerate','12','-t',(string)$seconds,'-protocol_whitelist','file,pipe','-i',$png);
  $filter.="[$i:v]setsar=1,fade=t=in:st=0:d=0.25[v$i];";$inputs.="[v$i]";
 }
 $filter.=$inputs.'concat=n='.$count.':v=1:a=0[v]';
 media_ffmpeg('/usr/bin/ffmpeg',array_merge($args,['-filter_complex_threads','1','-filter_complex',$filter,'-map','[v]','-an','-c:v','libx264','-threads','1','-preset','veryfast','-crf','25','-pix_fmt','yuv420p','-movflags','+faststart',$output]),90);
 $probe=media_streams('/usr/bin/ffprobe',$output);
 if(($probe['video']['codec']??'')!=='h264'||($probe['video']['width']??0)!==540||($probe['video']['height']??0)!==960||abs($probe['duration']-$count*$seconds)>.2||filesize($output)>8*1024*1024)throw new RuntimeException('Vista de vídeo no válida');
}

/** Shared cache accepts only a known bundled preset. Never accesses customer paths. */
function teaching_preview_cached(string $id,string $lang):string {
 if(!in_array($lang,['es','ca','en'],true))throw new InvalidArgumentException('Idioma no disponible');
 $p=teaching_presets($lang)[$id]??throw new InvalidArgumentException('Plantilla no disponible');
 if($p['kind']!=='reel'||$p['format']!=='story')throw new InvalidArgumentException('No es una plantilla de vídeo');
 $root=asset_root().'/teaching-preview-cache';
 if(is_link($root)||(!is_dir($root)&&!mkdir($root,0700,true)&&!is_dir($root)))throw new RuntimeException('Cache no disponible');
 $name=hash('sha256','video-v1|'.$lang.'|'.json_encode($p,JSON_THROW_ON_ERROR).'|'.hash_file('sha256',__DIR__.'/TeachingPresets.php').'|'.hash_file('sha256',__FILE__).(isset(teaching_photo_catalog()[$p['style']])?hash_file('sha256',teaching_photo_path($p['style'])):'')).'.mp4';
 $pattern='/^[a-f0-9]{64}\.mp4$/D';
 try{return studio_regular_bytes($root,$name,$pattern,8*1024*1024);}catch(InvalidArgumentException $e){}
 $lockPath=$root.'/render.lock';if(is_link($lockPath)||is_link($root.'/'.$name))throw new RuntimeException('Cache no disponible');
 $lock=fopen($lockPath,'c');$work=null;
 try{
  if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Render en curso');
  try{return studio_regular_bytes($root,$name,$pattern,8*1024*1024);}catch(InvalidArgumentException $e){}
  asset_require_space(32*1024*1024);
  $work=$root.'/work-'.bin2hex(random_bytes(12));if(!mkdir($work,0700))throw new RuntimeException('Temporal no disponible');
  teaching_preview_render($id,$lang,$work.'/result.mp4',$work);
  chmod($work.'/result.mp4',0600);
  if(!rename($work.'/result.mp4',$root.'/'.$name))throw new RuntimeException('No se pudo guardar la vista');
  return studio_regular_bytes($root,$name,$pattern,8*1024*1024);
 }finally{if($work&&is_dir($work)){foreach(glob($work.'/*')?:[] as $tmp)if(is_file($tmp)&&!is_link($tmp))unlink($tmp);rmdir($work);}if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
}
function studio_mp4_preview_response(string $bytes):void {
 if(strlen($bytes)<12||strlen($bytes)>8*1024*1024||substr($bytes,4,4)!=='ftyp')throw new InvalidArgumentException('Vídeo no válido');
 $size=strlen($bytes);$range=$_SERVER['HTTP_RANGE']??null;$bounds=media_byte_range($size,$range);
 header('Content-Type: video/mp4');header('X-Content-Type-Options: nosniff');header('Accept-Ranges: bytes');
 if($bounds===null){http_response_code(416);header('Content-Range: bytes */'.$size);header('Content-Length: 0');return;}
 [$start,$end]=$bounds;$length=$end-$start+1;
 if($range!==null){http_response_code(206);header('Content-Range: bytes '.$start.'-'.$end.'/'.$size);}
 header('Content-Length: '.$length);
 if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo substr($bytes,$start,$length);
}
