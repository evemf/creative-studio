<?php
require __DIR__.'/../src/workflow.php';
foreach(professional_practice() as $role=>$cases){foreach($cases as $case){if(!str_contains(stage_prompt($role),$case))throw new RuntimeException('Missing practice '.$role);}}
if(practice_instruction('unknown')!=='')throw new RuntimeException('Unknown role');
echo "Practice integration passed\n";
