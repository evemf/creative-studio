<?php
require __DIR__.'/../src/core.php';
$r=fn($id,$free=true)=>['ai_provider'=>$id,'api_key'=>'fake','model'=>'test','enabled'=>true,'free'=>$free];
$c=['allow_api'=>true,'ai_routes'=>[$r('qwen'),$r('deepseek',false),$r('siliconflow')]];$n=0;$c['reserve_attempt']=function()use(&$n){$n++;};
if(count(intelligence_routes($c,'copy'))!==2)throw new RuntimeException('free filter');
$out=intelligence_run('copy',[], $c,function($p,$payload){if($p['id']==='qwen')throw new RuntimeException('unavailable');return ['choices'=>[['message'=>['content'=>'{"caption":"Hola","headline":"Hola","cta":"Lee","hashtags":["#hola"]}']]]];});
if($n!==2||$out['caption']!=='Hola')throw new RuntimeException('fallback');
echo "Router OK\n";
