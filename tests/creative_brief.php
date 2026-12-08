<?php
declare(strict_types=1);
require __DIR__.'/../src/CreativeBrief.php';
$valid=['brief'=>'La inclusió laboral és important.','language'=>'ca','formats'=>['whiteboard','debate','presentation']];
$out=CreativeBrief::build($valid);
foreach(['ca','pizarra','Debate','Presentación','inclusió'] as $needle) if(!str_contains($out,$needle)) throw new RuntimeException('Missing '.$needle);
foreach([['brief'=>''],['language'=>'xx'],['formats'=>[]],['formats'=>['unknown']],['formats'=>[[]]],['brief'=>str_repeat('a',16001)]] as $bad){
 try{CreativeBrief::build(array_replace($valid,$bad));}catch(InvalidArgumentException $e){continue;}
 throw new RuntimeException('Invalid input accepted');
}
echo "CreativeBrief OK\n";
