<?php
declare(strict_types=1);
/** Operator-owned ComfyUI gateway, shared by web and worker. Disabled by default.
 * A configured route is not an inference acceptance certificate. */
function studio_neural_environment(array $env):array {
 $get=static fn(string $k):string=>is_string($env[$k]??null)?trim($env[$k]):'';
 if($get('STUDIO_COMFY_OWNED_CONFIRMED')!=='1'||$get('STUDIO_COMFY_NO_EXTERNAL_BILLING')!=='1')return [];
 $url=rtrim($get('STUDIO_COMFY_URL'),'/');$token=$get('STUDIO_COMFY_TOKEN');
 if(!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$~D',$url)||!preg_match('/^[A-Za-z0-9._~-]{32,256}$/D',$token))return [];
 $base=['enabled'=>true,'operator_confirmed'=>true,'commercial_license_confirmed'=>true,'cost_class'=>'self_hosted','billing_mode'=>'owned_hardware','no_external_billing_confirmed'=>true,'url'=>$url,'gateway_token'=>$token,'remote_authorized'=>true,'remote_owned_confirmed'=>true];
 $out=[];$routes=[];
 if($get('STUDIO_SDXL_LICENSE_CONFIRMED')==='1')$out=['sdxl_owned_confirmed'=>true,'sdxl_remote'=>['url'=>$url,'token'=>$token,'owned_confirmed'=>true,'no_external_billing_confirmed'=>true]];
 if($get('STUDIO_WAN_LICENSE_CONFIRMED')==='1'){
  $models=['encoder'=>$get('STUDIO_WAN_ENCODER'),'vae'=>$get('STUDIO_WAN_VAE')];
  $valid=static fn(string $s):bool=>preg_match('/^[A-Za-z0-9_.-]+\.safetensors$/D',$s)===1;
  if($valid($models['encoder'])&&$valid($models['vae'])){
   $t=$get('STUDIO_WAN_T2V_UNET');$i=$get('STUDIO_WAN_I2V_UNET');$v=$get('STUDIO_WAN_CLIP_VISION');
   if($valid($t))$routes['wan21-t2v']=$base+['kind'=>'video','label'=>'Wan 2.1 · texto a vídeo','workflow_builder'=>'wan_t2v','models'=>$models+['unet'=>$t],'width'=>480,'height'=>832,'frames'=>81,'fps'=>16,'quality_score'=>75,'speed_score'=>50];
   if($valid($i)&&$valid($v))$routes['wan21-i2v']=$base+['kind'=>'video','label'=>'Wan 2.1 · imagen a vídeo','workflow_builder'=>'wan_i2v','models'=>$models+['unet'=>$i,'clip_vision'=>$v],'width'=>480,'height'=>832,'frames'=>81,'fps'=>16,'quality_score'=>85,'speed_score'=>35,'reference_image'=>true];
  }
 }
 // Explicitly opt in only after confirming the dedicated owned GPU and weights.
 if($get('STUDIO_WAN22_OWNED_READY')==='1'&&$get('STUDIO_WAN22_LICENSE_CONFIRMED')==='1'){
  $models=['unet'=>$get('STUDIO_WAN22_UNET'),'encoder'=>$get('STUDIO_WAN22_ENCODER'),'vae'=>$get('STUDIO_WAN22_VAE')];
  $valid=static fn(string $s):bool=>preg_match('/^[A-Za-z0-9_.-]+\.safetensors$/D',$s)===1;
  if($valid($models['unet'])&&$valid($models['encoder'])&&$valid($models['vae'])){
   // 5B unified model: native portrait 720p-class, 121 frames at 24 fps.
   foreach(['t2v'=>false,'i2v'=>true] as $mode=>$reference){
    $routes['wan22-'.$mode]=$base+['kind'=>'video','label'=>'Wan 2.2 5B · '.($reference?'imagen a vídeo':'texto a vídeo'),'workflow_builder'=>'wan22_'.$mode,'models'=>$models,'width'=>704,'height'=>1280,'frames'=>121,'fps'=>24,'steps'=>30,'quality_score'=>95,'speed_score'=>30,'reference_image'=>$reference];
   }
  }
 }
 $valid=static fn(string $s):bool=>preg_match('/^[A-Za-z0-9_.-]+\\.safetensors$/D',$s)===1;
 // Opt in after GPU and native node/model checks; no automatic paid route.
 if($get('STUDIO_WAN_A14B_OWNED_READY')==='1'&&$get('STUDIO_WAN_A14B_LICENSE_CONFIRMED')==='1'){
  $common=['encoder'=>$get('STUDIO_WAN_A14B_ENCODER'),'vae'=>$get('STUDIO_WAN_A14B_VAE')];
  foreach(['I2V','T2V'] as $mode){
   $models=$common+['high'=>$get('STUDIO_WAN_A14B_'.$mode.'_HIGH'),'low'=>$get('STUDIO_WAN_A14B_'.$mode.'_LOW')];
   if(count(array_filter($models,$valid))!==4||$models['high']===$models['low'])continue;
   $ref=$mode==='I2V';$key=strtolower($mode);
   $routes['wan22-a14b-'.$key]=$base+['kind'=>'video','label'=>'Wan 2.2 A14B · '.($ref?'imagen a vídeo':'texto a vídeo'),'workflow_builder'=>'wan22_a14b_'.$key,'models'=>$models,'width'=>720,'height'=>1280,'frames'=>81,'fps'=>16,'steps'=>30,'quality_score'=>99,'speed_score'=>20,'reference_image'=>$ref];
  }
 }
 if($get('STUDIO_QWEN_EDIT_OWNED_READY')==='1'&&$get('STUDIO_QWEN_EDIT_LICENSE_CONFIRMED')==='1'){
  $models=['unet'=>$get('STUDIO_QWEN_EDIT_UNET'),'encoder'=>$get('STUDIO_QWEN_EDIT_ENCODER'),'vae'=>$get('STUDIO_QWEN_EDIT_VAE')];
  if(count(array_filter($models,$valid))===3)$routes['qwen-edit-2511']=$base+['kind'=>'image','label'=>'Qwen Image Edit 2511 · edición por instrucciones','workflow_builder'=>'qwen_edit_2511','models'=>$models,'steps'=>40,'quality_score'=>98,'speed_score'=>25,'reference_image'=>true];
 }
 // FLUX is an opt-in owned GPU route, never an externally billed endpoint.
 if($get('STUDIO_FLUX_OWNED_READY')==='1'&&$get('STUDIO_FLUX_LICENSE_CONFIRMED')==='1'){
  $models=['unet'=>$get('STUDIO_FLUX_UNET'),'clip_l'=>$get('STUDIO_FLUX_CLIP_L'),'t5'=>$get('STUDIO_FLUX_T5'),'vae'=>$get('STUDIO_FLUX_VAE')];
  if(count(array_filter($models,$valid))===4){
   foreach(['story'=>[768,1344],'feed'=>[896,1120],'square'=>[1024,1024],'wide'=>[1344,768]] as $aspect=>[$width,$height]){
    $routes['flux-schnell-'.$aspect]=$base+['kind'=>'image','label'=>'FLUX.1 Schnell · '.$aspect,'workflow_builder'=>'flux_schnell','models'=>$models,'width'=>$width,'height'=>$height,'quality_score'=>75,'speed_score'=>70];
   }
  }
 }
 // VACE is a distinct capability; never substitute an ordinary I2V route.
 if($get('STUDIO_VACE_OWNED_READY')==='1'&&$get('STUDIO_VACE_LICENSE_CONFIRMED')==='1'){
  $models=['encoder'=>$get('STUDIO_WAN_ENCODER'),'vae'=>$get('STUDIO_WAN_VAE')];
  foreach(['small'=>'STUDIO_VACE_SMALL_UNET','large'=>'STUDIO_VACE_LARGE_UNET'] as $tier=>$key){
   $m=$models+['unet'=>$get($key)];
   if(count(array_filter($m,$valid))!==3)continue;
   foreach(['portrait'=>[480,832],'landscape'=>[832,480],'square'=>[640,640]] as $aspect=>[$w,$h]){
    $routes['vace-'.$tier.'-'.$aspect]=$base+['kind'=>'video','label'=>'Wan VACE '.$tier.' · '.$aspect,'workflow_builder'=>'wan_vace','models'=>$m,'width'=>$w,'height'=>$h,'frames'=>49,'fps'=>16,'quality_score'=>$tier==='large'?96:80,'speed_score'=>$tier==='large'?20:55,'reference_image'=>true,'mask_conditioned'=>true,'require_local_motion'=>true];
   }
  }
 }
 if($routes)$out['media_routes']=$routes;
 return $out;
}
