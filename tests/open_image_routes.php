<?php
require __DIR__.'/../src/MediaGeneration.php';
function must(bool $ok):void{if(!$ok)throw new RuntimeException('Assertion failed');}
must(studio_open_image_config([])===[]);
$c=['sdxl_owned_confirmed'=>true];
must(count(media_generation_routes($c))===6&&array_keys(studio_sdxl_routes())===["sdxl-portrait","sdxl-feed","sdxl-story","sdxl-square","sdxl-wide","sdxl-reference"]);
foreach(studio_sdxl_routes() as $id=>$r){must(compute_zero_charge_route($r));$g=media_generation_graph($r['workflow'],'Editorial photograph',42);must($g['5']['inputs']['seed']===42);must($g['2']['inputs']['text']==='Editorial photograph');foreach($g as $node)foreach($node['inputs'] as $v)if(is_array($v))must(isset($g[$v[0]]));if($id==='sdxl-reference'){ $g=reference_media_graph($g,'studio-'.str_repeat('a',32).'.png');must($g['4']['inputs']['image']==='studio-'.str_repeat('a',32).'.png');}}
echo "SDXL graphs and zero-charge policy OK\n";
