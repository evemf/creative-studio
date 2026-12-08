# Desarrollo ligero
En WSL utiliza la base MySQL existente y bash bin/start-local.sh. No levantes compose.runtime.yml sobre la instalación existente: crea otra base de datos.
No descargues modelos, CUDA ni imágenes de GPU en el portátil.
Para procesar explícitamente una operación pendiente de imagen: bash bin/dev-worker.sh --images. Puede consumir cuota autorizada y procesa la cola global, no solo el cliente activo. No es una simulación.
El límite PHP de 256 MB no limita procesos externos ni garantiza un tiempo máximo de ejecución.
STUDIO_DEVELOPMENT_LIGHT se hereda solo por procesos hijos; no protege otras terminales. No ejecutes el worker general en desarrollo salvo prueba deliberada.
# Producción
Separar aplicación web, base de datos, worker de colas y procesamiento remoto CPU/GPU. El compose existente es un punto de partida, no una instalación pública completa.
No exponer ComfyUI ni workers sin autenticación. Usar TLS, credenciales de servidor, límites por cliente, almacenamiento privado y caducidad de resultados. Mantener secretos fuera de Git.
Los modelos abiertos pueden requerir GPU facturable. Verificar licencia, tarifa, techo de gasto y autorización antes de activar cualquier ruta. No asumir que una cuota gratuita es una garantía de coste cero.
Validar primero texto e imagen; después narración, montaje, vídeo neuronal y publicación. No usar credenciales de producción en pruebas locales.
