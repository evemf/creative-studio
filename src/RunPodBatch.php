<?php
declare(strict_types=1);
require_once __DIR__.'/ModelOperations.php';
require_once __DIR__.'/SpendOverview.php';

function runpod_batch_candidates(PDO $db,array $live):array {
 $out=[];
 foreach(['tts','sfx','music','video'] as $cap){
  $ep=gpu_endpoints($db,$cap)[0]??null;
  if(!$ep){$out[$cap]=['error'=>'No hay endpoint habilitado'];continue;}
  $remote=$live[$ep['endpoint_ref']]??null;
  $row=['id'=>(int)$ep['id'],'label'=>$ep['label'],'model'=>$ep['model'],'remote'=>$remote,'units'=>model_operations_specs()[$cap]['units'],'error'=>null,'rate'=>null];
  try{
   if(!$remote)throw new InvalidArgumentException('Configuración remota no disponible');
   $floor=runpod_pool_floor($remote['pools']);
   if($remote['gpu_count']!==1||$remote['workers_min']!==0||$remote['workers_max']!==1)throw new InvalidArgumentException('Requiere 1 GPU, 0 workers permanentes y máximo 1');
   $row['rate']=max($floor,(int)$ep['price_micros_per_second']);
  }catch(InvalidArgumentException $e){$row['error']=$e->getMessage();}
  $out[$cap]=$row;
 }
 return $out;
}
/** Re-read remote configuration on save and reject stale identities. */
function runpod_batch_plan(PDO $db,array $live,array $selected,array $rates,array $terms):array {
 $rows=runpod_batch_candidates($db,$live);$plan=[];
 foreach($selected as $cap=>$id){
  if(!isset($rows[$cap]['id'])||(string)$rows[$cap]['id']!==(string)$id||$rows[$cap]['error'])throw new InvalidArgumentException('Endpoint cambiado o no preparado: '.$cap);
  $row=$rows[$cap];
  if(!isset($rates[$cap])||!is_string($rates[$cap]))throw new InvalidArgumentException('Falta el precio de '.$cap);
  $profile=runpod_confirmed_batch_profile($terms,$row['remote'],money_parse($rates[$cap]),$row['units']);
  $quote=spend_quote_build('runpod',$row['model'],$cap,$profile,$row['units'],gmdate('Y-m-d'),RUNPOD_POOL_PRICE_SOURCE);
  $plan[$cap]=['model'=>$row['model'],'profile'=>$profile,'quote'=>$quote];
 }
 if(!$plan)throw new InvalidArgumentException('Selecciona al menos un endpoint');
 return $plan;
}
function runpod_batch_save(PDO $db,array $plan,int $actor):void {
 $guard=new SpendGuard($db);$db->beginTransaction();
 try{foreach($plan as $cap=>$r)$guard->setProfile('runpod',$r['model'],$cap,$r['profile'],RUNPOD_POOL_PRICE_SOURCE,gmdate('Y-m-d'),$actor);$db->commit();}
 catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
