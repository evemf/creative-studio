# Creative Studio

Agencia de marketing digital virtual y multicliente: una oficina con profesionales (agentes) que planifican, investigan, escriben, dirigen el arte, preparan el montaje y revisan cada campaña; editores de diseño, retoque, vídeo, voz y sonido; biblioteca de marca; calendario, publicación oficial y analítica. PHP 8.3 + MySQL/MariaDB, sin framework ni dependencias de Composer o npm en producción.

- Instalación, actualización, servicios externos, cron y problemas: [CONFIGURACION.md](CONFIGURACION.md)
- Entrega segura y validación de versiones: [docs/CI_RELEASE.md](docs/CI_RELEASE.md)
- Desarrollo y pruebas: [CONTRIBUTING.md](CONTRIBUTING.md)
- Restricciones comerciales de modelos: [docs/MODEL-LICENSE-EXCLUSIONS.md](docs/MODEL-LICENSE-EXCLUSIONS.md)
- Actualización de servicios CPU: [deployment/contabo/SERVICE-UPDATER.md](deployment/contabo/SERVICE-UPDATER.md); GPU: [gpu-workers/RELEASES.md](gpu-workers/RELEASES.md).

## Arquitectura

| Capa | Dónde | Qué hace |
|---|---|---|
| Núcleo SaaS | `src/`, `public/*.php` | Autenticación, roles, aislamiento por cliente, superadministración, auditoría, marcas, campañas, publicaciones |
| Orquestador | `src/Orchestrator.php`, `src/OrchestratorRuntime.php` | Campañas como grafo de tareas (DAG) persistente: leases, reintentos con espera, aprobación humana, regeneración parcial, devolución de calidad, presupuesto por campaña, eventos |
| Motores de coste e IA | `src/CostEngine.php`, `src/IntelligenceEngine.php` | Catálogo de modelos, clases de coste, reservas transaccionales, autorizaciones, caché, circuit breaker, trazas |
| Control de gasto | `src/SpendGuard.php`, `public/spend.php`, `bin/spend.php` | Única puerta para todo lo facturable: tarifa verificada, presupuesto desglosado, techo garantizado por el proveedor, autorización con alcance y caducidad, reserva del máximo, sin reenvío de resultados inciertos, parada de emergencia, conciliación con facturas |
| Facturación | `src/Billing.php`, `public/billing.php`, `public/billing-webhook.php`, `bin/billing.php` | Planes, suscripciones, facturas, derechos de uso y webhooks idempotentes. Sandbox por defecto; transferencia manual disponible tras configurar y confirmar los datos reales del emisor. Sin tarifas, cobros ni límites comerciales activados por defecto. |
| Departamento gráfico | `src/CreativeDirector.php`, `src/DesignQuality.php`, `src/DesignRender.php`, `src/DesignProposals.php`, `public/graphic-create.php` | Encargo → tres propuestas con dirección de arte diferenciada (fotografía, ilustración, tipografía, datos, publicidad) → revisión profesional medida en píxeles con corrección automática → edición → exportación JPEG en el servidor a un borrador de Instagram; adaptación a story, post y carrusel |
| Motor de imagen | `src/ImageEngine.php`, `src/ImageOps.php`, `public/image-studio.php`, `public/image-engines.php` | Selección automática de motor por operación (capacidad, calidad, historial, coste cero), cola persistente con leases y reintentos, cuota diaria protegida, procedencia y licencia de cada imagen. Cloudflare Workers AI (FLUX.2 [klein] 4B), worker propio (IS-Net + Real-ESRGAN) y procesado local GD |
| Render de campaña | `src/ProductionRender.php` | Etapa de montaje del orquestador: clips asignados por escena → MP4 verificado con ffprobe → biblioteca |
| Procesamiento en navegador | `public/*.js` | Diseño (Canvas), retoque, vídeo por escenas, grabación, secuenciador y mezcla Web Audio, exportación |
| Workers | `bin/runtime-worker.php`, `bin/agency-worker.php`, `bin/worker.php` | Carriles independientes de campaña y especialistas, límites de concurrencia y recursos, colas multimedia y mantenimiento |
| Servicios multimedia | `bin/convert-video.php`, FFmpeg | Conversión MP4 H.264/AAC opcional |
| Motores neuronales | `gpu-workers/voice` (RunPod), `gpu-workers/image` (CPU, Hugging Face Space gratuito o equipo propio), ComfyUI opcional | Fuera del hosting compartido, bajo demanda |
| Almacenamiento | `private-assets/`, `private-voices/` | Fuera de la raíz web; descargas autenticadas o firmadas |
| Integraciones | Meta (Facebook/Instagram), TikTok, LinkedIn | OAuth oficial, tokens cifrados, confirmación real de publicación |

