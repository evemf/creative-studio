<?php
require __DIR__.'/../src/workflow.php';
require __DIR__.'/../src/Text.php';
foreach(professional_skills() as $id=>$p)if(empty(agency_doctrine()[$id]))throw new RuntimeException('Missing doctrine '.$id);
if(!str_contains(stage_prompt('creative'),'retícula'))throw new RuntimeException('Doctrine not connected');
if(studio_text_length("Català\n😀")!==8||studio_text_prefix('à😀b',2)!=='à😀')throw new RuntimeException('Unicode');
try{studio_text_length("\xff");throw new RuntimeException('Invalid UTF-8 accepted');}catch(InvalidArgumentException $e){}
echo "Agency doctrine and Unicode OK\n";
