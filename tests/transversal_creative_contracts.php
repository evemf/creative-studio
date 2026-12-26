<?php
require_once __DIR__.'/../src/HumanCreativePractice.php';
require_once __DIR__.'/../src/CreativeVariety.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
if(human_creative_role(['agent_key'=>'scriptwriter-office-12'])!==human_creative_role(['agent_key'=>'scriptwriter']))throw new RuntimeException('Office specialization lost');
if(creative_direction_slot(1,2,'video')!==creative_direction_slot(1,2,'reel_video'))throw new RuntimeException('Moving content alias');
if(studio_editorial_contract('all','video',null,'ca')['network']!=='all')throw new RuntimeException('Multi-channel contract collapsed');
echo "Transversal creative contracts OK\n";

if(human_creative_role(['agent_key'=>'voice-specialist-office-12'])!==human_creative_role(['stage'=>'voice']))throw new RuntimeException('Voice specialization lost');
if(human_creative_role(['stage'=>'voice'])===human_creative_role(['stage'=>'media']))throw new RuntimeException('Voice and video specialization collapsed');
foreach(['post'=>12,'video'=>8] as $kind=>$count){$ids=[];for($i=0;$i<$count;$i++)$ids[]=creative_direction_slot(42,$i,$kind)['id'];if(count(array_unique($ids))!==$count)throw new RuntimeException('Creative directions repeated within cycle');}
$fields=array_map(static fn($n)=>['name'=>$n],['scenes','hook','cta']);
if(!human_storyboard_check(['scenes'=>[['duration_seconds'=>5,'visual'=>'action','shot'=>'close','narration'=>['invalid']]]],$fields))throw new RuntimeException('Invalid narration accepted');
if(human_storyboard_check(['scenes'=>[['duration_seconds'=>5,'visual'=>'action','shot'=>'close','narration'=>'']]],$fields))throw new RuntimeException('Intentional silence rejected');
