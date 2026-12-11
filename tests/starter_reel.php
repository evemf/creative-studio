<?php
declare(strict_types=1);
require __DIR__.'/../src/StarterReel.php';
$c=['kind'=>'reel','shots'=>['clean photo A','clean photo B','clean photo C'],'lines'=>['Primero','Segundo','Último']];
$d=starter_reel_document($c,[0=>31,1=>32,2=>33],['logo'=>4,'body_font'=>'editorial'],'linkedin');
if($d['platform']!=='linkedin'||$d['caption']!=="Primero\nSegundo\nÚltimo"||!$d['logo']||count($d['scenes'])!==3)throw new RuntimeException('Starter project metadata');
if(array_column($d['scenes'],'asset')!==[31,32,33]||array_column($d['scenes'],'text')!==$c['lines'])throw new RuntimeException('Original shots and editable text');
$d['scenes'][1]['text']='';$d['caption']='Otro texto';
$v=creative_project($d,[31,32,33]);if($v['scenes'][1]['text']!==''||$v['caption']!=='Otro texto'||$v['platform']!=='linkedin')throw new RuntimeException('Edit persistence');
try{starter_reel_document($c,[31,32],[],'instagram');throw new RuntimeException('Incomplete shots accepted');}catch(InvalidArgumentException){}
echo "Starter reel editable timeline checks OK\n";
