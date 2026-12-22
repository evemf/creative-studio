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

require_once __DIR__.'/../src/AutoProposals.php';
$global=auto_proposal_plan(['id'=>9,'topic'=>'design','platform'=>'instagram','shared'=>1,'mode'=>'neural','requested_kind'=>'post','search_brief'=>'Inteligencia artificial y refranes'],[]);
discovery_assert(count($global['items'])===4);
discovery_assert($global['subject']==='Inteligencia artificial y refranes');
foreach($global['items'] as $piece){discovery_assert($piece['shared_editorial']&&$piece['stock_topic']===null&&str_contains($piece['image_prompt'],'Inteligencia artificial y refranes'));}
echo "Global keyword collection plan OK\n";

$reelBatch=['id'=>9,'topic'=>'design','platform'=>'instagram','shared'=>1,'mode'=>'neural','requested_kind'=>'reel'];
$reels=auto_proposal_plan($reelBatch,[])['items'];
discovery_assert(count($reels)===4&&count(array_unique(array_column($reels,'motion_direction')))===4);
discovery_assert($reels===auto_proposal_plan($reelBatch,[])['items']);
foreach($reels as $reel)discovery_assert(str_contains($reel['video_prompt'],$reel['motion_direction'])&&str_contains($reel['image_prompt'],$reel['motion_direction']));
echo "Reel batch stable distinct shot directions OK\n";

discovery_assert(creative_discovery_topic_matches('Com conservar les pomes després de la collita','manzana'));
discovery_assert(creative_discovery_topic_matches('Fresh apples on a table','poma'));
discovery_assert(!creative_discovery_topic_matches('Verduras frescas de temporada','manzana'));
discovery_assert(creative_discovery_topic_matches('Aprende a conservar las manzanas','fruta'));
discovery_assert(!creative_discovery_topic_matches('Un carrusel profesional de programación web','carrusel original sobre manzanas'));
echo "Specific multilingual subjects cannot be replaced by generic labels\n";
