<?php require __DIR__.'/../src/Agents/SocialPractice.php';if(count(social_channel_guidance())!==4||!str_contains(social_practice_instruction('creative'),'tiktok')||social_practice_instruction('unknown')!=='')exit(1);echo "Social guidance OK\n";

require_once __DIR__.'/../src/NetworkProfiles.php';
foreach(STUDIO_NETWORK_PROFILES as $network=>$profile)foreach(['post','carousel','reel','story'] as $kind){
 if(!in_array($network,studio_proposal_networks($kind),true))continue;
 $p=studio_proposal_presentation($network,$kind);
 if(!$p['label']||!in_array($p['aspect'],['9:16','4:5','1:1','original'],true))throw new RuntimeException('presentation');
}
if(studio_proposal_presentation('tiktok','carousel')['surface']!=='photo_feed'||studio_proposal_format('carousel','tiktok')!=='vertical_carousel')throw new RuntimeException('TikTok photos');
if(studio_proposal_presentation('linkedin','reel')['surface']!=='feed_video'||studio_proposal_presentation('linkedin','carousel')['surface']!=='multi_image')throw new RuntimeException('LinkedIn semantics');
if(studio_proposal_networks('story')!==['instagram','facebook'])throw new RuntimeException('Story targets');
if(studio_proposal_presentation('instagram','post','square')['aspect']!=='1:1')throw new RuntimeException('Square preview');
echo "Destination presentation OK\n";
