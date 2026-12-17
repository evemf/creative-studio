<?php
declare(strict_types=1);
require_once __DIR__.'/WorkspaceScope.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/CatalogueAdmission.php';
function shared_library_rows(PDO $db,int $page=1,?int $item=null):array {
 $offset=(max(1,min(1000,$page))-1)*24;
 $sql="SELECT i.id,i.tenant_id,i.brand_id,i.spec,i.result_sha256,r.id resource_id,r.filename,r.mime,r.bytes,r.provenance,r.source_license FROM shared_proposal_media s JOIN auto_proposal_batches a ON a.id=s.batch_id AND a.shared=1 JOIN brands b ON b.id=a.brand_id AND b.tenant_id=a.tenant_id JOIN tenants t ON t.id=b.tenant_id AND t.active=1 JOIN production_items i ON i.id=s.item_id AND i.order_id=a.order_id AND i.tenant_id=a.tenant_id AND i.brand_id=a.brand_id AND i.result_sha256=s.sha256 JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id WHERE b.context=? AND i.status IN ('review','approved') AND JSON_UNQUOTE(JSON_EXTRACT(i.qa,'$.catalogue_admission.state'))='accepted' AND r.mime IN ('image/jpeg','video/mp4')";
 $q=$db->prepare($sql.($item!==null?' AND i.id=? LIMIT 1':' ORDER BY s.created_at DESC,i.id DESC LIMIT 25 OFFSET '.$offset));
 $q->execute($item===null?[AUTO_CATALOGUE_CONTEXT]:[AUTO_CATALOGUE_CONTEXT,$item]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function shared_library_title(array $r):string {
 $s=json_decode((string)$r['spec'],true)?:[];
 return mb_substr(trim((string)($s['title']??$s['subject']??''))?:'Recurso de Studio',0,160);
}
function shared_library_parts(array $r):array {
 $p=json_decode((string)$r['provenance'],true)?:[];$parts=['composition'=>'Composición terminada'];
 if((int)($p['image_resource']??0)>0)$parts['image']='Imagen original';
 if($r['mime']==='video/mp4'&&(int)($p['video_resource']??0)>0)$parts['video']='Clip original';
 return $parts;
}
function shared_library_resolve(PDO $db,array $cfg,int $item,string $part):array {
 $r=shared_library_rows($db,1,$item)[0]??null;
 if(!$r)throw new InvalidArgumentException('Recurso compartido no disponible.');
 return shared_library_resolve_row($db,$cfg,$r,$part);
}
/** Use the same authorization and integrity checks for the catalogue and its media endpoint. */
function shared_library_resolve_row(PDO $db,array $cfg,array $r,string $part):array {
 if(!isset(shared_library_parts($r)[$part]))throw new InvalidArgumentException('Recurso compartido no disponible.');
 $path=asset_root().'/'.$r['filename'];
 if(!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($path)||!is_readable($path))throw new InvalidArgumentException('Archivo de composición ausente o ilegible.');
 $digest=@hash_file('sha256',$path);
 if(!is_string($digest)||!hash_equals((string)$r['result_sha256'],$digest))throw new InvalidArgumentException('Integridad de composición no verificada.');
 $p=json_decode((string)$r['provenance'],true)?:[];
 if(empty($p['generated'])||!empty($p['rights_review_required'])||!empty($p['avatar_id'])||!empty($p['identity_review_required'])||!empty($p['synthetic_identity'])||!empty($p['selected_source'])||!empty($p['montage']))throw new InvalidArgumentException('Recurso no autorizado.');
 $mime=$r['mime'];$source=(int)$r['resource_id'];$license=(string)($r['source_license']??$p['license']??'');
 if(studio_license_state($license)==='blocked')throw new InvalidArgumentException('Licencia restringida.');
 if($part!=='composition'){
  $source=(int)$p[$part.'_resource'];$checked=catalogue_admission_source($db,$cfg,$r,$source,$part);
  $q=$db->prepare('SELECT * FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?');$q->execute([$r['tenant_id'],$r['brand_id'],$source]);$a=$q->fetch(PDO::FETCH_ASSOC);
  if(!$a||empty($checked['provenance']['generated'])&&empty($checked['provenance']['ai_generated']))throw new InvalidArgumentException('Original neuronal no disponible.');
  $path=$checked['path'];$mime=$a['mime'];$license=studio_license_resource($a)['license'];
  if(!in_array($mime,$part==='image'?['image/jpeg','image/png']:['video/mp4'],true))throw new InvalidArgumentException('Formato no disponible.');
 }
 $sha=hash_file('sha256',$path);
 if(asset_type($path)!==$mime||!is_string($sha))throw new InvalidArgumentException('Archivo no válido.');
 return ['path'=>$path,'sha'=>$sha,'mime'=>$mime,'title'=>shared_library_title($r),'label'=>shared_library_parts($r)[$part],'license'=>$license,'source'=>$source];
}
/** Only expose usable parts, without repairing, deleting or generating files on a page view. */
function shared_library_available_parts(PDO $db,array $cfg,array $row):array {
 $out=[];
 foreach(shared_library_parts($row) as $part=>$label){
  try{shared_library_resolve_row($db,$cfg,$row,$part);$out[$part]=$label;}
  catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException)throw $e;}
 }
 return $out;
}
function shared_library_import(PDO $db,array $cfg,int $tenant,int $brand,int $actor,int $item,string $part):int {
 $a=shared_library_resolve($db,$cfg,$item,$part);$ref='shared:'.$a['source'].':'.$a['sha'];$written=null;
 $db->beginTransaction();
 try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
  $q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=? AND '.workspace_public_brand_sql().' FOR UPDATE');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  $q=$db->prepare("SELECT id,filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider='studio_shared' AND source_ref=? LIMIT 1");$q->execute([$tenant,$brand,$ref]);$old=$q->fetch();
  if($old&&preg_match('/^[a-f0-9]{48}$/D',$old['filename'])&&is_file(asset_root().'/'.$old['filename'])&&hash_equals($a['sha'],hash_file('sha256',asset_root().'/'.$old['filename']))){$db->commit();return (int)$old['id'];}
  if($old)throw new RuntimeException('La copia anterior no está disponible.');
  $size=filesize($a['path']);if(!$size||$size>50*1024*1024)throw new InvalidArgumentException('El recurso supera el límite.');
  asset_require_space($size);$name=bin2hex(random_bytes(24));$written=asset_root().'/'.$name;
  if(!copy($a['path'],$written)||!chmod($written,0600)||!hash_equals($a['sha'],hash_file('sha256',$written)))throw new RuntimeException('No se pudo verificar la copia.');
  $ext=match($a['mime']){'video/mp4'=>'.mp4','image/png'=>'.png',default=>'.jpg'};
  $prov=['origin'=>'shared_library','generated'=>true,'ai_generated'=>true,'shared_item'=>$item,'shared_part'=>$part,'original_sha256'=>$a['sha'],'display_title'=>$a['title'].' · '.$a['label'],'rights_review_required'=>true];
  $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_provider,source_ref,source_author,source_license,source_imported_at) VALUES(?,?,?,?,?,?,?,'studio_shared',?,'Eveliax Studio',?,UTC_TIMESTAMP())")->execute([$tenant,$brand,$name,mb_substr($a['title'],0,150).$ext,$a['mime'],$size,json_encode($prov,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$ref,$a['license']]);
  $id=(int)$db->lastInsertId();audit($db,$actor,$tenant,'resource.shared_import','resource:'.$id,['item'=>$item,'part'=>$part]);$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($written!==null)@unlink($written);throw $e;}
}

