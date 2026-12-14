<?php
declare(strict_types=1);
require_once __DIR__.'/../src/CatalogueAdmission.php';
$good=['passed'=>true,'width'=>480,'height'=>832,'duration'=>5,'max_mean_frame_difference'=>3,'max_changed_pixel_fraction'=>.3];
if(!catalogue_admission_video_quality($good))throw new RuntimeException('Valid clip rejected');
foreach([['width'=>320],['duration'=>1],['max_mean_frame_difference'=>.2],['max_changed_pixel_fraction'=>.01],['passed'=>false]] as $bad){
 if(catalogue_admission_video_quality(array_replace($good,$bad)))throw new RuntimeException('Weak clip accepted');
}
echo "Catalogue admission checks OK\n";
