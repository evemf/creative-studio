<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Campaigns.php';
$piece=['title'=>'Automatización para pequeñas empresas','visuals'=>'Equipo profesional trabajando'];
$resources=[
 ['id'=>1,'original_name'=>'avatar-equipo-profesional.png'],
 ['id'=>2,'original_name'=>'equipo-profesional-trabajando.jpg'],
 ['id'=>3,'original_name'=>'equipo-profesional-trabajando-02.jpg'],
 ['id'=>4,'original_name'=>'paisaje-montana.jpg'],
];
$cases=[
 [campaign_resource_match($piece,$resources),2],
 [campaign_resource_match($piece,$resources,[2=>true]),3],
 [campaign_resource_match($piece,[$resources[0],$resources[3]]),null],
 [campaign_resource_match($piece,[]),null],
 [campaign_resource_match(['title'=>'Automatització empresarial','visuals'=>''],[['id'=>5,'original_name'=>'automatitzacio-empresarial.png']]),5],
];
foreach($cases as $i=>[$actual,$expected]){
 if($actual!==$expected){fwrite(STDERR,"FAIL case ".$i."\n");exit(1);}
}
echo "PASS: local resource matching (5 cases); no neural generation tested.\n";
