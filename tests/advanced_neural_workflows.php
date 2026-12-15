<?php
declare(strict_types=1);
require_once __DIR__.'/../src/MediaGeneration.php';
require_once __DIR__.'/../src/NeuralEnvironment.php';
function advanced_check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$env=['STUDIO_COMFY_OWNED_CONFIRMED'=>'1','STUDIO_COMFY_NO_EXTERNAL_BILLING'=>'1','STUDIO_COMFY_URL'=>'https://gpu.example.com','STUDIO_COMFY_TOKEN'=>str_repeat('a',32),
 'STUDIO_WAN_A14B_OWNED_READY'=>'1','STUDIO_WAN_A14B_LICENSE_CONFIRMED'=>'1','STUDIO_WAN_A14B_ENCODER'=>'encoder.safetensors','STUDIO_WAN_A14B_VAE'=>'vae.safetensors','STUDIO_WAN_A14B_I2V_HIGH'=>'high.safetensors','STUDIO_WAN_A14B_I2V_LOW'=>'low.safetensors','STUDIO_WAN_A14B_T2V_HIGH'=>'thigh.safetensors','STUDIO_WAN_A14B_T2V_LOW'=>'tlow.safetensors',
 'STUDIO_QWEN_EDIT_OWNED_READY'=>'1','STUDIO_QWEN_EDIT_LICENSE_CONFIRMED'=>'1','STUDIO_QWEN_EDIT_UNET'=>'qwen.safetensors','STUDIO_QWEN_EDIT_ENCODER'=>'clip.safetensors','STUDIO_QWEN_EDIT_VAE'=>'qvae.safetensors'];
advanced_check(studio_neural_environment(array_replace($env,['STUDIO_COMFY_NO_EXTERNAL_BILLING'=>'0']))===[],'Unconfirmed billing');
$c=studio_neural_environment($env);
foreach(['wan22-a14b-i2v'=>'video','wan22-a14b-t2v'=>'video','qwen-edit-2511'=>'image'] as $id=>$kind){
 $r=media_generation_config($c,$kind,$id);compute_require_zero_charge($r);
 $g=media_generation_graph($r['workflow'],'Subject changes naturally',123);
 if(!empty($r['reference_image']))$g=reference_media_graph($g,'studio-'.str_repeat('a',32).'.png');
 foreach($g as $node)foreach($node['inputs'] as $input){
  if(is_array($input)&&count($input)===2&&is_string($input[0]))advanced_check(isset($g[$input[0]]),'Broken graph link');
  advanced_check(!is_string($input)||!in_array($input,['__PROMPT__','__SEED__','__REFERENCE_IMAGE__'],true),'Unresolved placeholder');
 }
 if($kind==='video'){
  advanced_check($g['8']['inputs']['end_at_step']===$g['16']['inputs']['start_at_step'],'Denoise discontinuity');
  advanced_check($g['16']['inputs']['add_noise']==='disable'&&$g['9']['inputs']['samples']===['16',0],'Second expert output');
 }else advanced_check($g['6']['inputs']['prompt']==='Subject changes naturally','Image edit prompt not substituted');
}
advanced_check(!isset(studio_neural_environment(array_replace($env,['STUDIO_QWEN_EDIT_LICENSE_CONFIRMED'=>'0']))['media_routes']['qwen-edit-2511']),'Unconfirmed license');
require_once __DIR__.'/../src/CinematicDirection.php';
$prompt=cinematic_motion_prompt('The ceramicist shapes a cup','tracking','close');
advanced_check(str_contains($prompt,'tracking shot')&&str_contains($prompt,'close-up'),'Camera and framing');
$invalid=false;try{cinematic_motion_prompt('A person walks','bad','auto');}catch(InvalidArgumentException $e){$invalid=true;}
advanced_check($invalid,'Invalid camera rejected');
echo "Advanced neural workflow contracts OK (no GPU or billing)\n";

require_once __DIR__.'/../src/ProductionMaterial.php';
$m=production_material_request('edit',42,'image/png','Change only the background',true);$r=production_material_image_request($m,42,768,1360,'edit-test');if($r['source']!==42||$r['operation']!=='edit'||$r['profile']!=='quality')throw new RuntimeException('Source edit lost');
$m=production_material_request('reference',42,'image/jpeg','A new scene with same object',true);$r=production_material_image_request($m,42,768,1360,'ref-test');if($r['references']!==[42]||isset($r['source']))throw new RuntimeException('Reference generation lost');
foreach([['original',42,'image/png','',false],['edit',42,'video/mp4','Change it',true],['reference',42,'image/png','Change it',false],['reuse',null,null,'',false]] as $bad){try{production_material_request(...$bad);throw new LogicException('Invalid source mode accepted');}catch(InvalidArgumentException){}}
echo "Explicit source intent, consent and reference requests OK\n";
$m=production_material_request('brand_scene',null,null,'A ceramic coffee cup with our logo printed on its curved surface',true);$r=production_brand_scene_request($m,5,0,768,1360,'logo-test');if($r['references']!==[5]||$r['operation']!=='reference'||!str_contains($r['prompt'],'curvature'))throw new RuntimeException('Scene logo lost');$r=production_brand_scene_request($m,5,42,768,1360,'logo-existing');if($r['references']!==[5,42])throw new RuntimeException('Source and logo not retained');if(production_brand_scene_surface('warm coffee cup on a table')!=='cup'||production_brand_scene_surface('mountain scenery')!==null)throw new RuntimeException('Unsuitable logo placement');echo "Scene-integrated brand reference OK\n";

require_once __DIR__.'/../src/CinematicDirection.php';$shot=cinematic_shot_direction(['action'=>'Hands pour coffee','camera'=>'tracking','framing'=>'close'],'fallback');if($shot['camera']!=='tracking'||$shot['framing']!=='close'||!str_contains(cinematic_motion_prompt($shot['action'],$shot['camera'],$shot['framing']),'screen direction'))throw new RuntimeException('Cinematic shot direction missing');$shot=cinematic_shot_direction(['camera'=>['invalid'],'framing'=>'bad'],'A moving subject');if($shot['camera']!=='locked'||$shot['framing']!=='auto')throw new RuntimeException('Invalid direction accepted');
