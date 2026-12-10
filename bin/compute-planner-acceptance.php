<?php
declare(strict_types=1);
require __DIR__.'/../src/ComputePlanner.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
$gpu=['id'=>'gpu','kind'=>'gpu_serverless','operation'=>'image','license_verified'=>true,'benchmark_passed'=>true,'enabled'=>true,'scale_to_zero'=>true,'max_micros'=>1000000];
$cpu=array_replace($gpu,['id'=>'cpu','kind'=>'cpu','max_micros'=>0]);
$reuse=array_replace($cpu,['id'=>'asset','kind'=>'reuse','tenant_asset_verified'=>true]);
$p=fn($routes,$balance=10000000,$spent=0,$verified=true)=>ComputePlanner::plan('image',$routes,$balance,$spent,$verified);
check($p([$gpu,$cpu,$reuse])['route']['id']==='asset','Reuse first');
check($p([$gpu,$cpu])['route']['id']==='cpu','CPU before GPU');
check($p([$gpu],10000000,0,false)['status']==='blocked','Unverified ceiling blocked');
check($p([$gpu],10000000,7500000)['status']==='blocked','Cumulative pilot cap');
check($p([$gpu],2500000)['status']==='blocked','Balance reserve');
check($p([array_replace($gpu,['scale_to_zero'=>false])])['status']==='blocked','Always-on GPU blocked');
check($p([array_replace($gpu,['license_verified'=>false])])['status']==='blocked','Unverified license blocked');
check($p([array_replace($reuse,['tenant_asset_verified'=>false])])['status']==='blocked','Unverified asset blocked');
check($p([$gpu])['execution_authorized']===false,'Planner cannot authorize execution');
check($p([array_replace($gpu,['operation'=>'video'])])['status']==='blocked','Wrong capability blocked');
