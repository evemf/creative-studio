# Creative Studio — revisión de preparación comercial

Esta revisión conserva el proyecto existente. No es una certificación comercial.

## Política
- No instalar modelos en el portátil ni activar servicios de pago automáticamente.
- Mantener `generation_free_only=true` y no habilitar proveedores facturables hasta autorización explícita. Revisar la configuración existente: el ZIP no la modifica.
- No confundir licencia abierta con coste de infraestructura cero. Las cuotas gratuitas no garantizan capacidad comercial.
- Kokoro 82M declara Apache-2.0: https://huggingface.co/hexgrad/Kokoro-82M . FLUX.1-schnell declara Apache-2.0: https://huggingface.co/black-forest-labs/FLUX.1-schnell . Verificar revisión, dependencias y pesos exactos antes de distribuir. No implica que ambos estén integrados y probados.

## Local
Ejecutar `bash bin/check-commercial.sh`, realizar copia de seguridad, `php bin/migrate.php`, `bash bin/audit-local.sh`. El último comando puede arrancar MySQL de pruebas en Docker; no instala modelos. No ejecutar setup-local-image.sh ni image-service.sh up. La prueba neuronal puede quedar bloqueada sin endpoint real.

## Bloqueos de comercialización
- Inferencia real remota de imágenes, voz y vídeo; validar calidad y latencia. El worker de voz actual requiere RunPod y no ofrece catalán neuronal. eSpeak es una opción básica, no sustituto profesional.
- Facturación: config.example.php declara sandbox; no hay proveedor de pagos real integrado.
- Publicación real: validar permisos y cuentas de cada red con consentimiento.
- Medir coste de un lote representativo de reels antes de contratar GPU. No existe presupuesto de producción verificado.
- Validar aislamiento, recuperación, licencias de todos los modelos y carga real. Los tests simulados no certifican proveedores.
