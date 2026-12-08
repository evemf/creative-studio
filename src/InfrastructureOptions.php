<?php
declare(strict_types=1);
function infrastructure_options(): array {
 return [
 ['name'=>'Hugging Face CPU Basic','rate'=>0,'mode'=>'Pruebas CPU propias','url'=>'https://huggingface.co/pricing','production'=>false],
 ['name'=>'Hugging Face ZeroGPU','rate'=>0,'mode'=>'Pruebas sujetas a cuotas y condiciones','url'=>'https://huggingface.co/docs/hub/spaces-zerogpu','production'=>false],
 ['name'=>'RunPod Serverless 24 GB','rate'=>75,'mode'=>'Recomendado bajo demanda; bloqueado en Free First','url'=>'https://www.runpod.io/product/serverless','production'=>true],
 ['name'=>'RunPod Pod A5000','rate'=>27,'mode'=>'Lotes; detener y eliminar recursos al terminar','url'=>'https://www.runpod.io/pricing','production'=>true],
 ['name'=>'Vast.ai','rate'=>null,'mode'=>'Alternativa; revisar host, región y almacenamiento','url'=>'https://vast.ai/products/gpu-cloud','production'=>true],
 ];
}
function infrastructure_estimate(int $hourCents,int $jobs,int $seconds,int $overheadSeconds): int {
 if($hourCents<0||$hourCents>100000||$jobs<1||$jobs>100000||$seconds<1||$seconds>3600||$overheadSeconds<0||$overheadSeconds>86400) throw new InvalidArgumentException('Estimación inválida');
 return (int)ceil($hourCents*($jobs*$seconds+$overheadSeconds)/3600);
}
