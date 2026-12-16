<?php
declare(strict_types=1);
require_once __DIR__.'/DesignRender.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/CreativeProject.php';
require_once __DIR__.'/LicenseRegistry.php';

/** Create a separate editable audiovisual project from saved design pages.
 * Never replace the original layered design, its attachments or publication.
 */
function quick_design_video(PDO $db,int $tenant,int $actor,int $publication,int $revision):int {
 $paths=[];$db->beginTransaction();
 try {
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Cliente no disponible.');
  $q=$db->prepare("SELECT * FROM publications WHERE id=? AND tenant_id=? AND status='draft' FOR UPDATE");$q->execute([$publication,$tenant]);$post=$q->fetch(PDO::FETCH_ASSOC);if(!$post)throw new InvalidArgumentException('Borrador no disponible.');
  $brand=(int)$post['brand_id'];
  $q=$db->prepare('SELECT document,revision FROM studio_documents WHERE publication_id=? AND tenant_id=? FOR UPDATE');$q->execute([$publication,$tenant]);$row=$q->fetch(PDO::FETCH_ASSOC);
  if(!$row||(int)$row['revision']!==$revision)throw new InvalidArgumentException('Guarda la versión actual del diseño.');
  $doc=studio_document(json_decode($row['document'],true,512,JSON_THROW_ON_ERROR));if(count($doc['pages'])>10)throw new InvalidArgumentException('La copia de vídeo admite hasta diez páginas.');
  [$assets,$resources]=studio_document_media($doc);
  if(count($resources)>200)throw new InvalidArgumentException('Demasiados recursos en el diseño.');
  $allowedAssets=[];foreach(asset_list($db,$tenant,$publication) as $a)if(in_array($a['mime'],['image/png','image/jpeg'],true))$allowedAssets[(int)$a['id']]=$a['filename'];
  $allowedResources=[];if($resources){$q=$db->prepare("SELECT * FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/png','image/jpeg','image/webp') AND id IN (".implode(',',array_fill(0,count($resources),'?')).")");$q->execute([$tenant,$brand,...$resources]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$allowedResources[(int)$r['id']]=$r['filename'];}
  if(array_diff($assets,array_keys($allowedAssets))||array_diff($resources,array_keys($allowedResources)))throw new InvalidArgumentException('Una imagen ya no está disponible para esta marca.');
  $sources=studio_publication_sources($db,$tenant,$publication);studio_license_assert_sources($sources);
  $sourceIds=array_values(array_unique(array_filter(array_merge($resources,array_map(static fn($s)=>(int)($s['id']??0),$sources)))));
  if(count($sourceIds)>200)throw new InvalidArgumentException('Demasiadas referencias de derechos.');
  $root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible.');
  $resolve=static function(array $l)use($allowedAssets,$allowedResources,$root):?string{
   $name=($l['resource']??0)?($allowedResources[(int)$l['resource']]??''):($allowedAssets[(int)($l['asset']??0)]??'');
   if(!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file($p=$root.'/'.$name))throw new InvalidArgumentException('Una imagen del diseño no está disponible.');
   return $p;
  };
  $renderer=new DesignRenderer($resolve);$ids=[];$scenes=[];
  foreach($doc['pages'] as $i=>$page){
   $im=$renderer->page($doc,$i,$doc['format']==='wide'?1280:720,1);
   try{$bytes=$renderer->encode($im,'jpeg',94);}finally{imagedestroy($im);}
   asset_require_space(strlen($bytes));$name=bin2hex(random_bytes(24));$path=$root.'/'.$name;$paths[]=$path;
   if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($path,0600))throw new RuntimeException('No se pudo guardar la página.');
   $prov=['origin'=>'studio_edit','source_publication'=>$publication,'design_revision'=>$revision,'rights_review_required'=>true];
   $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,'image/jpeg',?,?)")->execute([$tenant,$brand,$name,'Diseño '.$publication.' · página '.($i+1).'.jpg',strlen($bytes),json_encode($prov,JSON_THROW_ON_ERROR)]);
   $rid=(int)$db->lastInsertId();$ids[]=$rid;$scenes[]=['asset'=>$rid,'duration'=>5,'text'=>'','textStyle'=>'none','motion'=>'none','transition'=>'cut','fit'=>'contain','clipVolume'=>0,'logoPlacement'=>'hidden'];
  }
  $aspect=['square'=>'1:1','portrait'=>'4:5','story'=>'9:16','wide'=>'16:9'][$doc['format']]??'9:16';
  $meta=['copy'=>['caption'=>$post['caption']],'design_snapshot'=>['publication'=>$publication,'revision'=>$revision,'source_ids'=>$sourceIds]];
  if($post['format']==='story'&&in_array($post['platform'],['instagram','facebook'],true)&&$aspect==='9:16')$meta['presenter_format']='story';
  $project=creative_project(['aspect'=>$aspect,'platform'=>$post['platform'],'caption'=>$post['caption'],'logo'=>false,'scenes'=>$scenes],$ids);
  $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,?,'manual',9)")->execute([$tenant,$brand,'Vídeo del diseño #'.$publication,json_encode($meta,JSON_THROW_ON_ERROR)]);$job=(int)$db->lastInsertId();
  $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$job,$tenant,json_encode($project,JSON_THROW_ON_ERROR)]);
  audit($db,$actor,$tenant,'design.video_snapshot','job:'.$job,['publication'=>$publication,'revision'=>$revision,'source_ids'=>$sourceIds,'resources'=>$ids]);
  $db->commit();return $job;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();foreach($paths as $p)if(is_file($p))@unlink($p);throw $e;}
}
