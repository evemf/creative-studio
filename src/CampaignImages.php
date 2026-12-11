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
/** Explicit global opt-in; existing image engine quotas and route restrictions apply. */
function campaign_images_tick(PDO $db,array $config):void {
 // External stock is opt-in per brand or via existing campaign auto setting.
 if(!$db->query("SELECT GET_LOCK('studio_campaign_media',0)")->fetchColumn())return;
 try {
 $cursor=0;
 $budget=4;
 do {
 $q=$db->prepare("SELECT j.id,j.tenant_id,j.brand_id,j.results,(SELECT MIN(u.id) FROM users u WHERE u.tenant_id=j.tenant_id AND u.active=1) AS uid FROM jobs j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.status IN ('queued','review','done','authorization') AND j.stage>=1 AND j.id>? ORDER BY j.id ASC LIMIT 50");
 $q->execute([$cursor]);
 $rows=$q->fetchAll();
 foreach($rows as $j){$cursor=(int)$j['id'];if(!$j['uid'])continue;$tenant=(int)$j['tenant_id'];$job=(int)$j['id'];$brand=(int)$j['brand_id'];
 $profile=brand_profile($db,$tenant,$brand);$sources=creative_sources($db,$tenant,$brand);/* Defaults permit free stock and local media; AI remains subject to existing generation opt-in. */
 $items=campaign_edit_items($db,$tenant,$job,json_decode($j['results'],true)?:[],false);$used=[];foreach($items as $item)foreach(['image_id','video_id'] as $key)if(!empty($item[$key]))$used[(int)$item[$key]]=true;
 foreach($items as $i=>$p){if(array_key_exists('image_id',$p)||isset($p['image_status'])||!empty($p['video_id']))continue;
 if(!empty($p['creative_attempt_at'])&&time()-(int)$p['creative_attempt_at']<3600&&!( !empty($config['campaign_auto_images'])&&in_array($p['creative_state']??'',['stock_no_match','ai_disabled'],true)))continue;
 $s=$db->prepare('SELECT image_job_id FROM campaign_image_links WHERE tenant_id=? AND job_id=? AND piece=?');$s->execute([$tenant,$job,$i]);if($s->fetchColumn())continue;
 if($budget<=0)return;
 $subject=trim((string)(($p['visuals']??'')?:($p['title']??'')));
 if($subject==='')continue;
 $type=strtolower(trim((string)($p['type']??'feed')));
 if(in_array($type,['podcast','debate','article'],true))continue;
 $format=campaign_image_format($type);
 $mediaKind=in_array($type,['reel','reels','tiktok','short','shorts'],true)?'video':'image';
 $budget--;
 $q=$db->prepare('SELECT document FROM campaign_art_edits WHERE tenant_id=? AND job_id=? AND piece=?');$q->execute([$tenant,$job,$i]);$raw=$q->fetchColumn();$old=json_decode((string)$raw,true)?:[];
 $reference=(!empty($config['campaign_auto_images'])&&in_array('ai',$sources,true))?creative_brand_reference($db,$tenant,$brand,$p,$sources):null;
 try{$picked=$reference?null:creative_pick_resource($db,$config,$tenant,$brand,(int)$j['uid'],$p,$mediaKind,$format['width'],$format['height'],$sources,$used);}catch(Throwable $e){$picked=null;error_log('Campaign resource selection: '.get_class($e));}
 // If a real clip is unavailable, an existing relevant photograph can be a storyboard starting point, never a finished video.
 if(!$picked&&!$reference&&$mediaKind==='video'){$picked=creative_local_resource($db,$tenant,$brand,$p,'image',$sources,$used);if($picked)$picked['preview_only']=true;}
 // Preserve edits made during remote selection; do not overwrite a manual decision.
 $q->execute([$tenant,$job,$i]);if($q->fetchColumn()!==$raw)continue;
 $doc=$old;$doc['creative_attempt_at']=time();
 $doc['creative_state']=$picked?(!empty($picked['preview_only'])?'storyboard_ready':'resource_ready'):(!in_array('ai',$sources,true)?'no_match':(empty($config['campaign_auto_images'])?(!empty($config['_campaign_stock_pass'])?'stock_no_match':'ai_disabled'):'awaiting_generation'));
 if($picked){$key=$mediaKind==='video'&&empty($picked['preview_only'])?'video_id':'image_id';$doc[$key]=$picked['resource'];$doc['image_source']=$picked['source'];$doc['selected_source']=$picked;$used[$picked['resource']]=true;}
 if($raw===false){$stmt=$db->prepare('INSERT IGNORE INTO campaign_art_edits(tenant_id,job_id,piece,document) VALUES(?,?,?,?)');$stmt->execute([$tenant,$job,$i,json_encode($doc,JSON_THROW_ON_ERROR)]);}
 else{$stmt=$db->prepare('UPDATE campaign_art_edits SET document=? WHERE tenant_id=? AND job_id=? AND piece=? AND CAST(document AS CHAR)=?');$stmt->execute([json_encode($doc,JSON_THROW_ON_ERROR),$tenant,$job,$i,$raw]);}
 if(!$stmt->rowCount()||$picked)continue;
 if(!in_array('ai',$sources,true)||empty($config['campaign_auto_images']))continue;
 $brandQuery=$db->prepare('SELECT name FROM brands WHERE id=? AND tenant_id=?');
 $brandQuery->execute([$brand,$tenant]);if(!$brandQuery->fetchColumn())continue;
 $kit=brand_kit($db,$tenant,$brand);
 $category=in_array($p['art_style']??'editorial',['collage','minimal','poster'],true)?'illustration':art_category($subject);
 $prompt=art_direction_prompt($category,mb_substr($subject,0,400),['variant'=>$i,'orientation'=>'portrait','copy_space'=>true,'palette'=>implode(', ',array_slice($kit['colors']??[],0,5))]);
 $prompt=mb_substr($prompt.' '.$format['direction'].($reference?' Preserve the reference character identity, facial features, hair and illustration style. Create a distinct scene appropriate to this topic; keep lettering separate.':''),0,1900);
 try{$id=image_job_enqueue($db,$config,$tenant,$brand,(int)$j['uid'],['operation'=>$reference?'reference':'generate','references'=>$reference?[$reference]:[],'prompt'=>$prompt,'width'=>$format['width'],'height'=>$format['height'],'idem'=>'campaign:'.$job.':'.$i]);$db->prepare('INSERT IGNORE INTO campaign_image_links(tenant_id,job_id,piece,image_job_id) VALUES(?,?,?,?)')->execute([$tenant,$job,$i,$id]);}catch(Throwable $e){error_log('Campaign image unavailable: '.$e->getMessage());$q->execute([$tenant,$job,$i]);$latest=$q->fetchColumn();if(json_decode((string)$latest,true)!=$doc)continue;$doc['creative_state']=$reference?'reference_engine_blocked':'engine_blocked';$db->prepare('UPDATE campaign_art_edits SET document=? WHERE tenant_id=? AND job_id=? AND piece=? AND CAST(document AS CHAR)=?')->execute([json_encode($doc,JSON_THROW_ON_ERROR),$tenant,$job,$i,$latest]);continue;}
 }}
 } while(count($rows)===50 && $budget>0);
 } finally {$db->query("SELECT RELEASE_LOCK('studio_campaign_media')");}
}
