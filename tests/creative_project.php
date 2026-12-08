<?php
require __DIR__.'/../src/CreativeProject.php';
$s=['duration'=>5,'asset'=>3,'text'=>'Hola','visual'=>'Pla general','color'=>'#123456'];
$d=creative_project(['scenes'=>[$s]],[3]);
foreach($s as $k=>$v)if($d['scenes'][0][$k]!==$v)throw new Exception('roundtrip '.$k);
if($d['scenes'][0]['textPos']!=='bottom'||$d['aspect']!=='9:16'||$d['version']!==2)throw new Exception('defaults');
$d=creative_project(['scenes'=>[array_merge($s,['duration'=>2.5,'motion'=>'zoom-in','transition'=>'fade','textStyle'=>'title','font'=>'impact'])],'aspect'=>'4:5'],[3]);
if($d['scenes'][0]['duration']!==2.5||$d['scenes'][0]['motion']!=='zoom-in'||$d['aspect']!=='4:5')throw new Exception('v2 fields');
foreach([['asset'=>4],['duration'=>31],['color'=>'bad'],['duration'=>0.2]] as $bad){try{creative_project(['scenes'=>[$bad+$s]],[3]);throw new Exception('accepted invalid');}catch(InvalidArgumentException $e){}}
try{creative_project(['scenes'=>[$s],'narration'=>['source'=>'voice','id'=>9]],[3],[1]);throw new Exception('foreign narration');}catch(InvalidArgumentException $e){}
echo "Creative project OK\n";
