<?php
require __DIR__.'/../src/ProductionRender.php';
$d=sys_get_temp_dir().'/studio-caption-'.bin2hex(random_bytes(8));mkdir($d,0700);
try {
 $ff='/usr/bin/ffmpeg';$fp='/usr/bin/ffprobe';
 media_ffmpeg($ff,['-f','lavfi','-i','color=c=black:s=720x1280:d=2','-c:v','libx264','-threads','2',$d.'/in.mp4']);
 media_ffmpeg($ff,['-f','lavfi','-i','sine=frequency=440:duration=2',$d.'/audio.wav']);
 production_caption_mux($ff,$d.'/in.mp4',$d.'/audio.wav',[['duration_seconds'=>2,'narration'=>'Prova de subtítols.']],$d.'/out.mp4');
 $p=media_probe($fp,$d.'/out.mp4');if($p['width']!==720||$p['height']!==1280||abs($p['duration']-2)>.1||abs(narration_duration($fp,$d.'/out.mp4')-2)>.1)throw new RuntimeException('Invalid mux');
 media_ffmpeg($ff,['-ss','1','-i',$d.'/out.mp4','-frames:v','1',$d.'/frame.png']);
 if(filesize($d.'/frame.png')<3000)throw new RuntimeException('Missing visible captions');
 echo "Real caption and audio mux OK\n";
}finally{foreach(glob($d.'/*') as $f)unlink($f);rmdir($d);}
