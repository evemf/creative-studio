<?php
declare(strict_types=1);
/** Policy classification of declared license text, not legal certification. Unknown is never "approved". */
function studio_license_state(?string $license):string {
 $s=mb_strtolower(trim((string)$license));
 if($s==='')return 'review';
 if(preg_match('~(?:non[ -]?commercial|no comercial|cc[ -]?by[ -]?nc|creativecommons\.org/licenses/by-nc|research.only|uso exclusivamente personal)~iu',$s))return 'blocked';
 if(preg_match('~^(?:apache[ -]?2\.0|bsd[ -]?3[ -]?clause|mit|cc0(?:-1\.0)?|https://creativecommons\.org/publicdomain/(?:zero|mark)/1\.0/?|sil ofl(?: 1\.1)?)$~iu',$s))return 'declared';
 return 'review';
}
function studio_license_resource(array $r):array {
 $prov=json_decode((string)($r['provenance']??''),true);if(!is_array($prov))$prov=[];
 $license=trim((string)($r['source_license']??''));if($license==='')$license=is_string($prov['license']??null)?$prov['license']:'';
 $source=(string)($r['source_provider']??'');if($source==='')$source=is_string($prov['engine']??null)?$prov['engine']:'No documentado';
 $state=studio_license_state($license);
 if(!empty($prov['rights_review_required'])&&$state!=='blocked')$state='review';
 return ['fingerprint'=>hash('sha256',json_encode([(string)($r['filename']??''),(string)$r['original_name'],$license,$source,(string)($r['source_author']??''),(string)($r['source_url']??''),(string)($r['provenance']??'')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)),'id'=>(int)$r['id'],'name'=>(string)$r['original_name'],'provider'=>$source,'license'=>$license,'state'=>$state,'author'=>(string)($r['source_author']??''),'url'=>(string)($r['source_url']??'')];
}
function studio_license_rows(PDO $db,int $tenant,int $brand=0,int $page=1):array {
 $page=max(1,min(1000,$page));$offset=($page-1)*50;
 $q=$db->prepare('SELECT r.id,r.filename,r.original_name,r.source_provider,r.source_license,r.source_author,r.source_url,r.provenance,b.name brand FROM brand_resources r JOIN brands b ON b.id=r.brand_id AND b.tenant_id=r.tenant_id WHERE r.tenant_id=? AND (?=0 OR r.brand_id=?) ORDER BY r.id DESC LIMIT 51 OFFSET ?');
 $q->bindValue(1,$tenant,PDO::PARAM_INT);$q->bindValue(2,$brand,PDO::PARAM_INT);$q->bindValue(3,$brand,PDO::PARAM_INT);$q->bindValue(4,$offset,PDO::PARAM_INT);$q->execute();$rows=$q->fetchAll();$more=count($rows)>50;$rows=array_slice($rows,0,50);
 return ['rows'=>studio_license_reviews_apply($db,$tenant,array_map(fn($r)=>studio_license_resource($r)+['brand'=>$r['brand']],$rows)),'more'=>$more];
}
/** Collect direct library matches and current design inputs. This is intentionally a partial provenance report. */
function studio_publication_sources(PDO $db,int $tenant,int $id):array {
 $q=$db->prepare('SELECT brand_id FROM publications WHERE id=? AND tenant_id=?');$q->execute([$id,$tenant]);$brand=(int)$q->fetchColumn();if(!$brand)throw new InvalidArgumentException('Publicación no disponible');
 $q=$db->prepare('SELECT DISTINCT r.id,r.filename,r.original_name,r.source_provider,r.source_license,r.source_author,r.source_url,r.provenance FROM publication_assets a JOIN brand_resources r ON r.filename=a.filename AND r.tenant_id=a.tenant_id AND r.brand_id=? WHERE a.publication_id=? AND a.tenant_id=?');$q->execute([$brand,$id,$tenant]);$rows=$q->fetchAll();
 $q=$db->prepare('SELECT document FROM studio_documents WHERE publication_id=? AND tenant_id=?');$q->execute([$id,$tenant]);$doc=json_decode((string)$q->fetchColumn(),true);$ids=[];
 foreach(($doc['pages']??[]) as $page)foreach(($page['layers']??[]) as $layer)if(($layer['type']??'')==='image'&&(int)($layer['resource']??0)>0)$ids[]=(int)$layer['resource'];
 $ids=array_slice(array_values(array_unique($ids)),0,200);
 if($ids){$q=$db->prepare('SELECT id,filename,original_name,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute([$tenant,$brand,...$ids]);$rows=array_merge($rows,$q->fetchAll());}
 $out=[];foreach($rows as $r)$out[(int)$r['id']]=studio_license_resource($r);
 $q=$db->prepare("SELECT detail FROM audit_log WHERE tenant_id=? AND action='publication.delivery_origin' AND target=? ORDER BY id DESC LIMIT 1");$q->execute([$tenant,'publication:'.$id]);$origin=json_decode((string)$q->fetchColumn(),true);
 foreach(($origin['sources']??[]) as $r)if(is_array($r)&&isset($r['id'],$r['name'],$r['license'],$r['state'])){unset($r['fingerprint'],$r['reviewed']);if($r['state']==='reviewed')$r['state']='review';$out[(int)$r['id']]??=$r;}
 // A later restriction on a source must also reach derivative drafts.
 $originIds=array_slice(array_values(array_unique(array_filter(array_map(fn($r)=>(int)($r['id']??0),$origin['sources']??[])))),0,200);
 if($originIds){$q=$db->prepare('SELECT id,filename,original_name,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id IN ('.implode(',',array_fill(0,count($originIds),'?')).')');$q->execute([$tenant,$brand,...$originIds]);foreach($q->fetchAll() as $r){$current=studio_license_resource($r);if(($out[(int)$r['id']]['state']??'review')!=='blocked')$out[(int)$r['id']]=$current;}}
 return studio_license_reviews_apply($db,$tenant,array_values($out));
}
function studio_license_assert_sources(array $sources):void {
 foreach($sources as $s)if(($s['state']??'')==='blocked')throw new InvalidArgumentException('Se ha detectado una licencia no comercial o restringida. Sustituye el recurso antes de publicar.');
}

/** A recorded human assessment is not a legal certification. It binds to immutable
 * file identity and current source metadata; changed rights data invalidates it. */
function studio_license_reviews_apply(PDO $db,int $tenant,array $sources):array {
 $ids=array_values(array_unique(array_filter(array_map(static fn($r)=>(int)($r['id']??0),$sources))));
 if(!$ids)return $sources;
 $q=$db->prepare('SELECT resource_id,fingerprint,reviewed_at FROM resource_rights_reviews WHERE tenant_id=? AND resource_id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
 $q->execute([$tenant,...$ids]);$reviews=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$reviews[(int)$r['resource_id']]=$r;
 foreach($sources as &$s){$r=$reviews[(int)$s['id']]??null;if($r&&($s['state']??'')==='review'&&isset($s['fingerprint'])&&hash_equals($r['fingerprint'],$s['fingerprint'])){$s['state']='reviewed';$s['reviewed']=$r['reviewed_at'];}}
 unset($s);return $sources;
}
function studio_license_review_save(PDO $db,int $tenant,int $actor,int $resource,string $action,string $note):void {
 if(!in_array($action,['approve','revoke'],true)||min($tenant,$actor,$resource)<1)throw new InvalidArgumentException('Revisión no válida.');
 $note=trim($note);if($action==='approve'&&(!preg_match('//u',$note)||mb_strlen($note)<12||mb_strlen($note)>1000))throw new InvalidArgumentException('Documenta la autorización o licencia (12–1000 caracteres).');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT r.* FROM brand_resources r JOIN brands b ON b.id=r.brand_id AND b.tenant_id=r.tenant_id WHERE r.tenant_id=? AND r.id=? FOR UPDATE');$q->execute([$tenant,$resource]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new InvalidArgumentException('Recurso no disponible.');
  if($action==='revoke'){$q=$db->prepare('DELETE FROM resource_rights_reviews WHERE tenant_id=? AND resource_id=?');$q->execute([$tenant,$resource]);}
  else{$s=studio_license_resource($row);if($s['state']==='blocked')throw new InvalidArgumentException('No se puede autorizar una licencia expresamente restringida.');
   $q=$db->prepare('INSERT INTO resource_rights_reviews(tenant_id,resource_id,fingerprint,actor_id,evidence) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE fingerprint=VALUES(fingerprint),actor_id=VALUES(actor_id),evidence=VALUES(evidence),reviewed_at=UTC_TIMESTAMP()');$q->execute([$tenant,$resource,$s['fingerprint'],$actor,$note]);}
  audit($db,$actor,$tenant,'resource.rights_'.$action,'resource:'.$resource);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function studio_license_assert_publication(array $sources):void {
 studio_license_assert_sources($sources);
 foreach($sources as $s)if(!in_array($s['state']??'',['declared','reviewed'],true))throw new InvalidArgumentException('Derechos pendientes de revisión: '.mb_substr((string)($s['name']??'recurso'),0,100).'. Revisa su licencia en la biblioteca antes de publicar.');
}
