<?php
declare(strict_types=1);
function handoff_caption(array $results): string {
 $caption=$results['copy']['caption']??null;
 if(!is_string($caption)||trim($caption)===''||strlen($caption)>10000)throw new InvalidArgumentException('Copy no disponible');
 return $caption;
}
function handoff_job(PDO $db,int $tenant,int $job,string $platform): int {
 if(!in_array($platform,['instagram','facebook','tiktok','linkedin'],true))throw new InvalidArgumentException('Red no válida');
 $db->beginTransaction();try{
 $s=$db->prepare("SELECT * FROM jobs WHERE id=? AND tenant_id=? AND status='review' FOR UPDATE");$s->execute([$job,$tenant]);$j=$s->fetch();if(!$j)throw new InvalidArgumentException('Trabajo no disponible para revisión');
 $s=$db->prepare('SELECT publication_id FROM job_publications WHERE job_id=? AND platform=?');$s->execute([$job,$platform]);$id=$s->fetchColumn();
 if(!$id){$caption=handoff_caption(json_decode($j['results'],true,512,JSON_THROW_ON_ERROR));$db->prepare('INSERT INTO publications(tenant_id,brand_id,caption,platform) VALUES(?,?,?,?)')->execute([$tenant,$j['brand_id'],$caption,$platform]);$id=(int)$db->lastInsertId();$db->prepare('INSERT INTO job_publications(job_id,platform,publication_id) VALUES(?,?,?)')->execute([$job,$platform,$id]);}
 $db->commit();return (int)$id;
 }catch(Throwable $e){$db->rollBack();throw $e;}
}
