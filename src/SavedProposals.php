<?php
declare(strict_types=1);
require_once __DIR__.'/CatalogueDraft.php';
require_once __DIR__.'/DesignProposals.php';
require_once __DIR__.'/TeachingPresets.php';
require_once __DIR__.'/EditorialPresets.php';
require_once __DIR__.'/WorkspaceScope.php';
require_once __DIR__.'/BrandAccess.php';

/** Saved files are private, independent snapshots. They are never used as mutable
 * editor inputs: preparing a draft copies the bytes to the normal asset store.
 * Thus removing a favourite cannot break a draft or published post. */
function saved_proposal_root():string {return asset_root().'/saved-proposals';}
function saved_proposal_path(string $name):string {
 if(!preg_match('/^[a-f0-9]{48}$/D',$name))throw new InvalidArgumentException('Archivo no válido.');
 return saved_proposal_root().'/'.$name;
}
function saved_proposal_rows(PDO $db,int $tenant,int $brand=0):array {
 $q=$db->prepare('SELECT s.*,b.name brand_name,(SELECT COUNT(*) FROM saved_proposal_files f WHERE f.saved_id=s.id) file_count FROM saved_proposals s JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE s.tenant_id=? AND (?=0 OR s.brand_id=?) AND '.workspace_public_brand_sql('b').brand_access_sql('b').' ORDER BY s.id DESC');$q->execute([$tenant,$brand,$brand]);return $q->fetchAll();
}
function saved_proposal_files(PDO $db,int $tenant,int $id):array {
 $q=$db->prepare('SELECT f.* FROM saved_proposal_files f JOIN saved_proposals s ON s.id=f.saved_id JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE s.tenant_id=? AND s.id=? AND '.workspace_public_brand_sql('b').brand_access_sql('b').' ORDER BY f.position');$q->execute([$tenant,$id]);return $q->fetchAll();
}
function saved_proposal_source(PDO $db,int $tenant,int $brand,string $source,string $id):array {
 if($source==='generated_idea'){require_once __DIR__.'/ExplorationIdeas.php';$r=exploration_idea_row($db,$tenant,(int)$id);if((int)$r['brand_id']!==$brand)throw new InvalidArgumentException('Idea de otra marca.');return ['kind'=>$r['kind'],'title'=>$r['title'],'caption'=>$r['caption'],'visual'=>$r['visual'],'script'=>$r['script'],'edit'=>'assistant.php?idea='.(int)$id.'#creative-composer','preview'=>'idea-preview.php?id='.(int)$id,'files'=>[]];}
 if($source==='design'){
  $p=design_proposal_row($db,$tenant,(int)$id);
  if((int)$p['brand_id']!==$brand)throw new InvalidArgumentException('El diseño pertenece a otra marca.');
  $brief=json_decode($p['brief'],true,512,JSON_THROW_ON_ERROR);$doc=studio_document(json_decode($p['document'],true,512,JSON_THROW_ON_ERROR));
  $kind=studio_proposal_kind(count($doc['pages'])>1?'carousel':(($brief['format']??'')==='story'?'story':'post'),$brief['platform']??'instagram');
  $data=['kind'=>$kind,'title'=>$brief['headline']??'Diseño','caption'=>design_caption($brief),'edit'=>'graphic-create.php?brief='.(int)$p['brief_id'],'preview'=>'graphic-preview.php?proposal='.(int)$p['id'].'&page=0&w=360','document'=>$doc,'files'=>[]];
  $resolve=design_media_resolver($db,$tenant,$brand);$quality=design_quality($doc,$resolve);
  if(array_filter($quality['issues'],fn($i)=>$i['code']==='pending_image'))return $data;
  [$assets,$resources]=studio_document_media($doc);
  // Proposal documents should use brand resources, not arbitrary draft assets.
  if($assets)return $data;
  $rights=[];$q=$db->prepare('SELECT * FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?');
  foreach($resources as $rid){$q->execute([$tenant,$brand,$rid]);$row=$q->fetch();if(!$row)throw new InvalidArgumentException('Falta un recurso original.');$rights[]=studio_license_resource($row);}
  studio_license_assert_sources($rights);
  $renderer=new DesignRenderer($resolve);
  foreach($doc['pages'] as $i=>$_){$im=$renderer->page($doc,$i,null,2);try{$bytes=$renderer->encode($im,'jpeg',92);}finally{imagedestroy($im);}
   $data['files'][]=['data'=>$bytes,'mime'=>'image/jpeg','hash'=>hash('sha256',$bytes),'license'=>'','provenance'=>['design_id'=>(int)$p['id'],'design_revision'=>(int)$p['revision'],'sources'=>$rights,'rights_review_required'=>true]];
  }return $data;
 }
 if($source==='item'){
  $q=$db->prepare("SELECT i.*,r.filename,r.mime,r.original_name,r.source_provider,r.source_license,r.source_author,r.source_url,r.provenance,r.id resource_id FROM production_items i JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id WHERE i.id=? AND i.tenant_id=? AND i.brand_id=? AND i.status IN ('review','approved','published')");
  $q->execute([(int)$id,$tenant,$brand]);$p=$q->fetch();if(!$p||!preg_match('/^[a-f0-9]{48}$/D',$p['filename']))throw new InvalidArgumentException('Pieza no disponible.');
  $rights=studio_license_resource(array_replace($p,['id'=>$p['resource_id']]));studio_license_assert_sources([$rights]);$spec=json_decode($p['spec'],true)?:[];
  $kind=studio_proposal_kind(in_array($p['kind'],['story_image','story_video'],true)?'story':($p['mime']==='video/mp4'?'reel':'post'),$spec['platform']??'instagram',$p['mime']);
  // Retain known source attribution, including selected stock restrictions.
  $prov=json_decode((string)$p['provenance'],true)?:[];$license=$rights['license']?:($spec['selected_source']['license']??'');
  if(studio_license_state($license)==='blocked')throw new InvalidArgumentException('Licencia no compatible.');
  return ['kind'=>$kind,'title'=>$spec['title']??$spec['subject']??'Contenido generado','caption'=>$spec['social_caption']??'','edit'=>'assistant.php?order='.(int)$p['order_id'].'#order','preview'=>'resources.php?file='.(int)$p['resource_id'],'files'=>[['path'=>asset_root().'/'.$p['filename'],'mime'=>$p['mime'],'hash'=>$p['result_sha256'],'license'=>$license,'provenance'=>$prov+['source_rights'=>$rights,'rights_review_required'=>true]]]];
 }
 if(in_array($source,['starter','shared_neural'],true)){
  try{$p=catalogue_draft_source($db,$tenant,$source,$id);$p['edit']=$source==='starter'?'starter.php?id='.rawurlencode($id):'assistant.php?shared='.(int)$id.'#creative-composer';$p['preview']='';return $p;}
  catch(InvalidArgumentException $e){if($source!=='starter')throw $e;}
 }
 $entries=match($source){'starter'=>starter_template_entries(),'teaching'=>teaching_template_entries(),'editorial_preset'=>editorial_template_entries(),default=>throw new InvalidArgumentException('Origen no válido.')};
 foreach($entries as $e)if((string)$e['id']===$id)return ['kind'=>studio_proposal_kind($e['kind'],$e['platform'],$e['mime']),'title'=>$e['title'],'caption'=>$e['caption'],'edit'=>$e['edit'],'preview'=>$e['preview'],'files'=>[]];
 throw new InvalidArgumentException('Idea no disponible.');
}
function saved_proposal_set(PDO $db,int $tenant,int $brand,int $actor,string $source,string $id,string $network,bool $save):array {
 if(!in_array($source,['design','item','starter','shared_neural','teaching','editorial_preset','generated_idea'],true)||!preg_match('/^[a-zA-Z0-9_-]{1,120}$/D',$id))throw new InvalidArgumentException('Propuesta no válida.');
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('No tienes permiso para modificar esta marca.');
 $written=[];$remove=[];$db->beginTransaction();
 try{
  $q=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.tenant_id=? AND b.id=? AND '.workspace_public_brand_sql('b').' FOR UPDATE');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Elige una marca de tu espacio.');
  $q=$db->prepare('SELECT id FROM saved_proposals WHERE tenant_id=? AND brand_id=? AND source=? AND source_id=? FOR UPDATE');$q->execute([$tenant,$brand,$source,$id]);$existing=(int)$q->fetchColumn();
  if(!$save){
   if($existing){$remove=array_column(saved_proposal_files($db,$tenant,$existing),'filename');$db->prepare('DELETE FROM saved_proposals WHERE id=? AND tenant_id=? AND brand_id=?')->execute([$existing,$tenant,$brand]);audit($db,$actor,$tenant,'proposal.unsave','saved:'.$existing,['brand'=>$brand]);}
   $db->commit();foreach($remove as $name){$path=saved_proposal_path($name);if(is_file($path)&&!@unlink($path))error_log('Saved proposal cleanup deferred: '.$name);}
   return ['saved'=>false,'id'=>0,'files'=>0];
  }
  if($existing){$files=count(saved_proposal_files($db,$tenant,$existing));$db->commit();return ['saved'=>true,'id'=>$existing,'files'=>$files];}
  $p=saved_proposal_source($db,$tenant,$brand,$source,$id);studio_proposal_target($p['kind'],$network);
  $files=$p['files'];unset($p['files']);if(count($files)>10)throw new InvalidArgumentException('Demasiados archivos.');
  $db->prepare('INSERT INTO saved_proposals(tenant_id,brand_id,saved_by,source,source_id,network,kind,title,caption,snapshot) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$tenant,$brand,$actor,$source,$id,$network,$p['kind'],mb_substr((string)$p['title'],0,240),(string)$p['caption'],json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);$sid=(int)$db->lastInsertId();
  if($files&&!is_dir(saved_proposal_root())&&!mkdir(saved_proposal_root(),0700,true))throw new RuntimeException('Almacenamiento no disponible.');
  foreach($files as $i=>$f){
   if(studio_license_state($f['license'])==='blocked')throw new InvalidArgumentException('Licencia no compatible.');
   $bytes=isset($f['data'])?strlen($f['data']):(is_file($f['path'])?filesize($f['path']):0);if(!$bytes||$bytes>52428800)throw new InvalidArgumentException('Archivo ausente o superior a 50 MB.');asset_require_space($bytes);
   $name=bin2hex(random_bytes(24));$path=saved_proposal_path($name);$written[]=$path;
   $ok=isset($f['data'])?file_put_contents($path,$f['data'],LOCK_EX)===$bytes:copy($f['path'],$path);
   if(!$ok||!chmod($path,0600)||asset_type($path)!==$f['mime']||!is_string($f['hash'])||!hash_equals($f['hash'],hash_file('sha256',$path)))throw new RuntimeException('No se pudo verificar el archivo guardado.');
   $db->prepare('INSERT INTO saved_proposal_files(saved_id,position,filename,mime,bytes,sha256,license,provenance) VALUES(?,?,?,?,?,?,?,?)')->execute([$sid,$i,$name,$f['mime'],$bytes,$f['hash'],mb_substr((string)$f['license'],0,255),json_encode($f['provenance'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  }
  audit($db,$actor,$tenant,'proposal.save','saved:'.$sid,['brand'=>$brand,'source'=>$source,'source_id'=>$id,'files'=>count($files)]);$db->commit();return ['saved'=>true,'id'=>$sid,'files'=>count($files)];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();foreach($written as $path)@unlink($path);throw $e;}
}
function saved_proposal_draft_source(PDO $db,int $tenant,int $id,int $brand):array {
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('No tienes permiso para modificar esta marca.');
 $q=$db->prepare('SELECT s.* FROM saved_proposals s JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE s.tenant_id=? AND s.brand_id=? AND s.id=? AND '.workspace_public_brand_sql('b'));$q->execute([$tenant,$brand,$id]);$s=$q->fetch();if(!$s)throw new InvalidArgumentException('Guardado no disponible para esta marca.');
 $rows=saved_proposal_files($db,$tenant,$id);$files=[];
 foreach($rows as $row){$files[]=['path'=>saved_proposal_path($row['filename']),'mime'=>$row['mime'],'hash'=>$row['sha256'],'license'=>$row['license'],'provenance'=>(json_decode($row['provenance'],true)?:[])+['saved_proposal'=>$id,'proposal_source'=>$s['source'],'proposal_source_id'=>$s['source_id'],'rights_review_required'=>true],'page'=>(int)$row['position']];}
 catalogue_complete_pages($files,$s['kind']);
 return ['kind'=>$s['kind'],'title'=>$s['title'],'caption'=>$s['caption'],'files'=>$files];
}
