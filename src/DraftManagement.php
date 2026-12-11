<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/LicenseRegistry.php';
function draft_ids(array $input):array {
 if(!$input||count($input)>100)throw new InvalidArgumentException('Selecciona de 1 a 100 borradores.');
 $ids=[];foreach($input as $v){$id=filter_var($v,FILTER_VALIDATE_INT);if($id===false||$id<1)throw new InvalidArgumentException('Selección inválida');$ids[]=$id;} $ids=array_values(array_unique($ids));sort($ids);return $ids;
}
/** Purge content, keep a minimal tombstone for foreign keys and audit history. Never unlink shared media. */
function draft_manage(PDO $db,int $tenant,int $actor,array $selection,string $action):int {
 if(!in_array($action,['trash','restore','purge'],true))throw new InvalidArgumentException('Acción inválida');
 $ids=draft_ids($selection);$db->beginTransaction();try{
 $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible');
 foreach($ids as $id){
 $q=$db->prepare('SELECT status FROM publications WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$id,$tenant]);$state=$q->fetchColumn();
 if($state!==($action==='trash'?'draft':'trashed'))throw new InvalidArgumentException('Una pieza ha cambiado o no está disponible. No se ha modificado el lote.');
 $q=$db->prepare('SELECT 1 FROM publication_receipts WHERE publication_id=?');$q->execute([$id]);if($q->fetchColumn())throw new InvalidArgumentException('Una publicación confirmada no se puede eliminar como borrador.');
 $q=$db->prepare('SELECT 1 FROM tiktok_dispatch WHERE publication_id=?');$q->execute([$id]);if($q->fetchColumn())throw new InvalidArgumentException('Existe un envío TikTok asociado; revisa su estado primero.');
 if($action==='purge'){
  $db->prepare('DELETE FROM publication_assets WHERE publication_id=? AND tenant_id=?')->execute([$id,$tenant]);
  $db->prepare('DELETE FROM studio_documents WHERE publication_id=? AND tenant_id=?')->execute([$id,$tenant]);
  $db->prepare('UPDATE production_items SET publication_id=NULL WHERE publication_id=? AND tenant_id=?')->execute([$id,$tenant]);
  $db->prepare('UPDATE design_proposals SET publication_id=NULL WHERE publication_id=? AND tenant_id=?')->execute([$id,$tenant]);
  $db->prepare('DELETE FROM campaign_piece_publications WHERE publication_id=? AND tenant_id=?')->execute([$id,$tenant]);
  $db->prepare('DELETE m FROM job_publications m JOIN jobs j ON j.id=m.job_id WHERE m.publication_id=? AND j.tenant_id=?')->execute([$id,$tenant]);
  $db->prepare("UPDATE publications SET status='purged',caption='',social_options='{}',scheduled_at=NULL WHERE id=? AND tenant_id=?")->execute([$id,$tenant]);
 }else{$db->prepare('UPDATE publications SET status=? WHERE id=? AND tenant_id=?')->execute([$action==='trash'?'trashed':'draft',$id,$tenant]);}
 audit($db,$actor,$tenant,'publication.'.$action,'publication:'.$id);
 }
 $db->commit();return count($ids);
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
