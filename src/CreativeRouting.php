<?php
declare(strict_types=1);
/** Select only authorized routes; never downgrade a reference request to text-only. */
function creative_route_rank(array $routes,string $kind,bool $reference,string $profile='balanced',string $execution='auto',array $requiredCapabilities=[],array $excluded=[]): array {
 if(!in_array($kind,['image','video','text','speech','music','sound','avatar','presentation','transcription'],true)||!in_array($profile,['economy','balanced','quality'],true))throw new InvalidArgumentException('Perfil creativo inválido');
 if(!in_array($execution,['auto','self_hosted','free_api','commercial'],true))throw new InvalidArgumentException('Modalidad de ejecución inválida');
 $eligible=[];
 foreach($routes as $id=>$r){
  if(in_array((string)$id,$excluded,true)||array_diff($requiredCapabilities,$r['capabilities']??[]))continue;
  if(($r['kind']??null)!==$kind||($r['reference']??false)!==$reference)continue;
  if(($r['authorized']??true)!==true||($r['available']??true)!==true)continue;
  $costClass=$r['cost_class']??null;
  if($costClass==='commercial'&&(($r['authorized']??false)!==true||($r['available']??false)!==true))continue;
  if($execution!=='auto'&&(($r['cost_class']??null)!==$execution||($r['authorized']??false)!==true||($r['available']??false)!==true))continue;
  $quality=max(0,min(100,(int)($r['quality']??50)));$speed=max(0,min(100,(int)($r['speed']??50)));
  // Economy prioritizes known non-billable routes, not merely fast routes. Actual quota and spending are still checked by the worker.
  $costPriority=$profile==='economy'&&in_array($costClass,['self_hosted','free_api'],true)&&($r['authorized']??false)===true&&($r['available']??false)===true?1000:0;
  $eligible[$id]=$costPriority+match($profile){'economy'=>2*$speed+$quality,'quality'=>3*$quality+$speed,default=>2*$quality+$speed} - max(0,(float)($r['fit_penalty']??0));
 }
 ksort($eligible);arsort($eligible,SORT_NUMERIC);return array_map('strval',array_keys($eligible));
}

function creative_route_select(array $routes,string $kind,bool $reference,string $profile='balanced',string $execution='auto'): string {
 return creative_route_rank($routes,$kind,$reference,$profile,$execution)[0]??throw new RuntimeException('No hay motor autorizado compatible con este encargo. No se realizará ningún cargo ni se sustituirá el formato.');
}
/** Safe failover before dispatch only. The probe must be read-only. */
function creative_route_preflight(array $ranked,callable $probe,int $limit=2):?string {
 foreach(array_slice($ranked,0,max(1,min(3,$limit))) as $id){
  try{if($probe($id)===true)return $id;}catch(Throwable){}
 }
 return null;
}
