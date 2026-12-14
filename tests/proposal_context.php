<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalContext.php';
if(proposal_brand_hook('EveliaX','ca')!=='Descobreix EveliaX'||proposal_brand_hook('Studio','en')!=='Discover Studio'||proposal_brand_hook('Marca','es')!=='Descubre Marca')throw new RuntimeException('Wrong proposal language');
if(mb_strlen(proposal_brand_hook(str_repeat('a',100),'ca'))>60)throw new RuntimeException('Hook too long');
echo "Localized brand fallback OK\n";

if(proposal_public_stock_topic('Desenvolupament web i software')!=='technology'||proposal_public_stock_topic('Club de billar')!=='sport'||proposal_public_stock_topic('Confidential brand name')!=='design')throw new RuntimeException('Unsafe or irrelevant stock topic');

$personal=['accounts'=>[['platform'=>'instagram','name'=>'@evelia__x']]];
if(content_language_resolve([], 'EveliaX','ca','en')!=='es'||content_language_resolve([], 'Creative Studio','en','ca')!=='es'||content_language_resolve($personal)!=='ca'||content_language_resolve(['content_language'=>'en']+$personal)!=='en'||content_language_resolve(['accounts'=>[['platform'=>'instagram','name'=>'eveliax']]])!=='es'||content_language_resolve(['accounts'=>[['platform'=>'facebook','name'=>'evelia__x']]])!=='es'||content_language_resolve(['content_language'=>'fr'])!=='fr')throw new RuntimeException('Invalid content locale precedence');
if(content_language_explicit_request('Un reel en català')!=='ca'||content_language_explicit_request('Make a post in English')!=='en'||content_language_explicit_request('Un reel "en català"')!==null)throw new RuntimeException('Incorrect explicit language');
try{content_language_validate('xx');throw new LogicException('Invalid locale accepted');}catch(InvalidArgumentException){}

if(!str_contains(content_language_delivery_rule('ca'),'Català')||content_language_delivery_rule('invalid')!==''||!str_contains(content_creative_delivery_rule(),'not neural footage'))throw new RuntimeException('Invalid creative delivery contract');
