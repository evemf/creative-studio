<?php
declare(strict_types=1);
require __DIR__.'/../src/NetworkProfiles.php';
$p=studio_social_preview_profiles();
foreach(['post','carousel','reel'] as $k)if(count($p[$k])!==4)throw new RuntimeException('Missing network '.$k);
if(array_keys($p['story'])!==['instagram','facebook'])throw new RuntimeException('Invalid story routes');
if($p['carousel']['linkedin']['surface']!=='multi_image'||$p['reel']['linkedin']['surface']!=='feed_video'||$p['post']['tiktok']['surface']!=='photo_feed')throw new RuntimeException('Incorrect platform semantics');
echo "Social preview matrix OK\n";
