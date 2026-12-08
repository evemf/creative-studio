<?php
require __DIR__.'/../src/Team.php';
foreach(['  Núria  '=>'Núria','Estudi creatiu'=>'Estudi creatiu',str_repeat('à',100)=>str_repeat('à',100)] as $input=>$expected){if(team_name($input)!==$expected)throw new RuntimeException('Name mismatch');}
foreach(['','   ',"a\nb",str_repeat('a',101),"\xff"] as $bad){try{team_name($bad);throw new RuntimeException('Invalid name accepted');}catch(InvalidArgumentException $e){}}
echo "Team identity validation OK\n";
