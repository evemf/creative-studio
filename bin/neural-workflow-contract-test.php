<?php
declare(strict_types=1);
require_once __DIR__.'/../src/MediaGeneration.php';
$checks=0;
function neural_check(bool $ok,string $label):void {
 global $checks;
 if(!$ok)throw new RuntimeException($label);
 ++$checks;
}
$graph=['1'=>['class_type'=>'CLIPTextEncode','inputs'=>['text'=>'__PROMPT__']],'2'=>['class_type'=>'KSampler','inputs'=>['seed'=>'__SEED__','steps'=>20]]];
$out=media_generation_graph($graph,'Restaurant japonès',123);
neural_check($out['1']['inputs']['text']==='Restaurant japonès','Prompt UTF-8');
neural_check($out['2']['inputs']['seed']===123,'Seed');
neural_check($out['2']['inputs']['steps']===20,'Preserve parameters');
neural_check($graph['1']['inputs']['text']==='__PROMPT__','Template immutable');
foreach([['x',$graph], [str_repeat('a',4001),$graph], ['valid prompt',['1'=>['inputs'=>[]]]]] as [$prompt,$template]){
 $rejected=false;
 try{media_generation_graph($template,$prompt,1);}catch(InvalidArgumentException $e){$rejected=true;}
 neural_check($rejected,'Invalid workflow or prompt rejected');
}
neural_check(!compute_zero_charge_route(['url'=>'http://localhost:8188','billing_mode'=>'rented_gpu','no_external_billing_confirmed'=>true]),'Rented GPU blocked');
neural_check(!compute_zero_charge_route(['url'=>'http://localhost:8188','billing_mode'=>'owned_hardware']),'Unconfirmed billing blocked');
echo "PASS: $checks neural workflow contract checks; no network or generation performed.".PHP_EOL;
