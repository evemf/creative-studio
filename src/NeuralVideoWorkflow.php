<?php
declare(strict_types=1);
/** Native ComfyUI Wan text-to-video graph. Operator must install matching weights
 * and validate the node catalog before enabling the route. No remote calls here.
 */
final class NeuralVideoWorkflow {
 public static function wan(string $unet,string $encoder,string $vae,int $width=480,int $height=832,int $frames=81,int $fps=16):array {
  foreach([$unet,$encoder,$vae] as $file)if(!preg_match('/^[A-Za-z0-9_.-]+\\.safetensors$/D',$file))throw new InvalidArgumentException('Invalid model filename');
  if($width<256||$height<256||$width%16||$height%16||$width*$height>1048576||$frames<17||$frames>121||($frames-1)%4||$fps<8||$fps>30)throw new InvalidArgumentException('Invalid video dimensions or duration');
  $node=static fn(string $type,array $inputs)=>['class_type'=>$type,'inputs'=>$inputs];
  return [
   '1'=>$node('UNETLoader',['unet_name'=>$unet,'weight_dtype'=>'default']),
   '2'=>$node('CLIPLoader',['clip_name'=>$encoder,'type'=>'wan','device'=>'default']),
   '3'=>$node('VAELoader',['vae_name'=>$vae]),
   '4'=>$node('CLIPTextEncode',['clip'=>['2',0],'text'=>'__PROMPT__']),
   '5'=>$node('CLIPTextEncode',['clip'=>['2',0],'text'=>'blurry, low quality, distorted anatomy, watermark, text, flicker, static frame, temporal warping, exposure pumping, sudden scene cuts, inconsistent identity, unstable geometry']),
   '6'=>$node('EmptyHunyuanLatentVideo',['width'=>$width,'height'=>$height,'length'=>$frames,'batch_size'=>1]),
   '7'=>$node('ModelSamplingSD3',['model'=>['1',0],'shift'=>8.0]),
   '8'=>$node('KSampler',['model'=>['7',0],'positive'=>['4',0],'negative'=>['5',0],'latent_image'=>['6',0],'seed'=>'__SEED__','steps'=>30,'cfg'=>6.0,'sampler_name'=>'uni_pc','scheduler'=>'simple','denoise'=>1.0]),
   '9'=>$node('VAEDecode',['samples'=>['8',0],'vae'=>['3',0]]),
   '10'=>$node('CreateVideo',['images'=>['9',0],'fps'=>$fps]),
   '11'=>$node('SaveVideo',['video'=>['10',0],'filename_prefix'=>'studio/wan','format'=>'mp4','codec'=>'h264'])
  ];
 }

 /** Dual-expert Wan 2.2 A14B: high noise establishes motion, low noise refines detail.
  * No third-party LoRA, custom nodes or partner API. Native Wan 2.1 VAE.
  */
 public static function wan22A14B(array $models,int $width,int $height,int $frames,int $fps,int $steps,bool $reference):array {
  if($steps<16||$steps>50||$width%16||$height%16)throw new InvalidArgumentException('Perfil A14B inválido');
  $high=(string)($models['high']??'');$low=(string)($models['low']??'');
  if($high===$low||!preg_match('/^[A-Za-z0-9_.-]+\\.safetensors$/D',$low))throw new InvalidArgumentException('Se requieren dos expertos distintos');
  $g=self::wan($high,(string)($models['encoder']??''),(string)($models['vae']??''),$width,$height,$frames,$fps);
  $n=static fn(string $class,array $inputs)=>['class_type'=>$class,'inputs'=>$inputs];
  $g['12']=$n('UNETLoader',['unet_name'=>$low,'weight_dtype'=>'default']);
  $g['13']=$n('ModelSamplingSD3',['model'=>['12',0],'shift'=>8.0]);
  $positive=['4',0];$negative=['5',0];$latent=['6',0];
  if($reference){
   $g['14']=$n('LoadImage',['image'=>'__REFERENCE_IMAGE__']);
   $g['15']=$n('ImageScale',['image'=>['14',0],'upscale_method'=>'lanczos','width'=>$width,'height'=>$height,'crop'=>'center']);
   $g['6']=$n('WanImageToVideo',['positive'=>$positive,'negative'=>$negative,'vae'=>['3',0],'width'=>$width,'height'=>$height,'length'=>$frames,'batch_size'=>1,'start_image'=>['15',0]]);
   $positive=['6',0];$negative=['6',1];$latent=['6',2];
  }
  $split=(int)ceil($steps*0.5);
  $sampling=['steps'=>$steps,'cfg'=>5.0,'sampler_name'=>'euler','scheduler'=>'simple','positive'=>$positive,'negative'=>$negative];
  $g['8']=$n('KSamplerAdvanced',$sampling+['model'=>['7',0],'latent_image'=>$latent,'add_noise'=>'enable','noise_seed'=>'__SEED__','start_at_step'=>0,'end_at_step'=>$split,'return_with_leftover_noise'=>'enable']);
  $g['16']=$n('KSamplerAdvanced',$sampling+['model'=>['13',0],'latent_image'=>['8',0],'add_noise'=>'disable','noise_seed'=>'__SEED__','start_at_step'=>$split,'end_at_step'=>$steps,'return_with_leftover_noise'=>'disable']);
  $g['9']['inputs']['samples']=['16',0];$g['11']['inputs']['filename_prefix']='studio/wan22-a14b';
  return $g;
 }

 /** Wan 2.2 TI2V 5B has its own VAE and latent node. Share the graph with RunPod. */
 public static function wan22(array $models,int $width,int $height,int $frames,int $fps,int $steps,bool $reference):array {
  if($width%32||$height%32||$steps<16||$steps>50)throw new InvalidArgumentException('Perfil Wan 2.2 inválido');
  $g=self::wan((string)($models['unet']??''),(string)($models['encoder']??''),(string)($models['vae']??''),$width,$height,$frames,$fps);
  $g['6']=['class_type'=>'Wan22ImageToVideoLatent','inputs'=>['vae'=>['3',0],'width'=>$width,'height'=>$height,'length'=>$frames,'batch_size'=>1]];
  $g['8']['inputs']['steps']=$steps;
  $g['8']['inputs']['cfg']=5.0;
  $g['11']['inputs']['filename_prefix']='studio/wan22';
  if($reference){
   $g['12']=['class_type'=>'LoadImage','inputs'=>['image'=>'__REFERENCE_IMAGE__']];
   $g['13']=['class_type'=>'ImageScale','inputs'=>['image'=>['12',0],'upscale_method'=>'lanczos','width'=>$width,'height'=>$height,'crop'=>'center']];
   $g['6']['inputs']['start_image']=['13',0];
  }
  return $g;
 }
}
