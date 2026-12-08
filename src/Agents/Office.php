<?php
function office_activity(string $key,array $jobs):array {
 $stage=array_search($key,STAGES,true);$queued=0;$failed=0;$done=0;
 foreach($jobs as $j){$r=json_decode($j['results'],true)?:[];if(isset($r[$key]))$done++;if((int)$j['stage']===$stage){if($j['status']==='queued')$queued++;if($j['status']==='failed')$failed++;}}
 return ['queued'=>$queued,'failed'=>$failed,'done'=>$done,'label'=>$queued?'En cola':($failed?'Incidencias':($done?'Resultados':'Sin tareas'))];
}
