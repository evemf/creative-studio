<?php
declare(strict_types=1);
function media_agent(array $context):array {
 $p=$context['previous']??[]; $scenes=$p['script']['scenes']??[];
 if(!$scenes)throw new RuntimeException('No scenes available');
 stage_result('script',$p['script']);
 $duration=0.0;
 foreach($scenes as $scene){
  $seconds=$scene['duration_seconds']??null;
  if(!is_numeric($seconds)||!is_finite((float)$seconds)||(float)$seconds<=0)throw new RuntimeException('Duración de escena inválida');
  $duration+=(float)$seconds;
 }
 return ['status'=>'awaiting_export','scenes'=>$scenes,'duration'=>$duration,'caption'=>$p['copy']['caption']??'','creative'=>$p['creative']??[]];
}
function quality_agent(array $context):array {
 $p=$context['previous']??[];$errors=[];
 foreach(['strategy','script','copy','creative'] as $s){try{stage_result($s,$p[$s]??[]);}catch(Throwable $e){$errors[]=$s.': '.$e->getMessage();}}
 if(($p['media']['status']??'')!=='exported')$errors[]='Archivo final no validado';
 if(($p['research']['status']??'')!=='verified')$errors[]='Fuentes sin verificar';
 return ['status'=>$errors?'blocked':'review_required','errors'=>$errors];
}
