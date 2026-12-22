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

require_once __DIR__.'/../src/NeuralEnvironment.php';
require_once __DIR__.'/../src/MediaGeneration.php';
$env=['STUDIO_COMFY_OWNED_CONFIRMED'=>'1','STUDIO_COMFY_NO_EXTERNAL_BILLING'=>'1','STUDIO_COMFY_URL'=>'https://gpu.example.test','STUDIO_COMFY_TOKEN'=>str_repeat('a',64),'STUDIO_SDXL_LICENSE_CONFIRMED'=>'1','STUDIO_WAN_LICENSE_CONFIRMED'=>'1','STUDIO_WAN_ENCODER'=>'encoder.safetensors','STUDIO_WAN_VAE'=>'vae.safetensors','STUDIO_WAN_T2V_UNET'=>'t2v.safetensors','STUDIO_WAN_I2V_UNET'=>'i2v.safetensors','STUDIO_WAN_CLIP_VISION'=>'vision.safetensors'];
foreach(['STUDIO_COMFY_OWNED_CONFIRMED','STUDIO_COMFY_NO_EXTERNAL_BILLING','STUDIO_COMFY_TOKEN','STUDIO_COMFY_URL'] as $key)if(studio_neural_environment(array_replace($env,[$key=>'']))!==[])throw new RuntimeException('Unsafe neural environment accepted');
$cfg=studio_neural_environment($env);$routes=media_generation_routes($cfg);
foreach(['image:sdxl-portrait','image:sdxl-reference','video:wan21-t2v','video:wan21-i2v'] as $key)if(!isset($routes[$key]))throw new RuntimeException('Missing configured route: '.$key);
if(empty($routes['video:wan21-i2v']['reference'])||!empty($routes['video:wan21-t2v']['reference']))throw new RuntimeException('Reference routing mismatch');
$graph=[['class_type'=>'UNETLoader','inputs'=>['unet_name'=>'model.safetensors']]];
$catalog=['UNETLoader'=>['input'=>['required'=>['unet_name'=>[['other.safetensors']]]]]];
if(!media_neural_catalog_check($graph,$catalog)['missing_models'])throw new RuntimeException('Missing weight not detected');
$catalog['UNETLoader']['input']['required']['unet_name']=[['model.safetensors']];
if(array_filter(media_neural_catalog_check($graph,$catalog)))throw new RuntimeException('Installed weight rejected');
if(!media_neural_catalog_check($graph,[])['missing_nodes'])throw new RuntimeException('Missing node not detected');
echo "Neural environment and actual model catalog checks OK\n";


$wan22Env=$env+['STUDIO_WAN22_OWNED_READY'=>'1','STUDIO_WAN22_LICENSE_CONFIRMED'=>'1','STUDIO_WAN22_UNET'=>'wan2.2_ti2v_5B_fp16.safetensors','STUDIO_WAN22_ENCODER'=>'umt5_xxl_fp8_e4m3fn_scaled.safetensors','STUDIO_WAN22_VAE'=>'wan2.2_vae.safetensors'];
foreach(['STUDIO_WAN22_OWNED_READY','STUDIO_WAN22_LICENSE_CONFIRMED','STUDIO_WAN22_VAE'] as $key){
 $disabled=media_generation_routes(studio_neural_environment(array_replace($wan22Env,[$key=>''])));
 if(isset($disabled['video:wan22-i2v'])||isset($disabled['video:wan22-t2v']))throw new RuntimeException('Unconfirmed Wan 2.2 accepted');
}
$cfg22=studio_neural_environment($wan22Env);
$g22=media_generation_config($cfg22,'video','wan22-i2v')['workflow'];
if($g22['6']['class_type']!=='Wan22ImageToVideoLatent'||$g22['6']['inputs']['width']!==704||$g22['6']['inputs']['length']!==121||$g22['10']['inputs']['fps']!==24||$g22['8']['inputs']['steps']!==30||$g22['3']['inputs']['vae_name']!=='wan2.2_vae.safetensors')throw new RuntimeException('Wan 2.2 graph mismatch');
$g22=reference_media_graph(media_generation_graph($g22,'A camera moves smoothly past a cup',42),'studio-'.str_repeat('a',32).'.png');
if($g22['12']['inputs']['image']!=='studio-'.str_repeat('a',32).'.png'||$g22['8']['inputs']['seed']!==42)throw new RuntimeException('Invalid Wan 2.2 reference/seed');
$g22t=media_generation_config($cfg22,'video','wan22-t2v')['workflow'];
if(isset($g22t['6']['inputs']['start_image'])||isset($g22t['12']))throw new RuntimeException('Text-only Wan 2.2 depends on reference');
if(creative_route_select(media_generation_routes($cfg22),'video',true,'quality','self_hosted')!=='video:wan22-i2v')throw new RuntimeException('Quality route not preferred');
echo "Opt-in native Wan 2.2 routes and graph contract OK\n";

