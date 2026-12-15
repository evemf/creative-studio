<?php
declare(strict_types=1);
require_once __DIR__.'/../src/VideoDirector.php';
function director_check(bool $v):void{if(!$v)throw new RuntimeException('Director contract failed');}
$input=['title'=>'Costa','brief'=>'Same woman and seaside terrace','aspect'=>'9:16','shots'=>[['action'=>'Walk toward camera','camera'=>'tracking','framing'=>'wide','reference'=>12],['action'=>'Look at the sea']]];
$d=director_plan($input);director_check(count($d['shots'])===2&&$d['shots'][0]['reference']===12&&$d['shots'][1]['job']===0);
$p=director_prompt($d,$d['shots'][0]);director_check(str_contains($p,'tracking shot')&&str_contains($p,'Same woman'));
foreach([['aspect'=>'2:3'],['shots'=>[]],['shots'=>array_fill(0,9,['action'=>'test'])],['shots'=>[['action'=>'test','reference'=>-1]]],['shots'=>[['action'=>'test','camera'=>'invalid']]]] as $bad){
 try{director_plan(array_replace($input,$bad));throw new RuntimeException('Invalid plan accepted');}catch(InvalidArgumentException){}
}
try{director_route([], $d,$d['shots'][0]);throw new LogicException('Missing motor accepted');}catch(RuntimeException){}
echo "Video director contracts OK\n";
