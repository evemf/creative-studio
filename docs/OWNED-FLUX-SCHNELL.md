# FLUX.1 schnell propio (alternativa de generación de imágenes)
Modelo: https://huggingface.co/black-forest-labs/FLUX.1-schnell (Apache-2.0). Texto a imagen solamente. El grafo usa nodos nativos ComfyUI. No se activa ni descarga pesos automáticamente.

En el ComfyUI de hardware propio, instala los pesos oficiales de FLUX.1 schnell, CLIP-L, T5-XXL y VAE, verificando licencias y hashes de cada artefacto. El modelo de 12B es una carga GPU; no se recomienda instalarlo en el VPS CPU de 24 GB. No declarar un endpoint RunPod como hardware propio gratuito.

Ejemplo de entrada en media_routes (ajustar nombres y dimensiones reales):
```php
'flux-schnell-story'=>[
 'kind'=>'image','enabled'=>true,'operator_confirmed'=>true,
 'commercial_license_confirmed'=>true,'cost_class'=>'self_hosted',
 'billing_mode'=>'owned_hardware','no_external_billing_confirmed'=>true,
 'url'=>'http://127.0.0.1:8188','workflow_builder'=>'flux_schnell',
 'models'=>['unet'=>'flux1-schnell.safetensors','clip_l'=>'clip_l.safetensors','t5'=>'t5xxl_fp16.safetensors','vae'=>'ae.safetensors'],
 'width'=>768,'height'=>1344,'quality_score'=>75,'speed_score'=>70,
 'label'=>'FLUX.1 schnell propio',
],
```
Para gateway remoto, usar HTTPS autorizado, token y confirmaciones de hardware propio sin facturación externa según ComputeSafety.php. Validar con media_neural_preflight y una generación real antes de habilitar para clientes. La puntuación de ejemplo es orientativa, no benchmark. Esta ruta no añade soporte al worker RunPod restringido ni autoriza gastos.
