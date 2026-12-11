<?php
declare(strict_types=1);
require __DIR__.'/../src/LicenseRegistry.php';
foreach(['Apache-2.0'=>'declared','MIT'=>'declared','CC BY-NC 4.0'=>'blocked','Apache-2.0 non-commercial'=>'blocked','https://creativecommons.org/licenses/by-nc/4.0/'=>'blocked',''=>'review','Pexels License'=>'review'] as $license=>$expected){if(studio_license_state($license)!==$expected)throw new RuntimeException('Unexpected license state: '.$license);}
try{studio_license_assert_sources([['state'=>'blocked']]);throw new LogicException('Blocked license accepted');}catch(InvalidArgumentException){}
echo "License classification OK\n";
