<?php
require __DIR__.'/../src/CreativeRouting.php';
$r=['fast'=>['kind'=>'image','speed'=>100,'quality'=>40],'detail'=>['kind'=>'image','speed'=>40,'quality'=>100],'ref'=>['kind'=>'image','reference'=>true],'video'=>['kind'=>'video']];
foreach([['image',false,'economy','fast'],['image',false,'quality','detail'],['image',true,'balanced','ref'],['video',false,'balanced','video']] as [$k,$ref,$p,$expected])if(creative_route_select($r,$k,$ref,$p)!==$expected)throw new RuntimeException('Selección incorrecta');
try{creative_route_select($r,'video',true);throw new LogicException('Aceptó ruta incompatible');}catch(RuntimeException $e){}
echo "Selección creativa: 5 comprobaciones\n";

foreach(['image','video','text','speech','music','sound','avatar','presentation','transcription'] as $kind){
 $routes=['blocked'=>['kind'=>$kind,'quality'=>100,'authorized'=>false],
 'offline'=>['kind'=>$kind,'quality'=>100,'available'=>false],
 'ready'=>['kind'=>$kind,'quality'=>50]];
 if(creative_route_select($routes,$kind,false)!=='ready')throw new RuntimeException('Ruta no disponible seleccionada');
}
echo "Multimodal routing OK\n";
