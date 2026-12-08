<?php
require __DIR__.'/../src/Coordination.php';
if(handoff_caption(['copy'=>['caption'=>'Hola']])!=='Hola')throw new RuntimeException('caption');
try{handoff_caption([]);throw new RuntimeException('accepted invalid');}catch(InvalidArgumentException $e){}
echo "Coordination validation OK\n";
