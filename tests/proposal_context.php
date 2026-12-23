<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalContext.php';
if(proposal_brand_hook('EveliaX','ca')!=='Descobreix EveliaX'||proposal_brand_hook('Studio','en')!=='Discover Studio'||proposal_brand_hook('Marca','es')!=='Descubre Marca')throw new RuntimeException('Wrong proposal language');
if(mb_strlen(proposal_brand_hook(str_repeat('a',100),'ca'))>60)throw new RuntimeException('Hook too long');
echo "Localized brand fallback OK\n";

if(proposal_public_stock_topic('Desenvolupament web i software')!=='technology'||proposal_public_stock_topic('Club de billar')!=='sport'||proposal_public_stock_topic('Confidential brand name')!=='design')throw new RuntimeException('Unsafe or irrelevant stock topic');

$personal=['accounts'=>[['platform'=>'instagram','name'=>'@evelia__x']]];
if(content_language_resolve([], 'EveliaX','ca','en')!=='es'||content_language_resolve([], 'Creative Studio','en','ca')!=='es'||content_language_resolve($personal)!=='es'||content_language_resolve(['content_language'=>'en']+$personal)!=='en'||content_language_resolve(['accounts'=>[['platform'=>'instagram','name'=>'eveliax']]])!=='es'||content_language_resolve(['accounts'=>[['platform'=>'facebook','name'=>'evelia__x']]])!=='es'||content_language_resolve(['content_language'=>'fr'])!=='fr')throw new RuntimeException('Invalid content locale precedence');
if(content_language_explicit_request('Un reel en català')!=='ca'||content_language_explicit_request('Make a post in English')!=='en'||content_language_explicit_request('Un reel "en català"')!==null)throw new RuntimeException('Incorrect explicit language');
try{content_language_validate('xx');throw new LogicException('Invalid locale accepted');}catch(InvalidArgumentException){}

if(!str_contains(content_language_delivery_rule('ca'),'Català')||content_language_delivery_rule('invalid')!==''||!str_contains(content_creative_delivery_rule(),'not neural footage'))throw new RuntimeException('Invalid creative delivery contract');

$ev=creative_evidence_for_slot('instagram','carousel',2);
if(($ev['id']??'')!=='ig-save'||creative_evidence_for_slot('linkedin','post',1)!==[]||creative_evidence_for_slot('tiktok','carousel',1)!==[])throw new RuntimeException('Invalid cross-format evidence');
$rows=[];foreach([100,200,600] as $i=>$v)$rows[]=['id'=>$i+1,'platform'=>'instagram','format'=>'reel','metric'=>'views','value'=>$v];
$rows[]=['id'=>9,'platform'=>'facebook','format'=>'reel','metric'=>'views','value'=>99999];
$rank=creative_evidence_rank($rows);
if(count($rank)!==1||$rank[0]['publication_id']!==3||$rank[0]['relative_to_median']!==3.0||$rank[0]['sample']!==3||creative_evidence_rank(array_slice($rows,0,2))!==[])throw new RuntimeException('Invalid performance baseline');
echo "Evidence routing and same-format baseline OK\n";


$interests=editorial_interests_normalize("#Fruta, comida saludable\nveganismo; fruta");
if($interests!==['Fruta','comida saludable','veganismo'])throw new RuntimeException('Invalid interest normalization');
$vegan=editorial_interest_brief(['interests'=>$interests,'description'=>''],1);
if(count($vegan['angles'])!==4||count(array_unique($vegan['angles']))!==4||!in_array('nhs-vegan-balanced',array_column($vegan['evidence'],'id'),true))throw new RuntimeException('Invalid editorial strategy');
if(editorial_interest_evidence(['interests'=>['software'],'description'=>''])!==[])throw new RuntimeException('Unrelated evidence');
$shared=editorial_interest_brief(['interests'=>['veganismo']],1,4,true);
if($shared['interests']!==[]||in_array('nhs-vegan-balanced',array_column($shared['evidence'],'id'),true))throw new RuntimeException('Shared catalogue leaked interests');
try{editorial_interests_normalize(['<script>']);throw new LogicException('Invalid interest accepted');}catch(InvalidArgumentException){}
echo "Editorial interests and evidence routing OK\n";

$profile=['editorial_interests'=>['manzana'],'semantic'=>['niche'=>'desarrollo web','keywords_secondary'=>['software']]];
if(proposal_brand_stock_topic(['name'=>'Test','context'=>'Desarrollo web y tecnología'],$profile)!=='food')throw new RuntimeException('Old niche displaced the primary fruit topic');
$memory=['interests'=>['manzana','software'],'semantic'=>brand_semantic($profile)];
if(editorial_interest_focus($memory,0,3)!==[['manzana'],['manzana'],['manzana']])throw new RuntimeException('Historic or secondary keyword displaced the declared seed');
echo "Primary editorial interests direct both planning and public stock categories\n";

$priority=['semantic'=>['keywords_primary'=>['software'],'topics_priority'=>['tipografia','WordPress']],'interests'=>['software','cafè']];
if(editorial_interest_focus($priority,0,4)!==[['tipografia'],['WordPress'],['software'],['tipografia']])throw new RuntimeException('Priority subjects not rotated with primary keywords');
if(!brand_editorial_primary_matches($priority,'Un exemple de tipografia accessible')||brand_editorial_primary_matches($priority,'El millor cafè de Barcelona'))throw new RuntimeException('Priority subjects not authoritative');
$priority['exclusions']=['tipografia'];
if(in_array(['tipografia'],editorial_interest_focus($priority,0,4),true))throw new RuntimeException('Excluded priority theme used');
echo "Priority publication topics are first-class editorial seeds\n";
