<?php
declare(strict_types=1);
require_once __DIR__.'/Campaigns.php';
require_once __DIR__.'/ImageEngine.php';
require_once __DIR__.'/ArtDirection.php';
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/CreativeSources.php';
/** Generation dimensions, not final export dimensions. */
function campaign_image_format(string $type):array {
 $type=strtolower(trim($type));
 return match($type){
  'story','stories','reel','reels','tiktok','short','shorts'=>['width'=>576,'height'=>1024,'direction'=>'Vertical 9:16 composition, keep focal subject away from top and bottom interface overlays.'],
  'carousel','carrusel'=>['width'=>768,'height'=>768,'direction'=>'Square composition, consistent editorial framing and space for typography.'],
  default=>['width'=>768,'height'=>960,'direction'=>'Portrait 4:5 editorial composition, clear focal point and space for typography.'],
 };
}
require_once __DIR__.'/MediaGeneration.php';
require_once __DIR__.'/CampaignReels.php';
/** A reference image is an intermediate asset, never a finished reel. */
function campaign_video_type(string $type):bool{return in_array(strtolower(trim($type)),['reel','reels','tiktok','short','shorts'],true);}
function campaign_media_pending(array $p):bool{
 if(!empty($p['media_manual_none'])||(!empty($p['video_id'])&&campaign_video_type($p['type'])))return false;
 if(!campaign_video_type($p['type'])&&!empty($p['image_id']))return false;
 if(in_array($p['image_status']??'', ['queued','submitting','running','uncertain','failed','cancelled'],true)&&empty($p['image_id']))return false;
 if(in_array($p['video_status']??'', ['queued','submitting','running','uncertain','failed','cancelled'],true))return false;
 // Historical "sin imagen" selections without automation metadata are intentional.
 if(array_key_exists('image_id',$p)&&!(int)$p['image_id']&&empty($p['creative_state'])&&empty($p['image_status']))return false;
 return true;
}
function campaign_video_route(array $config,bool $reference):?string{
 try{$routes=media_generation_routes($config);$key=creative_route_select($routes,'video',$reference,'quality','self_hosted');return substr($key,6);}catch(Throwable){return null;}
}
/** Compare and swap editorial document; an editor's concurrent change always wins. */
function campaign_media_write(PDO $db,int $tenant,int $job,int $piece,mixed $raw,array $doc):bool{
 $json=json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 if($raw===false){$q=$db->prepare('INSERT IGNORE INTO campaign_art_edits(tenant_id,job_id,piece,document) VALUES(?,?,?,?)');$q->execute([$tenant,$job,$piece,$json]);}
 else{$q=$db->prepare('UPDATE campaign_art_edits SET document=? WHERE tenant_id=? AND job_id=? AND piece=? AND CAST(document AS CHAR)=?');$q->execute([$json,$tenant,$job,$piece,$raw]);}
 return $q->rowCount()===1;
}
/** Lock the exact piece, check the unchanged document, enqueue and link in one transaction. */
function campaign_owned_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $job,int $piece,mixed $raw,array $doc,string $kind,string $route,string $prompt,?int $reference=null):bool{
 $db->beginTransaction();
 try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn()){$db->rollBack();return false;}
  $q=$db->prepare("SELECT id FROM jobs WHERE id=? AND tenant_id=? AND brand_id=? AND status IN ('queued','review','done','authorization') FOR UPDATE");$q->execute([$job,$tenant,$brand]);if(!$q->fetchColumn()){$db->rollBack();return false;}
  $q=$db->prepare('SELECT document FROM campaign_art_edits WHERE tenant_id=? AND job_id=? AND piece=? FOR UPDATE');$q->execute([$tenant,$job,$piece]);if($q->fetchColumn()!==$raw){$db->rollBack();return false;}
  $key=$kind==='video'?'video_media_job_id':'media_job_id';
  if(!empty($doc[$key])){$db->rollBack();return false;}
  $doc[$key]=media_generation_enqueue($db,$tenant,$brand,$kind,$prompt,$cfg,$route,$reference,true);
  $doc['creative_state']=$kind==='video'?'video_queued':'awaiting_generation';unset($doc['creative_error']);
  if(!campaign_media_write($db,$tenant,$job,$piece,$raw,$doc)){$db->rollBack();return false;}
  $db->commit();return true;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
