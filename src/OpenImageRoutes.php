<?php
declare(strict_types=1);
// Only built-in ComfyUI nodes; no arbitrary graph supplied by a tenant.
function studio_sdxl_routes(): array {
 $base=['enabled'=>true,'operator_confirmed'=>true,'commercial_license_confirmed'=>true,'cost_class'=>'self_hosted','billing_mode'=>'owned_hardware','no_external_billing_confirmed'=>true,'url'=>'http://127.0.0.1:8188','kind'=>'image'];
 $graph=['1'=>['class_type'=>'CheckpointLoaderSimple','inputs'=>['ckpt_name'=>'sd_xl_base_1.0.safetensors']], '2'=>['class_type'=>'CLIPTextEncode','inputs'=>['clip'=>['1',1],'text'=>'__PROMPT__']], '3'=>['class_type'=>'CLIPTextEncode','inputs'=>['clip'=>['1',1],'text'=>'blurry, distorted, watermark, illegible text, duplicated objects, malformed hands, inconsistent perspective, harsh compression artifacts, oversharpening']], '4'=>['class_type'=>'EmptyLatentImage','inputs'=>['width'=>832,'height'=>1216,'batch_size'=>1]], '5'=>['class_type'=>'KSampler','inputs'=>['model'=>['1',0],'positive'=>['2',0],'negative'=>['3',0],'latent_image'=>['4',0],'seed'=>'__SEED__','steps'=>25,'cfg'=>6.5,'sampler_name'=>'dpmpp_2m','scheduler'=>'karras','denoise'=>1.0]], '6'=>['class_type'=>'VAEDecode','inputs'=>['samples'=>['5',0],'vae'=>['1',2]]], '7'=>['class_type'=>'SaveImage','inputs'=>['images'=>['6',0],'filename_prefix'=>'studio']]];
 $edit=$graph;$edit['4']=['class_type'=>'LoadImage','inputs'=>['image'=>'__REFERENCE_IMAGE__']];$edit['8']=['class_type'=>'ImageScale','inputs'=>['image'=>['4',0],'upscale_method'=>'lanczos','width'=>832,'height'=>1216,'crop'=>'center']];$edit['9']=['class_type'=>'VAEEncode','inputs'=>['pixels'=>['8',0],'vae'=>['1',2]]];$edit['5']['inputs']['latent_image']=['9',0];$edit['5']['inputs']['denoise']=0.55;
 $routes=[];
 foreach(['portrait'=>[832,1216],'feed'=>[896,1120],'story'=>[768,1344],'square'=>[1024,1024],'wide'=>[1216,832]] as $name=>[$w,$h]){
  $g=$graph;$g['4']['inputs']['width']=$w;$g['4']['inputs']['height']=$h;
  $routes['sdxl-'.$name]=$base+['label'=>'SDXL · '.$name,'workflow'=>$g,'width'=>$w,'height'=>$h,'quality_score'=>75,'speed_score'=>65];
 }
 $routes['sdxl-reference']=$base+['label'=>'SDXL · Variación de fotografía','workflow'=>$edit,'reference_image'=>true,'width'=>832,'height'=>1216,'quality_score'=>75,'speed_score'=>60];
 return $routes;
}
function studio_open_image_config(array $config): array {
 if(($config['sdxl_owned_confirmed']??false)!==true)return $config;
 $routes=studio_sdxl_routes();
 if(isset($config['sdxl_remote'])) {
  $remote=$config['sdxl_remote'];
  if(!is_array($remote))throw new InvalidArgumentException('Configuración SDXL remota inválida');
  foreach($routes as &$r) {
   $r['url']=rtrim((string)($remote['url']??''),'/');
   $r['gateway_token']=$remote['token']??'';
   $r['remote_authorized']=true;
   $r['remote_owned_confirmed']=($remote['owned_confirmed']??false)===true;
   $r['no_external_billing_confirmed']=($remote['no_external_billing_confirmed']??false)===true;
  }unset($r);
 }
 $config['media_routes']=array_replace($routes,$config['media_routes']??[]);return $config;
}
