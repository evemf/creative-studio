<?php
declare(strict_types=1);
function team_roles():array{return agent_registry()+['voice'=>['Especialista de voz','Grabación y recursos vocales','Grabación, perfiles autorizados y narraciones; síntesis según motor y presupuesto'],'designer'=>['Diseñador de marca','Branding y merchandising','Arte final, identidad y mockups de producto'],'social'=>['Inteligencia social','Investigación competitiva','Observatorio de perfiles profesionales'],'paid_media'=>['Director de publicidad digital','Meta Ads y experimentación','Estrategia, campañas en borrador, estadísticas y coordinación del equipo']];}
function team_name(string $name):string {
 $name=trim($name); if($name==='' || !preg_match('/^[^\p{C}]{1,100}$/u',$name))throw new InvalidArgumentException('Introduce un nombre válido de hasta 100 caracteres');return $name;
}
function team_office_name(PDO $db,int $tenant):string{$s=$db->prepare('SELECT COALESCE(o.name,t.name) FROM tenants t LEFT JOIN office_identity o ON o.tenant_id=t.id WHERE t.id=?');$s->execute([$tenant]);return (string)$s->fetchColumn();}
function team_position(int $slot):array{return [$slot%5,intdiv($slot,5)];}
/** Personalised characters are unique per active tenant; neutrals are overflow only. */
function team_avatar_names():array{return [1=>'Eve',2=>'Gina',3=>'Miriam',4=>'Laura',5=>'Laia',6=>'Eloy',7=>'Aleix',8=>'Toni',9=>'Sergi',10=>'Gerard',11=>'Neutro',12=>'Neutro azul',13=>'Tyshae'];}
/** Characters with a face: one per tenant. 11 and 12 are the reusable neutrals, so never compare with <=10. */
function team_avatar_neutral(int $avatar):bool{return $avatar===11||$avatar===12;}
function team_avatar_personal():array{return array_values(array_filter(array_keys(team_avatar_names()),static fn($n)=>!team_avatar_neutral($n)));}
function team_avatar_default(string $role):int{return ['strategy'=>1,'research'=>3,'script'=>4,'copy'=>7,'creative'=>6,'media'=>5,'quality'=>8,'publisher'=>9,'analytics'=>10,'voice'=>11,'designer'=>12,'social'=>2,'paid_media'=>13][$role]??11;}
function team_avatar_allocate(array $rows):array{
 $assigned=[];$used=[];$overflow=[];$personal=team_avatar_personal();$names=team_avatar_names();
 // Preserve existing personalised choices first, preferring the native role on a collision.
 usort($rows,static fn($a,$b)=>((int)((int)($b['avatar']??0)===team_avatar_default($b['role']))<=>(int)((int)($a['avatar']??0)===team_avatar_default($a['role'])))?:((int)$a['id']<=>(int)$b['id']));
 foreach($rows as $w){$id=(int)$w['id'];$n=(int)($w['avatar']??0);if(!in_array($n,$personal,true)||isset($used[$n])){$overflow[]=$w;continue;}$assigned[$id]=$n;$used[$n]=true;}
 // A professional already named after a free character gets that character.
 foreach($overflow as $w){$n=array_search(mb_strtolower(trim((string)($w['name']??''))),array_map('mb_strtolower',$names),true);if($n!==false&&in_array($n,$personal,true)&&!isset($used[$n])){$assigned[(int)$w['id']]=$n;$used[$n]=true;}}
 foreach($overflow as $w){if(isset($assigned[(int)$w['id']]))continue;$n=team_avatar_default($w['role']);if(in_array($n,$personal,true)&&!isset($used[$n])){$assigned[(int)$w['id']]=$n;$used[$n]=true;}}
 $neutral=0;foreach($overflow as $w){$id=(int)$w['id'];if(isset($assigned[$id]))continue;$free=array_values(array_filter($personal,static fn($p)=>!isset($used[$p])));if($free){$n=$free[0];$used[$n]=true;}else{$old=(int)($w['avatar']??0);$n=team_avatar_neutral($old)?$old:11+($neutral++%2);}$assigned[$id]=$n;}
 return $assigned;
}
function team_avatar_reconcile(PDO $db,int $tenant):void{
 $rows=team_list($db,$tenant);$assigned=team_avatar_allocate($rows);
 $q=$db->prepare('UPDATE office_workers SET avatar=?,name=? WHERE tenant_id=? AND id=? AND active=1');
 $roles=team_roles();$names=team_avatar_names();
 foreach($rows as $w){$n=$assigned[(int)$w['id']];
  // Persist the initial cast name; changing the avatar later must not rename a professional.
  // An automatic neutral name follows the professional when a real character becomes available.
  $automatic=$w['name']===$roles[$w['role']][0]||(!team_avatar_neutral($n)&&team_avatar_neutral((int)($w['avatar']??0))&&$w['name']===$names[(int)$w['avatar']]);
  $name=$automatic?($names[$n]??$w['name']):$w['name'];
  if((int)($w['avatar']??0)!==$n||$name!==$w['name'])$q->execute([$n,$name,$tenant,$w['id']]);
 }
}
function team_init(PDO $db,int $tenant):void{
 $db->beginTransaction();try{$q=$db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$q->execute([$tenant]);$q=$db->prepare('SELECT slot,seed_key,active FROM office_workers WHERE tenant_id=?');$q->execute([$tenant]);$used=[];$seed=[];foreach($q->fetchAll() as $r){if($r['active'])$used[(int)$r['slot']]=true;if($r['seed_key']!==null)$seed[$r['seed_key']]=true;}$s=$db->prepare('INSERT IGNORE INTO office_workers(tenant_id,role,name,slot,seed_key) VALUES(?,?,?,?,?)');foreach(team_roles() as $role=>$info){if(isset($seed[$role]))continue;$i=0;while(isset($used[$i]))$i++;if($i>=40)break;$s->execute([$tenant,$role,$info[0],$i,$role]);$used[$i]=true;}team_avatar_reconcile($db,$tenant);$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}
}
function team_list(PDO $db,int $tenant):array{$s=$db->prepare('SELECT id,role,name,slot,avatar,shirt_color FROM office_workers WHERE tenant_id=? AND active=1 ORDER BY slot,id');$s->execute([$tenant]);return $s->fetchAll();}
/** Copy the current specialist configuration, not its memory, runs or campaign binding.
 * Must run within the office transaction; the caller authenticates the operator.
 */
