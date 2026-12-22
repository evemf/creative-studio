<?php
declare(strict_types=1);
const NEURAL_UPSCALER_FILE='RealESRGAN_x2plus.pth';
/** Native ComfyUI Wan text-to-video graph. Operator must install matching weights
 * and validate the node catalog before enabling the route. No remote calls here.
 */
final class NeuralVideoWorkflow {
 /** Official Wan negative prompt plus our additions (see NeuralDirection.php). */
 public const NEGATIVE = '色调艳丽，过曝，静态，细节模糊不清，字幕，风格，作品，画作，画面，静止，整体发灰，最差质量，低质量，JPEG压缩残留，丑陋的，残缺的，多余的手指，画得不好的手部，画得不好的脸部，畸形的，毁容的，形态畸形的肢体，手指融合，静止不动的画面，杂乱的背景，三条腿，背景人很多，倒着走, static image, still frame, slideshow, frozen motion, watermark, text, logo, subtitles, flicker, temporal warping, morphing, sudden cut, exposure pumping, blurry, low quality';
 /** Native ComfyUI classes any graph built here may use; the worker allowlist must contain them all. */
 public const NODES = ['UNETLoader','CLIPLoader','VAELoader','CLIPTextEncode','ModelSamplingSD3','KSampler','KSamplerAdvanced','VAEDecode','EmptyHunyuanLatentVideo',
  'Wan22ImageToVideoLatent','WanImageToVideo','WanCameraEmbedding','WanCameraImageToVideo','LoadImage','ImageScale','ImageFromBatch','ImageBatch',
  'UpscaleModelLoader','ImageUpscaleWithModel','CreateVideo','SaveVideo','CLIPVisionLoader','CLIPVisionEncode','WanVaceToVideo','TrimVideoLatent','RepeatImageBatch','MaskToImage','ImageToMask','ImageCompositeMasked'];
 private const CAMERA_POSES = ['Static','Pan Up','Pan Down','Pan Left','Pan Right','Zoom In','Zoom Out','Anti Clockwise (ACW)','ClockWise (CW)'];
 private const SAMPLERS = ['uni_pc','uni_pc_bh2','euler','dpmpp_2m','res_multistep'];
 private const SCHEDULERS = ['simple','normal','beta','sgm_uniform'];

