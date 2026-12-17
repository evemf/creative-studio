<?php
declare(strict_types=1);
require __DIR__.'/../src/LibraryEditorial.php';
foreach(['girasol','mariposa','pastel','otro proceso'] as $name){
 for($n=3;$n<=8;$n++){
  $a=library_sequence_metaphor($name,$n,0);$b=library_sequence_metaphor($name,$n,1);
  if(count($a['stages'])!==$n||count($b['stages'])!==$n||$a['title']===$b['title'])throw new RuntimeException('Invalid sequence editorial variants');
  foreach($a['stages'] as $step)if(count($step)!==2||mb_strlen($step[1])<20)throw new RuntimeException('Missing actionable step');
  if(str_contains(mb_strtolower($a['title']),$name))throw new RuntimeException('Literal asset title leaked');
 }
}
echo "Sequence editorial: 24 groups and 48 independent angles verified\n";
