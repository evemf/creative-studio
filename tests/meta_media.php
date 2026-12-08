<?php
require __DIR__.'/../src/Agents/Publisher.php';
$p=['platform'=>'facebook','caption'=>'Prueba'];$a=['page_id'=>'123','version'=>'v99.0','token'=>'test'];$img=['mime'=>'image/png'];$vid=['mime'=>'video/mp4'];
function check($ok){if(!$ok)throw new RuntimeException('Assertion failed');}
check(str_ends_with(facebook_media_plan($p,$a,[$vid])[0]['url'],'/videos'));
check(str_ends_with(facebook_media_plan($p,$a,[$img])[0]['url'],'/photos'));
$plan=facebook_media_plan($p,$a,[$img,$img]);$calls=[];$id=execute_meta_plan($plan,'test',function($s,$t)use(&$calls){$calls[]=$s;return (string)count($calls);});check($id==='3');check(json_decode($calls[2]['fields']['attached_media[0]'],true)['media_fbid']==='1');
try{facebook_media_plan($p,$a,[$img,$vid]);throw new RuntimeException('Expected rejection');}catch(InvalidArgumentException $e){}
echo "Meta media plan and simulated transport OK\n";
