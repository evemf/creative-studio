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
