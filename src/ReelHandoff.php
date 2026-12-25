<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
/** Approved render -> one durable draft per render version. No network or scheduling. */
function reel_handoff(PDO $db,int $tenant,int $job): int {
 $db->beginTransaction();
 try {
  $q=$db->prepare('SELECT j.brand_id,j.results,t.version FROM jobs j JOIN orch_runs r ON r.job_id=j.id AND r.tenant_id=j.tenant_id JOIN orch_tasks t ON t.run_id=r.id AND t.task_key=\'quality\' AND t.status=\'done\' WHERE j.id=? AND j.tenant_id=? FOR UPDATE');
  $q->execute([$job,$tenant]);$j=$q->fetch();
  $r=$j?json_decode($j['results'],true):[];$m=$r['media']??[];
  if(!$j||!brand_access_allows((int)$j['brand_id'],'editor')||($m['status']??'')!=='exported'||empty($m['resource_id']))throw new InvalidArgumentException('Aprueba un montaje exportado primero.');
  $piece=-(int)$j['version'];
  $q=$db->prepare('SELECT p.id,p.status FROM campaign_piece_publications m JOIN publications p ON p.id=m.publication_id AND p.tenant_id=m.tenant_id WHERE m.job_id=? AND m.piece=? AND m.tenant_id=? FOR UPDATE');$q->execute([$job,$piece,$tenant]);$existing=$q->fetch();
  if($existing&&$existing['status']!=='cancelled'){$db->commit();return (int)$existing['id'];}
  if($existing)$db->prepare('DELETE FROM campaign_piece_publications WHERE job_id=? AND piece=? AND tenant_id=?')->execute([$job,$piece,$tenant]);
  $q=$db->prepare("SELECT filename,bytes FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime='video/mp4' FOR UPDATE");$q->execute([(int)$m['resource_id'],$tenant,$j['brand_id']]);$a=$q->fetch();
  if(!$a||!preg_match('/^[a-f0-9]{48}$/D',$a['filename']))throw new InvalidArgumentException('Vídeo no disponible.');
  $path=asset_root().'/'.$a['filename'];if(!is_file($path)||!is_string($m['sha256']??null)||!hash_equals($m['sha256'],hash_file('sha256',$path)))throw new InvalidArgumentException('El vídeo no coincide con el montaje aprobado.');
  $caption=trim((string)($r['copy']['caption']??''));if($caption===''||mb_strlen($caption)>2200)throw new InvalidArgumentException('Revisa el texto de Instagram.');
  $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) VALUES(?,?,?,'instagram','feed','draft')")->execute([$tenant,$j['brand_id'],$caption]);$id=(int)$db->lastInsertId();
  $db->prepare("INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,'video/mp4',?,1)")->execute([$id,$tenant,$a['filename'],$a['bytes']]);
  $db->prepare('INSERT INTO campaign_piece_publications(job_id,piece,tenant_id,publication_id) VALUES(?,?,?,?)')->execute([$job,$piece,$tenant,$id]);$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
