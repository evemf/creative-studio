<?php
declare(strict_types=1);
require_once __DIR__.'/MetaConnection.php';
require_once __DIR__.'/InstagramConnection.php';
require_once __DIR__.'/LinkedIn.php';
require_once __DIR__.'/WorkspaceScope.php';

/** Missing, negative, fractional or out-of-range values are unknown, never zero. */
function metric_count(mixed $value):?int {
 if(is_int($value))return $value>=0?$value:null;
 if(!is_string($value)||!preg_match('/^\d{1,19}$/D',$value))return null;
 $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
 return $n===false?null:$n;
}
function metric_value(array $response,string $metric):?int {
 foreach($response['data']??[] as $row){
  if(!is_array($row)||($row['name']??null)!==$metric)continue;
  return metric_count($row['values'][0]['value']??$row['total_value']['value']??null);
 }
 return null;
}
function metrics_put(array &$values,string $name,mixed $raw):void {
 $count=metric_count($raw);if($count!==null)$values[$name]=$count;
}
/** Fixed first-party HTTPS hosts; no redirects, no secrets in URLs or returned errors.
 * TikTok video/query is a read operation despite its HTTP POST method. */
function metrics_http(string $url,string $token,?array $body=null,array $headers=[]):array {
 $p=parse_url($url);
 if(!is_array($p)||($p['scheme']??'')!=='https'||!in_array($p['host']??'',['graph.facebook.com','graph.instagram.com','open.tiktokapis.com','api.linkedin.com'],true)||isset($p['user'])||isset($p['pass'])||isset($p['port'])||$token===''||preg_match('/[\x00-\x20\x7f]/',$token))throw new InvalidArgumentException('Solicitud de métricas inválida');
 $ch=curl_init($url);$raw='';
 try{
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_HTTPHEADER=>array_merge(['Authorization: Bearer '.$token,'Accept: application/json'],$headers),CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$raw){if(strlen($raw)+strlen($chunk)>262144)return 0;$raw.=$chunk;return strlen($chunk);}]);
  if($body!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>array_merge(['Authorization: Bearer '.$token,'Accept: application/json','Content-Type: application/json'],$headers)]);
  $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
  $r=json_decode($raw,true,512,JSON_BIGINT_AS_STRING);
  if(!$ok||$status!==200||!is_array($r)||(isset($r['error'])&&($r['error']['code']??null)!=='ok'))throw new RuntimeException('La red no confirmó las métricas.');
  return $r;
 }finally{curl_close($ch);}
}
function metrics_scope(array $account,string $scope):bool {
 $scopes=$account['scope']??[];
 if(is_string($scopes))$scopes=preg_split('/[\s,]+/',$scopes,-1,PREG_SPLIT_NO_EMPTY);
 return is_array($scopes)&&in_array($scope,$scopes,true);
}
/** Only publication receipts, with the exact brand connection. No account-wide totals
 * attributed to individual posts. Each unavailable metric is omitted. */
