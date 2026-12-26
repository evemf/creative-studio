<?php
declare(strict_types=1);
require_once __DIR__.'/MediaGeneration.php';
require_once __DIR__.'/NeuralQuality.php';
require_once __DIR__.'/CinematicDirection.php';
require_once __DIR__.'/CreativeProject.php';
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/CommercialStoryboard.php';
require_once __DIR__.'/WorkspaceScope.php';
require_once __DIR__.'/BrandAccess.php';
const DIRECTOR_BUILDERS=['wan_t2v','wan_i2v','wan22_t2v','wan22_i2v','wan22_a14b_t2v','wan22_a14b_i2v'];
function director_text(mixed $v,int $min,int $max):string {
 if(!is_string($v)||!preg_match('//u',$v)||mb_strlen(trim($v))<$min||mb_strlen(trim($v))>$max)throw new InvalidArgumentException('Revisa la longitud del texto.');
 return trim($v);
}
function director_plan(array $input):array {
 $aspect=$input['aspect']??'9:16';$profile=$input['profile']??'quality';
 if(!in_array($aspect,REEL_ASPECTS,true)||!in_array($profile,['economy','balanced','quality'],true))throw new InvalidArgumentException('Formato o calidad inválidos.');
 $commercial=$input['commercial']??'none';if(!in_array($commercial,['none','product','service','lifestyle'],true))throw new InvalidArgumentException('Tipo de proyecto no válido.');
 $platform=$input['platform']??'instagram';if(!in_array($platform,['instagram','facebook','tiktok','linkedin'],true))throw new InvalidArgumentException('Red no válida.');
 $message=director_text($input['message']??'',0,160);$caption=director_text($input['caption']??'',0,$platform==='linkedin'?3000:2200);$script=director_text($input['script']??'',0,2200);
 $shots=$input['shots']??null;if(!is_array($shots)||count($shots)<1||count($shots)>8)throw new InvalidArgumentException('Añade entre 1 y 8 planos.');
 $out=[];
 foreach($shots as $s){
  if(!is_array($s))throw new InvalidArgumentException('Plano no válido.');
  $camera=$s['camera']??'locked';$framing=$s['framing']??'auto';
  if(!is_string($camera)||!is_string($framing)||!isset(cinematic_camera_options()[$camera],cinematic_framing_options()[$framing]))throw new InvalidArgumentException('Dirección de cámara inválida.');
  $ref=filter_var($s['reference']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
  if($ref===false)throw new InvalidArgumentException('Referencia inválida.');
  $out[]=['action'=>director_text($s['action']??null,3,650),'camera'=>$camera,'framing'=>$framing,'reference'=>$ref,'job'=>0]+cinematic_look($s);
 }
 return ['title'=>director_text($input['title']??null,1,160),'brief'=>director_text($input['brief']??null,3,300),'aspect'=>$aspect,'profile'=>$profile,'commercial'=>$commercial,'platform'=>$platform,'message'=>$message,'caption'=>$caption,'script'=>$script,'shots'=>$out];
}
function director_prompt(array $doc,array $shot):string {
 return cinematic_motion_prompt((($doc['commercial']??'none')!=='none'?'Commercial film. Preserve product identity; never invent labels, claims or features. ':'').$doc['brief'].". Shot: ".$shot['action'],$shot['camera'],$shot['framing']).cinematic_look_prompt($shot).' Preserve the established subject, wardrobe, environment and color palette across shots; prioritize the visible action. Compose specifically for '.$doc['aspect'].' delivery, with the principal action inside the central safe area. Complete one continuous action with a clear beginning, development and settled ending.'.(!empty($shot['continuity_from_job'])?' Continue from the supplied final frame, preserve identity and spatial relationships before progressing to the next action.':'');
}
/** Score actual native geometry before submitting a shot. */
function director_route_score(array $info,array $route,string $aspect,string $profile):float {
 [$aw,$ah]=array_map('intval',explode(':',$aspect));
 $w=(int)($route['width']??0);$h=(int)($route['height']??0);
 $q=max(0,min(100,(int)($info['quality']??50)));$s=max(0,min(100,(int)($info['speed']??50)));
 $base=match($profile){'quality'=>3*$q+$s,'economy'=>$q+2*$s,default=>2*$q+$s};
 $crop=$w>0&&$h>0?abs(log(($w/$h)/($aw/$ah))):0.7;
 $detail=$w>0&&$h>0?max(0,log(921600/($w*$h))):1.;
 return $base-240*$crop-($profile==='quality'?35:10)*$detail;
}
function director_routes(array $cfg,array $doc,array $shot,array $excluded=[],array $evidence=[]):array {
 $routes=[];
 foreach(media_generation_routes($cfg) as $key=>$info){
  if($info['kind']!=='video'||$info['reference']!==($shot['reference']>0))continue;
  $id=substr($key,6);if(in_array($id,$excluded,true))continue;
  try{$r=media_generation_config($cfg,'video',$id);compute_require_zero_charge($r);}catch(Throwable){continue;}
  if(!in_array($r['workflow_builder']??'',DIRECTOR_BUILDERS,true))continue;
  $routes[$key]=director_route_score($info,$r,$doc['aspect'],$doc['profile'])+director_route_evidence_adjustment($evidence[$id]??[]);
 }
 ksort($routes);arsort($routes,SORT_NUMERIC);return array_map(static fn($key)=>substr($key,6),array_keys($routes));
}
function director_route(array $cfg,array $doc,array $shot,array $excluded=[],array $evidence=[]):string {
 return director_routes($cfg,$doc,$shot,$excluded,$evidence)[0]??throw new RuntimeException('No hay motor de vídeo disponible para este plano.');
}
function director_failed_routes(array $previous,?array $old):array {
 $routes=array_values(array_filter($previous,static fn($r)=>is_string($r)&&preg_match('/^[a-z0-9_-]{1,48}$/D',$r)));
 if(($old['status']??null)==='failed'&&is_string($old['engine']??null))$routes[]=$old['engine'];
 return array_values(array_unique($routes));
}
function director_reference(PDO $db,int $tenant,int $brand,int $id):void {
 if(!$id)return;
 $q=$db->prepare("SELECT * FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
 $q->execute([$id,$tenant,$brand]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r)throw new InvalidArgumentException('Imagen de referencia no disponible para esta marca.');
 studio_license_assert_sources([studio_license_resource($r)]);
 reference_media_path($db,$tenant,$brand,$id);
}
function director_create(PDO $db,int $tenant,int $brand,int $actor,string $nonce,array $input,bool $consent):int {
 if(!$consent||!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new InvalidArgumentException('Confirma los derechos sobre las referencias.');
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no autorizada.');
 $doc=director_plan($input);
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
  $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? AND '.workspace_public_brand_sql());$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  $q=$db->prepare('SELECT id FROM video_director_projects WHERE tenant_id=? AND user_id=? AND nonce=?');$q->execute([$tenant,$actor,$nonce]);if($id=$q->fetchColumn()){$db->commit();return (int)$id;}
  foreach($doc['shots'] as $s)director_reference($db,$tenant,$brand,$s['reference']);
  $db->prepare('INSERT INTO video_director_projects(tenant_id,brand_id,user_id,nonce,document) VALUES(?,?,?,?,?)')->execute([$tenant,$brand,$actor,$nonce,json_encode($doc,JSON_THROW_ON_ERROR)]);
  $id=(int)$db->lastInsertId();audit($db,$actor,$tenant,'video_director.create','director:'.$id);$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function director_get(PDO $db,int $tenant,int $actor,int $id,bool $lock=false):array {
 $q=$db->prepare('SELECT p.* FROM video_director_projects p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.user_id=? AND '.workspace_public_brand_sql('b').($lock?' FOR UPDATE':''));
 $q->execute([$id,$tenant,$actor]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new InvalidArgumentException('Proyecto no disponible.');
 $r['doc']=json_decode($r['document'],true,32,JSON_THROW_ON_ERROR);return $r;
}
function director_status(PDO $db,int $tenant,int $brand,array $shot):?array {
 $r=$shot['job']?media_owned_job($db,$tenant,$brand,$shot['job'],'video'):null;
 if($r&&$r['status']==='completed'&&$r['resource']){$q=$db->prepare('SELECT provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?');$q->execute([$tenant,$brand,$r['resource']]);$meta=json_decode((string)$q->fetchColumn(),true);$r['technical_quality']=is_array($meta['neural_quality']??null)?$meta['neural_quality']:null;$r['delivery_review']=neural_delivery_review($r['technical_quality']??[]);}
 return $r;
}
function director_generate(PDO $db,array $cfg,int $tenant,int $actor,int $id,int $index,int $expected,array $input,bool $consent,bool $automatic=false):void {
 if(!$consent)throw new InvalidArgumentException('Confirma los derechos y el envío al motor propio.');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
  $p=director_get($db,$tenant,$actor,$id,true);$doc=$p['doc'];$brand=(int)$p['brand_id'];
  if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no autorizada.');
  if(!isset($doc['shots'][$index])||$doc['shots'][$index]['job']!==$expected)throw new InvalidArgumentException('El plano ha cambiado. Recarga la página.');
  if($p['editor_job_id'])throw new InvalidArgumentException('El montaje ya está creado; edita el vídeo en el editor.');
  if($automatic&&($p['continuity_state']!=='active'||!director_actor_allowed($db,$tenant,$brand,$actor)))throw new InvalidArgumentException('Continuidad detenida o autorización revocada.');
  $old=director_status($db,$tenant,$brand,$doc['shots'][$index]);
  if($expected&&(!$old||!in_array($old['status'],['completed','failed'],true)))throw new InvalidArgumentException('El encargo sigue activo o necesita revisión; no se duplicará.');
  $candidate=director_plan(['title'=>$doc['title'],'brief'=>$doc['brief'],'aspect'=>$doc['aspect'],'profile'=>$doc['profile'],'shots'=>[$input]])['shots'][0];
  director_reference($db,$tenant,$brand,$candidate['reference']);
  $previous=$doc['shots'][$index];
  $same=director_prompt($doc,$previous)===director_prompt($doc,$candidate)&&$previous['reference']===$candidate['reference'];
  $excluded=$same&&($old['status']??'')==='failed'?director_failed_routes($previous['failed_routes']??[],$old):[];
  // Preserve all confirmed failed routes for this exact shot. Never retry an uncertain submission.
  $restart=($input['restart_routes']??null)==='yes';
  if($restart){
   if(($old['status']??'')!=='failed'||!$same||!$excluded||director_routes($cfg,$doc,$candidate,$excluded))throw new InvalidArgumentException('Solo puedes reiniciar las alternativas agotadas tras un fallo confirmado.');
   $excluded=[];
  }
  $route=director_route($cfg,$doc,$candidate,$excluded,director_route_evidence($db,$tenant));
  $candidate['failed_routes']=$excluded;
  $candidate['job']=media_generation_enqueue($db,$tenant,$brand,'video',director_prompt($doc,$candidate),$cfg,$route,$candidate['reference']?:null,true);
  $doc['shots'][$index]=$candidate;
  $db->prepare('UPDATE video_director_projects SET document=? WHERE id=? AND tenant_id=?')->execute([json_encode($doc,JSON_THROW_ON_ERROR),$id,$tenant]);
  audit($db,$actor,$tenant,'video_director.generate','director:'.$id,['shot'=>$index+1,'job'=>$candidate['job'],'route'=>$route]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function director_editor(PDO $db,array $cfg,int $tenant,int $actor,int $id,int $narration=0,int $music=0):int {
 $db->beginTransaction();try{
  $p=director_get($db,$tenant,$actor,$id,true);$doc=$p['doc'];$brand=(int)$p['brand_id'];
  if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no autorizada.');
  if($p['editor_job_id']){$db->commit();return (int)$p['editor_job_id'];}
  $scenes=[];$allowed=[];
  $q=$db->prepare("SELECT * FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime='video/mp4'");
  foreach($doc['shots'] as $shot){
   $r=director_status($db,$tenant,$brand,$shot);
   if(!$r||$r['status']!=='completed'||!$r['resource'])throw new InvalidArgumentException('Genera y revisa todos los planos antes de montar.');
   if(($r['delivery_review']['status']??'unknown')==='rejected')throw new InvalidArgumentException('Hay un plano con defectos técnicos confirmados. Regenera ese plano antes de montar.');
   $resource=$r['resource'];$q->execute([$resource,$tenant,$brand]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new InvalidArgumentException('Vídeo no disponible.');studio_license_assert_sources([studio_license_resource($row)]);$file=$row['filename'];
   if(!is_string($file)||!preg_match('/^[a-f0-9]{48}$/D',$file))throw new InvalidArgumentException('Vídeo no disponible.');
   $info=media_streams($cfg['ffprobe_binary']??'/usr/bin/ffprobe',asset_root().'/'.$file);
   if(!$info['video']||!is_finite($info['duration'])||$info['duration']<0.5)throw new InvalidArgumentException('Vídeo no válido.');
   $duration=min(30,floor($info['duration']*2)/2);
   $allowed[]=$resource;$scenes[]=['asset'=>$resource,'duration'=>$duration,'motion'=>'none','transition'=>'cut','text'=>'','textStyle'=>'none','visual'=>$shot['action'],'fit'=>'contain'];
  }
  $message=(string)($doc['message']??'');if($message!==''&&($doc['commercial']??'none')!=='none'){$last=count($scenes)-1;$scenes[$last]['text']=$message;$scenes[$last]['textStyle']='title';$scenes[$last]['textPos']='bottom';$scenes[$last]['textAnimation']='fade';}
  $audioIds=[];$audio=[];
  foreach(['narration'=>$narration,'music'=>$music] as $track=>$resource){if(!$resource)continue;$q=$db->prepare("SELECT * FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime LIKE 'audio/%'");$q->execute([$tenant,$brand,$resource]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new InvalidArgumentException('Pista de audio no disponible para esta marca.');studio_license_assert_sources([studio_license_resource($row)]);$audioIds[]=$resource;$audio[$track]=['source'=>'resource','id'=>$resource];}
  $edit=creative_project(['aspect'=>$doc['aspect'],'platform'=>$doc['platform']??'instagram','caption'=>$doc['caption']??'','script'=>$doc['script']??'','scenes'=>$scenes,'musicVolume'=>0.18,'narrationVolume'=>1]+$audio,$allowed,[],$audioIds);
  $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,'{}','manual',9)")->execute([$tenant,$brand,$doc['title']]);
  $new=(int)$db->lastInsertId();
  $db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$new,$tenant,json_encode($edit,JSON_THROW_ON_ERROR)]);
  $db->prepare('UPDATE video_director_projects SET editor_job_id=? WHERE id=? AND tenant_id=?')->execute([$new,$id,$tenant]);
  audit($db,$actor,$tenant,'video_director.editor','director:'.$id,['job'=>$new]);$db->commit();return $new;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** Queue all untouched shots atomically. Existing jobs are never replaced. */
function director_generate_pending(PDO $db,array $cfg,int $tenant,int $actor,int $id,bool $consent):int {
 if(!$consent)throw new InvalidArgumentException('Confirma los derechos y el uso de los motores propios.');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
  $p=director_get($db,$tenant,$actor,$id,true);$brand=(int)$p['brand_id'];$doc=$p['doc'];
  if(!brand_access_allows($brand,'editor')||$p['editor_job_id'])throw new InvalidArgumentException('Proyecto no editable.');
  if($p['continuity_state']==='active')throw new InvalidArgumentException('Pausa la continuidad antes de generar tomas independientes.');
  $plan=[];$evidence=director_route_evidence($db,$tenant);
  foreach($doc['shots'] as $i=>$shot){if(!empty($shot['job']))continue;director_reference($db,$tenant,$brand,$shot['reference']);$plan[$i]=director_route($cfg,$doc,$shot,[],$evidence);}
  if(!$plan)throw new InvalidArgumentException('No hay planos nuevos pendientes.');
  foreach($plan as $i=>$route){$shot=$doc['shots'][$i];$doc['shots'][$i]['job']=media_generation_enqueue($db,$tenant,$brand,'video',director_prompt($doc,$shot),$cfg,$route,$shot['reference']?:null,true);}
  $db->prepare('UPDATE video_director_projects SET document=? WHERE id=? AND tenant_id=?')->execute([json_encode($doc,JSON_THROW_ON_ERROR),$id,$tenant]);
  audit($db,$actor,$tenant,'video_director.batch','director:'.$id,['shots'=>count($plan)]);$db->commit();return count($plan);
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** Bounded operational evidence, never a proxy for artistic merit. */
function director_route_evidence_adjustment(array $row):float {
 $ok=max(0,(int)($row['completed']??0));$bad=max(0,(int)($row['failed']??0));$n=$ok+$bad;
 if($n<3)return 0.;
 return 45.*($ok-$bad)/($n+6);
}
function director_route_evidence(PDO $db,int $tenant):array {
 $q=$db->prepare("SELECT engine_route,SUM(status='completed') completed,SUM(status='failed') failed FROM (SELECT engine_route,status FROM media_generation WHERE tenant_id=? AND kind='video' AND status IN ('completed','failed') AND updated_at>=UTC_TIMESTAMP()-INTERVAL 14 DAY ORDER BY id DESC LIMIT 200) recent GROUP BY engine_route");
 $q->execute([$tenant]);return array_column($q->fetchAll(PDO::FETCH_ASSOC),null,'engine_route');
}
/** Recover only confirmed failed shots, using untouched authorized alternatives. */
function director_recover_failed(PDO $db,array $cfg,int $tenant,int $actor,int $id,bool $consent):int {
 if(!$consent)throw new InvalidArgumentException('Confirma el reintento de las tomas fallidas.');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
  $p=director_get($db,$tenant,$actor,$id,true);$brand=(int)$p['brand_id'];$doc=$p['doc'];
  if(!brand_access_allows($brand,'editor')||$p['editor_job_id'])throw new InvalidArgumentException('Proyecto no editable.');
  $evidence=director_route_evidence($db,$tenant);$count=0;
  foreach($doc['shots'] as $i=>$shot){
   $old=director_status($db,$tenant,$brand,$shot);if(($old['status']??null)!=='failed')continue;
   $excluded=director_failed_routes($shot['failed_routes']??[],$old);
   $routes=director_routes($cfg,$doc,$shot,$excluded,$evidence);if(!$routes)continue;
   director_reference($db,$tenant,$brand,$shot['reference']);
   $doc['shots'][$i]['failed_routes']=$excluded;
   $doc['shots'][$i]['job']=media_generation_enqueue($db,$tenant,$brand,'video',director_prompt($doc,$shot),$cfg,$routes[0],$shot['reference']?:null,true);
   $count++;
  }
  if(!$count)throw new InvalidArgumentException('No hay tomas fallidas con alternativas autorizadas disponibles.');
  $db->prepare('UPDATE video_director_projects SET document=? WHERE id=? AND tenant_id=?')->execute([json_encode($doc,JSON_THROW_ON_ERROR),$id,$tenant]);
  audit($db,$actor,$tenant,'video_director.recover','director:'.$id,['shots'=>$count]);$db->commit();return $count;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** Generate the next shot from a real end frame of the preceding completed shot. */
function director_continue(PDO $db,array $cfg,int $tenant,int $actor,int $id,int $index,bool $consent,bool $automatic=false):int {
 if(!$consent||$index<1)throw new InvalidArgumentException('Confirma los derechos y selecciona una toma posterior.');
 $path=null;$db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
  $p=director_get($db,$tenant,$actor,$id,true);$brand=(int)$p['brand_id'];$doc=$p['doc'];
  if(!brand_access_allows($brand,'editor')||$p['editor_job_id']||!isset($doc['shots'][$index])||!empty($doc['shots'][$index]['job']))throw new InvalidArgumentException('Selecciona un plano nuevo de un proyecto editable.');
  if($automatic){if($p['continuity_state']!=='active'||!director_actor_allowed($db,$tenant,$brand,$actor))throw new InvalidArgumentException('Continuidad detenida o autorización revocada.');}
  $prev=director_status($db,$tenant,$brand,$doc['shots'][$index-1]);if(($prev['status']??null)!=='completed'||empty($prev['resource']))throw new InvalidArgumentException('La toma anterior debe estar completada.');
  $q=$db->prepare("SELECT * FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime='video/mp4'");$q->execute([$tenant,$brand,$prev['resource']]);$row=$q->fetch(PDO::FETCH_ASSOC);
  if(!$row||!preg_match('/^[a-f0-9]{48}$/D',$row['filename']))throw new InvalidArgumentException('Vídeo de referencia no disponible.');
  studio_license_assert_sources([studio_license_resource($row)]);$source=asset_root().'/'.$row['filename'];$info=media_streams($cfg['ffprobe_binary']??'/usr/bin/ffprobe',$source);
  if(!$info['video']||!is_finite($info['duration'])||$info['duration']<.5||$info['duration']>180)throw new InvalidArgumentException('Referencia inválida.');
  $shot=$doc['shots'][$index];$shot['reference']=1;$route=director_route($cfg,$doc,$shot,[],director_route_evidence($db,$tenant));
  $name=bin2hex(random_bytes(24));$path=asset_root().'/'.$name;asset_require_space(10000000);
  media_ffmpeg($cfg['ffmpeg_binary']??'/usr/bin/ffmpeg',['-protocol_whitelist','file,pipe','-ss',sprintf('%.3f',max(0,$info['duration']-.15)),'-i',$source,'-map','0:v:0','-frames:v','1','-vf','scale=1280:1280:force_original_aspect_ratio=decrease:force_divisible_by=2','-threads','1','-c:v','png','-f','image2',$path],30);
  if(asset_type($path)!=='image/png'||!chmod($path,0600))throw new RuntimeException('No se pudo extraer el fotograma.');
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,'Continuidad plano '.$index.' · proyecto '.$id.'.png','image/png',filesize($path),json_encode(['origin'=>'director_continuity','source_resource_id'=>(int)$prev['resource'],'source_job_id'=>(int)$prev['id'],'rights_review_required'=>true],JSON_THROW_ON_ERROR)]);
  $shot['reference']=(int)$db->lastInsertId();$shot['continuity_from_job']=(int)$prev['id'];$shot['job']=media_generation_enqueue($db,$tenant,$brand,'video',director_prompt($doc,$shot),$cfg,$route,$shot['reference'],true);
  $doc['shots'][$index]=$shot;$db->prepare('UPDATE video_director_projects SET document=? WHERE id=? AND tenant_id=?')->execute([json_encode($doc,JSON_THROW_ON_ERROR),$id,$tenant]);
  audit($db,$actor,$tenant,'video_director.continue','director:'.$id,['shot'=>$index+1,'job'=>$shot['job'],'source_job'=>$prev['id']]);$db->commit();return $shot['job'];
 }catch(Throwable $e){if($db->inTransaction()){$db->rollBack();if($path!==null)@unlink($path);}throw $e;}
}

/** Re-evaluate the creator's current permissions in a background process, not its CLI globals. */
function director_actor_allowed(PDO $db,int $tenant,int $brand,int $actor):bool {
 $q=$db->prepare('SELECT tenant_id,role,platform_admin FROM users WHERE id=? AND active=1');$q->execute([$actor]);$u=$q->fetch(PDO::FETCH_ASSOC);
 if(!$u)return false;if(!empty($u['platform_admin']))return true;
 if((int)$u['tenant_id']!==$tenant||(ROLES[$u['role']]??0)<ROLES['editor'])return false;
 $grants=brand_access_grants($db,$actor,$tenant);return $grants===null||(ROLES[$grants[$brand]??'']??0)>=ROLES['editor'];
}
function director_continuity_set(PDO $db,int $tenant,int $actor,int $id,bool $enable):void {
 $db->beginTransaction();try{
  $p=director_get($db,$tenant,$actor,$id,true);
  if(!brand_access_allows((int)$p['brand_id'],'editor')||$p['editor_job_id']||!director_actor_allowed($db,$tenant,(int)$p['brand_id'],$actor))throw new InvalidArgumentException('Proyecto no editable.');
  $db->prepare('UPDATE video_director_projects SET continuity_state=?,continuity_error=NULL,continuity_next_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=?')->execute([$enable?'active':'paused',$id,$tenant]);
  audit($db,$actor,$tenant,'video_director.continuity','director:'.$id,['enabled'=>$enable]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
/** Determine one next action; never restart an uncertain or failed job automatically. */
function director_continuity_next(array $states):array {
 foreach($states as $i=>$state){
  if($state==='completed')continue;
  if($state==='new')return ['state'=>'ready','index'=>$i];
  if(in_array($state,['failed','uncertain','missing'],true))return ['state'=>'blocked','index'=>$i];
  return ['state'=>'waiting','index'=>$i];
 }
 return ['state'=>'completed','index'=>null];
}
function director_continuity_tick(PDO $db,array $cfg):void {
 if(!$db->query("SELECT GET_LOCK('studio_director_continuity',0)")->fetchColumn())return;
 try{
  $p=$db->query("SELECT p.* FROM video_director_projects p JOIN tenants t ON t.id=p.tenant_id AND t.active=1 WHERE p.continuity_state='active' AND p.editor_job_id IS NULL AND (p.continuity_next_at IS NULL OR p.continuity_next_at<=UTC_TIMESTAMP()) ORDER BY p.continuity_next_at,p.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
  if(!$p)return;
  $id=(int)$p['id'];$tenant=(int)$p['tenant_id'];$actor=(int)$p['user_id'];$brand=(int)$p['brand_id'];
  // Fair polling across projects, including while a previous job is running.
  $db->prepare("UPDATE video_director_projects SET continuity_next_at=UTC_TIMESTAMP()+INTERVAL 30 SECOND WHERE id=? AND tenant_id=? AND continuity_state='active'")->execute([$id,$tenant]);
  try{
   if(!director_actor_allowed($db,$tenant,$brand,$actor))throw new InvalidArgumentException('Autorización revocada.');
   $doc=json_decode($p['document'],true,32,JSON_THROW_ON_ERROR);$states=[];
   foreach($doc['shots'] as $shot){$status=director_status($db,$tenant,$brand,$shot);$states[]=empty($shot['job'])?'new':($status['status']??'missing');}
   $next=director_continuity_next($states);
   if($next['state']==='waiting')return;
   if($next['state']==='blocked')throw new InvalidArgumentException('Revisa la toma '.($next['index']+1).' antes de reanudar.');
   if($next['state']==='completed'){$db->prepare("UPDATE video_director_projects SET continuity_state='completed',continuity_error=NULL WHERE id=? AND tenant_id=? AND continuity_state='active'")->execute([$id,$tenant]);return;}
   $i=$next['index'];if($i===0)director_generate($db,$cfg,$tenant,$actor,$id,0,0,$doc['shots'][0],true,true);
   else director_continue($db,$cfg,$tenant,$actor,$id,$i,true,true);
  }catch(Throwable $e){
   // Exhausted quota, missing route, invalid reference or a failed shot needs explicit review.
   $db->prepare("UPDATE video_director_projects SET continuity_state='blocked',continuity_error=? WHERE id=? AND tenant_id=? AND continuity_state='active'")->execute([$e instanceof InvalidArgumentException?mb_substr($e->getMessage(),0,300):'No se pudo continuar. Revisa disponibilidad, cuota y referencias antes de reanudar.',$id,$tenant]);
   error_log('Director continuity: '.get_class($e));
  }
 }finally{$db->query("SELECT RELEASE_LOCK('studio_director_continuity')");}
}
