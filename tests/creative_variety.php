<?php
require_once __DIR__.'/../src/CreativeVariety.php';
foreach(['post','carousel','reel_video'] as $kind){$ids=[];for($i=0;$i<4;$i++)$ids[]=creative_direction_slot(42,$i,$kind)['id'];if(count(array_unique($ids))!==4)throw new RuntimeException('Repeated directions');}
if(creative_direction_repetition(['editorial_layout'=>'paper','visual_medium'=>'mixed'],[['editorial_layout'=>'paper','visual_medium'=>'mixed']])<=0)throw new RuntimeException('Missing diversity penalty');
echo "Creative variety OK\n";
