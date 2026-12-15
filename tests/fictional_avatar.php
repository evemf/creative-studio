<?php
declare(strict_types=1);
require __DIR__.'/../src/FictionalAvatar.php';
function check_fiction(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
$a=fictional_avatar_request('Presentadora con luz natural','portrait');
check_fiction($a['operation']==='generate'&&$a['slot']==='avatar-fiction'&&$a['width']===1024&&$a['height']===1280,'new portrait');
check_fiction(!isset($a['references']),'no personal photos');
$b=fictional_avatar_request('En una biblioteca','story',42);
check_fiction($b['operation']==='reference'&&$b['references']===[42]&&$b['slot']==='avatar-fiction-scene','reuse portrait');
foreach(['bad',''] as $format){try{fictional_avatar_request('Valid description',$format);throw new RuntimeException('Invalid format accepted');}catch(InvalidArgumentException $e){}}
try{fictional_avatar_request(' ','portrait');throw new RuntimeException('Empty prompt accepted');}catch(InvalidArgumentException $e){}
echo "Fictional avatar request validation OK\n";

require_once __DIR__.'/../src/AvatarVideo.php';
$p=avatar_performance_prompt('Explain one idea','teacher');if(!str_contains($p,'teacher-like')||!str_contains($p,'lips unobstructed'))throw new RuntimeException('Performance direction missing');try{avatar_performance_prompt('Action','unknown');throw new LogicException('Invalid direction accepted');}catch(InvalidArgumentException){}
