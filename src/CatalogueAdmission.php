<?php
declare(strict_types=1);
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/MediaStream.php';
require_once __DIR__.'/NeuralQuality.php';

/** Internal availability is not authorization to publish or certification of rights. */
function catalogue_admission_record(PDO $db,int $item,string $state,string $reason):void {
 if(!in_array($state,['accepted','attention','awaiting_human','rejected'],true))throw new InvalidArgumentException('Estado no válido');
 $db->prepare("UPDATE production_items SET qa=JSON_SET(COALESCE(qa,JSON_OBJECT()),'$.catalogue_admission',JSON_OBJECT('state',?,'reason',?)) WHERE id=? AND status IN ('review','approved')")->execute([$state,$reason,$item]);
}
function catalogue_admission_video_quality(array $q):bool {
 return !empty($q['passed'])&&min((int)($q['width']??0),(int)($q['height']??0))>=480
  &&(float)($q['duration']??0)>=3.0
  &&(float)($q['max_mean_frame_difference']??0)>=2.0
  &&(float)($q['max_changed_pixel_fraction']??0)>=0.12
  &&(int)($q['local_motion_pairs']??0)>=2;
}
/** Resolve the actual source in the isolated catalogue workspace, not a customer's asset. */
function catalogue_admission_source(PDO $db,array $cfg,array $item,int $id,string $kind):array {
 if($id<=0)throw new InvalidArgumentException('Falta el recurso neuronal original');
 $q=$db->prepare('SELECT id,original_name,source_provider,source_license,source_author,source_url,provenance,filename,mime FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=?');
 $q->execute([$id,$item['tenant_id'],$item['brand_id']]);$r=$q->fetch();
 if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file(asset_root().'/'.$r['filename']))throw new InvalidArgumentException('Origen neuronal no disponible');
 $p=json_decode((string)$r['provenance'],true)?:[];
 if(!empty($p['avatar_id'])||!empty($p['identity_review_required'])||!empty($p['synthetic_identity']))throw new InvalidArgumentException('Identidad privada o pendiente de revisión');
 $rights=studio_license_resource($r);
 if($rights['state']==='blocked')throw new InvalidArgumentException('Licencia comercial incompatible');
 if($rights['state']!=='declared'){
  // ComfyUI records its route; only an explicitly authorized commercial owned route is accepted.
  if(($p['engine']??'')!=='ComfyUI'||empty($p['generated'])||!is_string($p['route']??null))throw new InvalidArgumentException('Licencia del modelo no documentada');
  require_once __DIR__.'/MediaGeneration.php';
  try{$route=media_generation_config($cfg,$kind,$p['route']);compute_require_zero_charge($route);}
  catch(Throwable $e){throw new InvalidArgumentException('Ruta neuronal o licencia comercial pendiente de confirmar');}
 }
 return ['path'=>asset_root().'/'.$r['filename'],'provenance'=>$p,'license'=>$rights['license'],'provider'=>$rights['provider']];
}
function catalogue_admission_validate(PDO $db,array $cfg,array $item,string $path):void {
 $qa=json_decode((string)$item['qa'],true)?:[];
 $prov=json_decode((string)$item['provenance'],true)?:[];
 if(empty($qa['passed'])||empty($prov['generated'])||!empty($prov['rights_review_required'])||!empty($prov['selected_source'])||!empty($prov['montage']))throw new InvalidArgumentException('Origen o control de calidad pendiente');
 require_once __DIR__.'/ProposalComposition.php';
 if(!proposal_screen_ready(json_decode((string)($item['spec']??''),true)?:[],$qa))throw new InvalidArgumentException('Falta una propuesta editorial completa con texto legible en la composición.');
 if(studio_license_state($item['source_license']??null)==='blocked')throw new InvalidArgumentException('Licencia comercial incompatible');
 if($item['mime']==='video/mp4'){
  // Generate a genuine poster even when the clip fails the subsequent admission checks.
  media_video_poster_path($path,(string)$item['result_sha256'],(string)($cfg['ffmpeg_binary']??'/usr/bin/ffmpeg'));
  if(($prov['motion']??'')!=='neural'&&($prov['motion']??'')!=='neural_runpod')throw new InvalidArgumentException('El vídeo es una animación de imagen, no un clip neuronal');
  $video=catalogue_admission_source($db,$cfg,$item,(int)($prov['video_resource']??0),'video');
  if(($video['provenance']['validation']['commercial']??null)==='rejected')throw new InvalidArgumentException('El clip no alcanzó la calidad comercial medida (movimiento pedido ausente o imagen prácticamente fija)');
  $native=neural_quality_inspect($cfg,$video['path'],'video',['camera_motion_check'=>true]);
  if(!catalogue_admission_video_quality($native))throw new InvalidArgumentException('Movimiento propio de la escena o resolución nativa insuficientes');
 }else{
  neural_quality_inspect($cfg,$path,'image');
 }
 catalogue_admission_source($db,$cfg,$item,(int)($prov['image_resource']??0),'image');
 if(($qa['visual_review']['recommendation']??'')==='improve')throw new InvalidArgumentException('La evaluación visual recomienda mejorar el recurso');
}

/** Bind original approval to actual bytes, never to the mutable resource ID alone. */
function catalogue_original_fingerprints(PDO $db,array $cfg,array $item):array {
 $prov=json_decode((string)$item['provenance'],true)?:[];$out=[];
 foreach(['image'=>'image_resource','video'=>'video_resource'] as $kind=>$key){
  $id=(int)($prov[$key]??0);if(!$id||$id===(int)$item['result_resource_id'])continue;
  $source=catalogue_admission_source($db,$cfg,$item,$id,$kind);
  $path=$source['path'];if(is_link($path)||filesize($path)>50000000)throw new InvalidArgumentException('Original no disponible');
  $out[$kind]=['id'=>$id,'sha256'=>hash_file('sha256',$path)];
 }
 return $out;
}

