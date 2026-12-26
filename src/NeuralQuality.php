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
 $maxSpatial=0.0;$maxDifference=0.0;$maxChanged=0.0;$prev=null;$uniform=0;$frozen=0;$pairs=0;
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
  $spatial=0.;for($k=0;$k<3;$k++)$spatial=max($spatial,sqrt(max(0,$sq[$k]/$n-($sum[$k]/$n)**2)));
  $maxSpatial=max($maxSpatial,$spatial);if($spatial<1.)$uniform++;
  if($prev!==null){$pairs++;$mean=$diff/($n*3);$fraction=$changed/$n;$maxDifference=max($maxDifference,$mean);$maxChanged=max($maxChanged,$fraction);if($mean<.08&&$fraction<.001)$frozen++;}
  $prev=$raw;
 }
 // Reject only almost perfectly uniform material or essentially identical frames.
 // Subtle motion, animation, and low-light imagery are otherwise left for visual review.
 $failures=[];
 if($maxSpatial<1.0)$failures[]='Fotogramas prácticamente uniformes';
 if(count($frames)>1&&$maxDifference<0.08&&$maxChanged<0.001)$failures[]='Sin cambio temporal apreciable en las muestras';
 $warnings=[];if($uniform>0&&$uniform<count($frames))$warnings[]='Hay muestras casi uniformes: revisar si son fundidos intencionados o un defecto.';
 if($frozen>0&&$frozen<$pairs)$warnings[]='Hay intervalos muestreados casi estáticos: revisar ritmo y continuidad visual.';
 return ['passed'=>!$failures,'failures'=>$failures,'review_warnings'=>$warnings,'uniform_samples'=>$uniform,'near_static_pairs'=>$frozen,'sampled_pairs'=>$pairs,'sample_count'=>count($frames),'spatial_stddev'=>round($maxSpatial,3),
  'max_mean_frame_difference'=>round($maxDifference,3),'max_changed_pixel_fraction'=>round($maxChanged,5),'assessment'=>'sampled_technical_only'];
}
/** Conservative motion heuristic: compare sampled luminance after fitting simple pan/zoom.
 * A high residual in multiple adjacent pairs is evidence of local change, not proof of realism.
 */
function neural_quality_local_motion(array $frames):array {
 $gray=[];foreach($frames as $raw){
  if(!is_string($raw)||strlen($raw)!==96*96*3)throw new InvalidArgumentException('Muestra neuronal incompleta');
  $g=[];for($i=0;$i<strlen($raw);$i+=3)$g[]=(ord($raw[$i])*77+ord($raw[$i+1])*150+ord($raw[$i+2])*29)/256;
  $gray[]=$g;
 }
 $pairs=[];$active=0;
 for($i=1;$i<count($gray);$i++){
  $before=$gray[$i-1];$after=$gray[$i];$best=[INF,0,1.0,0,0];
  $compare=static function(float $scale,int $dx,int $dy)use($before,$after):array{
   $diff=[];$sum=0.0;
   for($y=16;$y<80;$y+=4)for($x=16;$x<80;$x+=4){
    $sx=($x-47.5)*$scale+47.5+$dx;$sy=($y-47.5)*$scale+47.5+$dy;
    if($sx<0||$sy<0||$sx>=95||$sy>=95)continue;
    $x0=(int)floor($sx);$y0=(int)floor($sy);$fx=$sx-$x0;$fy=$sy-$y0;$at=$y0*96+$x0;
    $v=(1-$fy)*((1-$fx)*$before[$at]+$fx*$before[$at+1])+$fy*((1-$fx)*$before[$at+96]+$fx*$before[$at+97]);
    $d=$after[$y*96+$x]-$v;$diff[]=$d;$sum+=$d;
   }
   if(count($diff)<200)return [INF,0];
   $mean=$sum/count($diff);$abs=0.0;$changed=0;
   foreach($diff as $d){$v=abs($d-$mean);$abs+=$v;if($v>12)$changed++;}
   return [$abs/count($diff),$changed/count($diff)];
  };
  foreach([.88,.94,1.0,1.06,1.12] as $scale)foreach([-8,-4,0,4,8] as $dx)foreach([-8,-4,0,4,8] as $dy){
   [$mean,$fraction]=$compare($scale,$dx,$dy);if($mean<$best[0])$best=[$mean,$fraction,$scale,$dx,$dy];
  }
  $coarse=$best;
  foreach([$coarse[2]-.03,$coarse[2],$coarse[2]+.03] as $scale)foreach([$coarse[3]-2,$coarse[3],$coarse[3]+2] as $dx)foreach([$coarse[4]-2,$coarse[4],$coarse[4]+2] as $dy){
   [$mean,$fraction]=$compare($scale,$dx,$dy);if($mean<$best[0])$best=[$mean,$fraction,$scale,$dx,$dy];
  }
  if($best[0]>=2.5&&$best[1]>=.06)$active++;
  $pairs[]=['mean_residual'=>round($best[0],3),'changed_fraction'=>round($best[1],4)];
 }
 return ['local_motion_pairs'=>$active,'local_motion_samples'=>$pairs,'motion_assessment'=>'camera_compensated_heuristic'];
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

 if($kind==='video'&&(!empty($expected['camera_motion_check'])||!empty($expected['require_local_motion'])))$report+=neural_quality_local_motion($frames);
 if(!empty($expected['require_local_motion'])&&($report['local_motion_pairs']??0)<2){$report['passed']=false;$report['failures'][]='Movimiento local insuficiente para un avatar animado; no basta con desplazar la cámara';}
 if($kind==='video')$report['delivery_review']=neural_delivery_review($report);
 if(!$report['passed'])throw new RuntimeException('Control neuronal: '.implode('; ',$report['failures']));
 return $report;
}

