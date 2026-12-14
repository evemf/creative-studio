# Puesta en servicio de los motores neuronales (SDXL y Wan 2.1)

Los workflows y la integración PHP no instalan ComfyUI ni los pesos. La inferencia necesita un equipo adecuado. No instalar en el portátil de desarrollo ni iniciar alquileres de GPU sin aprobación. El servidor Contabo actual puede continuar ejecutando PHP, FFmpeg y Ollama; comprobar primero sus recursos físicos.

## Diagnóstico sin generación multimedia

- En WSL: `php bin/neural-preflight.php`, `php bin/health.php`. Para texto, `php bin/ollama-check.php` hace una pequeña prueba real de inferencia en el Ollama configurado; no descarga modelos.
- En Contabo: `free -h; df -h; lscpu`; `nvidia-smi` si existe. No volcar variables de entorno ni claves.
- En Coolify, terminal del servicio worker o web: `php bin/neural-preflight.php`.

El preflight comprueba la presencia de los nodos y los nombres exactos de los pesos que anuncia ComfyUI. No es una prueba de inferencia ni de calidad. La ausencia de una ruta se muestra explícitamente.

## Hardware y conexión

Instalar ComfyUI en una máquina adecuada y autorizada siguiendo deployment/comfyui/install-owned.sh (seleccionar previamente el commit y comprobar espacio, GPU y licencias). Consultar https://comfyanonymous.github.io/ComfyUI_examples/wan/ para pesos de Wan 2.1. No confundir los pesos de Wan 2.2 con el workflow de Wan 2.1. Mantener el puerto 8188 privado y usar deployment/comfyui/Caddyfile.example como gateway HTTPS autenticado. Actualizar el gateway existente para permitir /object_info/* con Bearer. No compartir gateway ni archivos de entrada entre operadores independientes.

Coolify: las variables siguientes llegan tanto a web como a worker. Los valores booleanos deben quedar en 0 hasta confirmar sus condiciones. Los nombres de pesos son ejemplos de ComfyUI Wan 2.1; deben coincidir exactamente con los instalados.

```dotenv
STUDIO_COMFY_URL=https://DOMINIO-DEL-GATEWAY
STUDIO_COMFY_TOKEN=TOKEN_PRIVADO
STUDIO_COMFY_OWNED_CONFIRMED=0
STUDIO_COMFY_NO_EXTERNAL_BILLING=0
STUDIO_SDXL_LICENSE_CONFIRMED=0
STUDIO_WAN_LICENSE_CONFIRMED=0
STUDIO_WAN_ENCODER=umt5_xxl_fp8_e4m3fn_scaled.safetensors
STUDIO_WAN_VAE=wan_2.1_vae.safetensors
STUDIO_WAN_T2V_UNET=wan2.1_t2v_1.3B_fp16.safetensors
STUDIO_WAN_I2V_UNET=wan2.1_i2v_480p_14B_fp16.safetensors
STUDIO_WAN_CLIP_VISION=clip_vision_h.safetensors
```

Solo después de confirmar que la máquina no tiene facturación externa por uso y la licencia permite el uso previsto, habilitar las confirmaciones correspondientes. No utilizar estos flags para RunPod o cualquier proveedor facturable. Para WSL con el mismo gateway, combinar el array de configuración privado con studio_neural_environment(getenv()) de src/NeuralEnvironment.php; no subir secretos a Git.

## Aceptación técnica real

Ejecutar en el entorno que debe consumir el motor, después del preflight:
```bash
php bin/acceptance-media.php --local-only image sdxl-portrait
php bin/acceptance-media.php --local-only video wan21-t2v
php bin/acceptance-media.php --local-only video wan21-i2v --synthetic-reference
```
Las pruebas envían trabajos reales únicamente a hardware autorizado sin facturación externa. La última utiliza un dibujo sintético, no fotografías de clientes. Verificar resultado, dimensiones, duración, codec y SHA256. Revisar la calidad de las salidas en ComfyUI. No reenviar automáticamente un encargo no confirmado. El operador debe eliminar los archivos de aceptación del motor cuando termine.

La ruta de texto a vídeo ligera y la ruta de imagen a vídeo de 14B tienen requisitos muy distintos. No prometer capacidad de producción hasta medir tiempo por plano, concurrencia, memoria y calidad. El montaje FFmpeg sigue siendo la alternativa editorial identificada; no acredita inferencia neuronal.


## Perfil de calidad Wan 2.2 TI2V 5B (opcional, desactivado por defecto)

ComfyUI admite un modelo unificado para texto a vídeo e imagen a vídeo con VAE específico de Wan 2.2. El perfil propio usa 704×1280, 121 fotogramas, 24 fps y 30 pasos; no aumenta los límites de los trabajos RunPod. La documentación oficial del modelo indica una GPU con al menos 24 GB de VRAM para su ejemplo de ejecución con offload; medir la memoria y latencia reales en ComfyUI antes de habilitar trabajos automáticos. No instalar en Contabo sin GPU ni en el portátil.

Referencias: https://github.com/Wan-Video/Wan2.2 y https://comfyanonymous.github.io/ComfyUI_examples/wan22/.

Variables adicionales para web y worker en Coolify:

```dotenv
STUDIO_WAN22_OWNED_READY=0
STUDIO_WAN22_LICENSE_CONFIRMED=0
STUDIO_WAN22_UNET=wan2.2_ti2v_5B_fp16.safetensors
STUDIO_WAN22_ENCODER=umt5_xxl_fp8_e4m3fn_scaled.safetensors
STUDIO_WAN22_VAE=wan2.2_vae.safetensors
```

Solo establecer ambas confirmaciones a 1 después de comprobar el equipo propio, los pesos, sus licencias y la ausencia de facturación externa. La configuración no descarga archivos ni contrata GPU. Mantener el worker automático desactivado durante la primera prueba de aceptación:

```bash
php bin/neural-preflight.php
php bin/acceptance-media.php --local-only video wan22-t2v
php bin/acceptance-media.php --local-only video wan22-i2v --synthetic-reference
```

El control de admisión comprueba resolución, duración, H.264, uniformidad y diferencias entre cinco fotogramas. No es una medida de realismo, continuidad semántica ni calidad artística. Revisar visualmente las salidas antes de activar la producción automática. La selección de calidad prefiere las rutas Wan 2.2 si están autorizadas y configuradas; las rutas existentes siguen disponibles.
