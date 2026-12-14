<?php
declare(strict_types=1);
/** Reference floors, NOT a billing attestation. Flex GPU rates shown in the
 * RunPod console on 2026-12-14; keep higher account-specific verified rates.
 * Unknown pools require an explicit catalogue update rather than guessing.
 */
const RUNPOD_POOL_HOURLY_MICROS = ['AMPERE_24'=>750000,'AMPERE_48'=>1220000,'ADA_24'=>1340000];
const RUNPOD_POOL_PRICE_SOURCE = 'https://www.runpod.io/pricing';
function runpod_pool_floor(array $pools): int {
    if (!$pools || count($pools)>3) throw new InvalidArgumentException('No se conocen las categorías GPU del endpoint');
    $rates=[];
    foreach($pools as $pool){
        if(!is_string($pool)||!isset(RUNPOD_POOL_HOURLY_MICROS[$pool]))throw new InvalidArgumentException('Categoría GPU sin tarifa de referencia: '.(is_string($pool)?$pool:'desconocida'));
        $rates[]=RUNPOD_POOL_HOURLY_MICROS[$pool];
    }
    return intdiv(max($rates)+3599,3600);
}
/** Common GraphQL response parser for diagnostics and the pre-submit gate. */
function runpod_endpoint_rows(array $reply):array {
    if(!empty($reply['errors']))return [];
    $out=[];
    foreach($reply['data']['myself']['endpoints']??[] as $e){
        if(!is_array($e)||!is_string($e['id']??null)||!is_string($e['name']??null)||(!is_string($e['gpuIds']??null)&&!is_array($e['gpuIds']??null))
            ||!is_numeric($e['workersMin']??null)||!is_numeric($e['workersMax']??null)||!is_numeric($e['idleTimeout']??null))continue;
        $raw=is_array($e['gpuIds'])?$e['gpuIds']:explode(',',$e['gpuIds']);
        if(array_filter($raw,static fn($id)=>!is_string($id)))continue;
        $ids=array_values(array_unique(array_map('trim',$raw)));
        $out[$e['id']]=['name'=>$e['name'],'pools'=>array_values(array_filter($ids,fn($g)=>$g!==''&&$g[0]!=='-')),
            'excluded'=>array_values(array_map(fn($g)=>substr($g,1),array_filter($ids,fn($g)=>$g!==''&&$g[0]==='-'))),
            'workers_min'=>(int)$e['workersMin'],'workers_max'=>(int)$e['workersMax'],'idle_timeout'=>(int)$e['idleTimeout'],
            'gpu_count'=>is_numeric($e['gpuCount']??null)?(int)$e['gpuCount']:null];
    }
    return $out;
}
/** Raise only the proposed GPU prices; preserve all other evidence or nulls.
 * Caller must explicitly verify the full profile before persistence.
 */
function runpod_tariff_suggestion(array $profile,array $endpoint):array {
    $floor=runpod_pool_floor($endpoint['pools']??[]);
    $profile['micros_per_munit']=max((int)($profile['micros_per_munit']??0),$floor*1000000);
    $profile['overhead_micros_per_second']=max((int)($profile['overhead_micros_per_second']??0),$floor);
    if(isset($endpoint['idle_timeout']))$profile['idle_seconds']=max((int)($profile['idle_seconds']??0),(int)$endpoint['idle_timeout']);
    return $profile;
}
function runpod_assert_tariff_covers(array $profile,array $endpoint):void {
    $floor=runpod_pool_floor($endpoint['pools']??[]);
    if(($endpoint['gpu_count']??null)!==1||($endpoint['workers_min']??null)!==0||($endpoint['workers_max']??null)!==1)throw new InvalidArgumentException('RunPod exige 1 GPU por worker, 0 permanentes y máximo 1 para esta política');
    if(($profile['currency']??null)!=='USD'||($profile['unit']??null)!=='second'||($profile['micros_per_munit']??0)<$floor*1000000
        ||($profile['overhead_micros_per_second']??0)<$floor||($profile['idle_seconds']??-1)<($endpoint['idle_timeout']??PHP_INT_MAX))throw new InvalidArgumentException('La tarifa verificada no cubre todas las GPU o la inactividad configuradas (mínimo '.number_format($floor/1000000,6,'.','').' USD/s). Actualiza el perfil de costes.');
}