/**
 * Three separate verdicts for a directed shot:
 *  - technical: decodes, codec, resolution, duration and not frozen (neural_quality_inspect, throws on failure);
 *  - motion: measured camera move, scene motion and temporal coherence (NeuralMotion);
 *  - commercial: 'candidate' only if every requested property is measured in the clip, otherwise 'rejected'.
 *    Never 'approved': realism, aesthetics and prompt meaning still need a person.
 */
function neural_quality_assess(array $config, string $path, array $clip, array $expect): array {
 require_once __DIR__.'/NeuralMotion.php';
 $technical = neural_quality_inspect($config, $path, 'video', ['width' => $clip['width'], 'height' => $clip['height'], 'frames' => $clip['frames'], 'fps' => $clip['fps']]);
 $motion = neural_motion_report((string)($config['ffmpeg_binary'] ?? '/usr/bin/ffmpeg'), $path, $clip, $expect);
 return ['technical' => ['status' => 'passed'] + $technical, 'motion' => $motion, 'commercial' => neural_quality_commercial($motion)];
}
function neural_quality_commercial(array $motion): array {
 $failed = $motion['compliance']['failed'];
 $labels = ['camera_zoom' => 'el acercamiento/alejamiento pedido no se aprecia', 'camera_pan_x' => 'el desplazamiento lateral pedido no se aprecia', 'camera_pan_y' => 'el movimiento vertical pedido no se aprecia',
  'camera_roll' => 'el giro pedido no se aprecia', 'camera_static' => 'la cámara debía quedar fija y se mueve', 'camera_moves' => 'la cámara apenas se mueve', 'parallax' => 'no hay paralaje de órbita',
  'handheld' => 'no hay movimiento de cámara en mano', 'scene_motion' => 'los elementos de la escena no se mueven por sí mismos', 'not_static' => 'es prácticamente una imagen fija',
  'flicker' => 'parpadeo de exposición', 'no_cuts' => 'cortes bruscos', 'seamless' => 'la unión entre segmentos es visible'];
 return ['status' => $failed ? 'rejected' : 'candidate', 'reasons' => array_values(array_map(static fn($k) => $labels[$k] ?? $k, $failed)),
  'practically_static' => $motion['compliance']['practically_static'], 'human_review_required' => true, 'approved' => false];
}

/** Review signals, not automatic artistic approval. No network or additional inference. */
function neural_delivery_review(array $report):array {
 $issues=[];
 if(($report['uniform_samples']??0)>0)$issues[]='Revisar fotogramas uniformes o fundidos.';
 if(($report['near_static_pairs']??0)>0)$issues[]='Revisar intervalos estáticos y ritmo.';
 if(isset($report['local_motion_pairs'])&&$report['local_motion_pairs']<2)$issues[]='Revisar movimiento del sujeto independiente de la cámara.';
 if(($report['passed']??null)===false)return ['status'=>'rejected','issues'=>array_values(array_merge((array)($report['failures']??[]),$issues)),'approved'=>false];
 return ['status'=>($report['passed']??null)!==true?'unknown':($issues?'review_required':'technical_candidate'),'issues'=>$issues,'approved'=>false];
}
