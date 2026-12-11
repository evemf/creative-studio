<?php
declare(strict_types=1);
require_once __DIR__.'/../src/TalkingReel.php';
function tr_check(bool $v):void{if(!$v)throw new RuntimeException('Talking reel assertion failed');}
$text="Què és un projecte?\nUna història en català.";
$d=talking_reel_document($text,42,45.8);
tr_check($d['aspect']==='9:16'&&$d['script']===$text&&$d['caption']===$text&&count($d['scenes'])===2);
tr_check($d['scenes'][0]['duration']===30&&$d['scenes'][1]['duration']===15.5&&$d['scenes'][1]['sourceStart']===30.0);
tr_check($d['scenes'][0]['clipVolume']===1.0&&$d['scenes'][0]['asset']===42&&!$d['subtitles']);
$d=talking_reel_document($text);tr_check(count($d['scenes'])===2&&$d['scenes'][0]['text']==='Què és un projecte?'&&$d['subtitles']);
try{talking_reel_document($text,42,91);throw new RuntimeException('Expected rejection');}catch(InvalidArgumentException){}
try{talking_reel_document('');throw new RuntimeException('Expected rejection');}catch(InvalidArgumentException){}
echo "Talking reel script, vertical timeline and source audio OK\n";
