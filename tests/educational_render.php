<?php
require __DIR__.'/../src/EducationalRender.php';
require __DIR__.'/../src/ProductionRender.php';
$p=sys_get_temp_dir().'/studio-edu-'.bin2hex(random_bytes(8)).'.mp4';
try {
 educational_clip('/usr/bin/ffmpeg',['on_screen_text'=>'Aprèn a crear una sèrie. 100% útil.','duration_seconds'=>2],$p,'#233c35',0);
 $probe=media_probe('/usr/bin/ffprobe',$p);
 if($probe['width']!==720||$probe['height']!==1280||$probe['codec']!=='h264'||abs($probe['duration']-2)>.1)throw new RuntimeException('Render inválido');
 try{educational_scene_text(['on_screen_text'=>str_repeat('a',161)]);throw new RuntimeException('Accepted overflow');}catch(InvalidArgumentException $e){}
 echo "Educational CPU render OK\n";
}finally{@unlink($p);}
