<?php
declare(strict_types=1);
require_once __DIR__.'/../src/CatalogueAdmission.php';
$good=['passed'=>true,'width'=>480,'height'=>832,'duration'=>5,'max_mean_frame_difference'=>3,'max_changed_pixel_fraction'=>.3,'local_motion_pairs'=>3];
if(!catalogue_admission_video_quality($good))throw new RuntimeException('Valid clip rejected');
foreach([['width'=>320],['duration'=>1],['max_mean_frame_difference'=>.2],['max_changed_pixel_fraction'=>.01],['passed'=>false],['local_motion_pairs'=>0]] as $bad){
 if(catalogue_admission_video_quality(array_replace($good,$bad)))throw new RuntimeException('Weak clip accepted');
}
// A camera pan over a fixed texture must not be interpreted as subject motion.
$frame=static function(int $shift,int $object):string{
 $raw='';for($y=0;$y<96;$y++)for($x=0;$x<96;$x++){
  $v=40+(($x+$shift)*3+$y*5)%80;
  if($object>=0&&$x>=$object&&$x<$object+24&&$y>=30&&$y<62)$v=225;
  $raw.=str_repeat(chr($v),3);
 }return $raw;
};
$pan=neural_quality_local_motion([$frame(0,-1),$frame(4,-1),$frame(8,-1),$frame(12,-1),$frame(16,-1)]);
if($pan['local_motion_pairs']!==0)throw new RuntimeException('Camera-only pan accepted');
$moving=neural_quality_local_motion([$frame(0,12),$frame(0,24),$frame(0,36),$frame(0,48),$frame(0,60)]);
if($moving['local_motion_pairs']<2)throw new RuntimeException('Moving subject rejected');
echo "Catalogue admission checks OK\n";
