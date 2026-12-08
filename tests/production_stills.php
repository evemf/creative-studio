<?php
declare(strict_types=1);
require __DIR__.'/../src/ProductionRender.php';
$dir=sys_get_temp_dir().'/studio-render-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700))throw new RuntimeException('Temp directory');
try{
 $img=imagecreatetruecolor(320,240);
 imagefill($img,0,0,imagecolorallocate($img,40,120,190));
 imagepng($img,$dir.'/scene.png');
 imagedestroy($img);
 production_render('/usr/bin/ffmpeg',[['path'=>$dir.'/scene.png','seconds'=>2]],$dir.'/result.mp4');
 $p=media_probe('/usr/bin/ffprobe',$dir.'/result.mp4');
 if($p['codec']!=='h264'||$p['width']!==720||$p['height']!==1280||abs($p['duration']-2)>.15)throw new RuntimeException('Incorrect export');
 echo "Real still-to-video export OK\n";
}finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
