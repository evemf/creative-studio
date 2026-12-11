<?php
declare(strict_types=1);
require_once __DIR__.'/../src/PublicationVideo.php';
require_once __DIR__.'/../src/PublishReadiness.php';
$s=publication_video_scenes(42,45.5);
if(count($s)!==2||$s[0]['duration']!=30||$s[1]['duration']!=15.5||$s[1]['sourceStart']!=30||$s[1]['asset']!==42||$s[1]['clipVolume']!==1)throw new RuntimeException('No conserva montaje ni audio');
try{publication_video_scenes(42,181);throw new LogicException('Aceptó vídeo demasiado largo');}catch(InvalidArgumentException){}
foreach(['Falta exportar o adjuntar el archivo final.'=>'journey.php?id=3','Reconecta Instagram.'=>'connections.php?brand=7','Licencia restringida.'=>'licenses.php?brand=7'] as $reason=>$url)if(review_blocker_help($reason,3,7)['url']!==$url)throw new RuntimeException('Ayuda incorrecta');
echo "OK proposal video timeline and actionable blockers\n";
