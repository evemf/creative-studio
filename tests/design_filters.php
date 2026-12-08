<?php
require __DIR__.'/../src/DesignStudio.php';
$l=['type'=>'image','color'=>'#ffffff','x'=>0,'y'=>0,'w'=>100,'h'=>100,'size'=>20,'rotation'=>0,'opacity'=>1,'asset'=>1,'brightness'=>1.2,'flipX'=>true,'flipY'=>true,'locked'=>true];
$d=['format'=>'story','pages'=>[['background'=>'#ffffff','layers'=>[$l]]]];
$a=studio_document($d)['pages'][0]['layers'][0];if($a['brightness']!==1.2||$a['flipX']!==true||$a['contrast']!==1.0||!$a['flipY']||!$a['locked'])exit(1);
foreach(['brightness'=>2.01,'blur'=>-1,'hidden'=>'false','contrast'=>'INF'] as $k=>$v){$bad=$d;$bad['pages'][0]['layers'][0][$k]=$v;try{studio_document($bad);exit(1);}catch(InvalidArgumentException $e){}}
echo "Design filters OK\n";

$old=$d;$old['pages'][0]['layers'][0]['brightness']=120;$old['pages'][0]['layers'][0]['contrast']=100;$old['pages'][0]['layers'][0]['saturation']=80;$a=studio_document($old)['pages'][0]['layers'][0];if($a['brightness']!==1.2||$a['saturate']!==0.8)exit(1);