/** Move verified originals of approved catalogue proposals into Resources. Never promote a
 * composite to a background and never operate on a client workspace. Reuse normal
 * library classification and recipe generation; no generation request or spend here. */
function catalogue_recover_backgrounds(PDO $db,array $cfg,int $limit=2):int {
 require_once __DIR__.'/AutoProposals.php';require_once __DIR__.'/ReusableBackgrounds.php';
 if(!$db->query("SELECT GET_LOCK('studio_reusable_backgrounds',0)")->fetchColumn())return 0;
 try{
  $q=$db->prepare("SELECT i.*,r.provenance FROM production_items i JOIN shared_proposal_media s ON s.item_id=i.id AND s.sha256=i.result_sha256
   JOIN auto_proposal_batches a ON a.id=s.batch_id AND a.shared=1 AND a.order_id=i.order_id AND a.tenant_id=i.tenant_id AND a.brand_id=i.brand_id
   JOIN brands b ON b.id=i.brand_id AND b.tenant_id=i.tenant_id JOIN users u ON u.id=s.approved_by AND u.active=1 AND u.platform_admin=1
   JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id
   WHERE b.context=? AND i.status IN ('review','approved') AND JSON_UNQUOTE(JSON_EXTRACT(i.qa,'$.catalogue_admission.state'))='accepted'
   AND JSON_LENGTH(JSON_EXTRACT(i.qa,'$.catalogue_human_review.originals'))>0 AND JSON_UNQUOTE(JSON_EXTRACT(i.qa,'$.catalogue_human_review.sha256'))=i.result_sha256 AND JSON_EXTRACT(i.qa,'$.resource_recovery') IS NULL ORDER BY i.id LIMIT ".max(1,min(4,$limit)));
  $q->execute([AUTO_CATALOGUE_CONTEXT]);$rows=$q->fetchAll();$done=0;
  foreach($rows as $item){
   $ids=[];$status='attention';$reason='';
   try{
    $prov=json_decode((string)$item['provenance'],true)?:[];
    if(empty($prov['generated'])||!empty($prov['rights_review_required'])||!empty($prov['selected_source'])||!empty($prov['montage']))throw new InvalidArgumentException('Revisión del origen necesaria');
    foreach(['image'=>'image_resource','video'=>'video_resource'] as $kind=>$key){
     $original=(int)($prov[$key]??0);if(!$original||$original===(int)$item['result_resource_id'])continue;
     $source=catalogue_admission_source($db,$cfg,$item,$original,$kind);
     $path=$source['path'];if(is_link($path)||filesize($path)>50000000)throw new RuntimeException('Original no disponible para importación');
     $dim=reusable_media_dimensions($path);$mime=$dim['mime'];if(($kind==='video')!==($mime==='video/mp4'))throw new RuntimeException('Formato de origen incorrecto');
     $sha=hash_file('sha256',$path);
     $approved=(json_decode((string)$item['qa'],true)['catalogue_human_review']['originals'][$kind]??[]);
     if((int)($approved['id']??0)!==$original||!hash_equals((string)($approved['sha256']??''),$sha))throw new RuntimeException('Original no aprobado o modificado');
     $existing=$db->prepare('SELECT * FROM starter_assets WHERE sha256=?');$existing->execute([$sha]);$row=$existing->fetch(PDO::FETCH_ASSOC);
     if($row){if(reusable_background_state($row)!=='available'||$row['concept']!=='chatgpt-background'||$row['role']!=='background')throw new RuntimeException('Original duplicado fuera de biblioteca aprobada');$ids[]=(int)$row['id'];continue;}
     asset_require_space(filesize($path));$bytes=file_get_contents($path);if(!is_string($bytes)||!hash_equals($sha,hash('sha256',$bytes)))throw new RuntimeException('Huella del original incorrecta');
     $title=$kind==='video'?'Clip original de catálogo':'Fotografía original de catálogo';$category=$kind==='video'?'video':'ambient';
     $ids[]=starter_library_store($db,'chatgpt-background','background',1,$bytes,['engine'=>$source['provider'],'model'=>(string)($source['provenance']['model']??''),'license'=>$source['license']?:'Ruta neuronal propia verificada; revisión de derechos necesaria','width'=>$dim[0],'height'=>$dim[1],'duration_ms'=>$dim['duration_ms']??0,'provenance'=>['origin'=>'catalogue-generated','scope'=>'shared-approved','display_title'=>$title,'semantic_key'=>reusable_semantic_key($title,$category,$sha),'category'=>$category,'usage'=>$kind==='video'?['clip','background','reference']:['background','reference'],'rights_review_required'=>true,'catalogue_item'=>(int)$item['id'],'original_sha256'=>$sha]]);
    }
    if(!$ids)throw new RuntimeException('No hay originales recuperables');
    $status='done';$done++;
   }catch(Throwable $e){if($e instanceof PDOException)throw $e;$reason='Original pendiente de revisión de origen o derechos.';}
   $db->prepare("UPDATE production_items SET qa=JSON_SET(qa,'$.resource_recovery',JSON_EXTRACT(?,'$')) WHERE id=? AND tenant_id=? AND brand_id=?")->execute([json_encode(['state'=>$status,'resources'=>$ids,'reason'=>$reason],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),(int)$item['id'],(int)$item['tenant_id'],(int)$item['brand_id']]);
  }
  return $done;
 }finally{$db->query("SELECT RELEASE_LOCK('studio_reusable_backgrounds')");}
}
