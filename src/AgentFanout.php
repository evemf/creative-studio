<?php
declare(strict_types=1);
/** Bounded asynchronous planning. Reuses agent_runs, leases, tenant scoping and existing workers. */
function agent_parallel_assignments(mixed $v):array {
    if(!is_array($v)||!array_is_list($v)||count($v)<2||count($v)>3)throw new InvalidArgumentException('Delega entre dos y tres encargos independientes');
    $out=[];$seen=[];
    foreach($v as $a){
        if(!is_array($a)||array_diff(array_keys($a),['agent_key','task','context']))throw new InvalidArgumentException('Encargo de equipo inválido');
        $key=$a['agent_key']??null;$task=$a['task']??null;$context=$a['context']??'';
        if(!is_string($key)||!preg_match('/^[a-z0-9][a-z0-9_-]{1,58}[a-z0-9]$/D',$key)||isset($seen[$key]))throw new InvalidArgumentException('Cada encargo debe tener un especialista distinto');
        if(!is_string($task)||!is_string($context)||!preg_match('//u',$task.$context)||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$task.$context)||mb_strlen(trim($task))<3||mb_strlen($task)>3000||mb_strlen($context)>3000)throw new InvalidArgumentException('Describe cada encargo y su contexto (máximo 3000 caracteres por campo)');
        $seen[$key]=true;$out[]=['agent_key'=>$key,'task'=>trim($task),'context'=>trim($context)];
    }
    return $out;
}
function agent_parallel_enqueue(PDO $db,array $run,array $agent,array $assignments):array {
    $tenant=(int)$run['tenant_id'];$brand=(int)$run['brand_id'];$parent=(int)$run['id'];
    $assignments=agent_parallel_assignments($assignments);
    if($run['parent_run_id']!==null)throw new InvalidArgumentException('Solo una ejecución principal puede lanzar un equipo paralelo');
    paid_media_assert_brand($db,$tenant,$brand);
    if(!paid_media_local_agent($db,$tenant,$agent['version']))throw new InvalidArgumentException('La planificación paralela requiere un modelo Ollama local');
    $db->beginTransaction();
    try{
        $q=$db->prepare("SELECT * FROM agent_runs WHERE id=? AND tenant_id=? AND status='running' FOR UPDATE");
        $q->execute([$parent,$tenant]);$current=$q->fetch();
        if(!$current||$current['pending_action']!==null)throw new InvalidArgumentException('El encargo principal ya no está disponible');
        $q=$db->prepare('SELECT COUNT(*) FROM agent_runs WHERE parent_run_id=? AND tenant_id=?');$q->execute([$parent,$tenant]);
        if((int)$q->fetchColumn()+count($assignments)>AGENT_DELEGATIONS_PER_RUN)throw new InvalidArgumentException('Límite total de delegaciones alcanzado');
        $allowed=$agent['version']['permissions']['delegate_to']??[];$targets=[];
        $q=$db->prepare('SELECT 1 FROM office_workers WHERE tenant_id=? AND id=? AND active=1');
        foreach($assignments as $a){
            $target=agent_by_key($db,$tenant,$a['agent_key']);
            if(!$target||$target['status']!=='active'||!$target['version']||(int)$target['id']===(int)$run['agent_id']||($allowed&&!in_array($a['agent_key'],$allowed,true))||!paid_media_local_agent($db,$tenant,$target['version']))throw new InvalidArgumentException('Especialista no autorizado o no local: '.$a['agent_key']);
            $q->execute([$tenant,$target['office_worker_id']??0]);if(!$q->fetchColumn())throw new InvalidArgumentException('El especialista no tiene un puesto activo en la oficina');
            $targets[]=$target;
        }
        $q=$db->prepare('SELECT COALESCE(MAX(n),0)+1 FROM agent_run_steps WHERE run_id=?');$q->execute([$parent]);$n=(int)$q->fetchColumn();
        $children=[];
        foreach($assignments as $i=>$a){
            $children[]=agent_run_create($db,$tenant,(int)$targets[$i]['id'],(int)$run['requested_by'],$a['task'],$brand,
                ['delegated_by'=>$agent['agent_key'],'context'=>$a['context'],'parallel_planning'=>true], 'parallel:'.$parent.':'.$n.':'.$i,$parent);
        }
        agent_step($db,$current,'tool_call','delegate_team',['assignments'=>$assignments],null);
        $db->prepare("UPDATE agent_runs SET status='waiting_children',pending_action=?,lease_expires_at=NULL,tool_calls=tool_calls+1 WHERE id=? AND tenant_id=? AND status='running'")
            ->execute([json_encode(['tool'=>'delegate_team','child_runs'=>$children],JSON_THROW_ON_ERROR),$parent,$tenant]);
        $db->commit();return $children;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function agent_parallel_wake(PDO $db):void {
    // All children of this parent (including prior batches) must have reached an actual terminal state.
    $db->exec("UPDATE agent_runs p JOIN agent_runs c ON c.parent_run_id=p.id AND c.tenant_id=p.tenant_id
        LEFT JOIN agent_runs x ON x.parent_run_id=p.id AND x.tenant_id=p.tenant_id AND x.status NOT IN ('done','needs_review','failed','blocked','cancelled')
        SET p.status='queued' WHERE p.status='waiting_children' AND JSON_UNQUOTE(JSON_EXTRACT(p.pending_action,'$.tool'))='delegate_team' AND x.id IS NULL");
}
function agent_parallel_resume(PDO $db,array $run,array $pending):string {
    $tenant=(int)$run['tenant_id'];$parent=(int)$run['id'];$ids=$pending['child_runs']??[];
    if(!is_array($ids)||count($ids)<2||count($ids)>3)throw new RuntimeException('Estado de equipo inválido');
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT * FROM agent_runs WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$parent,$tenant]);$current=$q->fetch();
        if(!$current||$current['status']==='cancelled'){$db->commit();return 'cancelled';}
        if($current['status']!=='running')throw new RuntimeException('El coordinador no tiene una ejecución activa');
        $q=$db->prepare('SELECT id,status FROM agent_runs WHERE id=? AND tenant_id=? AND parent_run_id=?');
        $results=[];
        foreach($ids as $id){$q->execute([(int)$id,$tenant,$parent]);$c=$q->fetch();if(!$c)throw new RuntimeException('Subtarea no disponible');
            if(!in_array($c['status'],['done','needs_review','failed','blocked','cancelled'],true)){
                $db->prepare("UPDATE agent_runs SET status='waiting_children',lease_expires_at=NULL WHERE id=?")->execute([$parent]);$db->commit();return 'waiting_children';
            }
            $results[]=agent_child_result($db,$tenant,(int)$id);
        }
        foreach($results as $r)agent_step($db,$current,'tool_result','delegate_team',['child_run'=>$r['child_run']],$r,$r['status']==='done');
        $db->prepare('UPDATE agent_runs SET pending_action=NULL WHERE id=? AND tenant_id=?')->execute([$parent,$tenant]);
        $db->commit();return 'running';
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
