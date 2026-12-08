<?php
require __DIR__.'/../src/MediaGeneration.php';
function verify($ok){if(!$ok)throw new RuntimeException('Remote policy failed');}
$c=['sdxl_owned_confirmed'=>true,'sdxl_remote'=>['url'=>'https://gpu.example.org','token'=>str_repeat('a',64),'owned_confirmed'=>true,'no_external_billing_confirmed'=>true]];
foreach(['sdxl-portrait','sdxl-reference'] as $id){$r=media_generation_config($c,'image',$id);verify(compute_zero_charge_route($r));}
foreach(['owned_confirmed','no_external_billing_confirmed'] as $key){$bad=$c;$bad['sdxl_remote'][$key]=false;verify(!compute_zero_charge_route(media_generation_config($bad,'image','sdxl-portrait')));}
echo "Remote owned SDXL policy OK\n";
