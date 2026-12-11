<?php
declare(strict_types=1);
require_once __DIR__.'/PersonalVoice.php';
const REEL_VOICE_MAX_CHARS=500;
const REEL_VOICE_DAILY_LIMIT=10;

function reel_voice_enqueue(PDO $db,int $tenant,int $brand,int $job,int $actor,string $script,float $speed):int {
 $script=trim($script);
 if(!preg_match('//u',$script)||mb_strlen($script)<3||mb_strlen($script)>REEL_VOICE_MAX_CHARS||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$script))throw new InvalidArgumentException('Escriu entre 3 i 500 caràcters en català.');
 if(!is_finite($speed)||$speed<0.8||$speed>1.25)throw new InvalidArgumentException('Velocitat no vàlida.');
 $status=personal_voice_status($db,$tenant,$actor);if(!$status['ok'])throw new InvalidArgumentException($status['reason']);
 $model=personal_voice_active($db);if(!$model)throw new InvalidArgumentException('No hi ha cap versió activa.');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espai no disponible.');
  $q=$db->prepare('SELECT id FROM jobs WHERE id=? AND tenant_id=? AND brand_id=?');$q->execute([$job,$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Projecte no disponible.');
  $q=$db->prepare("SELECT COUNT(*) FROM reel_voice_requests WHERE tenant_id=? AND status IN ('queued','running')");$q->execute([$tenant]);if((int)$q->fetchColumn())throw new InvalidArgumentException('Ja hi ha una locució en curs en aquest espai.');
  $q=$db->prepare('SELECT COUNT(*) FROM reel_voice_requests WHERE tenant_id=? AND created_at>=UTC_TIMESTAMP()-INTERVAL 24 HOUR');$q->execute([$tenant]);if((int)$q->fetchColumn()>=REEL_VOICE_DAILY_LIMIT)throw new InvalidArgumentException('Límit de 10 sol·licituds cada 24 hores.');
  $db->prepare('INSERT INTO reel_voice_requests(tenant_id,brand_id,job_id,requester_id,model_id,script,speed) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$job,$actor,$model['id'],$script,$speed]);
  $id=(int)$db->lastInsertId();$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function reel_voice_list(PDO $db,int $tenant,int $brand,int $job):array {
 $q=$db->prepare("SELECT v.id,v.status,v.error,v.resource_id,v.created_at,r.original_name FROM reel_voice_requests v LEFT JOIN brand_resources r ON r.id=v.resource_id AND r.tenant_id=v.tenant_id AND r.brand_id=v.brand_id WHERE v.tenant_id=? AND v.brand_id=? AND v.job_id=? ORDER BY v.id DESC LIMIT 10");
 $q->execute([$tenant,$brand,$job]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
/** One bounded job per worker pass, on private service only; never launches a paid GPU job. */
function reel_voice_tick(PDO $db):void {
 if(!$db->query("SELECT GET_LOCK('studio_reel_voice_worker',0)")->fetchColumn())return;
 try{
  // Interrupted remote calls are not automatically repeated.
  $db->exec("UPDATE reel_voice_requests SET status='failed',error='Processament interromput; revisa el servei abans de tornar-ho a demanar.',finished_at=UTC_TIMESTAMP() WHERE status='running'");
  $j=$db->query("SELECT * FROM reel_voice_requests WHERE status='queued' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);if(!$j)return;
  $q=$db->prepare("UPDATE reel_voice_requests SET status='running',started_at=UTC_TIMESTAMP() WHERE id=? AND status='queued'");$q->execute([$j['id']]);if(!$q->rowCount())return;
  try{
   $tenant=(int)$j['tenant_id'];$brand=(int)$j['brand_id'];$actor=(int)$j['requester_id'];
   $q=$db->prepare('SELECT 1 FROM jobs WHERE id=? AND tenant_id=? AND brand_id=?');$q->execute([$j['job_id'],$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Projecte no disponible.');
   $m=personal_voice_active($db);if(!$m||(int)$m['id']!==(int)$j['model_id'])throw new InvalidArgumentException('La versió activa ha canviat. Torna a preparar la locució.');
   $r=personal_voice_synthesize($db,$tenant,$actor,$j['script'],['speed'=>(float)$j['speed']]);
   if((int)$r['version']!==(int)$j['model_id']||!catalan_voice_job_allowed($db,$tenant,$actor)||(int)(personal_voice_active($db)['id']??0)!==(int)$j['model_id'])throw new InvalidArgumentException('Autorització o versió modificada.');
   $ids=personal_voice_store($db,$tenant,$brand,$r,'Locució Eveliax · vídeo');
   $db->prepare("UPDATE reel_voice_requests SET status='done',resource_id=?,finished_at=UTC_TIMESTAMP() WHERE id=? AND status='running'")->execute([$ids['wav'],$j['id']]);
  }catch(Throwable $e){error_log('Reel voice: '.get_class($e));$message=$e instanceof InvalidArgumentException?$e->getMessage():'No s’ha pogut generar la veu personal. Revisa el servei privat; no s’ha substituït per una altra veu.';
   $db->prepare("UPDATE reel_voice_requests SET status='failed',error=?,finished_at=UTC_TIMESTAMP() WHERE id=? AND status='running'")->execute([mb_substr($message,0,300),$j['id']]);}
 }finally{$db->query("SELECT RELEASE_LOCK('studio_reel_voice_worker')");}
}
