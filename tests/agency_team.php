<?php
require __DIR__.'/../src/workflow.php';
if(count(agency_team())!==10)throw new RuntimeException('Team count');
$stages=[];foreach(agency_team() as $p)foreach($p[1] as $s){if(isset($stages[$s]))throw new RuntimeException('Duplicate stage');$stages[$s]=true;}
foreach(professional_skills() as $s=>$p)if(!isset($stages[$s]))throw new RuntimeException('Missing stage');
foreach(['strategy','creative','script','copy'] as $s)if(!str_contains(stage_prompt($s),'catalán'))throw new RuntimeException('Language policy');
if(str_contains(stage_prompt('creative'),'Vignelli'))throw new RuntimeException('Reference leaked');
echo "Team mapping and language policy OK\n";
