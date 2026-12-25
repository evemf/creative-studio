<?php
declare(strict_types=1);
/** Instruction-based image editing; retains a private reference and its aspect ratio.
 * Native nodes only, no commercial API or tenant-provided graph.
 */
final class NeuralImageWorkflow {
 /** FLUX.1 schnell (Apache-2.0 weights); native ComfyUI text-to-image, not identity editing. */
 public static function fluxSchnell(array $models,int $width=1024,int $height=1024):array {
  foreach(['unet','clip_l','t5','vae'] as $k)if(!preg_match('/^[A-Za-z0-9_.-]+[.]safetensors$/D',(string)($models[$k]??'')))throw new InvalidArgumentException('Pesos FLUX no válidos');
  if($width<256||$height<256||$width>1536||$height>1536||$width%16||$height%16||$width*$height>1572864)throw new InvalidArgumentException('Resolución FLUX no válida');
  $n=static fn(string $class,array $inputs)=>['class_type'=>$class,'inputs'=>$inputs];
  return [
   '1'=>$n('UNETLoader',['unet_name'=>$models['unet'],'weight_dtype'=>'default']),
   '2'=>$n('DualCLIPLoader',['clip_name1'=>$models['clip_l'],'clip_name2'=>$models['t5'],'type'=>'flux','device'=>'default']),
   '3'=>$n('VAELoader',['vae_name'=>$models['vae']]),
   '4'=>$n('CLIPTextEncode',['clip'=>['2',0],'text'=>'__PROMPT__']),
   '5'=>$n('CLIPTextEncode',['clip'=>['2',0],'text'=>'']),
   '6'=>$n('EmptySD3LatentImage',['width'=>$width,'height'=>$height,'batch_size'=>1]),
   '7'=>$n('KSampler',['model'=>['1',0],'positive'=>['4',0],'negative'=>['5',0],'latent_image'=>['6',0],'seed'=>'__SEED__','steps'=>4,'cfg'=>1.0,'sampler_name'=>'euler','scheduler'=>'simple','denoise'=>1.0]),
   '8'=>$n('VAEDecode',['samples'=>['7',0],'vae'=>['3',0]]),
   '9'=>$n('SaveImage',['images'=>['8',0],'filename_prefix'=>'studio/flux-schnell'])
  ];
 }

 public static function qwenEdit(array $models,int $steps=40):array {
  foreach(['unet','encoder','vae'] as $k)if(!preg_match('/^[A-Za-z0-9_.-]+\\.safetensors$/D',(string)($models[$k]??'')))throw new InvalidArgumentException('Pesos Qwen no válidos');
  if($steps<20||$steps>50)throw new InvalidArgumentException('Pasos Qwen no válidos');
  $n=static fn(string $class,array $inputs)=>['class_type'=>$class,'inputs'=>$inputs];
  $condition=['clip'=>['2',0],'vae'=>['3',0],'image1'=>['5',0]];
  return [
   '1'=>$n('UNETLoader',['unet_name'=>$models['unet'],'weight_dtype'=>'default']),
   '2'=>$n('CLIPLoader',['clip_name'=>$models['encoder'],'type'=>'qwen_image','device'=>'default']),
   '3'=>$n('VAELoader',['vae_name'=>$models['vae']]),
   '4'=>$n('LoadImage',['image'=>'__REFERENCE_IMAGE__']),
   '5'=>$n('FluxKontextImageScale',['image'=>['4',0]]),
   '6'=>$n('TextEncodeQwenImageEditPlus',$condition+['prompt'=>'__PROMPT__']),
   '7'=>$n('TextEncodeQwenImageEditPlus',$condition+['prompt'=>'']),
   '8'=>$n('VAEEncode',['pixels'=>['5',0],'vae'=>['3',0]]),
   '9'=>$n('ModelSamplingAuraFlow',['model'=>['1',0],'shift'=>3.1]),
   '10'=>$n('CFGNorm',['model'=>['9',0],'strength'=>1.0]),
   '11'=>$n('KSampler',['model'=>['10',0],'positive'=>['6',0],'negative'=>['7',0],'latent_image'=>['8',0],'seed'=>'__SEED__','steps'=>$steps,'cfg'=>4.0,'sampler_name'=>'euler','scheduler'=>'simple','denoise'=>1.0]),
   '12'=>$n('VAEDecode',['samples'=>['11',0],'vae'=>['3',0]]),
   '13'=>$n('SaveImage',['images'=>['12',0],'filename_prefix'=>'studio/qwen-edit'])
  ];
 }
}
