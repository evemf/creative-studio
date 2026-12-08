<?php require __DIR__.'/../src/core.php';
$p=['script'=>['hook'=>'A','cta'=>'B','scenes'=>[['duration_seconds'=>5,'narration'=>'Hola','visual'=>'Fondo']]]];
$m=media_agent(['previous'=>$p]);if($m['duration']!==5.0||$m['status']!=='awaiting_export')throw new Exception('media');
$q=quality_agent(['previous'=>$p+['media'=>$m]]);if($q['status']!=='blocked'||!in_array('Archivo final no validado',$q['errors'],true))throw new Exception('quality');
echo "Production tests OK\n";
