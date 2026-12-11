<?php
declare(strict_types=1);
require_once __DIR__.'/Campaigns.php';
require_once __DIR__.'/ImageEngine.php';
require_once __DIR__.'/ArtDirection.php';
require_once __DIR__.'/BrandKit.php';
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
 if(empty($config['campaign_auto_images']))return;
 $cursor=0;
 $budget=4;
 do {
 $q=$db->prepare("SELECT j.id,j.tenant_id,j.brand_id,j.results,(SELECT MIN(u.id) FROM users u WHERE u.tenant_id=j.tenant_id AND u.active=1) AS uid FROM jobs j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.status IN ('queued','review') AND j.stage>=1 AND j.id>? ORDER BY j.id ASC LIMIT 50");
 $q->execute([$cursor]);
 $rows=$q->fetchAll();
 foreach($rows as $j){$cursor=(int)$j['id'];if(!$j['uid'])continue;$tenant=(int)$j['tenant_id'];$job=(int)$j['id'];$brand=(int)$j['brand_id'];
 foreach(campaign_edit_items($db,$tenant,$job,json_decode($j['results'],true)?:[]) as $i=>$p){if(array_key_exists('image_id',$p)||isset($p['image_status']))continue;
 $s=$db->prepare('SELECT image_job_id FROM campaign_image_links WHERE tenant_id=? AND job_id=? AND piece=?');$s->execute([$tenant,$job,$i]);if($s->fetchColumn())continue;
 if($budget<=0)return;
 $subject=trim((string)(($p['visuals']??'')?:($p['title']??'')));
 if($subject==='')continue;
 $type=strtolower(trim((string)($p['type']??'feed')));
 if(in_array($type,['podcast','debate','article'],true))continue;
 $format=campaign_image_format($type);
 $brandQuery=$db->prepare('SELECT name FROM brands WHERE id=? AND tenant_id=?');
 $brandQuery->execute([$brand,$tenant]);if(!$brandQuery->fetchColumn())continue;
 $kit=brand_kit($db,$tenant,$brand);
 $category=in_array($p['art_style']??'editorial',['collage','minimal','poster'],true)?'illustration':art_category($subject);
 $prompt=art_direction_prompt($category,mb_substr($subject,0,400),['variant'=>$i,'orientation'=>'portrait','copy_space'=>true,'palette'=>implode(', ',array_slice($kit['colors']??[],0,5))]);
 $prompt=mb_substr($prompt.' '.$format['direction'],0,1900);
 try{$id=image_job_enqueue($db,$config,$tenant,$brand,(int)$j['uid'],['operation'=>'generate','prompt'=>$prompt,'width'=>$format['width'],'height'=>$format['height'],'idem'=>'campaign:'.$job.':'.$i]);$db->prepare('INSERT IGNORE INTO campaign_image_links(tenant_id,job_id,piece,image_job_id) VALUES(?,?,?,?)')->execute([$tenant,$job,$i,$id]);$budget--;}catch(Throwable $e){error_log('Campaign image unavailable: '.$e->getMessage());break;}
 }}
 } while(count($rows)===50 && $budget>0);
}
