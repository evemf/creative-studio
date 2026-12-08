<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/MediaTools.php';
if($argc!==3||file_exists($argv[2])){fwrite(STDERR,"Uso: php bin/convert-video.php entrada.webm salida.mp4 (archivo nuevo)\n");exit(1);}
$c=studio_config();
try{media_convert_mp4($c['ffmpeg_binary']??'/usr/bin/ffmpeg',$argv[1],$argv[2]);echo "MP4 generado\n";}catch(Throwable $e){if(is_file($argv[2]))unlink($argv[2]);fwrite(STDERR,$e->getMessage()."\n");exit(1);}
