<?php
declare(strict_types=1);
require_once __DIR__.'/TeachingPresets.php';
require_once __DIR__.'/MediaTools.php';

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