function metrics_fetch(array $p,array $a,array $c,?callable $http=null):array {
 $http??='metrics_http';$id=(string)($p['remote_id']??'');$network=$p['platform']??'';$values=[];
 $token=(string)($a[$network==='tiktok'?'access_token':'token']??'');
 if($token===''||preg_match('/[\x00-\x20\x7f]/',$token)||(!empty($a['expires_at'])&&(int)$a['expires_at']<=time()))return [];
 if($network==='instagram'){
  if(!preg_match('/^\d{1,30}$/D',$id))return [];
  $direct=($a['provider']??'')==='instagram_login';
  $version=(string)($a['version']??($direct?ig_direct_version($c):meta_version($c)));
  if(!preg_match('/^v\d+\.\d+$/D',$version))return [];
  $url=($direct?'https://graph.instagram.com/':'https://graph.facebook.com/').$version.'/'.$id.'/insights';
  foreach(['views','reach','likes','comments','shares','saved','ig_reels_avg_watch_time'] as $name){
   try{$v=metric_value($http($url.'?'.http_build_query(['metric'=>$name]),$token),$name);if($v!==null)$values[$name]=$v;}catch(Throwable){}
  }
 }elseif($network==='facebook'){
  $page=(string)($a['page_id']??'');$version=(string)($a['version']??meta_version($c));
  if(!preg_match('/^\d{1,30}$/D',$page)||!preg_match('/^\d{1,30}(?:_\d{1,30})?$/D',$id)||!preg_match('/^v\d+\.\d+$/D',$version))return [];
  if(str_contains($id,'_')&&!str_starts_with($id,$page.'_'))return [];
  $url='https://graph.facebook.com/'.$version.'/'.$id;
  // Confirm the page before reading numeric object IDs (photos and videos can have a bare ID).
  // A page-prefixed post ID is scoped to the connected page by construction.
  if(!str_contains($id,'_')){
   try{$owner=$http($url.'?fields=id,from',$token);if((string)($owner['id']??'')!==$id||(string)($owner['from']['id']??'')!==$page)return [];}catch(Throwable){return [];}
  }
  foreach(['reactions'=>'reactions.limit(0).summary(true)','comments'=>'comments.limit(0).summary(true)','shares'=>'shares'] as $name=>$field){
   try{$r=$http($url.'?'.http_build_query(['fields'=>'id,'.$field]),$token);if((string)($r['id']??'')!==$id)continue;metrics_put($values,$name,$name==='shares'?($r['shares']['count']??null):($r[$name]['summary']['total_count']??null));}catch(Throwable){}
  }
  // Insights vary by Graph version and object type; do not relabel unique viewers as reach.
  foreach(['post_impressions_unique'=>'reach','post_total_media_view_unique'=>'unique_media_viewers'] as $name=>$key){
   try{$v=metric_value($http($url.'/insights?'.http_build_query(['metric'=>$name]),$token),$name);if($v!==null)$values[$key]=$v;}catch(Throwable){}
  }
 }elseif($network==='tiktok'){
  if(!preg_match('/^\d{1,30}$/D',$id)||!metrics_scope($a,'video.list'))return [];
  // The Display API confirms the requested video belongs to the authorized user.
  try{$r=$http('https://open.tiktokapis.com/v2/video/query/?fields=id,view_count,like_count,comment_count,share_count',$token,['filters'=>['video_ids'=>[$id]]]);
   foreach($r['data']['videos']??[] as $video){if((string)($video['id']??'')!==$id)continue;foreach(['view_count'=>'views','like_count'=>'likes','comment_count'=>'comments','share_count'=>'shares'] as $field=>$name)metrics_put($values,$name,$video[$field]??null);break;}
  }catch(Throwable){}
 }elseif($network==='linkedin'){
  if(!preg_match('/^urn:li:(ugcPost|share):\d{1,30}$/D',$id,$m)||!metrics_scope($a,'r_member_postAnalytics'))return [];
  $version=(string)($c['linkedin_api_version']??'202610');
  if(!preg_match('/^20\d{2}(0[1-9]|1[0-2])$/D',$version))return [];
  $kind=$m[1]==='ugcPost'?'ugc':'share';
  $url='https://api.linkedin.com/rest/memberCreatorPostAnalytics?q=entity&entity=('.$kind.':'.rawurlencode($id).')&aggregation=TOTAL&queryType=';
  foreach(['IMPRESSION'=>'impressions','MEMBERS_REACHED'=>'reach','REACTION'=>'reactions','COMMENT'=>'comments','RESHARE'=>'shares'] as $type=>$name){
   try{$r=$http($url.$type,$token,null,['Linkedin-Version: '.$version,'X-Restli-Protocol-Version: 2.0.0']);
    $rows=$r['elements']??[];if(count($rows)!==1)continue;$row=$rows[0];$entity=$row['targetEntity']??null;$mt=$row['metricType']??null;
    if(is_array($mt)&&count($mt)===1)$mt=reset($mt);
    if(($entity!==$id&&(!is_array($entity)||($entity[$kind]??null)!==$id))||$mt!==$type||isset($row['dateRange']))continue;
    metrics_put($values,$name,$row['count']??null);
   }catch(Throwable){}
  }
 }
 return $values;
}
function metrics_collect(PDO $db,array $c):void {
 if(empty($c['allow_metrics']))return;
 if(!$db->query("SELECT GET_LOCK('studio_metrics_collect',0)")->fetchColumn())return;
 try{
  $p=$db->query("SELECT p.*,r.remote_id FROM publications p JOIN publication_receipts r ON r.publication_id=p.id JOIN tenants t ON t.id=p.tenant_id AND t.active=1 JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id LEFT JOIN metric_sync s ON s.publication_id=p.id WHERE p.platform IN ('instagram','facebook','tiktok','linkedin') AND p.status='published' AND ".workspace_public_brand_sql('b')." AND (s.checked_at IS NULL OR s.checked_at < UTC_TIMESTAMP()-INTERVAL 24 HOUR) ORDER BY s.checked_at,p.id LIMIT 1")->fetch();
  if(!$p)return;
  $status='unavailable';$values=[];
  try{
   $tenant=(int)$p['tenant_id'];$brand=(int)$p['brand_id'];$platform=$p['platform'];
   if($platform==='tiktok'){
    $q=$db->prepare("SELECT credential FROM social_connections WHERE tenant_id=? AND brand_id=? AND platform='tiktok'");$q->execute([$tenant,$brand]);$raw=$q->fetchColumn();
    $a=$raw?tt_open($raw,$c):[];
    if(metrics_scope($a,'video.list'))$a=tt_token($db,$c,$tenant,$brand);
   }elseif($platform==='linkedin')$a=li_account($db,$c,$tenant,$brand);
   else $a=meta_account($db,$c,$tenant,$brand,$platform);
   $values=metrics_fetch($p,$a,$c);
   if($values)$status=count($values)>=(['instagram'=>7,'facebook'=>5,'tiktok'=>4,'linkedin'=>5][$platform]??PHP_INT_MAX)?'ok':'partial';
  }catch(Throwable){}
  // Store the observations and sync state atomically. Historic measurements are retained on errors.
  $db->beginTransaction();
  try{
   $s=$db->prepare('INSERT INTO metric_snapshots(publication_id,metric,day,value) VALUES(?,?,UTC_DATE(),?) ON DUPLICATE KEY UPDATE value=VALUES(value)');
   foreach($values as $m=>$v)$s->execute([$p['id'],$m,$v]);
   $db->prepare('INSERT INTO metric_sync(publication_id,checked_at,status) VALUES(?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE checked_at=VALUES(checked_at),status=VALUES(status)')->execute([$p['id'],$status]);
   $db->commit();
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }finally{$db->query("SELECT RELEASE_LOCK('studio_metrics_collect')");}
}
