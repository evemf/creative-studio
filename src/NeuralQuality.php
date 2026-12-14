<?php
declare(strict_types=1);
require_once __DIR__.'/MediaTools.php';

/** Bounded, CPU-only admission checks. Never infer realism or artistic merit from these metrics. */
function neural_quality_sample(string $ffmpeg,string $path,?float $at):string {
 $tmp=tempnam(sys_get_temp_dir(),'studio-neural-qa-');
 if($tmp===false)throw new RuntimeException('Temporal de control neuronal no disponible');
 try{
  $args=$at===null?[]:['-ss',sprintf('%.4F',$at)];
  $args=array_merge($args,['-i',$path,'-map','0:v:0','-frames:v','1','-filter_threads','1','-vf','scale=96:96:flags=area,format=rgb24','-an','-threads','1','-f','rawvideo',$tmp]);
  media_ffmpeg($ffmpeg,$args,20);
  $bytes=file_get_contents($tmp);
  if(!is_string($bytes)||strlen($bytes)!==96*96*3)throw new RuntimeException('No se pudo decodificar el fotograma neuronal');
  return $bytes;
 }finally{@unlink($tmp);}
}
function neural_quality_measure(array $frames):array {
 if(!$frames||count($frames)>5)throw new InvalidArgumentException('Muestras neuronales no válidas');
 $maxSpatial=0.0;$maxDifference=0.0;$maxChanged=0.0;$prev=null;
 foreach($frames as $raw){
  if(!is_string($raw)||strlen($raw)!==96*96*3)throw new InvalidArgumentException('Muestra neuronal incompleta');
  $sum=[0,0,0];$sq=[0,0,0];$diff=0;$changed=0;$n=9216;
  for($i=0;$i<strlen($raw);$i+=3){
   $peak=0;
   for($k=0;$k<3;$k++){
    $v=ord($raw[$i+$k]);$sum[$k]+=$v;$sq[$k]+=$v*$v;
    if($prev!==null){$d=abs($v-ord($prev[$i+$k]));$diff+=$d;$peak=max($peak,$d);}
   }
   if($peak>3)$changed++;
  }
  for($k=0;$k<3;$k++)$maxSpatial=max($maxSpatial,sqrt(max(0,$sq[$k]/$n-($sum[$k]/$n)**2)));
  if($prev!==null){$maxDifference=max($maxDifference,$diff/($n*3));$maxChanged=max($maxChanged,$changed/$n);}
  $prev=$raw;
 }
 // Reject only almost perfectly uniform material or essentially identical frames.
 // Subtle motion, animation, and low-light imagery are otherwise left for visual review.
 $failures=[];
 if($maxSpatial<1.0)$failures[]='Fotogramas prácticamente uniformes';
 if(count($frames)>1&&$maxDifference<0.08&&$maxChanged<0.001)$failures[]='Sin cambio temporal apreciable en las muestras';
 return ['passed'=>!$failures,'failures'=>$failures,'sample_count'=>count($frames),'spatial_stddev'=>round($maxSpatial,3),
  'max_mean_frame_difference'=>round($maxDifference,3),'max_changed_pixel_fraction'=>round($maxChanged,5),'assessment'=>'sampled_technical_only'];
}
/** Validate actual encoded result, without spending tokens or generating another asset. */
function neural_quality_inspect(array $config,string $path,string $kind,array $expected=[]):array {
 $ffmpeg=(string)($config['ffmpeg_binary']??'/usr/bin/ffmpeg');
 if($kind==='image'){
  $info=@getimagesize($path);
  if(!$info||!in_array($info['mime'],['image/png','image/jpeg'],true)||min($info[0],$info[1])<256||$info[0]*$info[1]>40000000)throw new RuntimeException('Imagen neuronal con formato o resolución no válidos');
  $w=$info[0];$h=$info[1];$frames=[neural_quality_sample($ffmpeg,$path,null)];$detail=['width'=>$w,'height'=>$h,'mime'=>$info['mime']];
 }elseif($kind==='video'){
  $p=media_streams((string)($config['ffprobe_binary']??'/usr/bin/ffprobe'),$path);
  $w=(int)($p['video']['width']??0);$h=(int)($p['video']['height']??0);$duration=(float)$p['duration'];
  if(($p['video']['codec']??'')!=='h264'||min($w,$h)<256||$w*$h>16777216||!is_finite($duration)||$duration<1||$duration>180)throw new RuntimeException('Vídeo neuronal con formato, resolución o duración no válidos');
  if(isset($expected['frames'],$expected['fps'])&&(int)$expected['fps']>0){
   $target=(int)$expected['frames']/(int)$expected['fps'];
   if(abs($duration-$target)>max(.4,2/(int)$expected['fps']))throw new RuntimeException('La duración no coincide con los fotogramas del modelo');
  }
  $frames=[];foreach([.12,.30,.50,.70,.88] as $at)$frames[]=neural_quality_sample($ffmpeg,$path,$duration*$at);
  $detail=['width'=>$w,'height'=>$h,'duration'=>round($duration,3),'codec'=>$p['video']['codec']];
 }else throw new InvalidArgumentException('Tipo neuronal no válido');
 if((isset($expected['width'])&&$w!==(int)$expected['width'])||(isset($expected['height'])&&$h!==(int)$expected['height']))throw new RuntimeException('La resolución no coincide con el workflow neuronal');
 $report=neural_quality_measure($frames)+$detail;
 if(!$report['passed'])throw new RuntimeException('Control neuronal: '.implode('; ',$report['failures']));
 return $report;
}
