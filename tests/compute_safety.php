<?php
require_once __DIR__.'/../src/ComputeSafety.php';
$r=['url'=>'http://127.0.0.1:8188','billing_mode'=>'owned_hardware','no_external_billing_confirmed'=>true];
if(!compute_zero_charge_route($r))exit(1);
foreach([[],['url'=>'http://localhost:8188'],array_replace($r,['url'=>'https://gpu.example.com']),array_replace($r,['gateway_token'=>'secret']),array_replace($r,['no_external_billing_confirmed'=>false])] as $bad){try{compute_require_zero_charge($bad);exit(1);}catch(RuntimeException $e){}}
echo "PASS compute fail closed\n";
