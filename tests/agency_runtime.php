<?php
declare(strict_types=1);
require __DIR__.'/../src/AgencyRuntimePool.php';
if(agency_runtime_slots(2,2)!==['campaign-1','campaign-2','specialist-1','specialist-2'])throw new RuntimeException('Parallel slots');
if(agency_runtime_slots(-5,99)!==['specialist-1','specialist-2'])throw new RuntimeException('Bounds');
$p=new AgencyRuntimePool(agency_runtime_slots(0,1));if($p->enabled('campaign')||!$p->enabled('specialist'))throw new RuntimeException('Legacy fallback');
$p->poll(true);
echo "Agency runtime slot contracts OK\n";
