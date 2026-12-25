<?php
declare(strict_types=1);
require __DIR__.'/../src/Metrics.php';
function metric_check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
foreach([[['data'=>[['name'=>'views','values'=>[['value'=>0]]]]],0],[['data'=>[['name'=>'views','total_value'=>['value'=>123]]]],123],[[],null],[['data'=>[['name'=>'reach','values'=>[['value'=>9]]]]],null]] as [$input,$expected])metric_check(metric_value($input,'views')===$expected,'Metric parsing');
foreach([-1,true,1.5,'1e4','9999999999999999999',null,[]] as $v)metric_check(metric_count($v)===null,'Unknown not coerced');
metric_check(metric_count('123')===123&&metric_count(0)===0,'Valid counts');
$instagram=['remote_id'=>'123','platform'=>'instagram'];$base=['token'=>'token','version'=>'v23.0','id'=>'456'];
foreach([['provider'=>'instagram_login','host'=>'graph.instagram.com'],['provider'=>'instagram_unified','host'=>'graph.facebook.com'],['provider'=>'legacy','host'=>'graph.facebook.com']] as $route){
 $m=metrics_fetch($instagram,$base+['provider'=>$route['provider']],[],function($url,$token)use($route){
  metric_check(parse_url($url,PHP_URL_HOST)===$route['host']&&$token==='token','Correct Instagram host');
  parse_str(parse_url($url,PHP_URL_QUERY),$q);
  return $q['metric']==='views'?['data'=>[['name'=>'views','total_value'=>['value'=>0]]]]:[];
 });
 metric_check($m===['views'=>0],'Instagram partial values preserved');
}
$fb=['platform'=>'facebook','remote_id'=>'456_123'];$fbAccount=$base+['page_id'=>'456'];
$m=metrics_fetch($fb,$fbAccount,[],static function($url){
 parse_str(parse_url($url,PHP_URL_QUERY),$q);
 if(($q['fields']??'')==='id,shares')return ['id'=>'456_123','shares'=>['count'=>3]];
 if(($q['fields']??'')==='id,reactions.limit(0).summary(true)')return ['id'=>'456_123','reactions'=>['summary'=>['total_count'=>0]]];
 return [];
});
metric_check($m===['reactions'=>0,'shares'=>3],'Facebook counters');
$calls=0;$none=static function()use(&$calls){$calls++;return [];};
metric_check(metrics_fetch(['platform'=>'facebook','remote_id'=>'999_123'],$fbAccount,[],$none)===[]&&$calls===0,'Other page blocked');
metric_check(metrics_fetch(['platform'=>'facebook','remote_id'=>'123'],$fbAccount,[],static fn()=>['id'=>'123','from'=>['id'=>'999']])===[],'Unconfirmed bare object refused');
$tt=['platform'=>'tiktok','remote_id'=>'1234567890123456789'];$ttAccount=['access_token'=>'token','scope'=>'video.publish,video.list'];
$m=metrics_fetch($tt,$ttAccount,[],static function($url,$token,$body){
 metric_check(parse_url($url,PHP_URL_HOST)==='open.tiktokapis.com'&&$body===['filters'=>['video_ids'=>['1234567890123456789']]],'TikTok read query');
 return ['data'=>['videos'=>[['id'=>'999','view_count'=>777],['id'=>'1234567890123456789','view_count'=>100,'like_count'=>0,'comment_count'=>-1]]]];
});
metric_check($m===['views'=>100,'likes'=>0],'TikTok exact video, missing omitted');
metric_check(metrics_fetch($tt,['access_token'=>'token','scope'=>'video.publish'],[],$none)===[]&&$calls===0,'TikTok read permission required');
$li=['platform'=>'linkedin','remote_id'=>'urn:li:ugcPost:123'];$liAccount=['token'=>'token','scope'=>'w_member_social r_member_postAnalytics'];
$m=metrics_fetch($li,$liAccount,[],static function($url,$token,$body,$headers){
 metric_check(str_contains($url,'entity=(ugc:urn%3Ali%3AugcPost%3A123)')&&in_array('Linkedin-Version: 202610',$headers,true)&&$body===null,'LinkedIn exact post query');
 if(!str_ends_with($url,'IMPRESSION'))return [];
 return ['elements'=>[['targetEntity'=>['ugc'=>'urn:li:ugcPost:123'],'metricType'=>'IMPRESSION','count'=>45]]];
});
metric_check($m===['impressions'=>45],'LinkedIn total');
metric_check(metrics_fetch($li,$liAccount,[],static fn()=>['elements'=>[['targetEntity'=>['ugc'=>'urn:li:ugcPost:999'],'metricType'=>'IMPRESSION','count'=>45]]])===[],'LinkedIn wrong post ignored');
metric_check(metrics_fetch($li,['token'=>'token','scope'=>'w_member_social'],[],$none)===[]&&$calls===0,'LinkedIn read permission required');
metric_check(!metrics_oauth_enabled(['allow_metrics'=>true],'tiktok')&&metrics_oauth_enabled(['allow_metrics'=>true,'metrics_oauth_networks'=>['tiktok']],'tiktok'),'Optional OAuth');
echo "Multi-network metrics contracts OK (mocked API responses; no external calls)\n";
