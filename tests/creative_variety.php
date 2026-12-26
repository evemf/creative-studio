<?php
require_once __DIR__.'/../src/CreativeVariety.php';
foreach(['post','carousel','reel_video'] as $kind){$ids=[];for($i=0;$i<4;$i++)$ids[]=creative_direction_slot(42,$i,$kind)['id'];if(count(array_unique($ids))!==4)throw new RuntimeException('Repeated directions');}
if(creative_direction_repetition(['editorial_layout'=>'paper','visual_medium'=>'mixed'],[['editorial_layout'=>'paper','visual_medium'=>'mixed']])<=0)throw new RuntimeException('Missing diversity penalty');
echo "Creative variety OK\n";

require_once __DIR__.'/../src/ProposalEditorial.php';
if(proposal_editorial_similarity('Una idea útil','Una idea útil')!==1.)throw new RuntimeException('Short exact duplicate missed');
if(proposal_editorial_similarity('Una idea útil','Otro tema distinto')!==0.)throw new RuntimeException('Distinct short copy rejected');

if(creative_direction_repetition(['angle'=>'Una comparación práctica'],[['angle'=>'Una comparación práctica!']])<=0)throw new RuntimeException('Repeated narrative angle not penalized');
if(creative_direction_repetition(['angle'=>'Una comparación práctica'],[['angle'=>'Un relato personal']])!==0.)throw new RuntimeException('Distinct angle penalized');
