<?php
require_once __DIR__.'/../src/VideoDirector.php';
foreach(['product','service','lifestyle'] as $style){
 $doc=director_plan(['title'=>'Anunci','brief'=>'Un producte en un entorn natural','commercial'=>$style,'shots'=>commercial_storyboard($style,'Un producte',0)]);
 if(count($doc['shots'])!==4)throw new RuntimeException('Invalid storyboard');
 foreach($doc['shots'] as $shot){$prompt=director_prompt($doc,$shot);if(strlen($prompt)>4000||!str_contains($prompt,'Commercial film'))throw new RuntimeException('Invalid commercial prompt');}
}
echo "Commercial director contracts OK\n";
