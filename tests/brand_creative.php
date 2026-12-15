<?php
declare(strict_types=1);
require __DIR__.'/../src/BrandCreativeStudio.php';
function bc_check(bool $ok):void{if(!$ok)throw new RuntimeException('Brand creative contract failed');}
$d=array_fill_keys(array_keys(BRAND_DNA_FIELDS),'Example');bc_check(brand_dna_validate($d)===$d);
try{brand_dna_validate([]);throw new LogicException('Expected validation');}catch(InvalidArgumentException){}
$r=brand_photoshoot_request(12,'studio','portrait','Natural light',['colors'=>['#ffffff']]);bc_check($r['operation']==='reference'&&$r['references']===[12]&&$r['height']===1280&&str_contains($r['prompt'],'exact authorized reference product'));
$i=array_fill_keys(['title','angle','caption','visual','video','cta'],'Idea');$j=$i;$j['title']='Second';$k=$i;$k['title']='Third';bc_check(count(brand_campaign_ideas_validate(['ideas'=>[$i,$j,$k]]))===3);
try{brand_campaign_ideas_validate(['ideas'=>[$i,$i,$i]]);throw new LogicException('Expected validation');}catch(InvalidArgumentException){}
echo "Brand creative contracts OK\n";

require_once __DIR__.'/../src/Voice.php';
bc_check(voice_expression_validate('warm','chatterbox')==='warm');
try{voice_expression_validate('dramatic','kokoro');throw new LogicException('Expected validation');}catch(InvalidArgumentException){}
echo "Voice expression contracts OK\n";
