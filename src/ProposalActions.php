<?php
declare(strict_types=1);
require_once __DIR__.'/SavedProposals.php';
require_once __DIR__.'/CatalogueDraft.php';
require_once __DIR__.'/NetworkProfiles.php';
/** Bulk actions on gallery proposals. Each action reuses the per-card service
 * (saved proposals, draft preparation); nothing here publishes or approves. */
const PROPOSAL_ACTION_SOURCES=['item','design','starter','shared_neural','editorial_preset','teaching','saved'];
const PROPOSAL_BULK_LIMIT=24;
/** Validates the source belongs to the tenant (private) or is a shared/library source. */
function proposal_action_owner(PDO $db,int $tenant,string $source,string $id):int {
 if(!in_array($source,PROPOSAL_ACTION_SOURCES,true)||!preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D',$id))throw new InvalidArgumentException('Propuesta no válida');
 if($source==='item'){$q=$db->prepare('SELECT brand_id FROM production_items WHERE id=? AND tenant_id=?');$q->execute([(int)$id,$tenant]);$b=$q->fetchColumn();if($b===false)throw new InvalidArgumentException('Propuesta no disponible');return (int)$b;}
 if($source==='design'){$q=$db->prepare('SELECT d.brand_id FROM design_proposals p JOIN design_briefs d ON d.id=p.brief_id AND d.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=?');$q->execute([(int)$id,$tenant]);$b=$q->fetchColumn();if($b===false)throw new InvalidArgumentException('Propuesta no disponible');return (int)$b;}
 if($source==='saved'){$q=$db->prepare('SELECT brand_id FROM saved_proposals WHERE id=? AND tenant_id=?');$q->execute([(int)$id,$tenant]);$b=$q->fetchColumn();if($b===false)throw new InvalidArgumentException('Propuesta no disponible');return (int)$b;}
 return 0; // Shared inspiration: hiding it only affects this client.
}
function proposal_dismiss_set(PDO $db,int $tenant,int $user,string $source,string $id,bool $dismiss):void {
 $brand=proposal_action_owner($db,$tenant,$source,$id);
 if($brand&&!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('No tienes permiso para modificar esta propuesta.');
 if($dismiss)$db->prepare('INSERT INTO proposal_dismissals(tenant_id,source,source_id,brand_id,user_id) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),created_at=CURRENT_TIMESTAMP')->execute([$tenant,$source,$id,$brand?:null,$user]);
 else $db->prepare('DELETE FROM proposal_dismissals WHERE tenant_id=? AND source=? AND source_id=?')->execute([$tenant,$source,$id]);
}
/** "source:id" => true for the tenant's discarded proposals. */
function proposal_dismissed_index(PDO $db,int $tenant):array {
 $q=$db->prepare('SELECT source,source_id FROM proposal_dismissals WHERE tenant_id=?');$q->execute([$tenant]);$out=[];
 foreach($q->fetchAll() as $r)$out[$r['source'].':'.$r['source_id']]=true;return $out;
}
/** Draft for one proposal, exactly as the card's "Crear borrador" does. */
function proposal_prepare_draft(PDO $db,int $tenant,int $user,string $source,string $id,int $brand,string $network):int {
 if($source==='design'){
  require_once __DIR__.'/DesignProposals.php';
  $row=design_proposal_row($db,$tenant,(int)$id);if((int)$row['brand_id']!==$brand||!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('El diseño no pertenece a una marca editable seleccionada.');$brief=json_decode($row['brief'],true,512,JSON_THROW_ON_ERROR);$doc=json_decode($row['document'],true,512,JSON_THROW_ON_ERROR);
  $origin=(string)($brief['platform']??'instagram');$kind=studio_proposal_kind(count($doc['pages']??[])>1?'carousel':(($brief['format']??'')==='story'?'story':'post'),$origin);
  $network=$network!==''?$network:$origin;studio_proposal_target($kind,$network);
  return $network===$origin?design_proposal_choose($db,studio_config(),$tenant,$user,(int)$id,null,null,null,true):design_proposal_choose($db,studio_config(),$tenant,$user,(int)$id,studio_proposal_format($kind,$network,(string)($brief['format']??'portrait')),$network,null,true);
 }
 if(!$brand)throw new InvalidArgumentException('Selecciona una marca');
 return catalogue_prepare_draft($db,$tenant,$brand,$user,$source,$id,$network!==''?$network:'instagram');
}
/** @param list<string> $keys "source:id" */
function proposal_bulk(PDO $db,int $tenant,int $user,string $action,array $keys,int $brand,string $network):array {
 if(!in_array($action,['save','discard','restore','draft'],true))throw new InvalidArgumentException('Acción no válida');
 $keys=array_values(array_unique(array_filter($keys,'is_string')));
 if(!$keys)throw new InvalidArgumentException('Selecciona al menos una propuesta');
 if(count($keys)>PROPOSAL_BULK_LIMIT)throw new InvalidArgumentException('Selecciona como máximo '.PROPOSAL_BULK_LIMIT.' propuestas');
 if($network!==''&&!isset(STUDIO_NETWORK_PROFILES[$network]))throw new InvalidArgumentException('Red no válida');
 if($brand){$q=$db->prepare('SELECT 1 FROM brands WHERE id=? AND tenant_id=?');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');}
 $results=[];
 foreach($keys as $key){
  [$source,$id]=array_pad(explode(':',$key,2),2,'');
  try{
   $owner=proposal_action_owner($db,$tenant,$source,$id);$target=$owner?:$brand;
   if($target&&!brand_access_allows($target,'editor'))throw new InvalidArgumentException('No tienes permiso para modificar esta marca.');
   if($owner&&$brand&&$owner!==$brand)throw new InvalidArgumentException('La propuesta pertenece a otra marca. Selecciona su marca original.');
   if($action==='draft'&&$network==='')throw new InvalidArgumentException('Selecciona la red de destino antes de confirmar.');
   $out=['key'=>$key,'ok'=>true];
   if($action==='discard'||$action==='restore')proposal_dismiss_set($db,$tenant,$user,$source,$id,$action==='discard');
   elseif($action==='save'){if(!$target)throw new InvalidArgumentException('Selecciona una marca');saved_proposal_set($db,$tenant,$target,$user,$source,$id,$network!==''?$network:'instagram',true);}
   else $out['publication']=proposal_prepare_draft($db,$tenant,$user,$source,$id,$target,$network);
  }catch(InvalidArgumentException|DomainException $e){$out=['key'=>$key,'ok'=>false,'error'=>$e->getMessage()];}
  catch(Throwable $e){error_log('Proposal bulk item: '.get_class($e));$out=['key'=>$key,'ok'=>false,'error'=>'No se pudo completar esta propuesta. Las demás conservan su resultado.'];}
  $results[]=$out;
 }
 return $results;
}
