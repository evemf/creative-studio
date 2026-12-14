<?php
declare(strict_types=1);
require __DIR__.'/../src/StarterProposals.php';
$p=starter_proposal('11');$points=starter_editor_points($p);
if(count($points)!==3||!str_contains($points[0],'señal de éxito'))throw new RuntimeException('Missing editable practical copy');
foreach([0,1,2,3] as $i){$svg=starter_svg('11',$i);if(!str_contains($svg,($i+1).' / 4'))throw new RuntimeException('Page counter missing');}
if(starter_svg('11',1)===starter_svg('11',2))throw new RuntimeException('Duplicated page');
echo "Editorial carousel copy and distinct illustrations OK\n";
