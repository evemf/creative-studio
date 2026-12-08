<?php
declare(strict_types=1);
require_once __DIR__.'/Campaigns.php';
require_once __DIR__.'/ImageEngine.php';
/** Explicit global opt-in; existing image engine quotas and route restrictions apply. */
function campaign_images_tick(PDO $db,array $config):void {
 if(empty($config['campaign_auto_images']))return;
 $cursor=0;
 $budget=4;
 do {
 $q=$db->prepare("SELECT j.id,j.tenant_id,j.brand_id,j.results,(SELECT MIN(u.id) FROM users u WHERE u.tenant_id=j.tenant_id) AS uid FROM jobs j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.status IN ('queued','review') AND j.stage>=1 AND j.id>? ORDER BY j.id ASC LIMIT 50");
 $q->execute([$cursor]);
 $rows=$q->fetchAll();
 foreach($rows as $j){$cursor=(int)$j['id'];if(!$j['uid'])continue;$tenant=(int)$j['tenant_id'];$job=(int)$j['id'];$brand=(int)$j['brand_id'];
 foreach(campaign_edit_items($db,$tenant,$job,json_decode($j['results'],true)?:[]) as $i=>$p){if(!empty($p['image_id'])||array_key_exists('image_id',$p))continue;
 $s=$db->prepare('SELECT image_job_id FROM campaign_image_links WHERE tenant_id=? AND job_id=? AND piece=?');$s->execute([$tenant,$job,$i]);if($s->fetchColumn())continue;
 if($budget<=0)return;
 $style = match ($p['art_style'] ?? 'editorial') {
     'collage' => 'Layered editorial collage, cohesive visual composition',
     'minimal' => 'Minimal illustration, clean shapes and generous negative space',
     'poster' => 'Bold graphic illustration, strong focal point and clear composition',
     default => 'Professional editorial photography where appropriate, believable anatomy and materials, coherent composition, natural lighting, realistic texture',
 };
 $subject=trim((string)(($p['visuals'] ?? '') ?: ($p['title'] ?? '')));
 if($subject==='')continue;
 $prompt = mb_substr($style.'. Clear focal point, suitable for social media layout. No lettering, logos or watermarks. '.$subject,0,1800);
 try{$id=image_job_enqueue($db,$config,$tenant,$brand,(int)$j['uid'],['operation'=>'generate','prompt'=>$prompt,'width'=>768,'height'=>1024,'idem'=>'campaign:'.$job.':'.$i]);$db->prepare('INSERT IGNORE INTO campaign_image_links(tenant_id,job_id,piece,image_job_id) VALUES(?,?,?,?)')->execute([$tenant,$job,$i,$id]);$budget--;}catch(Throwable $e){error_log('Campaign image unavailable: '.$e->getMessage());break;}
 }}
 } while(count($rows)===50 && $budget>0);
}
