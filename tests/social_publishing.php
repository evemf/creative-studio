<?php
require __DIR__.'/../src/Agents/Instagram.php';
function check($x){if(!$x)throw new RuntimeException('Test failed');}
$p=['platform'=>'instagram','format'=>'feed','caption'=>'test','social_options'=>json_encode(social_options(['location_id'=>'123','collaborators'=>'@test, other']))];
$a=['id'=>'123','version'=>'v23.0','token'=>'fake'];$assets=[['mime'=>'image/jpeg']];$plan=instagram_plan($p,$a,$assets,fn()=> 'https://example.com/image.jpg');check($plan[0]['fields']['location_id']==='123');check(json_decode($plan[0]['fields']['collaborators'],true)===['test','other']);
$p['format']='story';try{social_assert_auto($p);throw new RuntimeException('Not blocked');}catch(InvalidArgumentException $e){}
$p['format']='feed';$p['social_options']=json_encode(social_options(['poll_question'=>'Q','poll_a'=>'A','poll_b'=>'B']));check(count(social_manual_reasons($p))===1);try{social_assert_auto($p);throw new RuntimeException('Not blocked');}catch(InvalidArgumentException $e){}
try{social_options(['external_link'=>'javascript:alert(1)']);throw new RuntimeException('Not blocked');}catch(InvalidArgumentException $e){}
echo "Social metadata and assisted guard OK\n";


require_once __DIR__.'/../src/LinkedIn.php';
$u='https://www.linkedin.com/dms-uploads/test/uploadedVideo';
$parts=li_video_parts([['firstByte'=>0,'lastByte'=>3,'uploadUrl'=>$u],['firstByte'=>4,'lastByte'=>7,'uploadUrl'=>$u]],6);
check(array_column($parts,'length')===[4,2]);
foreach([[['firstByte'=>1,'lastByte'=>5,'uploadUrl'=>$u]],[['firstByte'=>0,'lastByte'=>5,'uploadUrl'=>'https://evil.example/dms-uploads/test']],[['firstByte'=>0,'lastByte'=>2,'uploadUrl'=>$u]]] as $invalid){try{li_video_parts($invalid,6);throw new LogicException('Invalid upload accepted');}catch(RuntimeException $e){}}
$plan=['type'=>'video','version'=>'202610','author'=>'urn:li:person:test','caption'=>'Test','size'=>6,'assets'=>[['filename'=>str_repeat('a',48)]]];
$calls=[];$uploads=[];
$rest=static function($operation,$body,$token,$version)use(&$calls,$u){$calls[]=$operation;return match($operation){
 'video_init'=>['data'=>['value'=>['video'=>'urn:li:video:test','uploadToken'=>'','uploadInstructions'=>[['firstByte'=>0,'lastByte'=>3,'uploadUrl'=>$u],['firstByte'=>4,'lastByte'=>5,'uploadUrl'=>$u]]]]],
 'video_finalize'=>['data'=>[]],
 'video_status'=>['data'=>['status'=>'AVAILABLE']],
 'post'=>['id'=>'urn:li:share:123'],
 default=>throw new LogicException('Unexpected operation')};};
check(li_publish_media($plan,['token'=>'test'],$rest,static function($url,$asset,$offset,$length)use(&$uploads){$uploads[]=[$offset,$length];return 'part-'.$offset;},static fn()=>null)==='urn:li:share:123');
check($calls===['video_init','video_finalize','video_status','post']&&$uploads===[[0,4],[4,2]]);
$calls=[];$failed=static function($operation,$body,$token,$version)use(&$calls,$rest){if($operation==='video_status'){$calls[]=$operation;return ['data'=>['status'=>'PROCESSING_FAILED']];}return $rest($operation,$body,$token,$version);};
try{li_publish_media($plan,['token'=>'test'],$failed,static fn()=>'part',static fn()=>null);throw new LogicException('Processing failure accepted');}catch(RuntimeException $e){}
check(!in_array('post',$calls,true));
echo "LinkedIn native multipart video admission and publish-after-processing contracts OK\n";
