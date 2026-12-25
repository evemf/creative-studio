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

$info=['quality'=>80,'speed'=>60];
$portrait=['width'=>704,'height'=>1280];$landscape=['width'=>1280,'height'=>704];
director_check(director_route_score($info,$portrait,'9:16','quality')>director_route_score($info,$landscape,'9:16','quality'));
director_check(director_route_score($info,$landscape,'16:9','quality')>director_route_score($info,$portrait,'16:9','quality'));
director_check(str_contains($p,'9:16 delivery'));

$optical=$input;
$optical['shots'][0]+=['lens'=>'portrait85','focus'=>'shallow','lighting'=>'studio','grade'=>'neutral'];
$directed=director_plan($optical);
$prompt=director_prompt($directed,$directed['shots'][0]);
director_check(str_contains($prompt,'85mm')&&str_contains($prompt,'shallow depth')&&str_contains($prompt,'studio key')&&str_contains($prompt,'accurate colors'));
director_check($directed['shots'][1]['lens']==='auto');
$optical['shots'][0]['lens']='unknown';
try{director_plan($optical);throw new LogicException('Invalid lens accepted');}catch(InvalidArgumentException){}

// Client controls must expose advanced settings progressively and report route availability.
$screen=file_get_contents(__DIR__.'/../public/video-director.php');$script=file_get_contents(__DIR__.'/../public/video-director.js');
director_check(str_contains($screen,'data-director-shot')&&str_contains($screen,'data-initial-ready')&&str_contains($script,'s.disabled=i>=visible'));

director_check(director_failed_routes(['wan-a','wan-b'],['status'=>'failed','engine'=>'wan-c'])===['wan-a','wan-b','wan-c']);
director_check(director_failed_routes(['wan-a'],['status'=>'uncertain','engine'=>'wan-b'])===['wan-a']);

director_check(director_continuity_next(['completed','new'])===['state'=>'ready','index'=>1]);
director_check(director_continuity_next(['completed','running','new'])['state']==='waiting');
director_check(director_continuity_next(['completed','uncertain','new'])['state']==='blocked');
director_check(director_continuity_next(['completed','completed'])['state']==='completed');
