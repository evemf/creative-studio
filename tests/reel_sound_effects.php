<?php
declare(strict_types=1);
require_once __DIR__.'/../src/CreativeProject.php';
$input=['scenes'=>[['asset'=>11,'duration'=>3,'transition'=>'fade','transitionDuration'=>1.2],['asset'=>12,'duration'=>5,'transition'=>'slide','transitionDuration'=>4]],'effects'=>[['id'=>21,'start'=>1.2,'duration'=>1.5,'offset'=>0.25,'volume'=>0.6],['id'=>22,'start'=>5,'duration'=>2,'volume'=>0.4]]];
$p=creative_project($input,[11,12],[],[21,22]);
if(count($p['scenes'])!==2||$p['scenes'][0]['transitionDuration']!=1.2||$p['scenes'][1]['transitionDuration']!=2||count($p['effects'])!==2||$p['effects'][0]['offset']!=.25||$p['effects'][1]['id']!==22)throw new RuntimeException('Sound cue and transition persistence');
if(creative_project($p,[11,12],[],[21,22])!==$p)throw new RuntimeException('Document roundtrip');
foreach([['id'=>99,'start'=>0,'duration'=>1],['id'=>21,'start'=>-1,'duration'=>1],['id'=>21,'start'=>0,'duration'=>0],['id'=>21,'start'=>0,'duration'=>1,'volume'=>2]] as $bad){
 try{creative_project(['scenes'=>[['duration'=>3]],'effects'=>[$bad]],[],[],[21]);throw new RuntimeException('Invalid sound cue accepted');}catch(InvalidArgumentException){}
}
$legacy=creative_project(['scenes'=>[['duration'=>3]]],[]);
if($legacy['effects']!==[]||$legacy['scenes'][0]['transitionDuration']!=.5)throw new RuntimeException('Legacy project defaults');
echo "Reel sound effects, transitions and authorization checks OK\n";