 /** One directed shot as a ComfyUI API graph.
  * plan: engine wan22_5b|wan22_a14b, mode t2v|i2v|camera (A14B), models, w, h, frames, fps, steps, cfg, shift,
  * sampler, scheduler, segments (1|2, each continues from the previous last frame), reference (bool),
  * pose + speed (camera mode), upscale (neural, single segment only) and final [w,h].
  * Placeholders filled by the caller: __PROMPT__, __SEED__ (segment n uses __SEED_n__), __REFERENCE_IMAGE__. */
 public static function shot(array $plan): array {
  $engine=(string)($plan['engine']??'');$w=(int)$plan['w'];$h=(int)$plan['h'];$frames=(int)$plan['frames'];$fps=(int)$plan['fps'];
  $steps=(int)$plan['steps'];$cfg=(float)$plan['cfg'];$shift=(float)$plan['shift'];$segments=(int)($plan['segments']??1);$ref=!empty($plan['reference']);
  $mode=(string)($plan['mode']??($ref?'i2v':'t2v'));$m=$plan['models']??[];
  $align=$engine==='wan22_5b'?32:16;
  if(!in_array($engine,['wan22_5b','wan22_a14b'],true))throw new InvalidArgumentException('Motor de vídeo no válido');
  if($w<256||$h<256||$w%$align||$h%$align||$w*$h>1048576||$frames<17||$frames>121||($frames-1)%4||$fps<8||$fps>30)throw new InvalidArgumentException('Resolución o duración de vídeo no válidas');
  if($steps<8||$steps>60||$cfg<1||$cfg>10||$shift<1||$shift>20||$segments<1||$segments>2)throw new InvalidArgumentException('Parámetros de muestreo no válidos');
  if(!in_array($plan['sampler']??'',self::SAMPLERS,true)||!in_array($plan['scheduler']??'',self::SCHEDULERS,true))throw new InvalidArgumentException('Muestreador no admitido');
  if($engine==='wan22_a14b'&&!in_array($mode,['t2v','i2v','camera'],true))throw new InvalidArgumentException('Modo A14B no válido');
  if($mode==='camera'&&(!$ref||!in_array($plan['pose']??'',self::CAMERA_POSES,true)))throw new InvalidArgumentException('El control de trayectoria necesita imagen de referencia y una trayectoria válida');
  $file=static function($v):string{if(!is_string($v)||!preg_match('/^[A-Za-z0-9_.-]+\.safetensors$/D',$v))throw new InvalidArgumentException('Invalid model filename');return $v;};
  $g=[];$id=0;$add=static function(string $class,array $inputs)use(&$g,&$id):string{$g[(string)++$id]=['class_type'=>$class,'inputs'=>$inputs];return (string)$id;};
  $clip=$add('CLIPLoader',['clip_name'=>$file($m['encoder']??''),'type'=>'wan','device'=>'default']);
  $vae=$add('VAELoader',['vae_name'=>$file($m['vae']??'')]);
  $pos=$add('CLIPTextEncode',['clip'=>[$clip,0],'text'=>'__PROMPT__']);
  $neg=$add('CLIPTextEncode',['clip'=>[$clip,0],'text'=>(string)($plan['negative']??self::NEGATIVE)]);
  $sampled=static function(string $unet)use($add,$shift):string{return $add('ModelSamplingSD3',['model'=>[$add('UNETLoader',['unet_name'=>$unet,'weight_dtype'=>'default']),0],'shift'=>$shift]);};
  $experts=[];
  $expert=static function(string $kind)use(&$experts,$m,$file,$sampled):array{
   if(!isset($experts[$kind])){$pair=$m[$kind]??[];$hi=$file($pair['high']??'');$lo=$file($pair['low']??'');if($hi===$lo)throw new InvalidArgumentException('Se requieren dos expertos distintos');$experts[$kind]=[$sampled($hi),$sampled($lo)];}
   return $experts[$kind];
  };
  $model5b=$engine==='wan22_5b'?$sampled($file($m['unet']??'')):null;
  $start=null;
  if($ref){$load=$add('LoadImage',['image'=>'__REFERENCE_IMAGE__']);$start=[$add('ImageScale',['image'=>[$load,0],'upscale_method'=>'lanczos','width'=>$w,'height'=>$h,'crop'=>'center']),0];}
  $parts=[];
  for($s=1;$s<=$segments;$s++){
   $seed=$s===1?'__SEED__':'__SEED_'.$s.'__';
   if($s>1)$start=[$add('ImageFromBatch',['image'=>[$parts[$s-2],0],'batch_index'=>-1,'length'=>1]),0];
   if($engine==='wan22_5b'){
    $latent=$add('Wan22ImageToVideoLatent',['vae'=>[$vae,0],'width'=>$w,'height'=>$h,'length'=>$frames,'batch_size'=>1]+($start?['start_image'=>$start]:[]));
    $out=$add('KSampler',['model'=>[$model5b,0],'positive'=>[$pos,0],'negative'=>[$neg,0],'latent_image'=>[$latent,0],'seed'=>$seed,'steps'=>$steps,'cfg'=>$cfg,'sampler_name'=>$plan['sampler'],'scheduler'=>$plan['scheduler'],'denoise'=>1.0]);
   }else{
    // Text-only shots continue with the image-to-video experts: T2V weights cannot take a start frame.
    $kind=$mode==='camera'?'camera':($start?'i2v':'t2v');[$high,$low]=$expert($kind);
    $p=[$pos,0];$n=[$neg,0];
    if($kind==='t2v')$lat=[$add('EmptyHunyuanLatentVideo',['width'=>$w,'height'=>$h,'length'=>$frames,'batch_size'=>1]),0];
    else{
     $base=['positive'=>[$pos,0],'negative'=>[$neg,0],'vae'=>[$vae,0],'width'=>$w,'height'=>$h,'length'=>$frames,'batch_size'=>1,'start_image'=>$start];
     $node=$kind==='camera'
      ?$add('WanCameraImageToVideo',$base+['camera_conditions'=>[$add('WanCameraEmbedding',['camera_pose'=>$plan['pose'],'width'=>$w,'height'=>$h,'length'=>$frames,'speed'=>max(0.1,min(3.0,(float)($plan['speed']??1.0)))]),0]])
      :$add('WanImageToVideo',$base);
     $p=[$node,0];$n=[$node,1];$lat=[$node,2];
    }
    // High-noise expert lays out composition and motion, low-noise expert refines detail.
    $split=(int)ceil($steps*0.5);$common=['steps'=>$steps,'cfg'=>$cfg,'sampler_name'=>$plan['sampler'],'scheduler'=>$plan['scheduler'],'positive'=>$p,'negative'=>$n];
    $first=$add('KSamplerAdvanced',$common+['model'=>[$high,0],'latent_image'=>$lat,'add_noise'=>'enable','noise_seed'=>$seed,'start_at_step'=>0,'end_at_step'=>$split,'return_with_leftover_noise'=>'enable']);
    $out=$add('KSamplerAdvanced',$common+['model'=>[$low,0],'latent_image'=>[$first,0],'add_noise'=>'disable','noise_seed'=>$seed,'start_at_step'=>$split,'end_at_step'=>$steps,'return_with_leftover_noise'=>'disable']);
   }
   $parts[]=$add('VAEDecode',['samples'=>[$out,0],'vae'=>[$vae,0]]);
  }
  $images=[$parts[0],0];
  // The continuation starts on the previous last frame: drop that duplicate before joining.
  if($segments===2)$images=[$add('ImageBatch',['image1'=>$images,'image2'=>[$add('ImageFromBatch',['image'=>[$parts[1],0],'batch_index'=>1,'length'=>$frames-1]),0]]),0];
  if(!empty($plan['final'])){
   [$fw,$fh]=$plan['final'];if($fw%2||$fh%2||$fw*$fh>2073600)throw new InvalidArgumentException('Resolución final no válida');
   if(!empty($plan['upscale'])){
    if($segments>1)throw new InvalidArgumentException('El escalado neuronal se aplica a planos de un segmento');
    $images=[$add('ImageUpscaleWithModel',['upscale_model'=>[$add('UpscaleModelLoader',['model_name'=>NEURAL_UPSCALER_FILE]),0],'image'=>$images]),0];
   }
   $images=[$add('ImageScale',['image'=>$images,'upscale_method'=>'lanczos','width'=>$fw,'height'=>$fh,'crop'=>'center']),0];
  }
  $video=$add('CreateVideo',['images'=>$images,'fps'=>$fps]);
  $add('SaveVideo',['video'=>[$video,0],'filename_prefix'=>$engine==='wan22_5b'?'studio/wan22':'studio/wan22-a14b','format'=>'mp4','codec'=>'h264']);
  foreach($g as $node)if(!in_array($node['class_type'],self::NODES,true))throw new LogicException('Nodo fuera de la lista del worker');
  return $g;
 }

