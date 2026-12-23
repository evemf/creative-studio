<?php
declare(strict_types=1);
require __DIR__.'/../src/Agents/PaidMedia.php';
function paid_check(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
$a=paid_media_account(['meta_ads_accounts'=>[1=>[2=>['account_id'=>'act_123','token'=>'dummy-token','conversion_action'=>'purchase']]]],1,2);
paid_check($a!==null,'account scoped to tenant and brand');
paid_check(paid_media_account(['meta_ads_accounts'=>[1=>[2=>$a]]],1,3)===null,'no cross-brand credential fallback');
paid_check(paid_media_account(['meta_ads_accounts'=>[1=>[2=>$a]]],2,2)===null,'no cross-tenant credential fallback');
try{paid_media_account(['meta_ads_accounts'=>[1=>[2=>['account_id'=>'act_123/ads','token'=>'x']]]],1,2);throw new RuntimeException('invalid account accepted');}catch(InvalidArgumentException $e){}
$b=paid_media_budget(10001,7,'EUR');
paid_check($b['test_minor']+$b['main_minor']===10001,'exact budget allocation');
paid_check($b['daily_base_minor']*7+$b['days_with_one_extra_minor']===10001,'exact daily distribution');
$row=['campaign_id'=>'10','campaign_name'=>'Test','impressions'=>'1000','clicks'=>'50','spend'=>'25','actions'=>[['action_type'=>'purchase','value'=>'5']],'action_values'=>[['action_type'=>'purchase','value'=>'100']]];
$m=paid_media_metrics($row,'purchase');paid_check($m['ctr_percent']===5.0&&$m['cpc']===0.5&&$m['cpa']===5.0&&$m['roas']===4.0,'ratios from real denominators');
$m=paid_media_metrics(['impressions'=>0,'clicks'=>0,'spend'=>0],'purchase');paid_check($m['ctr_percent']===null&&$m['cpa']===null&&$m['conversions']===null&&$m['roas']===null,'missing and zero denominators handled');
paid_check(paid_media_action([['action_type'=>'purchase','value'=>2],['action_type'=>'purchase','value'=>3]],'purchase')===null,'ambiguous action rows not double counted');
$calls=[];$fake=static function($c,$path,$query,$token)use(&$calls,$row){$calls[]=$path;return str_ends_with($path,'/insights')?['data'=>[$row],'paging'=>['next'=>'not returned']]:['currency'=>'EUR'];};
$r=paid_media_insights([],$a,'last_7d',$fake);paid_check($calls===['act_123','act_123/insights']&&$r['partial']&&$r['currency']==='EUR','read-only bounded transport');
paid_check(!str_contains(json_encode($r,JSON_THROW_ON_ERROR),'dummy-token')&&!str_contains(json_encode($r,JSON_THROW_ON_ERROR),'not returned'),'no token or paging URL leaked');
echo "Paid media tests OK\n";

require_once __DIR__.'/../src/MetaAdsConnection.php';
$cfg=['public_url'=>'https://studio.example.com','meta_app_id'=>'123','meta_app_secret'=>'example','meta_graph_version'=>'v23.0','meta_ads_config_id'=>'456','oauth_encryption_key'=>base64_encode(str_repeat('x',32))];
paid_check(meta_ads_provider_status($cfg)['ready'],'separate read-only authorization configured');
paid_check(str_contains(meta_ads_authorize($cfg,'state'),'config_id=456'),'explicit business login configuration');
$fake=static function($c,$path,$query,$token=''){return match($path){'oauth/access_token'=>['access_token'=>'test-token','expires_in'=>3600],'me/permissions'=>['data'=>[['permission'=>'ads_read','status'=>'granted']]],'me/adaccounts'=>['data'=>[['id'=>'act_123','name'=>'Brand ads','currency'=>'EUR','account_status'=>1],['id'=>'bad','name'=>'Not valid']]],default=>throw new RuntimeException('Unexpected route')};};
$candidates=meta_ads_candidates($cfg,'test-code',$fake);
paid_check(array_keys($candidates)===['act_123']&&$candidates['act_123']['scope']==='ads_read','only authorized account candidates');
$write=static function($c,$path,$query,$token='')use($fake){return $path==='me/permissions'?['data'=>[['permission'=>'ads_read','status'=>'granted'],['permission'=>'ads_management','status'=>'granted']]]:$fake($c,$path,$query,$token);};
try{meta_ads_candidates($cfg,'test-code',$write);throw new RuntimeException('Write scope accepted');}catch(InvalidArgumentException){}

$account=$candidates['act_123']+['state'=>'stored'];
$probe=static function($c,$path,$q,$token) {return $path==='me/permissions'?['data'=>[['permission'=>'ads_read','status'=>'granted']]]:['id'=>'act_123','account_status'=>1];};
paid_check(meta_ads_verify($cfg,$account,$probe)['state']==='verified','read-only account probe');
$mismatch=static function($c,$path,$q,$token)use($probe){return $path==='me/permissions'?$probe($c,$path,$q,$token):['id'=>'act_456'];};
paid_check(meta_ads_verify($cfg,$account,$mismatch)['state']==='mismatch','wrong identity not confirmed');
paid_check(meta_ads_verify($cfg,array_replace($account,['expires_at'=>time()-1]),$probe)['state']==='invalid','expired credential never probed');
paid_check(meta_ads_verify($cfg,$account,$write)['state']==='invalid','new write scope fails read-only verification');
paid_check(!str_contains(json_encode(meta_ads_verify($cfg,$account,$probe)),'test-token'),'no credential in verification result');
