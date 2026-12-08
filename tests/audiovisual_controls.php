<?php
require __DIR__.'/../src/CreativeProject.php';
$d=creative_project(['scenes'=>[['duration'=>5,'asset'=>7,'brightness'=>200,'contrast'=>20,'saturation'=>0]],'narrationVolume'=>0.4],[7]);
if($d['scenes'][0]['brightness']!==150||$d['scenes'][0]['contrast']!==50||$d['scenes'][0]['saturation']!==0||$d['narrationVolume']!==0.4)throw new RuntimeException('Invalid grading controls');
if(creative_project($d,[7])!==$d)throw new RuntimeException('Round trip failed');
try{creative_project($d,[]);throw new RuntimeException('Unauthorized asset accepted');}catch(InvalidArgumentException $e){}
echo "Audiovisual controls passed\n";
