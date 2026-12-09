<?php
declare(strict_types=1);
require_once __DIR__.'/../src/MediaGeneration.php';
$base=['kind'=>'video','enabled'=>true,'operator_confirmed'=>true,'commercial_license_confirmed'=>true,'cost_class'=>'self_hosted','billing_mode'=>'owned_hardware','no_external_billing_confirmed'=>true,'url'=>'http://localhost:8188','models'=>['unet'=>'wan.safetensors','encoder'=>'umt5.safetensors','vae'=>'vae.safetensors','clip_vision'=>'vision.safetensors']];
foreach(['wan_t2v','wan_i2v'] as $builder){
 $r=media_generation_config(['media_routes'=>['test'=>array_replace($base,['workflow_builder'=>$builder])]],'video','test');
 compute_require_zero_charge($r);
 $g=media_generation_graph($r['workflow'],'A camera moves slowly through a restaurant',42);
 if($builder==='wan_i2v'){
  $g=reference_media_graph($g,'studio-'.str_repeat('a',32).'.png');
  if($g['6']['class_type']!=='WanImageToVideo'||$g['8']['inputs']['latent_image']!==['6',2]||empty($r['reference_image']))throw new RuntimeException('Invalid I2V conditioning');
 }
 foreach($g as $id=>$node)foreach($node['inputs'] as $input){
  if(is_array($input)&&count($input)===2&&is_string($input[0])&&!isset($g[$input[0]]))throw new RuntimeException('Broken graph link');
  if(is_string($input)&&in_array($input,['__PROMPT__','__SEED__','__REFERENCE_IMAGE__'],true))throw new RuntimeException('Unresolved placeholder');
 }
 echo "PASS: $builder graph contract\n";
}
echo "No GPU or network used; real inference remains unverified.\n";
