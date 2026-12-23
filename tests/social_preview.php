<?php
declare(strict_types=1);
require __DIR__.'/../src/NetworkProfiles.php';
$p=studio_social_preview_profiles();
foreach(['post','carousel','reel'] as $k)if(count($p[$k])!==4)throw new RuntimeException('Missing network '.$k);
if(array_keys($p['story'])!==['instagram','facebook'])throw new RuntimeException('Invalid story routes');
if($p['carousel']['linkedin']['surface']!=='multi_image'||$p['reel']['linkedin']['surface']!=='feed_video'||$p['post']['tiktok']['surface']!=='photo_feed')throw new RuntimeException('Incorrect platform semantics');
foreach (['9:16'=>'story','4:5'=>'portrait','1:1'=>'square'] as $aspect=>$format) {
 if (studio_preview_format_for_aspect($aspect)!==$format) throw new RuntimeException('Wrong preview format '.$aspect);
}
if(studio_preview_format_for_aspect('9:16',true)!=='vertical_carousel'||studio_preview_format_for_aspect('4:5',true)!=='carousel'||studio_preview_format_for_aspect('original')!==null||studio_preview_format_for_aspect('invalid')!==null)throw new RuntimeException('Wrong carousel/original preview format');
echo "Social preview matrix OK\n";

if($p['reel']['instagram']['label']!=='Reel'||$p['reel']['facebook']['label']!=='Reel'||$p['reel']['tiktok']['label']==='Reel'||$p['reel']['linkedin']['label']==='Reel')throw new RuntimeException('Video surfaces must be named natively');
