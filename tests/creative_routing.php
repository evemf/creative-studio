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

$routes=['api'=>['kind'=>'image','cost_class'=>'commercial','authorized'=>true,'available'=>true,'quality'=>100], 'own'=>['kind'=>'image','cost_class'=>'self_hosted','authorized'=>true,'available'=>true,'quality'=>40], 'unknown'=>['kind'=>'image','cost_class'=>'self_hosted','quality'=>100]];
if(creative_route_select($routes,'image',false,'quality','self_hosted')!=='own')throw new RuntimeException('Self-hosted policy violated');
unset($routes['own']);
try{creative_route_select($routes,'image',false,'quality','self_hosted');throw new LogicException('External fallback accepted');}catch(RuntimeException $e){}
echo "Execution policy OK\n";

require_once __DIR__.'/../src/CreativeSources.php';
foreach([['title'=>'Presentación','visuals'=>'El avatar de la marca en una oficina'],['title'=>'Retrat de la marca'],['visuals'=>'Character in a studio']] as $p)if(!creative_identity_requested($p))throw new RuntimeException('Identity reference not detected');
foreach([['title'=>'Checklist de automatización'],['visuals'=>'Logotipo sobre fondo blanco'],['visuals'=>'Paisaje natural']] as $p)if(creative_identity_requested($p))throw new RuntimeException('Unrelated image must not use a portrait');
echo "Campaign identity selection OK\n";
