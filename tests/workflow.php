<?php
require __DIR__.'/../src/core.php';
function check(bool $v):void {if(!$v)throw new RuntimeException('Test failed');}
check(str_contains(stage_prompt('script'),'duration_seconds'));
check(stage_result('copy',['caption'=>'a','headline'=>'b','cta'=>'c','hashtags'=>['d']])['caption']==='a');
foreach([['copy',[]],['script',['hook'=>'a','cta'=>'b','scenes'=>[['duration_seconds'=>-1]]]]] as [$stage,$data]){try{stage_result($stage,$data);throw new LogicException('Expected rejection');}catch(RuntimeException $e){}}
check(agent('publisher',[],[])['status']==='blocked');
check(agent('quality',[],[])['status']==='blocked');
echo "Workflow checks passed\n";
