<?php
require_once __DIR__.'/../src/workflow.php';
require_once __DIR__.'/../src/Agents/Registry.php';
foreach(array_keys(agent_registry()+['voice'=>[], 'social'=>[]]) as $role){if(count(professional_skills()[$role]??[])!==5)throw new RuntimeException('Missing role '.$role);}
foreach(['strategy','script','copy','creative'] as $role){if(!str_contains(stage_prompt($role),professional_instruction($role)))throw new RuntimeException('Missing instruction');}
echo "Professional playbooks OK\n";
