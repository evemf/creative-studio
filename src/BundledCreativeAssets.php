<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/WorkspaceScope.php';
/** Explicit editorial allowlist. Identity assets and UI sprites require separate approval. */
function bundled_creative_catalog():array {
 return [
 'chalkboard'=>['file'=>'teaching-chalkboard.jpg','title'=>'Pizarra verde','tags'=>['pizarra','educación','microformación','chalkboard','education']],
 'blackboard'=>['file'=>'teaching-blackboard.png','title'=>'Pizarra negra','tags'=>['pizarra','ciencia','curiosidades','blackboard']],
 'whiteboard'=>['file'=>'teaching-whiteboard.png','title'=>'Pizarra blanca','tags'=>['pizarra','explicación','tecnología','whiteboard']],
 'notebook'=>['file'=>'teaching-notebook.png','title'=>'Libreta de espiral','tags'=>['libreta','notas','reflexiones','notebook','writing']],
 'cinema'=>['file'=>'teaching-cinema.png','title'=>'Sala de cine','tags'=>['cine','pantalla','historias','cinema','storytelling']]
 ];
}
function bundled_creative_path(string $key):string {
 $a=bundled_creative_catalog()[$key]??throw new InvalidArgumentException('Recurso no disponible.');
 return dirname(__DIR__).'/public/visual/'.$a['file'];
}
function bundled_creative_import(PDO $db,int $tenant,int $brand,string $key):int {
 $a=bundled_creative_catalog()[$key]??throw new InvalidArgumentException('Recurso no disponible.');
 $path=bundled_creative_path($key);if(!is_file($path))throw new RuntimeException('Fondo no instalado.');
 $mime=asset_type($path);$size=filesize($path);$sha=hash_file('sha256',$path);
 if(!in_array($mime,['image/png','image/jpeg'],true)||!$size||$size>15000000||!$sha)throw new RuntimeException('Archivo no válido.');
 $written=null;$db->beginTransaction();try{
 $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? AND '.workspace_public_brand_sql().' FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 $q=$db->prepare("SELECT id,filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider='starter' AND (source_ref=? OR JSON_UNQUOTE(JSON_EXTRACT(provenance,'$.teaching_background_sha256'))=?)");$q->execute([$tenant,$brand,'bundled:'.$sha,$sha]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)if(preg_match('/^[a-f0-9]{48}$/D',$r['filename'])&&is_file(asset_root().'/'.$r['filename'])&&hash_equals($sha,hash_file('sha256',asset_root().'/'.$r['filename']))){$db->commit();return (int)$r['id'];}
 asset_require_space($size);$name=bin2hex(random_bytes(24));$written=asset_root().'/'.$name;
 if(!copy($path,$written)||!chmod($written,0600)||!hash_equals($sha,hash_file('sha256',$written)))throw new RuntimeException('Copia no verificada.');
 $meta=['origin'=>'studio_template','display_title'=>$a['title'],'tags'=>$a['tags'],'usage'=>['background','decoration','reference'],'original_sha256'=>$sha,'rights_review_required'=>true];
 $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_provider,source_ref,source_license) VALUES(?,?,?,?,?,?,?,'starter',?,?)")->execute([$tenant,$brand,$name,$a['file'],$mime,$size,json_encode($meta,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'bundled:'.$sha,'Recurso aportado a Studio; derechos pendientes de revisión']);
 $id=(int)$db->lastInsertId();$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($written!==null)@unlink($written);throw $e;}
}
function bundled_creative_pick(PDO $db,int $tenant,int $brand,array $piece):?array {
 require_once __DIR__.'/Campaigns.php';
 $pool=[];$keys=[];foreach(bundled_creative_catalog() as $key=>$a){if(!is_file(bundled_creative_path($key)))continue;$id=count($keys)+1;$keys[$id]=$key;$pool[]=['id'=>$id,'original_name'=>$a['title'].' '.implode(' ',$a['tags'])];}
 $id=campaign_resource_match($piece,$pool);if(!$id)return null;$key=$keys[$id];
 return ['resource'=>bundled_creative_import($db,$tenant,$brand,$key),'source'=>'library','origin'=>'starter','review_required'=>true,'mime'=>asset_type(bundled_creative_path($key))];
}
