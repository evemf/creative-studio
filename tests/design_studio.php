<?php
require __DIR__.'/../src/DesignStudio.php';
$d=['format'=>'story','pages'=>[['background'=>'#ffffff','layers'=>[['type'=>'text','color'=>'#123456','x'=>10,'y'=>20,'w'=>100,'h'=>100,'size'=>20,'rotation'=>0,'opacity'=>1,'text'=>'Hola']]]]];
if(studio_document($d)['pages'][0]['layers'][0]['text']!=='Hola')exit(1);
foreach(['opacity'=>2,'rotation'=>400,'w'=>0,'type'=>'script'] as $k=>$v){$bad=$d;$bad['pages'][0]['layers'][0][$k]=$v;try{studio_document($bad);exit(1);}catch(InvalidArgumentException $e){}}
echo "Design studio validation OK\n";
$v2=['format'=>'portrait','pages'=>[['background'=>'#000000','background2'=>'#ff0000','layers'=>[
 ['type'=>'text','color'=>'#ffffff','x'=>0,'y'=>0,'w'=>500,'h'=>200,'text'=>'Hola','font'=>'Georgia','weight'=>800,'italic'=>true,'bg'=>'#112233','stroke'=>'','letterSpacing'=>4],
 ['type'=>'image','color'=>'#ffffff','x'=>0,'y'=>0,'w'=>500,'h'=>500,'resource'=>7,'brightness'=>1.2,'radius'=>40],
 ['type'=>'sticker','color'=>'#ffffff','x'=>0,'y'=>0,'w'=>500,'h'=>120,'sticker'=>'poll','text'=>'¿Sí o no?','evil'=>'<script>']]]]];
$o=studio_document($v2);$t=$o['pages'][0]['layers'];
if($t[0]['font']!=='editorial'||$t[0]['weight']!==800||!$t[0]['italic']||$t[0]['bg']!=='#112233'||$t[1]['resource']!==7||$t[2]['sticker']!=='poll'||isset($t[2]['evil']))exit(2);
if(studio_document_media($o)!==[[],[7]])exit(3);
foreach([['bg','red'],['weight',900],['blur',99]] as [$k,$val]){$bad=$v2;$bad['pages'][0]['layers'][0][$k]=$val;try{$r=studio_document($bad);if($k==='weight'&&$r['pages'][0]['layers'][0]['weight']===600)continue;exit(4);}catch(InvalidArgumentException $e){}}
echo "Design studio v2 validation OK\n";
