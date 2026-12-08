# Actualización acumulativa: aprendizaje y conciliación

## Instalación
Copia de seguridad de código, config.php, base de datos y recursos. No sobrescribas config.php. Ejecuta `php bin/preflight.php`, `php bin/migrate.php` y `php bin/audit.php` en entorno aislado. GD, mbstring, cURL y PDO MySQL son obligatorios; en Ubuntu con PHP 8.3, instala los paquetes php8.3-gd, php8.3-mbstring, php8.3-curl y php8.3-mysql si corresponde a tu runtime. No basta instalarlos en el host si PHP corre en un contenedor. No se han instalado aquí.

## Pagos
Modo predeterminado sandbox. Para una instalación real separada y limpia, configura `billing_mode` a `transfer`, `billing_transfer_iban`, emisor y prefijo distinto de SBX en config.php. No cambies una instalación con suscripciones sandbox activas a producción: conserva los datos de pruebas separados. En billing.php, la superadministración crea planes e impuestos, entra en el cliente y confirma transferencias efectivamente recibidas con importe exacto y referencia bancaria única. El cliente no puede confirmar cobros. No hay acceso al banco ni cargo automático. El webhook sandbox se desactiva en modo transferencia. No hay Stripe, MONEI ni PayPal reales en esta versión. Verifica fiscalidad, impuestos, numeración y facturas antes de uso comercial. No se ha movido dinero.

## Agentes
Se conserva el DAG existente, las dependencias, las revisiones y las memorias explícitas. Estrategia, copy y dirección creativa reciben además hasta 60 observaciones de métricas reales de los últimos 30 días de su propia marca, si existen. No es entrenamiento de pesos ni prueba de causalidad. Para recopilar métricas Instagram configura la conexión y allow_metrics y programa `php bin/metrics.php` periódicamente. Mantén `php bin/worker.php --seconds=55` en cron cada minuto; programa `php bin/billing.php run-due` diariamente. No se activa publicación ni procesamiento de pago por esta actualización. La revisión humana sigue siendo obligatoria en el DAG actual. No se ha verificado ejecución de modelos, renderizado o publicación real.

## Auditoría
El fallo anterior era una llamada GD ausente. La prueba ahora declara explícitamente BLOCKED si falta GD, sin simular éxito. La ejecución completa sigue pendiente. Consulta AUDITORIA-RELEASE.txt. No se han validado las nuevas rutas de pago y aprendizaje con MySQL ni navegador. No es una certificación comercial.
