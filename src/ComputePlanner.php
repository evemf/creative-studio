<?php
declare(strict_types=1);
/** Advisory compute routing only. Never submits work or authorizes spending. */
final class ComputePlanner {
 public const PILOT_CAP_MICROS=10000000;
 public const RESERVE_MICROS=2000000;
 public static function plan(string $operation, array $routes, int $balanceMicros, int $spentOrReservedMicros, bool $ceilingVerified, bool $zeroCostOnly=false): array {
  if(!in_array($operation,['image','video','avatar_motion','lip_sync','voice','composition','transcription','text','sound','music','coding'],true)) throw new InvalidArgumentException('Operación desconocida');
  if($balanceMicros<0||$spentOrReservedMicros<0) throw new InvalidArgumentException('Presupuesto inválido');
  $available=max(0,min($balanceMicros-self::RESERVE_MICROS,self::PILOT_CAP_MICROS-self::RESERVE_MICROS-$spentOrReservedMicros));
  $eligible=[];
  foreach($routes as $r){
   if(!is_array($r)||($r['operation']??null)!==$operation||($r['license_verified']??false)!==true||($r['benchmark_passed']??false)!==true||($r['enabled']??false)!==true)continue;
   $cost=$r['max_micros']??null;
   if(!is_int($cost)||$cost<0||!is_string($r['id']??null)||$r['id']==='')continue;
   $kind=$r['kind']??null;
   if(!in_array($kind,['reuse','cpu','free_api','gpu_serverless'],true))continue;
   if($zeroCostOnly&&$kind==='gpu_serverless')continue;
   if($kind==='gpu_serverless'&&(!$ceilingVerified||$cost===0||$cost>$available||($r['scale_to_zero']??false)!==true))continue;
   if($kind!=='gpu_serverless'&&$cost!==0)continue;
   if($kind==='free_api'&&($r['free_ceiling_verified']??false)!==true)continue;
   if($kind==='reuse'&&($r['tenant_asset_verified']??false)!==true)continue;
   $eligible[]=$r;
  }
  $priority=['reuse'=>0,'cpu'=>1,'free_api'=>2,'gpu_serverless'=>3];
  usort($eligible,static fn($a,$b)=>[$priority[$a['kind']],$a['max_micros'],$a['id']]<=>[$priority[$b['kind']],$b['max_micros'],$b['id']]);
  return ['status'=>$eligible?'candidate':'blocked','route'=>$eligible[0]??null,'available_micros'=>$available,'execution_authorized'=>false,'reason'=>$eligible?'Requiere validación y reserva transaccional antes de ejecutar.':'No hay ruta validada compatible con el presupuesto.'];
 }
}
