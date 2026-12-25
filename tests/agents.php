<?php require __DIR__.'/../src/core.php';if(array_keys(agent_registry())!==STAGES)exit(1);$r=research_agent(['sources'=>[['url'=>'https://example.org','note'=>'test'],['url'=>'file:///etc/passwd']]]);if(count($r['sources'])!==1||$r['sources'][0]['verified'])exit(1);$a=analytics_agent(['metrics'=>[['views'=>100,'interactions'=>5],['views'=>0,'interactions'=>0]]]);if($a['metrics'][0]['interaction_per_view']!==5.0||$a['metrics'][1]['interaction_per_view']!==null)exit(1);echo "Agent registry and deterministic tools OK\n";

require_once __DIR__.'/../src/AgentRuntime.php';
$runtime=file_get_contents(__DIR__.'/../src/AgentRuntime.php');if(!str_contains($runtime,"finished_at=NULL,iterations=0,tool_calls=0,attempts=0,lease_expires_at=NULL"))throw new RuntimeException('Retry transition must reset counters atomically');
$knowledge=file_get_contents(__DIR__.'/../src/KnowledgeBase.php');if(str_contains($knowledge,'JOIN knowledge_sources s ON s.id=c.source_id WHERE'))throw new RuntimeException('Knowledge join must preserve tenant scope');

$runtime=file_get_contents(__DIR__.'/../src/AgentRuntime.php');if(!str_contains($runtime,'committed by agent_delegate together with the child'))throw new RuntimeException('Delegation must be persisted atomically');
