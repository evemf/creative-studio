<?php
require_once __DIR__.'/../src/NetworkProfiles.php';
$ca=studio_editorial_contract('instagram','carousel','humor','ca');
$en=studio_editorial_contract('linkedin','post','education','en');
foreach(['channel','format','genre','language'] as $key)if($ca[$key]===$en[$key])throw new RuntimeException('Editorial contract not differentiated: '.$key);
foreach(['instagram','facebook','tiktok','linkedin'] as $network)foreach(['post','carousel','reel','story'] as $kind)foreach(['ca','es','en'] as $lang)if(!studio_editorial_contract($network,$kind,'product',$lang)['genre'])throw new RuntimeException('Missing contract');
echo "Editorial contracts OK\n";
