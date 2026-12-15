<?php
declare(strict_types=1);
require __DIR__.'/../src/DeliveryStudio.php';
if(delivery_targets(['facebook','linkedin','facebook','instagram'],'instagram')!==['facebook','linkedin'])throw new RuntimeException('Destinations not deduplicated');
foreach([['invalid'],['instagram'],[['facebook']]] as $v){try{delivery_targets($v,'instagram');throw new LogicException('Invalid target accepted');}catch(InvalidArgumentException){}}
echo "Delivery destinations validated\n";

if(delivery_frame('instagram','carousel',1080,1080)!==[1080,1350])throw new RuntimeException('Carousel page aspect mismatch');
if(delivery_frame('linkedin','reel',1080,1920)!==null)throw new RuntimeException('Unnecessary video conversion');