try{media_generation_graph($g22,'Valid prompt',-1);throw new LogicException('Invalid seed accepted');}catch(InvalidArgumentException $e){}

$economy=[
 'fast-paid'=>['kind'=>'video','cost_class'=>'commercial','authorized'=>true,'available'=>true,'speed'=>100,'quality'=>100],
 'free'=>['kind'=>'video','cost_class'=>'free_api','authorized'=>true,'available'=>true,'speed'=>20,'quality'=>70],
 'unconfirmed-paid'=>['kind'=>'video','cost_class'=>'commercial','speed'=>100,'quality'=>100],
];
if(creative_route_select($economy,'video',false,'economy')!=='free')throw new RuntimeException('Economy preferred a billable route to a free available route');
if(creative_route_select($economy,'video',false,'quality')!=='fast-paid')throw new RuntimeException('Explicit authorized commercial quality route lost');
unset($economy['free'],$economy['fast-paid']);try{creative_route_select($economy,'video',false,'economy');throw new LogicException('Unconfirmed paid route selected');}catch(RuntimeException $e){}
require_once __DIR__.'/../src/Campaigns.php';
$produce=['title'=>'Tomates del huerto','visuals'=>'Editorial photography, natural lighting, tomato harvest, close camera, vertical composition'];
$pool=[['id'=>1,'original_name'=>'Office editorial photography natural lighting vertical composition'],['id'=>2,'original_name'=>'Tomates del huerto cosecha','origin'=>'library'],['id'=>3,'original_name'=>'Tomates del huerto cosecha','origin'=>'brand']];
if(campaign_resource_match($produce,[$pool[0]])!==null)throw new RuntimeException('Decorative style mistaken for subject relevance');
if(campaign_resource_match($produce,$pool)!==3)throw new RuntimeException('Relevant own-brand material did not win the metadata tie');
echo "Economy cost preference and subject-first reuse OK\n";

$sceneEnv=$env+['STUDIO_VACE_OWNED_READY'=>'1','STUDIO_VACE_LICENSE_CONFIRMED'=>'1','STUDIO_VACE_SMALL_UNET'=>'vace_1.3b.safetensors','STUDIO_VACE_LARGE_UNET'=>'vace_14b.safetensors'];
$sceneCfg=studio_neural_environment($sceneEnv);
$g=media_generation_config($sceneCfg,'video','vace-small-portrait')['workflow'];
if($g['6']['class_type']!=='WanVaceToVideo'||$g['6']['inputs']['control_masks']!==['18',0]||$g['10']['inputs']['images']!==['20',0])throw new RuntimeException('Regional video graph incomplete');
if(isset(media_generation_routes($sceneCfg)['video:vace-small-portrait']))throw new RuntimeException('Regional route leaked into ordinary video selector');
$base=['kind'=>'video','reference'=>true,'authorized'=>true,'available'=>true,'cost_class'=>'self_hosted','capabilities'=>['mask_motion']];
$rank=creative_route_rank(['large'=>$base+['quality'=>99],'small'=>$base+['quality'=>80],'ordinary'=>array_replace($base,['capabilities'=>[]]),'paid'=>array_replace($base,['cost_class'=>'commercial'])],'video',true,'quality','self_hosted',['mask_motion']);
if($rank!==['large','small']||creative_route_preflight($rank,static fn($id)=>$id==='small')!=='small')throw new RuntimeException('Unsafe regional fallback');
echo "VACE regional graph and compatible failover OK\n";
