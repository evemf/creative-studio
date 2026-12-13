<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalComposition.php';
foreach([[1080,1350],[1080,1920],[1080,1080]] as [$w,$h]){
 $g=proposal_headline_geometry($w,$h);
 if($g['y']<$h*.6||$g['bottom']>$h*.93||$g['x']+$g['w']>$w*.95||$g['max_size']>60)throw new RuntimeException('Mobile safe geometry');
}
foreach(['Descubre EveliaX','Descobreix EveliaX','Discover EveliaX'] as $s)if(proposal_headline_useful($s,'EveliaX'))throw new RuntimeException('Generic hook');
if(!proposal_headline_useful('Diseño que resuelve problemas','EveliaX'))throw new RuntimeException('Specific hook rejected');
echo "Editorial composition OK\n";
