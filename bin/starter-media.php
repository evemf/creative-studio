<?php
declare(strict_types=1);
// Render the original starter catalogue once, never during a customer request.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/StarterProposals.php';
require_once __DIR__.'/../src/MediaTools.php';
$root=dirname(__DIR__).'/public/starter-media';
if(!is_dir($root)&&!mkdir($root,0755,true))throw new RuntimeException('Directorio no disponible');
$force=in_array('--force',$argv,true);$only=null;foreach(array_slice($argv,1) as $arg)if(str_starts_with($arg,'--only='))$only=substr($arg,7);
foreach(starter_proposals() as $id=>$p){
 $id=(string)$id;if($p['kind']!=='reel'||($only!==null&&$only!==$id))continue;
 $dest=$root.'/'.$id.'.mp4';
 if(!$force&&is_file($dest)&&filesize($dest)>1024){echo "Reutilizado $id\n";continue;}
 $dir=sys_get_temp_dir().'/studio-starter-'.bin2hex(random_bytes(6));if(!mkdir($dir,0700))throw new RuntimeException('Temporal no disponible');
 try{
  $inputs=[];$filters=[];$labels=[];
  for($i=0;$i<3;$i++){
   $svg="$dir/$i.svg";$png="$dir/$i.png";
   file_put_contents($svg,starter_svg($id,$i));
   media_ffmpeg('/usr/bin/ffmpeg',['-threads','1','-i',$svg,'-frames:v','1','-vf','scale=1080:1920','-threads','1',$png],30);
   $inputs=array_merge($inputs,['-i',$png]);
   // Three deliberate framings; supersample the crop to reduce pixel-step jitter.
   $zoom=['1.02+0.12*(on/149)*(on/149)*(3-2*on/149)','1.16-0.10*(on/149)*(on/149)*(3-2*on/149)','1.10'][$i];
   $pan=['0.5','0.5','0.2+0.6*(on/149)*(on/149)*(3-2*on/149)'][$i];
   $filters[]="[$i:v]scale=2160:3840,zoompan=z='$zoom':x='(iw-iw/zoom)*($pan)':y='(ih-ih/zoom)/2':d=150:s=540x960:fps=30,trim=duration=5,setpts=PTS-STARTPTS,setsar=1,format=yuv420p[v$i]";
   $labels[]="[v$i]";
  }
  $filters[]=implode('',$labels).'concat=n=3:v=1:a=0[v]';
  $out="$dir/sample.mp4";
  media_ffmpeg('/usr/bin/ffmpeg',array_merge($inputs,['-filter_complex_threads','1','-filter_complex',implode(';',$filters),'-map','[v]','-t','15','-r','30','-c:v','libx264','-preset','veryfast','-crf','20','-threads','2','-pix_fmt','yuv420p','-movflags','+faststart',$out]),180);
  $q=media_streams('/usr/bin/ffprobe',$out);
  if(($q['video']['codec']??'')!=='h264'||$q['video']['width']!==540||$q['video']['height']!==960||abs($q['duration']-15)>.2)throw new RuntimeException('Control de vídeo inicial fallido');
  if(!rename($out,$dest))throw new RuntimeException('No se pudo instalar vídeo');
  chmod($dest,0644);echo "Vídeo $id listo: 540x960, 15 segundos\n";
 }finally{foreach(glob($dir.'/*')?:[] as $f)@unlink($f);@rmdir($dir);}
}
