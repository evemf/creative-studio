<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Worker.php';
require_once __DIR__.'/../src/AgentRuntime.php';
$slot=(string)($argv[1]??'');
if(!preg_match('/^(campaign|specialist)-[12]$/D',$slot,$m))exit(2);
if(getenv('STUDIO_DEVELOPMENT_LIGHT')==='1')exit(2);
$db=db();$c=studio_config();
$q=$db->prepare("SELECT GET_LOCK(CONCAT(DATABASE(),':agency:',?),0)");$q->execute([$slot]);if((int)$q->fetchColumn()!==1)exit(0);
try{
 if($m[1]==='specialist'){agent_runs_tick($db,$c,null,1);}else{
  $o=orchestrator($db,$c);
  if((int)$db->query("SELECT GET_LOCK(CONCAT(DATABASE(),':agency:reconcile'),0)")->fetchColumn()===1){try{orch_reconcile($db,$o);}finally{$db->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':agency:reconcile'))");}}
  $o->tick();
 }
}finally{$db->prepare("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':agency:',?))")->execute([$slot]);}
