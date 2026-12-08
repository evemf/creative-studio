<?php
require __DIR__.'/../src/ProductionRender.php';
if(!is_executable('/usr/bin/ffmpeg')){echo "FFmpeg unavailable\n";exit(1);}
$d=sys_get_temp_dir().'/studio-render-'.bin2hex(random_bytes(8));mkdir($d,0700);
try{foreach(['red','blue'] as $color)media_ffmpeg('/usr/bin/ffmpeg',['-f','lavfi','-i',"color=c=$color:s=160x240:d=1",'-c:v','libx264','-threads','1',$d.'/'.$color.'.mp4']);production_render('/usr/bin/ffmpeg',[['path'=>$d.'/red.mp4','seconds'=>1],['path'=>$d.'/blue.mp4','seconds'=>1]],$d.'/out.mp4');$probe=shell_exec('ffprobe -v error -show_entries format=duration -of csv=p=0 '.escapeshellarg($d.'/out.mp4'));if(abs((float)$probe-2)>0.1)throw new RuntimeException('Wrong duration');echo "Real FFmpeg render OK (2 seconds, silent test clips)\n";}finally{foreach(glob($d.'/*') as $f)unlink($f);rmdir($d);}