function team_clone_specialist(PDO $db,int $tenant,int $sourceWorker,int $newWorker,string $name,int $user):void {
 require_once __DIR__.'/AgentBuilder.php';
 $q=$db->prepare("SELECT id FROM agents WHERE tenant_id=? AND office_worker_id=? AND status='active' ORDER BY id");
 $q->execute([$tenant,$sourceWorker]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
 if(!$ids)return;
 if(count($ids)!==1)throw new InvalidArgumentException('El puesto tiene varios especialistas; selecciona un especialista inequívoco antes de clonarlo');
 $q=$db->prepare('SELECT 1 FROM users WHERE id=? AND active=1 AND platform_admin=1');
 $q->execute([$user]);if(!$q->fetchColumn())throw new InvalidArgumentException('Solo la administración puede clonar especialistas IA');
 $source=agent_get($db,$tenant,(int)$ids[0]);
 if(!$source||!$source['version']||agency_internal_key($source['agent_key']))throw new InvalidArgumentException('El especialista creativo no tiene una versión disponible');
 $cfg=agent_config_validate($db,$tenant,$source['version']);
 $key='clone-'.$source['id'].'-'.$newWorker;
 $db->prepare('INSERT INTO agents(tenant_id,agent_key,name,specialty,description,office_worker_id,created_by) VALUES(?,?,?,?,?,?,?)')
    ->execute([$tenant,$key,$name,$source['specialty'],$source['description'],$newWorker,$user]);
 $id=(int)$db->lastInsertId();
 $version=agent_insert_version($db,$tenant,$id,1,$cfg,$user,'Clon de '.$source['agent_key'].' · versión '.$source['version']['version']);
 $db->prepare('UPDATE agents SET current_version_id=? WHERE tenant_id=? AND id=?')->execute([$version,$tenant,$id]);
 audit($db,$user,$tenant,'agent.create','agent:'.$id,['key'=>$key,'cloned_from'=>(int)$source['id'],'source_version'=>(int)$source['version']['id']]);
}
function team_change(PDO $db,int $tenant,array $p,int $user=0):void{
 $db->beginTransaction();try{$s=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Cliente no disponible');$rows=team_list($db,$tenant);$by=[];$slots=[];foreach($rows as $r){$by[$r['id']]=$r;$slots[$r['slot']]=$r['id'];}$id=(int)($p['id']??0);$a=$p['action']??'';
 if($a==='hire'){ $role=(string)($p['role']??'');$roles=team_roles();if(!isset($roles[$role])||count($rows)>=40)throw new InvalidArgumentException('Especialidad o límite no válido');$slot=0;while(isset($slots[$slot]))$slot++;$name=trim((string)($p['name']??''))?:$roles[$role][0];$name=team_name($name);$db->prepare('INSERT INTO office_workers(tenant_id,role,name,slot) VALUES(?,?,?,?)')->execute([$tenant,$role,$name,$slot]);}
 elseif($a==='clone'){if(!isset($by[$id])||count($rows)>=40)throw new InvalidArgumentException('Agente no disponible o límite alcanzado');$w=$by[$id];$slot=0;while(isset($slots[$slot]))$slot++;$name=team_name((string)($p['name']??$w['name']));$avatar=11;$db->prepare('INSERT INTO office_workers(tenant_id,role,name,slot,avatar,shirt_color) VALUES(?,?,?,?,?,?)')->execute([$tenant,$w['role'],$name,$slot,$avatar,$w['shirt_color']]);$newWorker=(int)$db->lastInsertId();team_clone_specialist($db,$tenant,$id,$newWorker,$name,$user);}
 elseif($a==='shirt'){if(!isset($by[$id]))throw new InvalidArgumentException('Agente no disponible');$color=(string)($p['color']??'');if(!preg_match('/^#[0-9a-fA-F]{6}$/D',$color))throw new InvalidArgumentException('Color no válido');$db->prepare('UPDATE office_workers SET shirt_color=? WHERE tenant_id=? AND id=?')->execute([$color,$tenant,$id]);}
 elseif($a==='rename_office'){$db->prepare('INSERT INTO office_identity(tenant_id,name) VALUES(?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)')->execute([$tenant,team_name((string)($p['name']??''))]);}
 elseif($a==='avatar'){ $v=filter_var($p['avatar']??null,FILTER_VALIDATE_INT);if(!isset($by[$id])||$v===false||!isset(team_avatar_names()[$v]))throw new InvalidArgumentException('Personaje no válido');$occupied=[];foreach($rows as $w)if((int)$w['id']!==$id&&in_array((int)$w['avatar'],team_avatar_personal(),true))$occupied[(int)$w['avatar']]=true;if(!team_avatar_neutral($v)&&isset($occupied[$v]))throw new InvalidArgumentException('Este personaje ya está asignado a otro profesional');if(team_avatar_neutral($v)&&count($occupied)<count(team_avatar_personal()))throw new InvalidArgumentException('Primero utiliza todos los personajes personalizados disponibles');$db->prepare('UPDATE office_workers SET avatar=? WHERE tenant_id=? AND id=?')->execute([$v,$tenant,$id]);}
 elseif($a==='rename'){if(!isset($by[$id]))throw new InvalidArgumentException('Agente no disponible');$db->prepare('UPDATE office_workers SET name=? WHERE tenant_id=? AND id=?')->execute([team_name((string)($p['name']??'')),$tenant,$id]);}
 elseif($a==='move'){ $slot=filter_var($p['slot']??null,FILTER_VALIDATE_INT);if(!isset($by[$id])||$slot===false||$slot<0||$slot>=40)throw new InvalidArgumentException('Puesto no válido');$old=$by[$id]['slot'];$s=$db->prepare('UPDATE office_workers SET slot=? WHERE id=? AND tenant_id=?');if(isset($slots[$slot])&&$slots[$slot]!=$id)$s->execute([$old,$slots[$slot],$tenant]);$s->execute([$slot,$id,$tenant]);}
 elseif($a==='retire'){if(!isset($by[$id]))throw new InvalidArgumentException('Agente no disponible');$s=$db->prepare("SELECT COUNT(*) FROM office_tasks WHERE tenant_id=? AND worker_id=? AND status IN ('queued','running')");$s->execute([$tenant,$id]);if($s->fetchColumn())throw new InvalidArgumentException('Tiene tareas pendientes');$db->prepare('UPDATE office_workers SET active=0 WHERE tenant_id=? AND id=?')->execute([$tenant,$id]);}
 elseif(in_array($a,['retry','cancel'],true)){ $task=(int)($p['task']??0);$from=$a==='retry'?'failed':'queued';$to=$a==='retry'?'queued':'cancelled';$s=$db->prepare('UPDATE office_tasks SET status=?,result=NULL WHERE id=? AND tenant_id=? AND status=? AND worker_id IN (SELECT id FROM office_workers WHERE tenant_id=? AND active=1)');$s->execute([$to,$task,$tenant,$from,$tenant]);if(!$s->rowCount())throw new InvalidArgumentException('Encargo no disponible');} else throw new InvalidArgumentException('Acción no válida');team_avatar_reconcile($db,$tenant);$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}}
/** Direct office requests must use the bound real specialist, not a legacy text-only persona. */
function team_agent_enqueue(PDO $db,int $tenant,int $user,array $p):?int {
 require_once __DIR__.'/AgentRuntime.php';require_once __DIR__.'/BrandAccess.php';
 $s=$db->prepare("SELECT a.id FROM agents a JOIN office_workers w ON w.id=a.office_worker_id AND w.tenant_id=a.tenant_id WHERE a.tenant_id=? AND w.id=? AND w.active=1 AND a.status='active' AND a.agent_key NOT LIKE 'internal-%' ORDER BY a.id");
 $s->execute([$tenant,(int)($p['id']??0)]);$ids=$s->fetchAll(PDO::FETCH_COLUMN);
 if(count($ids)>1)throw new InvalidArgumentException('Hay varios agentes vinculados al puesto. Selecciona el especialista en Agentes IA.');
 if(!$ids)return null;
 $brand=(int)($p['brand']??0);if(!$brand||!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Selecciona una marca autorizada');
 return agent_run_create($db,$tenant,(int)$ids[0],$user,(string)($p['brief']??''),$brand);
}

/** Operator-only provisioning. Reuses existing specialists and never overwrites their versions. */
function team_activate_specialists(PDO $db,int $tenant,int $user):array {
 require_once __DIR__.'/AgentBuilder.php';
 $q=$db->prepare('SELECT 1 FROM users WHERE id=? AND active=1 AND platform_admin=1');$q->execute([$user]);if(!$q->fetchColumn())throw new InvalidArgumentException('Solo la titular de la plataforma puede configurar motores y especialistas');
 $models=agent_available_models($db,$tenant);
 $models=array_values(array_filter($models,fn($m)=>$m['provider']==='ollama'&&$m['cost_class']==='self_hosted'));
 if(!$models)throw new InvalidArgumentException('Habilita primero un modelo de texto local en el catálogo de Ollama');
 usort($models,fn($a,$b)=>($b['model']==='qwen3.5:9b')<=>($a['model']==='qwen3.5:9b'));
 $map=['strategy'=>'strategist','research'=>'researcher','script'=>'scriptwriter','copy'=>'copywriter','creative'=>'creative_director','media'=>'multimedia_producer','quality'=>'reviewer','designer'=>'brand_designer','voice'=>'voice_specialist','publisher'=>'publication_specialist','analytics'=>'analytics_specialist','social'=>'social_specialist','paid_media'=>'paid_media_director'];
 $created=[];$existing=[];$stages=['strategy'=>'strategy','script'=>'script','copy'=>'copy','creative'=>'creative','quality'=>'review'];
 $lock='studio_specialists_'.$tenant;$l=$db->prepare('SELECT GET_LOCK(?,0)');$l->execute([$lock]);if((int)$l->fetchColumn()!==1)throw new RuntimeException('Activación ya en curso');
 try{foreach(team_list($db,$tenant) as $w){
  $tpl=$map[$w['role']]??null;if(!$tpl)continue;
  $q=$db->prepare("SELECT id FROM agents WHERE tenant_id=? AND office_worker_id=? AND status='active' LIMIT 1");$q->execute([$tenant,$w['id']]);
  $key=str_replace('_','-',$tpl).'-office-'.$w['id'];$stage=$stages[$w['role']]??null;
  if($id=$q->fetchColumn()){$id=(int)$id;$existing[]=$id;}
  else{
   $name=$w['name']===team_roles()[$w['role']][0]?(team_avatar_names()[(int)$w['avatar']]??$w['name']):$w['name'];
   $id=agent_from_template($db,$tenant,$user,$tpl,(int)$models[0]['id'],['agent_key'=>$key,'name'=>$name,'office_worker_id'=>(int)$w['id'],'fallback_model_ids'=>array_map(fn($m)=>(int)$m['id'],array_slice($models,1,3))]);
   $created[]=$id;
  }
  // Fill an unassigned campaign stage only for auto-provisioned agents; never replace a manual binding.
  if($stage){$bind=$db->prepare("UPDATE agents a LEFT JOIN agents occupied ON occupied.tenant_id=a.tenant_id AND occupied.stage=? SET a.stage=? WHERE a.id=? AND a.tenant_id=? AND a.agent_key=? AND a.stage IS NULL AND occupied.id IS NULL");
   try{$bind->execute([$stage,$stage,$id,$tenant,$key]);if($bind->rowCount())audit($db,$user,$tenant,'agent.stage','agent:'.$id,['stage'=>$stage,'source'=>'office_activation']);}
   catch(PDOException $e){if($e->getCode()!=='23000')throw $e;}
  }
 }
 return ['created'=>$created,'existing'=>$existing];
 }finally{$l=$db->prepare('SELECT RELEASE_LOCK(?)');$l->execute([$lock]);}
}
function team_enqueue(PDO $db,int $tenant,array $p):void{$s=$db->prepare("INSERT INTO office_tasks(tenant_id,worker_id,brand_id,brief) SELECT w.tenant_id,w.id,b.id,? FROM office_workers w JOIN brands b ON b.tenant_id=w.tenant_id WHERE w.tenant_id=? AND w.id=? AND w.active=1 AND b.id=? AND w.role IN ('strategy','research','script','copy','creative')");$brief=trim((string)($p['brief']??''));if(!$brief||strlen($brief)>20000)throw new InvalidArgumentException('Encargo no válido');$s->execute([$brief,$tenant,(int)($p['id']??0),(int)($p['brand']??0)]);if(!$s->rowCount())throw new InvalidArgumentException('Especialidad no disponible para ejecución directa');}
function team_work(PDO $db):void{
 $q=$db->query("SELECT t.*,w.role,b.name,b.context FROM office_tasks t JOIN office_workers w ON w.id=t.worker_id AND w.tenant_id=t.tenant_id JOIN brands b ON b.id=t.brand_id AND b.tenant_id=t.tenant_id JOIN tenants n ON n.id=t.tenant_id AND n.active=1 WHERE (t.status='queued' OR (t.status='running' AND t.updated_at < NOW()-INTERVAL 10 MINUTE)) AND NOT EXISTS (SELECT 1 FROM office_tasks earlier WHERE earlier.worker_id=t.worker_id AND earlier.id<t.id AND earlier.status IN ('queued','running')) ORDER BY t.id LIMIT 32");$t=null;foreach($q->fetchAll() as $candidate){$lock='studio_worker_'.$candidate['worker_id'];$s=$db->prepare('SELECT GET_LOCK(?,0)');$s->execute([$lock]);if($s->fetchColumn()){$t=$candidate;break;}}if(!$t)return;try{$s=$db->prepare("UPDATE office_tasks SET status='running' WHERE id=? AND (status='queued' OR (status='running' AND updated_at < NOW()-INTERVAL 10 MINUTE))");$s->execute([$t['id']]);if(!$s->rowCount())return;try{$c=studio_config();$c['reserve_attempt']=fn()=>reserve_call($db,(int)$t['tenant_id'],$c);$c['tenant']=(int)$t['tenant_id'];$c['task_ref']='task:'.$t['id'];$c['engine']=intelligence_engine($db,(int)$t['tenant_id'],$c);$ctx=['brand'=>$t['name'],'context'=>$t['context'],'brief'=>$t['brief'],'approved_preferences'=>learning_notes($db,(int)$t['tenant_id'],(int)$t['brand_id'],$t['role'])];if($t['role']==='research')$ctx['previous']['strategy']['pillars']=[$t['brief']];$q=$db->prepare('SELECT id,original_name,mime FROM brand_resources WHERE tenant_id=? AND brand_id=? ORDER BY id DESC LIMIT 30');$q->execute([$t['tenant_id'],$t['brand_id']]);$ctx['resources']=$q->fetchAll();$r=agent($t['role'],$ctx,$c);$db->prepare("UPDATE office_tasks SET status='done',result=? WHERE id=?")->execute([json_encode($r,JSON_THROW_ON_ERROR),$t['id']]);}catch(AuthorizationRequired $e){$db->prepare("UPDATE office_tasks SET status='authorization',result=? WHERE id=?")->execute([json_encode(['status'=>'authorization','message'=>$e->getMessage(),'estimated'=>money($e->estimatedMicros)],JSON_THROW_ON_ERROR),$t['id']]);}catch(Throwable $e){$db->prepare("UPDATE office_tasks SET status='failed',result=? WHERE id=?")->execute([json_encode(['status'=>'failed','message'=>function_exists('worker_error_message')?worker_error_message($e):'Error'],JSON_THROW_ON_ERROR),$t['id']]);}}finally{$s=$db->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$lock]);}}