 /** VACE regional motion from one RGBA reference: alpha=0 marks editable pixels.
  * The repeated RGB control preserves the scene as conditioning, not as a guarantee.
  * The original RGB is also the appearance reference; trim its latent before decoding. */
 public static function vace(array $m,int $w,int $h,int $frames=49,int $fps=16):array {
  $g=self::wan((string)($m['unet']??''),(string)($m['encoder']??''),(string)($m['vae']??''),$w,$h,$frames,$fps);
  $node=static fn(string $type,array $inputs)=>['class_type'=>$type,'inputs'=>$inputs];
  $g['12']=$node('LoadImage',['image'=>'__REFERENCE_IMAGE__']);
  $g['13']=$node('ImageScale',['image'=>['12',0],'upscale_method'=>'lanczos','width'=>$w,'height'=>$h,'crop'=>'center']);
  $g['14']=$node('RepeatImageBatch',['image'=>['13',0],'amount'=>$frames]);
  $g['15']=$node('MaskToImage',['mask'=>['12',1]]);
  $g['16']=$node('ImageScale',['image'=>['15',0],'upscale_method'=>'nearest-exact','width'=>$w,'height'=>$h,'crop'=>'center']);
  $g['17']=$node('RepeatImageBatch',['image'=>['16',0],'amount'=>$frames]);
  $g['18']=$node('ImageToMask',['image'=>['17',0],'channel'=>'red']);
  $g['6']=$node('WanVaceToVideo',['positive'=>['4',0],'negative'=>['5',0],'vae'=>['3',0],'width'=>$w,'height'=>$h,'length'=>$frames,'batch_size'=>1,'strength'=>1.0,'control_video'=>['14',0],'control_masks'=>['18',0],'reference_image'=>['13',0]]);
  $g['8']['inputs']['positive']=['6',0];$g['8']['inputs']['negative']=['6',1];$g['8']['inputs']['latent_image']=['6',2];
  $g['19']=$node('TrimVideoLatent',['samples'=>['8',0],'trim_amount'=>['6',3]]);
  $g['9']['inputs']['samples']=['19',0];
  // Composite decoded movement over the unchanged original outside the editable region.
  $g['20']=$node('ImageCompositeMasked',['destination'=>['14',0],'source'=>['9',0],'mask'=>['18',0],'x'=>0,'y'=>0,'resize_source'=>false]);
  $g['10']['inputs']['images']=['20',0];
  return $g;
 }

 public static function wan(string $unet,string $encoder,string $vae,int $width=480,int $height=832,int $frames=81,int $fps=16):array {
  foreach([$unet,$encoder,$vae] as $file)if(!preg_match('/^[A-Za-z0-9_.-]+\\.safetensors$/D',$file))throw new InvalidArgumentException('Invalid model filename');
  if($width<256||$height<256||$width%16||$height%16||$width*$height>1048576||$frames<17||$frames>121||($frames-1)%4||$fps<8||$fps>30)throw new InvalidArgumentException('Invalid video dimensions or duration');
  $node=static fn(string $type,array $inputs)=>['class_type'=>$type,'inputs'=>$inputs];
  return [
   '1'=>$node('UNETLoader',['unet_name'=>$unet,'weight_dtype'=>'default']),
   '2'=>$node('CLIPLoader',['clip_name'=>$encoder,'type'=>'wan','device'=>'default']),
   '3'=>$node('VAELoader',['vae_name'=>$vae]),
   '4'=>$node('CLIPTextEncode',['clip'=>['2',0],'text'=>'__PROMPT__']),
   '5'=>$node('CLIPTextEncode',['clip'=>['2',0],'text'=>self::NEGATIVE]),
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
