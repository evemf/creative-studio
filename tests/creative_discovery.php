<?php
declare(strict_types=1);
require __DIR__.'/../src/CreativeDiscovery.php';
function discovery_assert(bool $ok):void{if(!$ok)throw new RuntimeException('Creative discovery regression');}
$rows=[['id'=>1,'title'=>'Café en casa','tags'=>['cafetería']],['id'=>2,'title'=>'Inteligencia artificial','tags'=>['tecnología','reflexiones']],['id'=>3,'title'=>'Un minuto de código','tags'=>['software']],['id'=>4,'title'=>'AI and robotics','tags'=>['technology']]];
$results=creative_discovery_rank($rows,'tecnología dichos refranes inteligencia artificial');
discovery_assert($results[0]['id']===2);
discovery_assert(!in_array(1,array_column($results,'id'),true));
discovery_assert(creative_discovery_score($rows[3],'intel·ligència artificial')>0);
discovery_assert(creative_discovery_rank($rows,'')===[]);
discovery_assert(creative_discovery_brief('  tecnología   IA  ')==='tecnología IA');
try{creative_discovery_brief(str_repeat('x',241));throw new RuntimeException('Accepted oversized brief');}catch(InvalidArgumentException $e){}
echo "Creative discovery accent, relevance and brief validation OK\n";
