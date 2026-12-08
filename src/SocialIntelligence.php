<?php
declare(strict_types=1);
require_once __DIR__.'/MetaConnection.php';
function social_username(string $name):string {
 $name=strtolower(ltrim(trim($name),'@')); if(!preg_match('/^[a-z0-9_][a-z0-9_.]{0,29}$/D',$name)||str_ends_with($name,'.')||str_contains($name,'..'))throw new InvalidArgumentException('Usuario de Instagram inválido');return $name;
}
function social_number(mixed $v):?int {return is_int($v)&&$v>=0?$v:null;}
function social_summary(array $r):array {
 $likes=0;$comments=0;$n=0;$complete=true;foreach(array_slice($r['media']['data']??[],0,12) as $m){$l=social_number($m['like_count']??null);$c=social_number($m['comments_count']??null);if($l===null||$c===null)$complete=false;else{$likes+=$l;$comments+=$c;}$n++;}
 return ['followers'=>social_number($r['followers_count']??null),'media_count'=>social_number($r['media_count']??null),'likes'=>$complete&&$n?$likes:null,'comments'=>$complete&&$n?$comments:null,'sample_count'=>$n];
}
function social_collect(PDO $db,array $c):void {
 if(empty($c['allow_social_intelligence']))return;
 $lock=$db->query("SELECT GET_LOCK('studio_social_collect',0)")->fetchColumn();if(!$lock)return;
 try{$w=$db->query("SELECT w.* FROM social_watch w JOIN tenants t ON t.id=w.tenant_id AND t.active=1 JOIN brands b ON b.id=w.brand_id AND b.tenant_id=w.tenant_id WHERE w.checked_at IS NULL OR w.checked_at<UTC_TIMESTAMP()-INTERVAL 24 HOUR ORDER BY w.checked_at,w.id LIMIT 1")->fetch();if(!$w)return;
 $status='unavailable';try{$a=meta_account($db,$c,(int)$w['tenant_id'],(int)$w['brand_id'],'instagram');$id=(string)($a['id']??'');if(!preg_match('/^\d+$/D',$id)||empty($a['token']))throw new RuntimeException('Connection required');$c['meta_graph_version']=$a['version']??meta_version($c);$name=social_username($w['username']);$r=meta_get($c,$id,['fields'=>'business_discovery.username('.$name.'){username,followers_count,media_count,media.limit(12){like_count,comments_count}}'],$a['token']);$v=$r['business_discovery']??null;if(!is_array($v)||strtolower((string)($v['username']??''))!==$name)throw new RuntimeException('Unavailable');$s=social_summary($v);$db->prepare('INSERT INTO social_watch_daily(watch_id,day,followers,media_count,likes,comments,sample_count) VALUES(?,UTC_DATE(),?,?,?,?,?) ON DUPLICATE KEY UPDATE followers=VALUES(followers),media_count=VALUES(media_count),likes=VALUES(likes),comments=VALUES(comments),sample_count=VALUES(sample_count)')->execute([$w['id'],...array_values($s)]);$status='ok';}catch(Throwable $e){}$db->prepare('UPDATE social_watch SET checked_at=UTC_TIMESTAMP(),status=? WHERE id=? AND tenant_id=?')->execute([$status,$w['id'],$w['tenant_id']]);
 }finally{$db->query("SELECT RELEASE_LOCK('studio_social_collect')");}
}
function social_report(PDO $db,int $tenant,int $brand):array {
 $s=$db->prepare('SELECT w.username,w.status,w.checked_at,d.day,d.followers,d.media_count,d.likes,d.comments,d.sample_count FROM social_watch w LEFT JOIN social_watch_daily d ON d.watch_id=w.id AND d.day>=UTC_DATE()-INTERVAL 30 DAY WHERE w.tenant_id=? AND w.brand_id=? ORDER BY w.username,d.day DESC');$s->execute([$tenant,$brand]);return $s->fetchAll();
}
