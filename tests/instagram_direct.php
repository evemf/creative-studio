<?php
declare(strict_types=1);
require_once __DIR__.'/../src/InstagramConnection.php';
require_once __DIR__.'/../src/Agents/Instagram.php';
$c=['instagram_app_id'=>'123','instagram_app_secret'=>'test','instagram_graph_version'=>'v23.0'];
$redirect='https://studio.example/instagram-connect.php';$url=ig_direct_authorize($c,$redirect,'state-test');
parse_str(parse_url($url,PHP_URL_QUERY),$query);
if(parse_url($url,PHP_URL_HOST)!=='www.instagram.com'||$query['scope']!==implode(',',IG_DIRECT_SCOPES)||$query['enable_fb_login']!=='0'||$query['state']!=='state-test')throw new RuntimeException('Direct authorization parameters');
parse_str(parse_url(ig_direct_authorize($c+['allow_metrics'=>true,'metrics_oauth_networks'=>['instagram']],$redirect,'state'),PHP_URL_QUERY),$mq);
if(!in_array('instagram_business_manage_insights',explode(',',$mq['scope']),true))throw new RuntimeException('Optional insights scope missing');
$mock=static function(string $route,array $fields,string $token='',string $version='v23.0'):array{return match($route){
 'exchange'=>['data'=>[['access_token'=>'short','permissions'=>IG_DIRECT_SCOPES]]],
 'long'=>['access_token'=>'long','expires_in'=>5184000],
 'me'=>['user_id'=>'123456','username'=>'test_brand','account_type'=>'BUSINESS'],
 default=>throw new RuntimeException('Unexpected network request')
};};
$a=ig_direct_exchange($c,$redirect,'code',$mock);
if($a['id']!=='123456'||$a['provider']!=='instagram_login'||$a['token']!=='long'||$a['expires_at']<=time())throw new RuntimeException('Direct credentials');
$legacy=['id'=>'654','token'=>'page','version'=>'v23.0'];
$post=['platform'=>'instagram','format'=>'feed','caption'=>'Hola'];
$assets=[['id'=>1,'mime'=>'image/jpeg'],['id'=>2,'mime'=>'video/mp4']];
foreach([$a,$legacy] as $account){
 $steps=instagram_plan($post,$account,$assets,static fn($asset)=>'https://example.test/'.$asset['id']);
 $host=$account===$a?'graph.instagram.com':'graph.facebook.com';
 foreach($steps as $step)if(parse_url($step['url'],PHP_URL_HOST)!==$host)throw new RuntimeException('Cross-provider routing');
 $calls=[];$waits=[];$id=instagram_execute($steps,$account['token'],static function($s,$token)use(&$calls){$calls[]=$s;return (string)(100+count($calls));},static function($id,$token)use(&$waits){$waits[]=$id;});
 if($id!=='104'||$calls[2]['fields']['children']!=='101,102'||$calls[3]['fields']['creation_id']!=='103'||count($waits)!==3)throw new RuntimeException('Carousel publish sequence');
}
$story=$post;$story['format']='story';$storyPlan=instagram_plan($story,$a,[$assets[0]],static fn()=> 'https://example.test/image.jpg');
if($storyPlan[0]['fields']['media_type']!=='STORIES')throw new RuntimeException('Business story route');
try{instagram_plan($story,array_replace($a,['account_type'=>'MEDIA_CREATOR']),[$assets[0]],static fn()=> 'https://example.test/image.jpg');throw new RuntimeException('Creator story not blocked');}catch(InvalidArgumentException){}
echo "Independent Instagram OAuth, legacy compatibility and publication routing OK\n";

$uc=['meta_app_id'=>'42','meta_app_secret'=>'secret','meta_instagram_config_id'=>'456','meta_graph_version'=>'v27.0'];
parse_str(parse_url(ig_unified_authorize($uc,$redirect,'state'),PHP_URL_QUERY),$uq);
if($uq['config_id']!=='456'||$uq['client_id']!=='42'||$uq['state']!=='state'||isset($uq['scope']))throw new RuntimeException('Unified OAuth parameters');
$mockU=static function($c,$path,$fields,$token=''){
 if($path==='oauth/access_token'){if($fields['code']!=='code'||$fields['client_secret']!=='secret')throw new RuntimeException('Unified exchange fields');return ['access_token'=>'suat'];}
 if($token!=='suat')throw new RuntimeException('Unexpected token');
 return match($path){
 'me'=>['client_business_id'=>'80'],
 'me/assigned_instagram_accounts'=>isset($fields['after'])?['data'=>[['id'=>'93','username'=>'second']]]:['data'=>[['id'=>'92','username'=>'first']],'paging'=>['next'=>'https://graph.facebook.com/next','cursors'=>['after'=>'cursor']]],
 '93'=>$fields['fields']==='account_type'?['account_type'=>'BUSINESS']:['id'=>'93','username'=>'second'],
 default=>throw new RuntimeException('Unexpected request')
 };
};
$ua=ig_unified_exchange($uc,$redirect,'code',$mockU);
if(count($ua)!==2||$ua[0]['provider']!=='instagram_unified'||$ua[0]['client_business_id']!=='80'||$ua[0]['expires_at']!==null)throw new RuntimeException('Unified credentials');
$selected=ig_unified_confirm($uc,ig_select_candidate($ua,'93'),$mockU);
if($selected['id']!=='93'||$selected['account_type']!=='BUSINESS')throw new RuntimeException('Unified confirmation');
try{ig_select_candidate($ua,'99');throw new RuntimeException('Unauthorized account accepted');}catch(InvalidArgumentException){}
$steps=instagram_plan($post,$selected,$assets,static fn($asset)=>'https://example.test/'.$asset['id']);
foreach($steps as $step)if(parse_url($step['url'],PHP_URL_HOST)!=='graph.facebook.com')throw new RuntimeException('Unified publication host');
try{ig_unified_exchange($uc,$redirect,'code',static fn($c,$p,$q,$t='')=>match($p){'oauth/access_token'=>['access_token'=>'suat'],'me'=>['client_business_id'=>'80'],default=>['data'=>[]]});throw new RuntimeException('Empty account list accepted');}catch(InvalidArgumentException){}
echo "Unified OAuth, account selection and publication routing OK\n";
