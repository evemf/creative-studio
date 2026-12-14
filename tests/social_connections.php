<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SocialConnections.php';
function sc_check(bool $ok):void{if(!$ok)throw new RuntimeException('Social connection assertion failed');}
$c=['public_url'=>'https://studio.example.test','oauth_encryption_key'=>base64_encode(random_bytes(32)),'meta_app_id'=>'123','meta_app_secret'=>'very-private','meta_instagram_config_id'=>'456','meta_graph_version'=>'v27.0'];
sc_check(social_provider_status($c,'instagram')['ready']);
sc_check(!social_provider_status($c,'tiktok')['ready']);
sc_check(!str_contains(json_encode(social_provider_catalog($c)),'very-private'));
sc_check(social_provider_status($c,'instagram')['callback']==='https://studio.example.test/instagram-connect.php');
sc_check(!social_provider_status(array_replace($c,['public_url'=>'http://localhost:8094']),'instagram')['ready']);
sc_check(!social_provider_status(array_replace($c,['meta_instagram_config_id'=>'invalid']),'instagram')['ready']);
sc_check(social_provider_status(array_replace($c,['meta_instagram_config_id'=>'','instagram_app_id'=>'12','instagram_app_secret'=>'private','instagram_graph_version'=>'v23.0']),'instagram')['ready']);
sc_check(!social_provider_status(array_replace($c,['meta_instagram_config_id'=>'']),'instagram')['ready']);
sc_check(!social_csrf_ok(null,'!')&&!social_csrf_ok('','')&&social_csrf_ok('abc','abc'));
$flow=['tenant'=>1,'uid'=>2,'brand'=>3,'expires'=>time()+100];
sc_check(social_flow_matches($flow,1,2,3)&&!social_flow_matches($flow,1,4,3)&&!social_flow_matches($flow,2,2,3)&&!social_flow_matches($flow,1,2,4));
sc_check(!social_flow_matches(array_replace($flow,['expires'=>time()-1]),1,2,3));
foreach(['instagram'=>'id','facebook'=>'page_id','tiktok'=>'open_id','linkedin'=>'sub'] as $network=>$key){
 sc_check(!social_connection_changed($network,null,[$key=>'1']));
 sc_check(!social_connection_changed($network,[$key=>'1'],[$key=>'1']));
 sc_check(social_connection_changed($network,[$key=>'1'],[$key=>'2']));
 sc_check(social_connection_changed($network,[],[$key=>'2']));
}
$a=['sub'=>'person','token'=>'private','expires_at'=>time()+1000];
sc_check(social_saved_state('linkedin',$a)==='saved');
sc_check(social_saved_state('linkedin',array_replace($a,['expires_at'=>time()-1]))==='expired');
sc_check(social_verify_saved('linkedin',$a,$c,fn()=>['sub'=>'person'])['state']==='verified');
sc_check(social_verify_saved('linkedin',$a,$c,fn()=>['sub'=>'other'])['state']==='mismatch');
sc_check(social_verify_saved('linkedin',$a,$c,fn()=>throw new RuntimeException('secret token'))['state']==='unconfirmed');
sc_check(!str_contains(json_encode(social_verify_saved('linkedin',$a,$c,fn()=>throw new RuntimeException('secret token'))),'secret token'));
echo "Provider readiness, secret isolation, OAuth binding, live identity probe and destination change guards OK\n";
