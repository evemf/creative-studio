<?php
declare(strict_types=1);
require_once __DIR__.'/PublishReadiness.php';require_once __DIR__.'/NetworkProfiles.php';
function batch_publish_revision(array $p,array $assets):string {
 return hash('sha256',json_encode([$p['id'],$p['brand_id'],$p['platform'],$p['format'],$p['caption'],$p['social_options']??'{}',$p['scheduled_at'],$p['updated_at'],array_map(fn($a)=>[$a['id'],$a['filename'],$a['mime'],$a['bytes'],$a['position']],$assets)],JSON_THROW_ON_ERROR));
}
function batch_publish_date(string $raw,?DateTimeImmutable $now=null):string {
 $zone=new DateTimeZone('Europe/Madrid');$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,$zone);$now??=new DateTimeImmutable('now',$zone);
 if(!$d||$d->format('Y-m-d\TH:i')!==$raw||$d<=$now)throw new InvalidArgumentException('Selecciona fechas futuras válidas.');
 return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}
/** All or nothing. No external calls, no TikTok consent bypass, no automatic approval of content. */
function batch_publish_schedule(PDO $db,array $cfg,int $tenant,int $actor,array $selection,array $dates,array $revisions,?callable $canEditBrand=null):int {
 if(!$selection||count($selection)>20)throw new InvalidArgumentException('Selecciona entre 1 y 20 publicaciones.');
 $ids=[];foreach($selection as $v){$id=filter_var($v,FILTER_VALIDATE_INT);if($id===false||$id<1)throw new InvalidArgumentException('Selección no válida');$ids[]=$id;}
 $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);$db->beginTransaction();
 try {
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible');
  foreach($ids as $id){
   $q=$db->prepare("SELECT p.* FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.status='draft' FOR UPDATE");$q->execute([$id,$tenant]);$p=$q->fetch();
   if(!$p||$p['platform']==='tiktok')throw new InvalidArgumentException('Hay un borrador no disponible o requiere autorización individual de TikTok.');
   if($canEditBrand!==null&&!$canEditBrand((int)$p['brand_id']))throw new InvalidArgumentException('Hay un borrador no disponible.');
   $assets=asset_list($db,$tenant,$id);
   if(!is_string($revisions[$id]??null)||!hash_equals(batch_publish_revision($p,$assets),$revisions[$id]))throw new InvalidArgumentException('La pieza #'.$id.' ha cambiado; recarga la lista.');
   if(mb_strlen($p['caption'])>studio_network_caption_limit($p['platform'])||($p['format']!=='story'&&trim($p['caption'])===''))throw new InvalidArgumentException('La pieza #'.$id.' necesita revisar el texto.');
   if($blockers=review_blockers($db,$cfg,$p,$assets))throw new InvalidArgumentException('Pieza #'.$id.': '.implode(' ',$blockers));
   if(!is_string($dates[$id]??null))throw new InvalidArgumentException('Falta fecha de la pieza #'.$id);
   $when=batch_publish_date($dates[$id]);
   $q=$db->prepare("UPDATE publications SET scheduled_at=?,status='scheduled' WHERE id=? AND tenant_id=? AND status='draft'");$q->execute([$when,$id,$tenant]);if($q->rowCount()!==1)throw new InvalidArgumentException('Borrador no disponible');
   audit($db,$actor,$tenant,'publication.queue','publication:'.$id,['mode'=>'batch','platform'=>$p['platform'],'scheduled_at'=>$when,'rights_confirmed'=>true,'sources'=>array_slice(studio_publication_sources($db,$tenant,$id),0,200)]);
  }
  $db->commit();return count($ids);
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
