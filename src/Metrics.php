<?php
declare(strict_types=1);
require_once __DIR__.'/MetaConnection.php';
function metric_value(array $response,string $metric):?int {
 foreach($response['data']??[] as $row){if(($row['name']??null)!==$metric)continue;$v=$row['values'][0]['value']??$row['total_value']['value']??null;if(is_numeric($v)&&$v>=0)return (int)$v;}return null;
}
function metrics_collect(PDO $db,array $c):void {
 if(empty($c['allow_metrics']))return;
 $p=$db->query("SELECT p.*,r.remote_id FROM publications p JOIN publication_receipts r ON r.publication_id=p.id JOIN tenants t ON t.id=p.tenant_id AND t.active=1 LEFT JOIN metric_sync s ON s.publication_id=p.id WHERE p.platform='instagram' AND p.status='published' AND (s.checked_at IS NULL OR s.checked_at < UTC_TIMESTAMP()-INTERVAL 24 HOUR) ORDER BY s.checked_at,p.id LIMIT 1")->fetch();if(!$p)return;
 $lock='studio_metrics_'.$p['id'];$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if(!$q->fetchColumn())return;
 try{$status='unavailable';$values=[];try{$a=meta_account($db,$c,(int)$p['tenant_id'],(int)$p['brand_id'],'instagram');if(empty($a['token'])||!preg_match('/^\d+$/D',$p['remote_id']))throw new RuntimeException('Missing connection');$c['meta_graph_version']=$a['version']??meta_version($c);foreach(['views','reach','likes','comments','shares','saved','ig_reels_avg_watch_time'] as $m){try{$r=meta_get($c,$p['remote_id'].'/insights',['metric'=>$m],$a['token']);$v=metric_value($r,$m);if($v!==null)$values[$m]=$v;}catch(Throwable $e){continue;}}if($values){$s=$db->prepare('INSERT INTO metric_snapshots(publication_id,metric,day,value) VALUES(?,?,UTC_DATE(),?) ON DUPLICATE KEY UPDATE value=VALUES(value)');foreach($values as $m=>$v)$s->execute([$p['id'],$m,$v]);$status='ok';}}catch(Throwable $e){}$db->prepare('INSERT INTO metric_sync(publication_id,checked_at,status) VALUES(?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE checked_at=VALUES(checked_at),status=VALUES(status)')->execute([$p['id'],$status]);}finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
}
