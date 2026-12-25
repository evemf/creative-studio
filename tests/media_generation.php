<?php
require __DIR__.'/../src/MediaGeneration.php';
function check(bool $ok):void{if(!$ok)throw new RuntimeException('Assertion failed');}
$r=['enabled'=>true,'operator_confirmed'=>true,'commercial_license_confirmed'=>true,'cost_class'=>'self_hosted','url'=>'http://127.0.0.1:8188'];
check(media_generation_config(['media_generation'=>['image'=>$r]],'image')['url']===$r['url']);
foreach(['https://external.example','http://127.0.0.1@evil.example','http://127.0.0.1:8188/path'] as $url){try{media_generation_config(['media_generation'=>['image'=>array_replace($r,['url'=>$url])]],'image');throw new LogicException('accepted unsafe URL');}catch(RuntimeException $e){}}
$g=media_generation_graph(['1'=>['inputs'=>['text'=>'__PROMPT__','seed'=>'__SEED__']]],'Hola món',42);check($g['1']['inputs']['text']==='Hola món'&&$g['1']['inputs']['seed']===42);echo "media generation policy OK\n";
$r['kind']='video';$r['label']='Wan';$c=['media_routes'=>['wan'=>$r,'disabled'=>array_replace($r,['enabled'=>false])]];
check(media_generation_routes($c)===[]);
$c['media_routes']['wan']['billing_mode']='owned_hardware';
$c['media_routes']['wan']['no_external_billing_confirmed']=true;
check(array_keys(media_generation_routes($c))===['video:wan']);
check(media_generation_config($c,'video','wan')['label']==='Wan');
try{media_generation_config($c,'image','wan');throw new LogicException('wrong modality accepted');}catch(RuntimeException $e){}

require_once __DIR__.'/../src/NeuralImageWorkflow.php';
$flux=NeuralImageWorkflow::fluxSchnell(['unet'=>'flux1-schnell.safetensors','clip_l'=>'clip_l.safetensors','t5'=>'t5xxl_fp16.safetensors','vae'=>'ae.safetensors'],768,1344);
if($flux[7]['inputs']['steps']!==4||$flux[6]['inputs']['height']!==1344||$flux[2]['class_type']!=='DualCLIPLoader')throw new RuntimeException('FLUX workflow invalid');
$fg=media_generation_graph($flux,'A professional editorial photograph',42);if($fg[7]['inputs']['seed']!==42||$fg[4]['inputs']['text']!=='A professional editorial photograph')throw new RuntimeException('FLUX inputs lost');

$dualGraph=['1'=>['class_type'=>'DualCLIPLoader','inputs'=>['clip_name1'=>'clip_l.safetensors','clip_name2'=>'t5.safetensors']]];
$dualCatalog=['DualCLIPLoader'=>['input'=>['required'=>['clip_name1'=>[['clip_l.safetensors'],[]],'clip_name2'=>['COMBO',['options'=>['t5.safetensors']]]]]]];
$dualCheck=media_neural_catalog_check($dualGraph,$dualCatalog);if($dualCheck['missing_models']||$dualCheck['unverified_model_inputs'])throw new RuntimeException('Dual loader preflight failed');
$dualGraph['1']['inputs']['clip_name2']='missing.safetensors';if(!media_neural_catalog_check($dualGraph,$dualCatalog)['missing_models'])throw new RuntimeException('Missing second encoder accepted');
