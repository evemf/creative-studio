<?php
declare(strict_types=1);
require __DIR__.'/../src/CreativeProject.php';
require __DIR__.'/../src/ArtDirection.php';
$doc=creative_project(['scenes'=>[['duration'=>4,'asset'=>42,'text'=>'Bon dia!','logoPlacement'=>'custom','logoX'=>25,'logoY'=>65,'logoWidth'=>35,'logoAngle'=>12]],'logo'=>true],[42]);
$s=$doc['scenes'][0];
if($s['logoPlacement']!=='custom'||$s['logoX']!=25||$s['logoY']!=65||$s['logoWidth']!=35||$s['logoAngle']!=12)throw new RuntimeException('Scene logo placement not preserved');
$s['logoWidth']=200;$s['logoAngle']=-90;$s['logoX']=-5;
$d=creative_project(['scenes'=>[$s]],[42])['scenes'][0];
if($d['logoWidth']!=80||$d['logoAngle']!=-45||$d['logoX']!=0)throw new RuntimeException('Scene logo bounds');
$p=brand_scene_prompt('street','Campanya de cafè',['#123456']);
if(!str_contains($p,'bus shelter')||!str_contains($p,'#123456')||!str_contains($p,'blank'))throw new RuntimeException('Brand scene prompt');
try{brand_scene_prompt('invalid','Test',[]);throw new RuntimeException('Invalid scene accepted');}catch(InvalidArgumentException){}
$variant=creative_project(['scenes'=>[['duration'=>4,'asset'=>42,'logoResource'=>43]]],[42,43]);if($variant['scenes'][0]['logoResource']!==43)throw new RuntimeException('Scene logo variant not saved');
try{creative_project(['scenes'=>[['duration'=>4,'logoResource'=>999]]],[42]);throw new RuntimeException('Unauthorized logo accepted');}catch(InvalidArgumentException){}
echo "Brand scene and editable logo controls OK\n";
