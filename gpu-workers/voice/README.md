# Worker de voz (RunPod Serverless)

Genera las narraciones de Voice Studio en una GPU que solo cobra mientras trabaja.

| Motor | Para qué | Licencia | Coste del software |
|---|---|---|---|
| Kokoro 82M | Voces predefinidas (es, en, fr, it, pt) | Apache-2.0 | Gratis |
| Chatterbox Multilingual | Clonar voces autorizadas (es, en, fr, it, pt, de); marca de agua en cada audio | MIT | Gratis |

Lo único que se paga es el tiempo de GPU en RunPod, por segundo.

## Puesta en marcha (una vez)
1. Crea una cuenta en runpod.io, añade saldo (por ejemplo 10 $) y **desactiva la recarga automática**. Esto reduce el riesgo, pero no garantiza un límite duro de gasto. Comprueba límites, saldo, almacenamiento y cargos pendientes en el proveedor.
2. Construye y publica la imagen (en tu PC con Docker o con la opción "GitHub repo" de RunPod):
   Desde la raíz del repositorio: `docker build -f gpu-workers/voice/Dockerfile -t TU_USUARIO/creative-studio-voice:1 . && docker push TU_USUARIO/creative-studio-voice:1`. En RunPod GitHub repository: Dockerfile path `gpu-workers/voice/Dockerfile` (contexto de construcción: raíz del repositorio).
3. En RunPod → Serverless → New Endpoint: imagen anterior, GPU de 24 GB (RTX 4090 / L4 / A5000), **Max workers 1-2, Active workers 0** (escala a cero), Idle timeout 5 s, y una **región europea** (las voces de clientes son datos personales).
4. Copia el ID del endpoint. En Creative Studio → Superadministración → Servicios: pega la API key de RunPod, añade el endpoint con el precio por hora que RunPod muestra, pulsa «Probar conexión» y habilítalo.
5. Asigna presupuesto y política de pago a cada cliente (por defecto los pagos están bloqueados).

## Notas
- La primera petición tras un rato sin uso tarda más (arranque en frío, unos 20-40 s); Creative Studio lo incluye en la estimación.
- El worker no guarda nada: la muestra de referencia se borra al terminar cada trabajo.
- `python3 test_local.py` comprueba validaciones sin GPU. La síntesis real solo se puede probar en la GPU.
