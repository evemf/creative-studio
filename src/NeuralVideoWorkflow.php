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
}
