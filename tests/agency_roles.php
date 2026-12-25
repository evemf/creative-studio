<?php
require_once __DIR__.'/../src/AgentBuilder.php';
$roles=agency_role_templates();
foreach($roles as $key=>$role){foreach($role['tools'] as $tool)if(!isset(agent_tools()[$tool]))throw new RuntimeException('Unknown role tool '.$tool);if(agency_internal_key($key)&&in_array('web_search',$role['tools'],true))throw new RuntimeException('Internal role leaks data to web search');}
foreach(['internal-ceo','internal-cto','internal-cfo','internal-accountant','graphic-designer','video-editor','image-editor','internal-developer'] as $key)if(!isset($roles[$key]))throw new RuntimeException('Missing agency role');
echo "Agency role catalog OK\n";
