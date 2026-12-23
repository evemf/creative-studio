<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeProject.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/LicenseRegistry.php';
function publication_video_scenes(int $resource,float $seconds):array {
 if(!is_finite($seconds)||$seconds<.5||$seconds>180)throw new InvalidArgumentException('El editor admite vídeos de 0,5 a 180 segundos.');
 $remaining=round($seconds*2)/2;$offset=0;$scenes=[];
 while($remaining>=.5){$d=min(30,$remaining);$scenes[]=['asset'=>$resource,'duration'=>$d,'sourceStart'=>$offset,'clipVolume'=>1,'textStyle'=>'none','motion'=>'none','transition'=>'cut','fit'=>'contain','logoPlacement'=>'hidden'];$remaining-=$d;$offset+=$d;}
 return $scenes;
}
function publication_video_open(PDO $db,int $tenant,int $publication):int {
 $path=null;$scenePaths=[];$db->beginTransaction();try {
 $s=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Cliente no disponible.');
 $s=$db->prepare("SELECT * FROM publications WHERE id=? AND tenant_id=? AND status='draft' FOR UPDATE");$s->execute([$publication,$tenant]);$p=$s->fetch();if(!$p)throw new InvalidArgumentException('Solo se puede editar un borrador.');
 $s=$db->prepare('SELECT job_id FROM publication_video_projects WHERE publication_id=? AND tenant_id=?');$s->execute([$publication,$tenant]);$id=$s->fetchColumn();
 if(!$id){
  $assets=asset_list($db,$tenant,$publication);$scenes=[['duration'=>5,'text'=>'']];$allowed=[];$aspect='9:16';
  if($assets){
   if(count($assets)!==1||$assets[0]['mime']!=='video/mp4')throw new InvalidArgumentException('Este borrador contiene imágenes o varios adjuntos. Edita el diseño o crea otro borrador de vídeo.');
   $a=$assets[0];$name=$a['filename'];if(!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file($from=asset_root().'/'.$name)||asset_type($from)!=='video/mp4')throw new InvalidArgumentException('El vídeo original no está disponible.');
   $sources=studio_publication_sources($db,$tenant,$publication);studio_license_assert_sources($sources);
   $cfg=studio_config();$info=media_streams($cfg['ffprobe_binary']??'/usr/bin/ffprobe',$from);if(!$info['video'])throw new InvalidArgumentException('El archivo no contiene vídeo.');
   $ratio=$info['video']['width']/max(1,$info['video']['height']);$formats=['9:16'=>9/16,'4:5'=>.8,'1:1'=>1,'16:9'=>16/9];uasort($formats,fn($a,$b)=>abs($a-$ratio)<=>abs($b-$ratio));$aspect=array_key_first($formats);
   $s=$db->prepare('SELECT id FROM brand_resources WHERE tenant_id=? AND brand_id=? AND filename=? AND mime=?');$s->execute([$tenant,$p['brand_id'],$name,'video/mp4']);$resource=(int)$s->fetchColumn();
   if(!$resource){$size=filesize($from);asset_require_space($size);$new=bin2hex(random_bytes(24));$path=asset_root().'/'.$new;if(!copy($from,$path)||!chmod($path,0600))throw new RuntimeException('No se pudo conservar el original.');
    $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$p['brand_id'],$new,'Vídeo de publicación '.$publication.'.mp4','video/mp4',$size,json_encode(['origin'=>'studio_edit','source_publication'=>$publication,'rights_review_required'=>true],JSON_THROW_ON_ERROR)]);$resource=(int)$db->lastInsertId();}
   $scenes=publication_video_scenes($resource,$info['duration']);if(!$info['audio'])foreach($scenes as &$scene){$scene['clipVolume']=0;}unset($scene);$allowed=[$resource];
   $q=$db->prepare('SELECT provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?');$q->execute([$tenant,$p['brand_id'],$resource]);$prov=json_decode((string)$q->fetchColumn(),true)?:[];
   $motion=($prov['motion']??'')==='motion_graphics'&&is_array($prov['motion_scenes']??null)&&count($prov['motion_scenes'])>=2&&count($prov['motion_scenes'])<=6;
   if($motion&&is_array($prov['motion_documents']??null)&&count($prov['motion_documents'])===count($prov['motion_scenes'])){
    // The editor receives each designed scene, with its headline as editable text.
    require_once __DIR__.'/MotionStudio.php';require_once __DIR__.'/DirectProduction.php';$allowed=[];
    $scenes=motion_editor_scenes($prov['motion_documents'],$prov['motion_scenes'],design_media_resolver($db,$tenant,(int)$p['brand_id']),static function(string $bytes,string $label)use($db,$tenant,$p,$resource,$publication,&$allowed,&$scenePaths):int{
     $tmp=tempnam(sys_get_temp_dir(),'studio-scene-');if($tmp===false||file_put_contents($tmp,$bytes)===false)throw new RuntimeException('Temporal no disponible.');
     try{$new=production_store($db,$tenant,(int)$p['brand_id'],$tmp,'image/jpeg',$label,['origin'=>'studio_edit','source_publication'=>$publication,'derived_from'=>$resource,'scene_plate'=>true,'generated'=>true,'rights_review_required'=>true]);}finally{@unlink($tmp);}
     $q=$db->prepare('SELECT filename FROM brand_resources WHERE id=?');$q->execute([$new]);$scenePaths[]=asset_root().'/'.$q->fetchColumn();return $allowed[]=$new;});
   }elseif($motion){$scenes=$prov['motion_scenes'];$allowed=array_values(array_unique(array_filter(array_map(static fn($s)=>(int)($s['asset']??0),$scenes))));}
  }
  $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,?,'manual',9)")->execute([$tenant,$p['brand_id'],'Vídeo de publicación #'.$publication,json_encode(['copy'=>['caption'=>$p['caption']]],JSON_THROW_ON_ERROR)]);$id=(int)$db->lastInsertId();
  $doc=creative_project(['aspect'=>$aspect,'platform'=>$p['platform'],'caption'=>$p['caption'],'logo'=>false,'scenes'=>$scenes],$allowed);
  $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$id,$tenant,json_encode($doc,JSON_THROW_ON_ERROR)]);
  $db->prepare('INSERT INTO publication_video_projects(publication_id,job_id,tenant_id) VALUES(?,?,?)')->execute([$publication,$id,$tenant]);
  if($assets)audit($db,(int)(auth_context($db)['user']['id']??0),$tenant,'publication.video_import','publication:'.$publication,['video_project'=>$id,'asset_id'=>(int)$assets[0]['id'],'filename'=>$assets[0]['filename'],'sha256'=>hash_file('sha256',$from),'sources'=>$sources]);
 }
 $db->commit();return (int)$id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($path&&is_file($path))@unlink($path);foreach($scenePaths as $f)if(is_file($f))@unlink($f);throw $e;}
}

/** Called only from an authenticated, CSRF-checked proposal POST. */
function publication_direct_editor(PDO $db,int $tenant,int $publication):string {
 $q=$db->prepare("SELECT id FROM publications WHERE id=? AND tenant_id=? AND status='draft'");
 $q->execute([$publication,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Borrador no disponible.');
 $assets=asset_list($db,$tenant,$publication);
 if(count($assets)===1&&$assets[0]['mime']==='video/mp4'){
  try{return 'reel.php?id='.publication_video_open($db,$tenant,$publication);}
  catch(Throwable $e){error_log('Video editor import: '.get_class($e));$_SESSION['proposal_video_notice']=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo abrir el vídeo original. Puedes volver a intentarlo.';return 'journey.php?id='.$publication.'#edit-video';}
 }
 return 'design.php?id='.$publication;
}
