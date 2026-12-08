<?php
require __DIR__.'/../src/Agents/Instagram.php';
function check($x){if(!$x)throw new RuntimeException('Test failed');}
$p=['platform'=>'instagram','format'=>'feed','caption'=>'test','social_options'=>json_encode(social_options(['location_id'=>'123','collaborators'=>'@test, other']))];
$a=['id'=>'123','version'=>'v23.0','token'=>'fake'];$assets=[['mime'=>'image/jpeg']];$plan=instagram_plan($p,$a,$assets,fn()=> 'https://example.com/image.jpg');check($plan[0]['fields']['location_id']==='123');check(json_decode($plan[0]['fields']['collaborators'],true)===['test','other']);
$p['format']='story';try{social_assert_auto($p);throw new RuntimeException('Not blocked');}catch(InvalidArgumentException $e){}
$p['format']='feed';$p['social_options']=json_encode(social_options(['poll_question'=>'Q','poll_a'=>'A','poll_b'=>'B']));check(count(social_manual_reasons($p))===1);try{social_assert_auto($p);throw new RuntimeException('Not blocked');}catch(InvalidArgumentException $e){}
try{social_options(['external_link'=>'javascript:alert(1)']);throw new RuntimeException('Not blocked');}catch(InvalidArgumentException $e){}
echo "Social metadata and assisted guard OK\n";
