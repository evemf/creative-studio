<?php
declare(strict_types=1);
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/MediaStream.php';
require_once __DIR__.'/NeuralQuality.php';

/** Internal availability is not authorization to publish or certification of rights. */
function catalogue_admission_record(PDO $db,int $item,string $state,string $reason):void {
 if(!in_array($state,['accepted','attention'],true))throw new InvalidArgumentException('Estado no válido');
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
 return ['path'=>asset_root().'/'.$r['filename'],'provenance'=>$p];
}
function catalogue_admission_validate(PDO $db,array $cfg,array $item,string $path):void {
 $qa=json_decode((string)$item['qa'],true)?:[];
 $prov=json_decode((string)$item['provenance'],true)?:[];
 if(empty($qa['passed'])||empty($prov['generated'])||!empty($prov['rights_review_required'])||!empty($prov['selected_source'])||!empty($prov['montage']))throw new InvalidArgumentException('Origen o control de calidad pendiente');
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
