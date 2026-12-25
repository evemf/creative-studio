<?php
require_once __DIR__.'/../src/HumanCreativePractice.php';
require_once __DIR__.'/../src/CreativeVariety.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
if(human_creative_role(['agent_key'=>'scriptwriter-office-12'])!==human_creative_role(['agent_key'=>'scriptwriter']))throw new RuntimeException('Office specialization lost');
if(creative_direction_slot(1,2,'video')!==creative_direction_slot(1,2,'reel_video'))throw new RuntimeException('Moving content alias');
if(studio_editorial_contract('all','video',null,'ca')['network']!=='all')throw new RuntimeException('Multi-channel contract collapsed');
echo "Transversal creative contracts OK\n";