/** Reuse only raw image/clip parts of accepted generic catalogue compositions.
 * All lookup and import rights checks still go through shared_library_resolve. */
function shared_library_pick_original(PDO $db,array $cfg,int $tenant,int $brand,int $actor,array $piece,string $kind,int $w,int $h,array $used=[]):?array {
 require_once __DIR__.'/ReusableBackgrounds.php';
 if(!in_array($kind,['image','video'],true))return null;
 $part=$kind==='video'?'video':'image';$rows=[];$original=[];
 $profile=brand_profile($db,$tenant,$brand);
 $q=$db->prepare("SELECT id,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider='studio_shared'");
 $q->execute([$tenant,$brand]);$excluded=[];
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $copy){if(!isset($used[(int)$copy['id']]))continue;$p=json_decode((string)$copy['provenance'],true)?:[];if(($p['shared_part']??'')===$part)$excluded[(int)($p['shared_item']??0)]=true;}
 // Bounded scan; compositions themselves are never treated as blank backgrounds.
 for($page=1;$page<=3;$page++){
  $batch=shared_library_rows($db,$page);foreach(array_slice($batch,0,24) as $r){
   $id=(int)$r['id'];if(isset($excluded[$id])||!isset(shared_library_parts($r)[$part]))continue;
   $s=json_decode((string)$r['spec'],true)?:[];
   $title=shared_library_title($r);$desc=mb_substr((string)($s['editorial_visual_concept']??$s['subject']??''),0,1000);
   $rows[]=['id'=>$id,'status'=>'accepted','mime'=>$kind==='video'?'video/mp4':'image/jpeg','width'=>(int)($s['width']??1080),'height'=>(int)($s['height']??1350),'license'=>$r['source_license']??null,'provenance'=>json_encode(['scope'=>'shared-approved','display_title'=>$title,'description'=>$desc],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)];
   $original[$id]=$r;
  }if(count($batch)<=24)break;
 }
 foreach(array_slice(reusable_background_rank($rows,$piece,$kind,$w,$h,[],$profile['editorial_exclusions']??[]),0,5) as $candidate){
  try{
   $a=shared_library_resolve_row($db,$cfg,$original[$candidate['id']],$part);$dim=reusable_media_dimensions($a['path']);
   $ratio=($dim[0]/$dim[1])/($w/$h);if(min($dim[0],$dim[1])<480||min($ratio,1/$ratio)<.48)continue;
   $resource=shared_library_import($db,$cfg,$tenant,$brand,$actor,$candidate['id'],$part);if(isset($used[$resource]))continue;
   return ['resource'=>$resource,'source'=>'library','origin'=>'shared','shared_item'=>$candidate['id'],'shared_part'=>$part,'mime'=>$a['mime'],'review_required'=>true,'match_score'=>$candidate['score']];
  }catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException)throw $e;error_log('Shared catalogue original skipped: '.get_class($e));}
 }
 return null;
}
