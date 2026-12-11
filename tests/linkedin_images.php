<?php
declare(strict_types=1);
require __DIR__.'/../src/LinkedIn.php';
function li_test(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
$plan=['version'=>'202610','author'=>'urn:li:person:abc','caption'=>'Texto','assets'=>[['id'=>1],['id'=>2]]];
$events=[];$rest=function($op,$body,$token,$version)use(&$events){
 $events[]=$op;
 if($op==='image')return ['data'=>['value'=>['image'=>'urn:li:image:img'.count($events),'uploadUrl'=>'https://www.linkedin.com/dms-uploads/test']]];
 li_test(count($body['content']['multiImage']['images'])===2,'multi-image count');
 return ['id'=>'urn:li:share:123'];
};
$upload=function($url,$asset,$token)use(&$events){$events[]='upload';};
li_test(li_publish_images($plan,['token'=>'test'],$rest,$upload)==='urn:li:share:123','receipt');
li_test($events===['image','upload','image','upload','post'],'upload before post');
li_test(!li_upload_url_valid('https://www.linkedin.com.evil.example/dms-uploads/test'),'host spoof');
li_test(!li_upload_url_valid('https://other.example/dms-uploads/test'),'external host');
li_test(!li_upload_url_valid('http://www.linkedin.com/dms-uploads/test'),'https');
try{li_image_post_payload($plan,['urn:li:image:test']);throw new RuntimeException('missing validation');}catch(InvalidArgumentException){}
try{li_publish_images($plan,['token'=>'test'],$rest,function(){throw new RuntimeException('upload failed');});throw new LogicException('should fail');}catch(RuntimeException $e){li_test($e->getMessage()==='upload failed','upload failure propagates');}
echo "LinkedIn image plan and injected transport OK\n";
