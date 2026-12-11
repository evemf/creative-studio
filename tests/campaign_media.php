<?php
declare(strict_types=1);
require_once __DIR__.'/../src/CampaignImages.php';
function cm_check(bool $ok):void{if(!$ok)throw new RuntimeException('Campaign media regression');}
cm_check(campaign_media_pending(['type'=>'reel','image_id'=>42,'image_status'=>'completed']));
cm_check(!campaign_media_pending(['type'=>'reel','video_id'=>42]));
cm_check(!campaign_media_pending(['type'=>'story','image_id'=>42]));
cm_check(campaign_media_pending(['type'=>'story','image_id'=>0,'creative_state'=>'ai_disabled']));
cm_check(!campaign_media_pending(['type'=>'story','image_id'=>0]));
cm_check(!campaign_media_pending(['type'=>'story','media_manual_none'=>true]));
foreach(['queued','running','uncertain','failed','cancelled'] as $s){
 cm_check(!campaign_media_pending(['type'=>'reel','image_id'=>42,'video_status'=>$s]));
 cm_check(!campaign_media_pending(['type'=>'story','image_status'=>$s]));
}
echo "Campaign media admission and reel dependency regression OK\n";