/** A bounded pass. Existing jobs and failed/uncertain results are never blindly resubmitted. */
function campaign_images_tick(PDO $db,array $config,int $budget=4,?int $onlyTenant=null):void{
 if($budget<1||!$db->query("SELECT GET_LOCK('studio_campaign_media',0)")->fetchColumn())return;
 try{
 $cursor=0;
 do{
 $q=$db->prepare("SELECT j.id,j.tenant_id,j.brand_id,j.results,(SELECT MIN(u.id) FROM users u WHERE u.tenant_id=j.tenant_id AND u.active=1 AND u.role IN ('owner','admin','editor')) uid FROM jobs j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.status IN ('queued','review','done','authorization') AND j.stage>=1 AND j.id>?".($onlyTenant?' AND j.tenant_id=?':'')." ORDER BY j.id ASC LIMIT 50");
 $q->execute($onlyTenant?[$cursor,$onlyTenant]:[$cursor]);$rows=$q->fetchAll();
 foreach($rows as $j){
  $cursor=(int)$j['id'];if(!$j['uid'])continue;$tenant=(int)$j['tenant_id'];$job=(int)$j['id'];$brand=(int)$j['brand_id'];
  $sources=creative_sources($db,$tenant,$brand);$items=campaign_edit_items($db,$tenant,$job,json_decode($j['results'],true)?:[],false);
  $used=[];foreach($items as $item)foreach(['image_id','video_id'] as $key)if(!empty($item[$key]))$used[(int)$item[$key]]=true;
  foreach($items as $i=>$p){
   if(campaign_video_type($p['type'])){
    if(!empty($p['video_id'])||!empty($p['media_manual_none']))continue;
    if($budget<=0)return;
    $read=$db->prepare('SELECT document FROM campaign_art_edits WHERE tenant_id=? AND job_id=? AND piece=?');$read->execute([$tenant,$job,$i]);$raw=$read->fetchColumn();$doc=json_decode((string)$raw,true)?:[];
    if(campaign_reel_tick_piece($db,$config,$tenant,$brand,(int)$j['uid'],$job,$i,$p,$sources,$raw,$doc))$budget--;
    continue;
   }
   if(!campaign_media_pending($p))continue;
   $subject=trim((string)(($p['visuals']??'')?:($p['title']??'')));$type=strtolower(trim((string)($p['type']??'feed')));
   if($subject===''||in_array($type,['podcast','debate','article'],true))continue;
   $video=campaign_video_type($type);$image=(int)($p['image_id']??0);
   $auto=!empty($config['campaign_auto_images'])&&in_array('ai',$sources,true);
   $state=$p['creative_state']??'';
   // An opt-in change or a newly completed image must advance immediately.
   if(!empty($p['creative_attempt_at'])&&time()-(int)$p['creative_attempt_at']<3600&&!($auto&&in_array($state,['ai_disabled','stock_no_match'],true))&&!($video&&$image&&in_array($state,['awaiting_generation','storyboard_ready'],true)))continue;
   if($budget--<=0)return;
   $read=$db->prepare('SELECT document FROM campaign_art_edits WHERE tenant_id=? AND job_id=? AND piece=?');$read->execute([$tenant,$job,$i]);$raw=$read->fetchColumn();$doc=json_decode((string)$raw,true)?:[];
   $doc['creative_attempt_at']=time();unset($doc['creative_error']);
   $format=campaign_image_format($type);
   try{
    // Do not search stock for a requested brand identity.
    $reference=$auto?creative_brand_reference($db,$tenant,$brand,$p,$sources):null;
    $picked=null;
    if(!$image&&!$reference){try{$picked=creative_pick_resource($db,$config,$tenant,$brand,(int)$j['uid'],$p,$video?'video':'image',$format['width'],$format['height'],$sources,$used);}catch(Throwable $e){if(!$auto)throw $e;}}
    if($picked){
     $key=$video?'video_id':'image_id';$doc[$key]=(int)$picked['resource'];$doc['image_source']=$picked['source'];$doc['selected_source']=$picked;$doc['creative_state']='resource_ready';$used[(int)$picked['resource']]=true;
     campaign_media_write($db,$tenant,$job,$i,$raw,$doc);continue;
    }
    if($video&&!$image&&!$reference){
     $picked=creative_local_resource($db,$tenant,$brand,$p,'image',$sources,$used);
     if($picked){$image=(int)$picked['resource'];$doc['image_id']=$image;$doc['image_source']=$picked['source'];$doc['selected_source']=$picked;$doc['creative_state']='storyboard_ready';}
    }
    if(!$auto){$doc['creative_state']=in_array('ai',$sources,true)?'ai_disabled':'no_match';campaign_media_write($db,$tenant,$job,$i,$raw,$doc);continue;}
    if($video&&$image){
     $route=campaign_video_route($config,true);
     if(!$route){$doc['creative_state']='video_engine_blocked';$doc['creative_error']='No hay un motor propio de imagen a vídeo autorizado. La imagen es solo la referencia.';campaign_media_write($db,$tenant,$job,$i,$raw,$doc);continue;}
     $prompt=mb_strcut($subject.'. Natural coherent motion, preserve the subject identity and composition, vertical mobile framing, no invented text or logos.',0,3900,'UTF-8');
     campaign_owned_enqueue($db,$config,$tenant,$brand,$job,$i,$raw,$doc,'video',$route,$prompt,$image);continue;
    }
    $category=in_array($p['art_style']??'editorial',['collage','minimal','poster'],true)?'illustration':art_category($subject);
    $kit=brand_kit($db,$tenant,$brand);
    $prompt=art_direction_prompt($category,mb_substr($subject,0,400),['variant'=>$i,'orientation'=>'portrait','copy_space'=>true,'palette'=>implode(', ',array_slice($kit['colors']??[],0,5))]);
    $prompt=mb_substr($prompt.' '.$format['direction'].($reference?' Preserve the reference character identity, facial features, hair and illustration style. Create a distinct scene appropriate to this topic; keep lettering separate.':''),0,1900);
    $owned=null;if($reference){try{$owned=substr(creative_route_select(media_generation_routes($config),'image',true,'quality','self_hosted'),6);}catch(RuntimeException){}}else $owned=media_owned_image_route($config,$format['width'],$format['height']);
    if($owned){campaign_owned_enqueue($db,$config,$tenant,$brand,$job,$i,$raw,$doc,'image',$owned,$prompt,$reference);continue;}
    // Existing legacy image queue has deterministic idempotency. A deliberate retry changes the revision.
    $link=$db->prepare('SELECT image_job_id FROM campaign_image_links WHERE tenant_id=? AND job_id=? AND piece=?');$link->execute([$tenant,$job,$i]);if($link->fetchColumn())continue;
    $id=image_job_enqueue($db,$config,$tenant,$brand,(int)$j['uid'],['operation'=>$reference?'reference':'generate','references'=>$reference?[$reference]:[],'prompt'=>$prompt,'width'=>$format['width'],'height'=>$format['height'],'idem'=>'campaign:'.$job.':'.$i.(!empty($doc['media_retry'])?':'.(int)$doc['media_retry']:'')]);
    $db->beginTransaction();
    try{
     $lock=$db->prepare('SELECT id FROM jobs WHERE id=? AND tenant_id=? FOR UPDATE');$lock->execute([$job,$tenant]);if(!$lock->fetchColumn()){$db->rollBack();continue;}$read->execute([$tenant,$job,$i]);if($read->fetchColumn()!==$raw){$db->rollBack();continue;}
     $doc['creative_state']='awaiting_generation';
     if(!campaign_media_write($db,$tenant,$job,$i,$raw,$doc)){$db->rollBack();continue;}
     $db->prepare('INSERT IGNORE INTO campaign_image_links(tenant_id,job_id,piece,image_job_id) VALUES(?,?,?,?)')->execute([$tenant,$job,$i,$id]);$db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
   }catch(Throwable $e){
    $doc['creative_state']=$video&&$image?'video_engine_blocked':(!empty($reference)?'reference_engine_blocked':'engine_blocked');
    // Do not persist provider responses or secrets; only known local validation messages.
    $doc['creative_error']=$e instanceof InvalidArgumentException||($e instanceof RuntimeException&&!($e instanceof PDOException))?mb_substr(preg_replace('~https?://[^\s]+~u','[URL privada]',$e->getMessage()),0,350):'No se pudo completar la preparación del recurso. Revisa el worker.';
    campaign_media_write($db,$tenant,$job,$i,$raw,$doc);error_log('Campaign media '.$job.'/'.$i.': '.get_class($e));
   }
  }
 }
 }while(count($rows)===50&&$budget>0);
 }finally{$db->query("SELECT RELEASE_LOCK('studio_campaign_media')");}
}
