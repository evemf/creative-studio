<?php
declare(strict_types=1);
require __DIR__.'/../src/StarterProposals.php';
$p=starter_proposal('11');$points=starter_editor_points($p);
if(count($points)!==3||!str_contains($points[0],'señal de éxito'))throw new RuntimeException('Missing editable practical copy');
foreach([0,1,2,3] as $i){$svg=starter_svg('11',$i);if(!str_contains($svg,($i+1).' / 4'))throw new RuntimeException('Page counter missing');}
foreach([1,2,3] as $i){$svg=starter_svg('11',$i);if(!str_contains($svg,'>'.$i.'</text>')||str_contains($svg,'>0'.$i.'</text>'))throw new RuntimeException('Unexpected leading zero on step');}
$edited=starter_edit_copy($p,['headline'=>'Un nuevo objetivo','point'=>['Define el objetivo','Elige la acción','Mide el resultado'],'detail'=>['Texto modificado','Un paso cada día','Comprueba el resultado'],'social_caption'=>'Un nuevo texto #ejemplo']);
if(!str_contains(starter_svg_from_proposal($edited,1),'Texto modificado')||$edited['caption']!=='Un nuevo texto #ejemplo'||$p['caption']===$edited['caption'])throw new RuntimeException('Edited copy was not preserved');
if(!starter_campaign_compatible(['type'=>'carousel','platforms'=>['instagram']],'carousel','instagram')||starter_campaign_compatible(['type'=>'feed','platforms'=>['instagram']],'carousel','instagram')||starter_campaign_compatible(['type'=>'carousel','platforms'=>['facebook']],'carousel','instagram'))throw new RuntimeException('Campaign piece compatibility');
if(starter_svg('11',1)===starter_svg('11',2))throw new RuntimeException('Duplicated page');
echo "Editorial carousel copy and distinct illustrations OK\n";
