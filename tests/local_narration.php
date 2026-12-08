<?php
require __DIR__.'/../src/LocalNarration.php';
try {$binary=local_narration_binary();} catch (RuntimeException $e) {echo 'BLOCKED: '.$e->getMessage().PHP_EOL;exit(77);}
$f=tempnam(sys_get_temp_dir(),'studio-test-');
try {
 foreach(['ca'=>'Bon dia.','es'=>'Buenos días.','en'=>'Good morning.'] as $lang=>$text){
 local_narration_track('/usr/bin/ffmpeg','/usr/bin/ffprobe',$binary,$lang,[['narration'=>$text,'duration_seconds'=>3],['narration'=>$text,'duration_seconds'=>3]],$f);
 if(abs(narration_duration('/usr/bin/ffprobe',$f)-6)>.1)throw new RuntimeException('Duración incorrecta');
 }
 try{local_narration_track('/usr/bin/ffmpeg','/usr/bin/ffprobe',$binary,'ca',[['narration'=>str_repeat('Bon dia. ',20),'duration_seconds'=>1]],$f);throw new RuntimeException('Locución cortada');}catch(InvalidArgumentException $e){}
 echo "Offline narration CA ES EN OK\n";
}finally{@unlink($f);}