La raíz web es **solo** `public/`. `config.php`, `src/`, `bin/`, `migrations/`, `private-*` y `backups/` no deben ser accesibles por HTTP.

## Estructura

```
bin/          install, migrate, update (copias y rollback), worker, publish, metrics, preflight, audit, test.sh
migrations/   migraciones versionadas e idempotentes
fonts/        tipografías OFL para el renderizador del servidor (las web están en public/fonts)
public/       páginas y recursos estáticos (raíz web)
src/          dominio: Auth, CostEngine, IntelligenceEngine, Orchestrator, Voice, Design, Social…
gpu-workers/  worker de voz (RunPod Serverless) y worker de imagen (Docker CPU)
tests/        unitarias (tests/*.php), integración MySQL (tests/integration), HTTP (tests/http), navegador (tests/browser)
```

## Comandos

```sh
php bin/preflight.php                      # requisitos
php bin/install.php                        # instalación en base vacía
php bin/update.php --target=/ruta/actual   # actualización con copia y rollback
php bin/migrate.php                        # migraciones pendientes
php bin/worker.php --seconds=55            # cron cada minuto (se pueden lanzar varios a la vez)
php bin/publish.php                        # cron de publicación (desactivada por defecto)
php bin/spend.php status|stop|cancel|resume|reconcile   # control de gasto y parada de emergencia
php bin/billing.php run-due                # mantenimiento comercial; solo con modo revisado
php bin/graphic-acceptance.php --tenant=1 --brand=1   # aceptación real del departamento gráfico
python3 bin/build-fonts.py --verify        # integridad de las tipografías

docker compose -f docker-compose.test.yml up -d   # base desechable para pruebas
sh bin/test.sh                                    # sintaxis + unitarias + integración + HTTP
sh bin/test.sh --browser                          # además, Chrome/Playwright
```

## Flujo y operación

La campaña usa el DAG existente. Sus piezas y borradores se vinculan mediante IDs persistidos, no por coincidencia de IDs. Los estudios siguen disponibles de forma independiente y reutilizan biblioteca, contexto de marca, permisos, motores y control de gasto. El supervisor Coolify admite dos procesos de campaña y dos de especialistas, limitados por `STUDIO_AGENCY_CAMPAIGN_WORKERS` y `STUDIO_AGENCY_SPECIALIST_WORKERS` (0–2). No se aumentan presupuestos ni se autoriza GPU por activar estos procesos.

La prueba automatizada verifica contratos, integración, aislamiento y regresiones. No sustituye a la aceptación creativa con motores reales, permisos externos ni verificación de los servicios desplegados. La facturación permanece preparada para un futuro modelo comercial; no activa cobros reales sin configuración explícita. Los pagos por tarjeta requieren integración y pruebas de un proveedor. Véase [analítica y facturación](docs/SOCIAL-ANALYTICS-AND-BILLING.md).

El historial de cambios, auditorías y checkpoints anteriores se conserva en Git. No crear un informe Markdown por cada commit: documentar solo contratos, configuración y procedimientos operativos vigentes.

## Sticker Lab
Crea PNG transparentes localmente en el navegador, descarga o guarda en la biblioteca de marca. No publica en catálogos externos. Los PNG se reutilizan como imágenes; el vídeo no dispone de una pista independiente de stickers.
