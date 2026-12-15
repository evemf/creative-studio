<?php
require __DIR__.'/../src/MediaTools.php';
$b='/usr/bin/ffmpeg';if(!is_executable($b)){echo "SKIP FFmpeg no instalado\n";exit;}
$d=sys_get_temp_dir().'/studio-test-'.bin2hex(random_bytes(8));mkdir($d);try{media_ffmpeg($b,['-f','lavfi','-i','color=c=blue:s=160x90:r=10','-t','0.3','-c:v','libvpx',$d.'/in.webm']);media_convert_mp4($b,$d.'/in.webm',$d.'/out.mp4');if(!is_file($d.'/out.mp4')||filesize($d.'/out.mp4')<1000)throw new RuntimeException('MP4 inválido');if(is_executable('/usr/bin/ffprobe')){$probe=media_streams('/usr/bin/ffprobe',$d.'/out.mp4');if(!$probe['video']||$probe['video']['codec']!=='h264'||$probe['duration']<=0)throw new RuntimeException('Análisis multimedia incorrecto');file_put_contents($d.'/bad.mp4','invalid');try{media_streams('/usr/bin/ffprobe',$d.'/bad.mp4');throw new LogicException('Invalid media accepted');}catch(RuntimeException){}}
echo "OK conversión y análisis real\n";}finally{foreach(glob($d.'/*') as $f)unlink($f);rmdir($d);}
