<?php
require __DIR__.'/../src/MediaTools.php';
$b='/usr/bin/ffmpeg';if(!is_executable($b)){echo "SKIP FFmpeg no instalado\n";exit;}
$d=sys_get_temp_dir().'/studio-test-'.bin2hex(random_bytes(8));mkdir($d);try{media_ffmpeg($b,['-f','lavfi','-i','color=c=blue:s=160x90:r=10','-t','0.3','-c:v','libvpx',$d.'/in.webm']);media_convert_mp4($b,$d.'/in.webm',$d.'/out.mp4');if(!is_file($d.'/out.mp4')||filesize($d.'/out.mp4')<1000)throw new RuntimeException('MP4 inválido');echo "OK conversión real\n";}finally{foreach(glob($d.'/*') as $f)unlink($f);rmdir($d);}
