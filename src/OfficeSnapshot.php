<?php
declare(strict_types=1);
require_once __DIR__.'/Team.php';
require_once __DIR__.'/OrchestratorRuntime.php';
/** Read-only snapshot. Tenant authorization is the calling endpoint's responsibility. */
function office_snapshot(PDO $db,int $tenant,int $brand=0):array {
 if($brand){$q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');}
  $s=$db->prepare('SELECT t.id,t.worker_id,t.brief,t.status,t.result,t.updated_at,t.brand_id,b.name brand FROM office_tasks t JOIN brands b ON b.id=t.brand_id AND b.tenant_id=t.tenant_id WHERE t.tenant_id=? AND (?=0 OR t.brand_id=?) ORDER BY CASE WHEN t.status IN ('queued','running','authorization') THEN 0 ELSE 1 END,t.updated_at DESC LIMIT 100');$s->execute([$tenant,$brand,$brand]);$tasks=$s->fetchAll();
// Campaign tasks assigned by the orchestrator appear on the professional's desk too.
try{$q=$db->prepare("SELECT t.id,t.worker_id,t.capability,t.status,t.updated_at,r.job_id,j.brand_id,b.name brand FROM orch_tasks t JOIN orch_runs r ON r.id=t.run_id JOIN jobs j ON j.id=r.job_id AND j.tenant_id=r.tenant_id JOIN brands b ON b.id=j.brand_id AND b.tenant_id=j.tenant_id WHERE t.tenant_id=? AND r.tenant_id=t.tenant_id AND (?=0 OR j.brand_id=?) AND (t.status IN ('ready','running','pending','failed','blocked','waiting_approval') OR t.updated_at>UTC_TIMESTAMP()-INTERVAL 2 DAY) ORDER BY CASE WHEN t.status IN ('ready','running','pending','waiting_approval','blocked') THEN 0 ELSE 1 END,t.updated_at DESC LIMIT 100");$q->execute([$tenant,$brand,$brand]);$map=['ready'=>'queued','pending'=>'pending','running'=>'running','failed'=>'failed','blocked'=>'blocked','waiting_approval'=>'authorization','done'=>'done','cancelled'=>'cancelled'];foreach($q->fetchAll() as $t)$tasks[]=['id'=>'c'.$t['id'],'orch_task'=>(int)$t['id'],'campaign'=>(int)$t['job_id'],'worker_id'=>$t['worker_id']?(int)$t['worker_id']:null,'brand_id'=>(int)$t['brand_id'],'brand'=>$t['brand'],'brief'=>'Campaña #'.(int)$t['job_id'].' · '.orch_task_label($t['capability']),'status'=>$map[$t['status']]??$t['status'],'result'=>null,'updated_at'=>$t['updated_at']];}catch(PDOException $e){/* before migration 011 */}

// Actual specialised agent runs are supplementary; an unavailable activity source must not hide the team.
$warnings=[];try{$q=$db->prepare("SELECT r.id,r.parent_run_id,r.task,r.status,r.error,r.updated_at,r.iterations,r.tool_calls,r.llm_calls,r.pending_action,a.name AS agent_name,a.office_worker_id,r.brand_id,b.name AS brand_name,m.label AS model_label,
 (SELECT s.tool FROM agent_run_steps s WHERE s.run_id=r.id AND s.tenant_id=r.tenant_id AND s.tool IS NOT NULL ORDER BY s.n DESC LIMIT 1) AS last_tool
 FROM agent_runs r JOIN agents a ON a.id=r.agent_id AND a.tenant_id=r.tenant_id
 LEFT JOIN brands b ON b.id=r.brand_id AND b.tenant_id=r.tenant_id
 LEFT JOIN agent_versions v ON v.id=r.version_id AND v.tenant_id=r.tenant_id
 LEFT JOIN ai_models m ON m.id=v.model_id
 WHERE r.tenant_id=? AND (?=0 OR r.brand_id=?) AND (r.status IN ('queued','running','waiting_approval','waiting_children','blocked') OR r.updated_at>UTC_TIMESTAMP()-INTERVAL 2 DAY)
 ORDER BY CASE WHEN r.status IN ('queued','running','waiting_approval','waiting_children','blocked') THEN 0 ELSE 1 END,r.updated_at DESC,r.id DESC LIMIT 100");
$q->execute([$tenant,$brand,$brand]);$runMap=['waiting_approval'=>'authorization','waiting_children'=>'pending','needs_review'=>'review'];
foreach($q->fetchAll() as $r){
 $pending=json_decode((string)$r['pending_action'],true)?:[];
 $tasks[]=['id'=>'a'.$r['id'],'agent_run'=>(int)$r['id'],'parent_run'=>$r['parent_run_id']?(int)$r['parent_run_id']:null,'worker_id'=>$r['office_worker_id']?(int)$r['office_worker_id']:null,'agent_name'=>$r['agent_name'],'brand'=>$r['brand_name'],'brand_id'=>(int)$r['brand_id'],'brief'=>$r['task'],'status'=>$runMap[$r['status']]??$r['status'],'model'=>$r['model_label'],'last_tool'=>$pending['tool']??$r['last_tool'],'iterations'=>(int)$r['iterations'],'tool_calls'=>(int)$r['tool_calls'],'error'=>$r['error'],'result'=>null,'updated_at'=>$r['updated_at']];
}}catch(PDOException $e){error_log('Office agent activity: '.$e->getMessage());$warnings[]='Actividad de agentes temporalmente no disponible.';}
usort($tasks,static fn($a,$b)=>strcmp((string)$b['updated_at'],(string)$a['updated_at']));
$handoffs=[];try{$q=$db->prepare("SELECT a.id AS source_task,b.id AS target_task,a.worker_id AS source_worker,b.worker_id AS target_worker,r.job_id,b.status,b.updated_at FROM orch_deps d JOIN orch_tasks a ON a.id=d.depends_on JOIN orch_tasks b ON b.id=d.task_id AND b.run_id=a.run_id AND b.tenant_id=a.tenant_id JOIN orch_runs r ON r.id=b.run_id JOIN jobs j ON j.id=r.job_id AND j.tenant_id=r.tenant_id WHERE b.tenant_id=? AND r.tenant_id=b.tenant_id AND (?=0 OR j.brand_id=?) AND a.status='done' AND b.status IN ('ready','running') AND a.worker_id IS NOT NULL AND b.worker_id IS NOT NULL AND a.worker_id<>b.worker_id ORDER BY b.updated_at DESC LIMIT 30");$q->execute([$tenant,$brand,$brand]);$handoffs=$q->fetchAll();}catch(PDOException $e){} 
$workers=team_list($db,$tenant);$bound=[];try{$q=$db->prepare("SELECT office_worker_id,id,name FROM agents WHERE tenant_id=? AND status='active' AND office_worker_id IS NOT NULL");$q->execute([$tenant]);foreach($q->fetchAll() as $a)$bound[(int)$a['office_worker_id']][]=['id'=>(int)$a['id'],'name'=>$a['name']];}catch(PDOException $e){error_log('Office specialist links: '.$e->getMessage());$warnings[]='Vínculos con especialistas temporalmente no disponibles.';}foreach($workers as &$w)$w['agents']=$bound[(int)$w['id']]??[];unset($w);
$production=['items'=>[],'spent_micros'=>0,'reserved_micros'=>0];try{require_once __DIR__.'/ProductionActivity.php';$production=production_activity($db,(int)$tenant,100,$brand);}catch(PDOException $e){error_log('Office production activity: '.$e->getMessage());$warnings[]='Actividad de producción temporalmente no disponible.';}
 return ['warnings'=>$warnings,'production'=>$production,'handoffs'=>$handoffs,'office_name'=>team_office_name($db,$tenant),'workers'=>$workers,'roles'=>team_roles(),'tasks'=>$tasks];
}
