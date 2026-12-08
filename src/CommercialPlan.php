<?php
declare(strict_types=1);
/** Planning only: never charges a customer or authorizes a provider. All values in one currency. */
function commercial_plan(int $clients,int $fee,int $fixed,int $gpuSeconds,int $hourRate,int $otherPerClient,int $marginBps): array {
 if($clients<1||$clients>10000||min($fee,$fixed,$gpuSeconds,$hourRate,$otherPerClient,$marginBps)<0||$marginBps>=10000||max($fee,$fixed,$hourRate,$otherPerClient)>10000000||$gpuSeconds>2678400)throw new InvalidArgumentException('Valores fuera de rango');
 $gpu=intdiv($gpuSeconds*$hourRate+3599,3600);$cost=$fixed+$clients*($gpu+$otherPerClient);$revenue=$clients*$fee;
 return ['gpu_per_client'=>$gpu,'cost'=>$cost,'revenue'=>$revenue,'profit'=>$revenue-$cost,'minimum_fee'=>intdiv($cost*10000+$clients*(10000-$marginBps)-1,$clients*(10000-$marginBps))];
}
