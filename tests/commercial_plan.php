<?php
require __DIR__.'/../src/CommercialPlan.php';
$r=commercial_plan(10,4900,3000,72000,40,300,3000);
if($r!==['gpu_per_client'=>800,'cost'=>14000,'revenue'=>49000,'profit'=>35000,'minimum_fee'=>2000])throw new RuntimeException(json_encode($r));
foreach([[0,1,1,1,1,1,1],[1,1,1,1,1,1,10000]] as $a){try{commercial_plan(...$a);throw new RuntimeException('Invalid accepted');}catch(InvalidArgumentException $e){}}
echo "commercial plan OK\n";
