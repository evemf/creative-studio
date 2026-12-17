# Instalación, claves y costes

## Estudio gráfico y motores de imagen (entrega del 6 de diciembre de 2026, tarde)

Esta entrega no necesita ninguna cuenta para funcionar: sin motores externos, el estudio gráfico crea propuestas con tus fotos, ilustración vectorial, tipografía o datos, y el retoque automático, la ampliación clásica y el recorte de fondos lisos se ejecutan en el propio hosting (PHP GD). La generación neuronal se activa con los pasos siguientes. Nada facturable se activa sin tu declaración.

1. **Actualizar**: `php bin/update.php --target=/ruta/actual` (aplica la migración 024: motores de imagen, cola, encargos y propuestas, y la columna `provenance` de la biblioteca). Sube también `fonts/` y `public/fonts/` (tipografías OFL; `python3 bin/build-fonts.py --verify` comprueba su integridad).
2. **Cron**: el worker existente ya procesa la cola de imágenes (`php bin/worker.php --seconds=55` cada minuto). Sin cron, la página de propuestas y el laboratorio avanzan la cola de su propio cliente mientras están abiertos; con cron, el trabajo continúa aunque se cierre el navegador.
3. **Generación de imágenes con Cloudflare Workers AI (gratuita con límite duro)**:
   - Crea una cuenta en Cloudflare **sin añadir método de pago y sin contratar Workers Paid**. En el plan Workers Free, por encima de 10.000 neuronas al día la API devuelve un error en vez de cobrar (https://developers.cloudflare.com/workers-ai/platform/pricing/).
   - *My Profile › API Tokens › Create Token › plantilla «Workers AI»*. Copia también tu *Account ID* (32 caracteres, en la barra lateral del panel).
   - En Eveliax, como superadministración: *Motores de imagen › Cloudflare*: ID de cuenta, tope diario (9.000 por defecto, deja margen), declaración «Plan gratuito con límite duro del proveedor» con la evidencia que has comprobado (p. ej. «Panel: plan Workers Free, sin método de pago, 06/12/2026»), *Activado*, Guardar; después «Guardar credencial» con el token y **Ejecutar prueba real**.
   - Coste de referencia con las tarifas publicadas: una imagen 4:5 (1024×1280) con FLUX.2 [klein] 4B ≈ 157 neuronas; con 9.000 neuronas al día caben unas 55 imágenes diarias gratuitas. La declaración caduca a los 90 días y la plataforma vuelve a bloquear el motor hasta que la renueves.
4. **Worker de imagen propio (quitar fondos y Real-ESRGAN)**: sigue `gpu-workers/image/README.md` (Hugging Face Space Docker con hardware «CPU basic», gratuito, o Docker en tu equipo). Registra la URL, el token y la declaración «Hardware gratuito del proveedor» u «Hardware propio» en *Motores de imagen*, y ejecuta la prueba real.
5. **Aceptación en tu instalación**: `php bin/graphic-acceptance.php --tenant=ID --brand=ID` genera imágenes reales, crea encargos de cada tipo (post, story, carrusel, promoción, infografía, contenido formativo), exporta y comprueba que cada borrador cumple los requisitos de Instagram. Devuelve 0 solo si todo pasa.

Dónde se usa: *Estudio gráfico* (`graphic-create.php`) para encargos y propuestas, *Laboratorio de imagen* (`image-studio.php`) para generar, editar con instrucciones, rellenar zonas, ampliar encuadre, quitar fondos, mejorar resolución y retocar, y el panel **IA imagen** de Design Studio para hacer lo mismo sobre la imagen seleccionada, revisar el diseño, corregirlo y exportarlo a la publicación.


## 0. Pasos tras actualizar a esta versión (control de gasto, facturación y render)

Esta versión **bloquea por defecto todo lo que un proveedor pueda cobrar** hasta que tú lo autorices con un máximo garantizado. Antes de usar IA, voz o vídeo de pago, haz estos pasos en orden. Ninguno requiere pagar nada.

1. **Copia de seguridad y migraciones.** En el servidor: `php bin/update.php --target=/ruta/actual` (hace copia de código y BD y aplica las migraciones 018–021). Si actualizas a mano: copia de la BD y después `php bin/migrate.php`.
2. **Rutas de IA «gratuitas».** Tras migrar, las rutas `free_quota` (Groq, OpenRouter…) quedan **bloqueadas** hasta que confirmes que la cuenta no puede generar cargos. Para cada una: abre el panel de facturación del proveedor, comprueba que no hay tarjeta (o que hay saldo prepago sin recarga, o un límite duro), y en **Superadministración → Autorizaciones de gasto → Rutas de IA «gratuitas»** elige la protección, escribe la evidencia (qué viste y dónde) y pulsa «Confirmar hoy». Caduca a los 90 días: repítelo.
3. **Tarifas verificadas** (solo si vas a usar un servicio de pago). En la misma página, «Añadir o actualizar una tarifa»: proveedor, modelo, operación, precio por unidad copiado de la página oficial de precios, arranque e inactividad máximos (GPU), reintentos internos del proveedor, impuesto y la URL de la tarifa. Caduca a los 45 días.
4. **Autorización de gasto.** «Solicitar autorización»: máximo total, máximo por solicitud, caducidad (≤ 90 días) y el **techo garantizado** por el proveedor: saldo prepago **con la recarga automática desactivada** o límite duro del proveedor, con su importe y evidencia (≤ 30 días). Sin techo garantizado la solicitud se bloquea. Después revisa el presupuesto desglosado y pulsa «Aprobar este presupuesto». Para servicios con la clave del propio cliente (Runway, ElevenLabs), la autorización la pide y aprueba una persona administradora de ese cliente.
5. **Cron.** Mantén `php bin/worker.php --seconds=55` cada minuto (caduca autorizaciones y procesa colas). Añade una vez al día `php bin/billing.php run-due` si usas la facturación sandbox.
6. **Parada de emergencia.** Desde la página o por SSH: `php bin/spend.php stop runpod "motivo"` (o `*` para todo) y `php bin/spend.php cancel` para cancelar en RunPod lo ya enviado. `php bin/spend.php status` muestra autorizaciones y trabajos en curso.
7. **Conciliación mensual.** Descarga la factura o el uso de cada proveedor y pégala en «Conciliación con facturas» (`referencia,trabajo_remoto,importe,moneda,AAAA-MM-DD`) o usa `php bin/spend.php reconcile <proveedor> archivo.csv`. Un cargo sin solicitud asociada **suspende** las autorizaciones de ese proveedor hasta que lo expliques.
8. **Facturación sandbox (opcional).** Genera el secreto de webhooks con `php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'` y ponlo en `billing_webhook_secret` de `config.php` (nunca en Git ni en el chat). Rellena `billing_issuer`. En **Plan y facturación** crea los impuestos (los tipos y menciones legales los decide tu asesoría) y los planes. Prueba un pago sin dinero real con `php bin/billing.php simulate-payment SBX-AAAA-000001` (número de una factura abierta). Activa `billing_enforce` solo cuando quieras aplicar los límites del plan. No hay proveedor de pagos real integrado: los precios definitivos y el proveedor se deciden después de medir el coste real.
9. **Render automático (opcional).** Si el hosting permite FFmpeg y ffprobe: `allow_autonomous_render => true` y las rutas `ffmpeg_binary` / `ffprobe_binary`. En cada campaña, «Clips por escena» permite asignar un MP4 de la marca a cada escena; el productor monta, verifica el archivo con ffprobe y lo guarda en la biblioteca. Si falta un clip, lo indica: nunca inventa uno.

ComfyUI remoto sigue bloqueado salvo hardware propio sin facturación externa: su coste es por hora de máquina, no por solicitud, y una autorización por solicitud no puede limitarlo. La vía prevista es un worker de ComfyUI en RunPod Serverless (facturación por segundo con tiempo máximo), que pasaría por el mismo control.


## 1. CDMON y entorno local
Requisitos: PHP 8.3+, PDO MySQL, cURL, Sodium, OpenSSL, fileinfo, HTTPS, cron y MySQL. Verificar límites de subida, tiempo de ejecución y espacio. En local usar las mismas extensiones. Configurar la raíz web exclusivamente en `public/`; `config.php`, `private-assets/`, `src/`, `bin/` y `legacy/` nunca deben ser accesibles por HTTP.

Crear base de datos vacía y usuario limitado a esa base. Copiar `config.example.php` a `config.php`, completar `dsn`, `user`, `password`, `public_url` y ejecutar desde la raíz:

```sh
php bin/preflight.php
php bin/install.php
```

Instalar solo en base vacía; la instalación solicita email y contraseña (visible en terminal privada). Para actualizar una instalación PHP existente, hacer copia de base de datos, archivos y configuración, y ejecutar `php bin/migrate.php` en lugar de install. No hay migración automática desde el proyecto Python original. Verificar restauración antes de sustituir producción.

## 2. Claves y servicios
| Configuración | Obtención | Coste |
|---|---|---|
| `dsn`, `user`, `password` | Panel MySQL de CDMON | Alojamiento existente |
| `media_signing_key` | Generar localmente | 0 € |
| `oauth_encryption_key` | Generar localmente | 0 € |
| `api_key`, `model`, `ai_provider` | Proveedor IA elegido | Variable; opcional |
| `tiktok_client_key`, `tiktok_client_secret` | https://developers.tiktok.com/ | API propietaria; revisar condiciones |
| `facebook_accounts`, `instagram_accounts` | https://developers.facebook.com/ | API propietaria; revisar condiciones |

Generar claves distintas y conservar copia segura (perder la clave OAuth impide descifrar tokens):

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

Primera salida para media_signing_key, segunda para oauth_encryption_key. No subir config.php a Git. Mantener permisos restrictivos.

## 3. IA opcional
Por defecto `allow_api=false`, `monthly_api_calls=0`. El flujo manual de publicaciones no necesita IA. Para activar generación, seleccionar un proveedor, modelo compatible con JSON y clave, fijar un límite de llamadas positivo y habilitar `allow_api`.

- `groq`: https://console.groq.com/keys (modelo de ejemplo `openai/gpt-oss-20b`).
- `huggingface`: https://huggingface.co/settings/tokens (modelo compatible con su router).
- `openrouter`: https://openrouter.ai/keys (modelo compatible con JSON).

Son servicios externos, no instalaciones locales ni garantía de gratuidad. Verificar disponibilidad, licencia comercial del modelo, privacidad, cuota y tarifa antes de activar. No hay fallback automático de pago. El límite cuenta llamadas por empresa, no euros; configurar límites de gasto en el proveedor si existen. No introducir datos sensibles en briefs sin autorización.

## 4. Redes sociales
Mantener `allow_publish=false` hasta realizar pruebas. Meta: crear aplicación, configurar permisos y revisión, obtener token de página y cuenta profesional de Instagram vinculada. En config.php, `facebook_accounts[ID_EMPRESA][ID_MARCA] = ['page_id'=>'ID','version'=>'VERSION_GRAPH','token'=>'TOKEN']`; `instagram_accounts[ID_EMPRESA][ID_MARCA] = ['id'=>'ID','version'=>'VERSION_GRAPH','token'=>'TOKEN']`. Sustituir marcadores por valores reales. OAuth Meta y renovación automática pendientes.

TikTok: habilitar Login Kit y Content Posting API, scopes `user.info.basic,video.publish`, callback exacto `https://studio.eveliax.com/connections.php` (adaptar al dominio), verificar dominio de medios para PULL_FROM_URL. Configurar client key y secret, conectar desde Conexiones y seleccionar marca. Direct Post público requiere aprobación y auditoría; respetar consentimiento y privacidad. No habilitar publicación hasta verificar políticas y pruebas reales.

## 5. Cron
En el panel CDMON configurar dos tareas con rutas absolutas y el PHP CLI correcto:

```sh
php /RUTA/creative-studio/bin/worker.php
php /RUTA/creative-studio/bin/publish.php
```

Usar la frecuencia mínima admitida por el hosting (verificarla). El worker procesa una etapa por ejecución. El publicador usa bloqueo MySQL y no reenvía automáticamente resultados inciertos. Comprobar logs privados y estados. Las fechas del calendario se muestran en Europe/Madrid; la base de datos utiliza UTC. No garantizar publicación al minuto sin verificar cron.

## 6. Antes de abrir a clientes
Validar aislamiento entre empresas, roles, subida y descarga de archivos, OAuth, renovación, revocación, permisos sociales, recuperación de errores, cron, restauración y presupuesto. Mantener las integraciones desactivadas mientras no estén validadas. No se ha contratado ningún servicio adicional.

Para habilitar Design Studio en una instalación existente, copia de seguridad y `php bin/migrate.php`. No requiere claves ni servicios de pago. Abre un borrador desde Publicaciones o Design Studio; adjunta imágenes antes de usarlas. Exporta cada página JPEG y adjúntala a un borrador de publicación.

## Instagram mediante Facebook Login

Ejecutar `php bin/migrate.php` tras actualizar. Crear una app Meta con Facebook Login y acceso a Instagram Graph API. Vincular una cuenta profesional Instagram a una página Facebook. Configurar en `config.php` las claves `meta_app_id`, `meta_app_secret`, `meta_graph_version` (versión admitida por la app), `public_url` (HTTPS público), `oauth_encryption_key` (base64 de 32 bytes, conservar la existente si válida) y `media_signing_key`. Registrar exactamente `https://studio.eveliax.com/meta-connect.php` como redirect URI si ese es el dominio. Autorizar desde Conexiones y elegir página. En modo desarrollo solo usuarios autorizados de la app; clientes externos pueden requerir revisión y acceso avanzado. La autorización no confirma publicación. Mantener `allow_publish=false` hasta validar cuenta, permisos y entrega HTTPS; luego habilitar explícitamente y configurar `bin/publish.php` por cron. No se ha probado OAuth real. La lista muestra autorizaciones guardadas, no salud del token; reconectar si caduca. Biblioteca JPEG/PNG/MP4 por marca; adjuntar desde borradores. Instagram acepta JPEG/MP4 en este motor. Los límites PHP pueden ser inferiores a 50 MB. No borrar private-assets.

## LinkedIn (perfil personal, texto)
1. En https://www.linkedin.com/developers/ crea una aplicación y solicita los productos Sign In with LinkedIn using OpenID Connect y Share on LinkedIn.
2. Registra la URL de retorno exacta `https://studio.eveliax.com/linkedin-connect.php` (o la URL HTTPS real del entorno).
3. Añade a tu config.php existente `linkedin_client_id` y `linkedin_client_secret` con los valores de la aplicación. Conserva la clave OAuth existente; no la regeneres si hay conexiones cifradas.
4. En Conexiones selecciona la marca y autoriza LinkedIn. Crea un borrador de texto, guarda y aprueba con fecha futura. El texto se publica públicamente en el perfil autorizado. No adjuntes recursos para LinkedIn todavía.
5. Configura el cron de `bin/publish.php` y habilita `allow_publish` solo cuando quieras permitir envíos reales. Si el token caduca, reconecta. Desconectar localmente no revoca permisos en LinkedIn.

No se incluyen páginas de empresa, multimedia LinkedIn ni analítica LinkedIn. El acceso real depende de los productos y permisos aprobados. No se ha probado contra una cuenta real.
# Motor multiproveedor
Conserva config.php y la base de datos. No requiere migración. El motor usa las rutas en orden, hasta tres intentos por tarea; cada intento consume una unidad de la cuota mensual existente por tenant. Sin rutas explícitas conserva el proveedor anterior. No hay garantía de gratuidad de la configuración anterior.

Para activar rutas nuevas, consulta ai-routes.example.php y añade `ai_routes` al array de config.php. Introduce el identificador de modelo exacto del catálogo de tu cuenta y la clave correspondiente. Activa enabled y free únicamente si has confirmado que el proveedor no puede facturar esa ruta (desactiva recargas automáticas y configura límites en el proveedor). No se aceptan rutas de pago en el nuevo router. No compartas claves ni las subas a Git.

Los agentes de estrategia, guion, copy y dirección creativa y el asistente de publicaciones utilizan el router. Los demás mantienen su implementación anterior. Los endpoints son fijos y no siguen redirecciones. No se envían claves al navegador. No se ha verificado acceso real a los nuevos proveedores, ni sus cuotas, precios, modelos o condiciones de privacidad. No activar rutas externas para datos de clientes sin autorización y revisión de transferencias.

Consulta las secciones de plataforma y servicios para el nuevo control monetario y claves cifradas. ComfyUI y pruebas externas siguen pendientes.

## Métricas Instagram
Añade `'allow_metrics'=>true` a config.php solo tras autorizar la consulta de insights en Meta. Ejecuta `php bin/migrate.php` y `php bin/metrics.php`. Programa este último mediante cron cada 5 minutos si el alojamiento lo permite. Consulta una publicación por ejecución, como máximo una vez al día por publicación. Los permisos, métricas disponibles y versión Graph dependen de la cuenta. No se inventan valores ausentes.

### Video Studio
Ejecuta `php bin/migrate.php` tras actualizar. Abre el montaje de reel desde una campaña. Selecciona recursos de la marca, ajusta escenas y guarda. Importa o graba voz y música; exporta con la pestaña visible. MP4 depende del navegador; WebM no es un MP4 válido para Instagram. Los audios subidos al proyecto se guardan en la versión integrada.

### Conversión MP4 opcional (FFmpeg)
En una máquina Linux con FFmpeg y libx264 instalados, configura `ffmpeg_binary` en config.php si no está en `/usr/bin/ffmpeg`. Ejecuta `php bin/convert-video.php entrada.webm salida.mp4`. El archivo de salida debe ser nuevo. Convierte a 1080×1920, H.264/AAC, hasta 180 segundos. No requiere API. No se ejecuta automáticamente desde el hosting ni desde el editor.

### Exportación a Instagram desde Video Studio
Comprueba `ffmpeg -version` en el servidor. En `config.php`, añade ` 'allow_media_conversion'=>true, 'ffmpeg_binary'=>'/usr/bin/ffmpeg', ` si el hosting permite ejecutar FFmpeg. Ajusta los límites PHP de subida a 50 MB (post_max_size superior) y el tiempo de ejecución según capacidad. Exporta el vídeo en el editor, introduce el texto y pulsa Crear borrador MP4. Revisa y programa desde Publicaciones. No publica automáticamente. Desactivado por defecto; no requiere servicios de pago.

### Política de IA sin gasto
La ruta antigua queda bloqueada hasta confirmar que la cuenta del proveedor es gratuita y no tiene facturación automática: `legacy_free_confirmed => true` en config.php. Las rutas explícitas requieren `free => true` y `enabled => true`; no es una verificación de facturación externa. OpenRouter solo admite variantes :free o openrouter/free, con precio máximo cero en la petición. `priority` ordena las rutas de mayor a menor. El límite mensual cuenta intentos, no tokens ni euros. Consultar el consumo en operations.php. No habilitar cuentas con facturación automática.

## Control de costes y motor de IA (desde 2026-12-06)
Ejecuta `php bin/migrate.php` tras actualizar (migraciones versionadas en `migrations/`). El primer usuario existente queda como superadministrador; gestiona la plataforma desde `admin.php`.

1. Claves: añade a `config.php` `provider_keys` (`'groq'=>'…'`, `'openrouter'=>'…'`, etc.), `billing_currency` (moneda de los importes, por defecto USD) y, si procede, `cloudflare_account_id` u `ollama_url` (servidor propio compatible con OpenAI). Las claves nunca se guardan en la base de datos. `ai_routes` sigue funcionando como fuente de claves.
2. Catálogo (`admin.php` → Catálogo de modelos): cada modelo tiene una clase de coste. «Gratuito con cuota» es tu declaración tras verificar el proveedor: no añadas método de pago a esas cuentas y registra la cuota diaria. Un modelo de pago necesita precios por millón de tokens; sin ellos se trata como coste desconocido y no se ejecuta. Anota licencia, uso comercial, política de datos y fecha de verificación. No se puede habilitar un modelo marcado sin uso comercial.
3. Presupuestos: fija el presupuesto global y, por cliente, el presupuesto mensual y la política de pago (bloquear, aprobación del cliente, aprobación de la plataforma o automático dentro del presupuesto). Por defecto los recursos de pago están bloqueados y los presupuestos valen 0.
4. Autorizaciones: cuando la única ruta posible tiene coste, la campaña o el encargo queda «Pendiente de autorización de coste» con el importe estimado. El cliente (roles owner/admin) o la plataforma lo deciden desde `consumo.php` o `admin.php`; al aprobar, vuelve a la cola.
5. El cron de `bin/worker.php` libera reservas huérfanas y limpia la caché caducada. `monthly_api_calls` sigue funcionando como límite adicional de llamadas.
6. Soporte: «Entrar como soporte» en `admin.php` queda auditado y muestra un aviso en todas las páginas hasta que pulses «Salir del cliente».

Configura además límites de gasto en cada proveedor que lo permita: el Cost Engine estima y concilia, pero no sustituye al límite del propio proveedor.

## Servicios y Voice Studio (GPU)
1. `php bin/migrate.php` (migración 005).
2. Comprueba que `oauth_encryption_key` existe en `config.php`: se usa para cifrar las claves que pegues en el panel.
3. Superadministración → Servicios: pega la API key de RunPod. Despliega el worker siguiendo `gpu-workers/voice/README.md` y añade el endpoint con su precio por hora. Pulsa «Probar conexión» y habilítalo.
4. Asigna presupuesto y política de pago a cada cliente: con la política por defecto («bloquear») Voice Studio no genera audio.
5. En RunPod desactiva la recarga automática y elige una región europea.

### Actualización de la versión integrada
Conservar config.php, ai-routes.php, .env, private-assets y private-voices. Hacer copia de base de datos y archivos antes de actualizar. Ejecutar preflight (incluye mbstring), migrate y los tests locales; las seis migraciones versionadas de v3 son necesarias. No ejecutar install sobre una base existente. Revisar quién queda como superadministrador tras la migración inicial. El panel de administración está en admin.php y el de consumo en consumo.php. La biblioteca admite audio; los proyectos anteriores con audio de biblioteca se normalizan al abrir. No activar publicación ni servicios de pago sin autorización. Repetir pruebas de integración sobre una base desechable cuyo DSN contenga test; nunca sobre producción. Las instrucciones anteriores de este documento sobre ausencia de persistencia de audio y de panel de costes quedan sustituidas por las secciones v3 y esta integración.

### Observatorio social
Ejecuta `php bin/migrate.php`. Para activar consultas oficiales añade `'allow_social_intelligence' => true` a config.php. Conecta una cuenta profesional de Instagram mediante Meta; vuelve a autorizar si faltan permisos de insights. El cron existente de `bin/worker.php` procesa como máximo un perfil por ejecución, con intervalo mínimo de 24 horas por perfil. La API puede limitar o rechazar consultas; no se usan servicios de IA ni se solicitan contraseñas de Instagram. Los perfiles se gestionan desde Observatorio social y su eliminación borra su histórico. No se recopilan identidades de visitantes o espectadores.

Para actualizar la personalización de oficina, ejecutar `php bin/migrate.php` tras respaldar MySQL. El nombre inicial es el del cliente; se cambia desde Mi oficina. Los profesionales se renombran desde su ficha.

### Generación multimedia propia (opcional)
Instala ComfyUI en una máquina con GPU y acceso privado. En CDMON utiliza un túnel privado persistente hacia el puerto local 8188 si el alojamiento lo permite; no publiques ComfyUI en Internet. Exporta un workflow en formato API con un nodo de texto cuyo valor sea `__PROMPT__` y semilla `__SEED__`, y salida PNG/JPEG o MP4. Elige modelos y verifica su licencia comercial y coste de infraestructura antes de habilitar. En `config.php`, dentro del array, añade `media_generation` con claves `image` y/o `video`, cada una con `enabled`, `operator_confirmed`, `commercial_license_confirmed` (booleanos), `cost_class` = `self_hosted`, `url` = `http://127.0.0.1:8188`, `workflow` = array del JSON API exportado. No se habilita por defecto. Ejecuta migraciones y cron de `bin/worker.php`. Acceso desde Biblioteca → Generar con IA. Los estados inciertos requieren revisión del motor; no se reenvían automáticamente. No hay integración automática de referencias ni agentes en esta versión.

### Recorrido de vídeo vinculado
Ejecutar `php bin/migrate.php` antes de abrir el recorrido de publicación. Desde un borrador vacío, «Crear o continuar vídeo» abre un proyecto persistente; exportar adjunta el MP4 al borrador original. No sustituye archivos existentes. Las pruebas destructivas de integración requieren una base aislada cuyo nombre termine en `_test`.

### Auditoría de oficina en navegador
Instalar Playwright en `~/Tools/creative-studio-testing` y ejecutar `bash bin/browser-audit.sh` con STUDIO_TEST_DSN/USER/PASS de una BD descartable terminada en `_test`. El script reconstruye esa BD, copia el código a un directorio temporal, deshabilita API y publicación y arranca un servidor independiente en 8099. No ejecutar en paralelo con la auditoría PHP. Los tres escenarios antiguos de diseño, vídeo y voz todavía necesitan fixtures reproducibles antes de automatizarlos.

## Almacenamiento propio y conexiones sociales

La biblioteca usa `private-assets/` fuera de `public/`, con MySQL para metadatos. No necesita S3 ni otro hosting. Se elimina el límite acumulado de 500 MB; se conserva el máximo de 50 MB por archivo, los límites PHP y de formatos, y una comprobación de espacio libre antes de subidas (reserva de 100 MB). El espacio libre del sistema puede no reflejar la cuota contractual del alojamiento. Vigila el panel CDMON y realiza copias de base de datos y archivos. Los límites de voz y generación remota son independientes.

### Conectar redes (una aplicación por proveedor)

1. Superadministrador: en `config.php`, configura `public_url` con `https://studio.eveliax.com` en producción. Conserva la clave `oauth_encryption_key` existente (base64 de 32 bytes); si nunca se ha creado, genera con `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`. No regenerarla si hay tokens cifrados. Configura `media_signing_key` con un secreto aleatorio independiente si falta. Mantén `allow_publish=false`.
2. Meta: https://developers.facebook.com/apps/ — crea app para gestionar páginas e Instagram profesional mediante Facebook Login. Copia App ID y App Secret a `meta_app_id` y `meta_app_secret`; configura `meta_graph_version` según la versión admitida. Registra `https://studio.eveliax.com/meta-connect.php`. Vincula Instagram profesional a una página de Facebook. Solicita los permisos que pide el conector y revisión para clientes externos cuando corresponda.
3. TikTok: https://developers.tiktok.com/ — crea app, habilita Login Kit y Content Posting API, solicita `user.info.basic,video.publish`. Copia Client Key y Client Secret a `tiktok_client_key`, `tiktok_client_secret`. Registra `https://studio.eveliax.com/connections.php`. Publicación pública sujeta a auditoría y condiciones de TikTok.
4. LinkedIn: https://www.linkedin.com/developers/apps — crea app, solicita Sign In with LinkedIn using OpenID Connect y Share on LinkedIn. Copia Client ID y Client Secret a `linkedin_client_id`, `linkedin_client_secret`. Registra `https://studio.eveliax.com/linkedin-connect.php`. Este conector publica texto en perfil personal; no implica acceso a páginas de empresa.
5. En Creative Studio → Conexiones, selecciona la marca y autoriza cada red. Las claves son globales; las autorizaciones se guardan por cliente y marca. No pegues tokens ni secretos en chats. Verifica permisos, caducidad y cuenta antes de habilitar publicaciones y cron. No se ha ejecutado OAuth real en esta entrega.

No se necesitan intermediarios de publicación ni hosting multimedia externo. Las APIs oficiales siguen siendo servicios externos obligatorios para publicar en sus redes y pueden imponer revisión, límites y condiciones.


## Cambios de la rama Claude (referencia)

# Configuración, actualización y operación

Todo lo externo está **desactivado por defecto**: IA, publicación, métricas, observatorio, GPU, ComfyUI y conversión de vídeo. Nada genera gasto hasta que lo habilitas explícitamente y asignas presupuesto.

## 1. Requisitos e instalación nueva

PHP 8.3+ con PDO MySQL, mbstring, cURL, Sodium, OpenSSL, fileinfo, zlib y Phar (estas dos para `bin/update.php`); MySQL 5.7+/8 o MariaDB 10.6+; HTTPS; cron. En CDMON la **raíz web debe ser `public/`**.

```sh
cp config.example.php config.php      # completar dsn, user, password, public_url y las dos claves (§2)
php bin/preflight.php                 # comprueba extensiones, config y conexión
php bin/install.php                   # solo con base vacía; pide email y contraseña (≥14 caracteres)
```

El primer usuario es superadministrador (`admin.php`).

## 2. Claves locales

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'        # media_signing_key
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'  # oauth_encryption_key
```

Guarda copia segura: perder `oauth_encryption_key` impide descifrar tokens sociales y claves del panel de Servicios. No la regeneres si ya hay conexiones.

## 3. Actualizar una instalación existente

Descomprime la nueva versión en **otra carpeta** y ejecuta desde ella:

```sh
php bin/update.php --target=/ruta/instalacion --dry-run            # informe sin cambios
php bin/update.php --target=/ruta/instalacion                      # copia, actualiza y migra
php bin/update.php --target=/ruta/instalacion --remove-obsolete    # además retira archivos obsoletos
php bin/update.php --target=/ruta/instalacion --rollback=AAAAmmdd-HHMMSS
```

Qué hace: copia del código (`backups/FECHA/code.tar.gz`) y de la base de datos (`database.sql.gz`), copia de archivos nuevos o modificados, informe de obsoletos (con `--remove-obsolete` se mueven a la copia, no se borran), migraciones y `MANIFEST.txt`. **Nunca toca** `config.php`, `.env`, `ai-routes.php`, `private-assets/`, `private-voices/`, `backups/` ni `.git/`. El rollback restaura el código; la base se restaura con el comando que imprime (`gunzip -c … | mysql …`).

En tu repositorio local (WSL): `git switch develop`, ejecuta el update con `--target` apuntando al repositorio, revisa `git status`/`git diff` y confirma. No despliegues en `production` sin tu autorización.

En CDMON sin SSH: ejecuta el update en local contra una copia, sube por FTP los archivos cambiados (lista en la salida) y lanza `bin/migrate.php` desde una tarea cron puntual.

## 4. Cron y worker (obligatorio para que el equipo trabaje)

```sh
* * * * *  php /RUTA/creative-studio/bin/worker.php --seconds=55 --quiet
* * * * *  php /RUTA/creative-studio/bin/publish.php          # solo si allow_publish=true
*/5 * * * * php /RUTA/creative-studio/bin/metrics.php         # solo si allow_metrics=true
```

- Usa la ruta absoluta del PHP CLI de CDMON (en el panel suele indicarse, p. ej. `/usr/local/bin/php83`). Si el hosting solo permite cada 5 minutos, usa `--seconds=280`.
- Puedes programar **varias líneas** del worker a la vez para más capacidad: cada tarea se reclama una sola vez y el límite por cliente (`orchestrator_tenant_concurrency`, 3 por defecto) evita que un cliente acapare el trabajo.
- Si un proceso muere a mitad de una tarea, su *lease* caduca (5 min por defecto) y la tarea se reintenta (máx. 3 intentos, espera creciente 30 s → 30 min). Nada se publica ni se cobra dos veces.
- Comprobación: crea una campaña, espera un minuto y abre **Campañas → Equipo y entregables**. Si no avanza: `php bin/worker.php --max-tasks=1` en terminal muestra si procesa tareas; revisa el log de errores de PHP del hosting.

## 5. IA de texto

1. `allow_api => true` y `monthly_api_calls` > 0 en `config.php`.
2. Claves en `provider_keys` o en Superadministración → Servicios (se guardan cifradas).
3. Superadministración → Catálogo de modelos: habilita modelos tras verificar en la consola del proveedor límites, licencia comercial y política de datos, y anota la fecha. «Gratuito con cuota» es tu declaración: **no añadas método de pago** a esas cuentas.
4. Por cliente: presupuesto mensual y política de pago (bloquear · aprobación del cliente · aprobación de la plataforma · automático dentro del presupuesto). Por defecto: bloquear.
5. Si la única ruta tiene coste, la tarea queda «Bloqueada» y el cliente o la plataforma la autoriza en `consumo.php`; al aprobar, continúa sola.

| Proveedor | Clase | Datos comprobados (6/12/2026) | Dónde |
|---|---|---|---|
| Groq | Gratuito con cuota | Plan Free sin cargo sin método de pago; límites por modelo (ref. GPT-OSS 120B: 30 RPM, 1.000/día) | console.groq.com/keys |
| OpenRouter `:free` | Gratuito con cuota | 20/min y 50/día por cuenta (1.000/día con 10 créditos comprados); los proveedores pueden registrar prompts | openrouter.ai/keys |
| Cloudflare Workers AI | Gratuito con cuota | 10.000 neuronas/día | dash.cloudflare.com |
| Google AI Studio | Gratuito con cuota | Condiciones de datos del nivel gratuito distintas: no usar con datos de clientes sin revisar | aistudio.google.com |
| Servidor propio (`ollama_url`) | Autoalojado | Coste de infraestructura propio | — |

Sin IA configurada, las campañas muestran «La generación con IA está desactivada» sin reintentos inútiles; los editores manuales funcionan igual.

## 6. Campañas y equipo (orquestador)

Cada campaña es un grafo: Estratega → Investigador → Guionista → (Copywriter ‖ Director creativo) → Editor multimedia → Control de calidad → tu aprobación. Desde **Equipo y entregables** (`campaign.php`): ver quién trabaja, aprobar, **pedir cambios a un profesional concreto** (solo se rehace su entregable y lo que depende de él; opcionalmente se guarda como aprendizaje de la marca), restaurar versiones, reanudar o cancelar. Calidad devuelve automáticamente un entregable defectuoso a su profesional (máx. 2 veces). Presupuesto por campaña: `orch_runs.budget_micros` (sin interfaz todavía; se respeta antes de cada tarea).

## 7. Redes sociales

Mantén `allow_publish=false` hasta probar con una cuenta de prueba autorizada. Una publicación solo pasa a «Publicada» con el identificador devuelto por la plataforma; si el envío no se confirma queda «Incierta» y no se reenvía sola.

**Meta (Instagram/Facebook).** App en developers.facebook.com con Facebook Login e Instagram Graph API; cuenta profesional de Instagram vinculada a una página. `meta_app_id`, `meta_app_secret`, `meta_graph_version`, `public_url` (HTTPS), `media_signing_key`. Redirect URI exacta: `https://TU_DOMINIO/meta-connect.php`. Conectar desde Conexiones y elegir página. En modo desarrollo solo usuarios de la app; clientes externos requieren revisión de Meta. Instagram acepta JPEG y MP4 (H.264/AAC). Métricas: `allow_metrics=true` y cron de `bin/metrics.php`.

**TikTok.** Login Kit + Content Posting API, scopes `user.info.basic,video.publish`, callback `https://TU_DOMINIO/connections.php`, dominio de medios verificado. Direct Post público requiere auditoría de TikTok.

**LinkedIn.** Productos *Sign In with LinkedIn (OpenID)* y *Share on LinkedIn*; redirect `https://TU_DOMINIO/linkedin-connect.php`; `linkedin_client_id`/`secret`. Solo perfil personal y texto.

**Observatorio social.** `allow_social_intelligence=true`; usa Business Discovery de Instagram con la cuenta conectada; un perfil por ejecución, como máximo cada 24 h. No identifica visitantes ni espectadores.

## 8. Multimedia y motores

**Conversión MP4 (FFmpeg).** `allow_media_conversion=true`, `ffmpeg_binary` (comprobar `ffmpeg -version`), límites PHP de subida ≥ 50 MB. Si el hosting no permite ejecutar FFmpeg, los navegadores que graban MP4 nativo siguen funcionando.

**Voz (RunPod Serverless).** Sigue `gpu-workers/voice/README.md`: imagen Docker, endpoint en región europea con *Active workers 0*, recarga automática desactivada, API key en Servicios, endpoint con su precio por hora, «Probar conexión», y presupuesto y política de pago del cliente. Motores: Kokoro (Apache-2.0) y Chatterbox Multilingual (MIT, marca de agua). **Catalán:** solo grabación guiada y muestras; ver PROJECT_STATE §Voz para la vía comercial propuesta.

**ComfyUI propio (imagen/vídeo).** En una máquina con GPU y acceso privado (túnel, nunca expuesto a Internet). Exporta el workflow en formato API con el texto `__PROMPT__` y la semilla `__SEED__`. En `config.php`: `media_generation => ['image' => ['enabled' => true, 'operator_confirmed' => true, 'commercial_license_confirmed' => true, 'cost_class' => 'self_hosted', 'url' => 'http://127.0.0.1:8188', 'workflow' => [...]]]`. Verifica la licencia comercial de cada modelo (p. ej. FLUX.1-dev no es comercial; FLUX.1-schnell es Apache-2.0).

## 9. Pruebas (WSL + Docker)

```sh
docker compose -f docker-compose.test.yml up -d    # MariaDB desechable en 127.0.0.1:3307 (en memoria)
sh bin/test.sh                                     # sintaxis + 39 suites (unitarias, integración, HTTP)
sh bin/test.sh --browser                           # requiere Node, `npm i -g playwright` y Google Chrome
```

Las suites borran y recrean la base: solo aceptan un nombre que termine en `_test`. Nunca apuntes `STUDIO_TEST_DSN` a producción. La prueba de flujo usa un LLM **simulado local**: certifica el flujo interno, no ningún proveedor.

## 10. Problemas frecuentes

| Síntoma | Causa probable | Solución |
|---|---|---|
| La campaña no avanza | Cron del worker no configurado o PHP CLI distinto | §4; `php bin/worker.php --max-tasks=1` |
| «La generación con IA está desactivada» | `allow_api=false` o sin modelos habilitados | §5 |
| Tarea «Bloqueada» | Coste pendiente de autorización o presupuesto agotado | `consumo.php` o presupuesto del cliente |
| «Falta config.php» | Archivo ausente o fuera de la raíz | Copiar `config.example.php` |
| Publicación «Incierta» | La plataforma no confirmó el envío | Revisar en la red social antes de reintentar |
| Error al descifrar conexiones | `oauth_encryption_key` cambiada | Restaurar la clave anterior o reconectar |
| Upload falla con archivos grandes | `upload_max_filesize`/`post_max_size` | Subir a ≥ 50 MB en el panel PHP |

## Corpus català privat
En Voz, selecciona una marca exclusiva para una sola persona, confirma consentimiento, graba y escucha las 70 frases. No mezcles locutores. Exporta el TAR desde el formulario de corpus. En un equipo con Python 3 y FFmpeg: `python3 gpu-workers/catalan/prepare.py corpus-catala.tar corpus-preparat`. Revisa transcripciones, ruido, pronunciación y particiones antes de entrenar. No se envía audio a terceros. Primera fase: 30–60 minutos de voz limpia; ampliar a varias horas si la evaluación lo requiere. No hay entrenamiento ni síntesis catalana neuronal habilitados. Evaluar modelos catalanes AINA y sus licencias comerciales antes de adaptar; no publicar pesos personales sin consentimiento específico.

### Selección de motores multimedia independientes

En config.php se puede añadir `media_routes`, un mapa de identificadores estables (no reutilizar para otro motor mientras existan encargos). Cada entrada usa los mismos campos que media_generation, más `kind` (image/video) y `label`. Por ejemplo, rutas separadas para FLUX, SDXL, Wan y LTX, cada una con su workflow API ComfyUI real, entradas __PROMPT__ y __SEED__, URL loopback o túnel privado. Confirmar licencia comercial de cada checkpoint y coste de infraestructura antes de habilitar. No se incluyen pesos ni workflows de esos modelos. Los motores no configurados no aparecen como seleccionables. Los encargos guardan su ruta; no cambian de proveedor automáticamente. Los modelos comerciales multimedia no están conectados en esta entrega; no introducir claves comerciales en workflows. El motor de texto conserva su política de costes existente.

### Proveedores comerciales opcionales
`providers.php` (administrador del cliente) permite guardar o retirar claves de Higgsfield y Runway cifradas con `oauth_encryption_key` (base64 de 32 bytes). No cambiar esa clave si ya existen credenciales. Crear cuenta y facturación en el portal oficial. Guardar no valida ni ejecuta generaciones. Los adaptadores comerciales y presupuestos están pendientes; los motores propios siguen en `generate.php`.

### Runway BYOK
Configura la clave de tu cuenta en `providers.php`, consulta la tarifa del proveedor y autoriza cada generación en `generate.php` como administrador. El worker procesa Gen-4.5 vertical de cinco segundos. No hay reenvío automático de solicitudes ambiguas. Los resultados se importan a la biblioteca; máximo 50 MB por descarga. El coste real se consulta en Runway. Higgsfield sigue pendiente de adaptador. No se han ejecutado llamadas de pago durante el desarrollo.

### Radar tecnológico
Tras migrar, configura una tarea cron diaria independiente del worker: `php /ruta/creative-studio/bin/radar.php`. Puede ejecutarse manualmente para comprobar el acceso a GitHub. No requiere token ni instala software. Superadministración: `radar.php`. Los candidatos requieren revisión de licencia de código y pesos, pruebas y configuración explícita antes de activarse.

### Auditoría completa en WSL
Instala las extensiones PHP correspondientes a tu versión (`sudo apt install php-mbstring php-mysql php-curl`) si faltan. Ejecuta `sh bin/verify-local.sh` para iniciar la base desechable del compose de pruebas y ejecutar la auditoría. El puerto 3307 debe estar libre. No utiliza la base de producción. Para navegador, configura Playwright según la sección de pruebas y añade `--browser`.

### ElevenLabs opcional (cuenta del cliente)
En `providers.php`, un administrador guarda su clave API. En `premium-voice.php`, selecciona marca, texto, idioma, modelo y el ID de una voz autorizada de su cuenta. Confirma el consumo por solicitud. Eleven v3 admite catalán; Multilingual v2 no. El MP3 se guarda en la biblioteca de la marca y se puede seleccionar como audio en Video Studio. La facturación y límites monetarios corresponden al proveedor; configura límites allí. No se reintentan automáticamente solicitudes fallidas. La llamada es síncrona (hasta 90 segundos), requiere cURL y puede estar limitada por el hosting. No se ha probado con una cuenta real. No incluye clonación remota ni catálogo automático de voces.

### Investigación abierta (SearXNG)
Opcional: despliega una instancia SearXNG administrada por ti, habilita JSON en `search.formats` y configura `searxng_url` en config.php con su origen HTTP(S), sin ruta. El servidor PHP debe poder alcanzarla. No se instala en CDMON automáticamente. Los resultados son pistas no verificadas y se incorporan a la investigación de campañas; no equivalen a tendencias verificadas de redes sociales. No enviar temas confidenciales sin autorización del cliente.

### Generación con fotografía de referencia
Configura una ruta `media_routes` propia con `kind` image o video, `reference_image` true, las autorizaciones habituales y un workflow API de ComfyUI compatible con imagen de entrada. En el nodo LoadImage usa `__REFERENCE_IMAGE__` como valor de `image`; conserva `__PROMPT__` y opcionalmente `__SEED__`. El modelo y los nodos deben estar instalados en el motor. Requiere GD y curl. Sube la foto a la biblioteca de la marca y selecciona la ruta y la referencia en Crear. El motor recibe una copia PNG sin metadatos; el operador debe configurar retención y borrado de entradas en ComfyUI. No se garantiza identidad facial ni calidad neuronal. No hay motor neuronal incluido.

## Infraestructura y comercialización

Superadministración → Infraestructura y rentabilidad calcula costes y cuota mínima en EUR, sin IVA. No factura ni modifica el presupuesto operativo (que conserva su moneda configurada). Introduce tarifas reales del proveedor, incluidos arranque, almacenamiento, transferencias y reintentos. Configura límites efectivos en Superadministración → Clientes y presupuesto global. No actives consumo de pago sin autorización.

SearXNG: en un servidor Docker autorizado, selecciona una imagen oficial revisada y fija su versión o digest en `SEARXNG_IMAGE`. Ejecuta `bash deployment/searxng/install.sh`. El script exige una búsqueda JSON real con resultados antes de devolver éxito. El puerto solo escucha en loopback. Para CDMON remoto utiliza un proxy HTTPS autenticado o un túnel privado administrado; no expongas el puerto directamente. El adaptador actual no implementa autenticación del proxy, por lo que la conexión remota requiere trabajo adicional. En la misma máquina configura `searxng_url` a `http://127.0.0.1:8080`.

RunPod: crea una cuenta, revisa sus tarifas y configura un endpoint compatible con `gpu-workers/voice`, con un límite de gasto en el proveedor. Introduce la clave en Superadministración → Servicios y registra el endpoint y su tarifa en el catálogo existente. No hay aprovisionamiento automático ni contratación de GPU desde esta versión. ComfyUI necesita workflows y pesos instalados por el operador; su conexión actual exige loopback. No se incluyen pesos neuronales ni credenciales.

### Diagnóstico antes de activar servicios
`php bin/health.php` comprueba conectividad y búsqueda real sin lanzar generaciones. `reachable_not_generated` no significa modelo probado. Para SearXNG utiliza el instalador de `deployment/searxng` en un host Docker autorizado. ComfyUI sigue requiriendo un túnel local privado o ejecución local; no exponer su puerto a Internet. Antes de activar RunPod configura límites en el proveedor y revisa arranque, almacenamiento y tiempo inactivo. No hay aprovisionamiento automático ni facturación recurrente en esta versión.

### Gateway GPU remoto HTTPS y aceptación real
En una ruta `media_routes` existente, el administrador puede configurar `url` como origen HTTPS del gateway, `remote_authorized` como true y `gateway_token` como secreto aleatorio de al menos 32 caracteres. El gateway externo debe verificar el Bearer en **todas** las rutas, terminar TLS y mantener ComfyUI inaccesible directamente. No se instala ni se contrata automáticamente. Utilizar una instancia dedicada a Studio; no compartir su almacenamiento con otros clientes externos. Mantener el token fuera de Git. La conexión remota puede consumir presupuesto de infraestructura; el límite de encargos existente no es un límite monetario.

`php bin/health.php` comprueba conectividad, no generación. Tras configurar un workflow y aceptar el coste, `php bin/acceptance-media.php --authorize-compute image legacy` (o `video` y el identificador de ruta) envía un encargo real, espera hasta 15 minutos y valida el archivo recibido. No reintenta envíos inciertos ni cancela automáticamente al expirar. No ejecutarlo sin autorización de gasto. No prueba publicación ni aislamiento del motor.

### Protección de gasto ComfyUI
`php bin/acceptance-media.php` únicamente muestra el plan. El antiguo flag `--authorize-compute` ya no envía trabajos. `--local-only image legacy` permite una prueba únicamente en hardware propio confirmado. Añadir a la ruta local `billing_mode => 'owned_hardware'` y `no_external_billing_confirmed => true` solo si no existe túnel a infraestructura facturable. No elimina costes de electricidad. Las nuevas generaciones ComfyUI externas quedan bloqueadas hasta implementar límites verificables del proveedor. Los trabajos ya enviados pueden seguir consumiendo; comprobarlos en el proveedor. Esta protección no modifica RunPod, Runway ni ElevenLabs.

## Centro de control administrativo
Accede a `control.php` desde Administración global. La vista es exclusivamente de superadministración y consulta datos persistidos, sin contactar proveedores. Reúne autorizaciones por moneda y pagador, operaciones inciertas, paradas, tarifas caducadas, cargos sin conciliar, suscripciones sandbox y campañas. Los enlaces llevan a los módulos existentes para efectuar cambios; no se crean presupuestos paralelos. No representa una comprobación en vivo de GPU ni una garantía de ausencia de cargos. No requiere migraciones adicionales a las 018–021 de la entrega de Claude.

### Series recurrentes
Ejecutar `php bin/migrate.php` para aplicar 022. Abrir `series.php` desde Crear contenido. El cron existente de `bin/worker.php` procesa las series activas; no se necesita otro cron. Las series consumen una campaña por semana si la facturación aplica derechos de uso. No activan proveedores ni autorizaciones económicas. Pausar detiene futuros encargos, no los existentes.

### Microlecciones visuales CPU
Para series de estilo motion, el administrador puede habilitar `allow_autonomous_render` y `allow_educational_render` en config.php. Ambos deben ser true. Requiere FFmpeg con drawtext/fontconfig/libx264, DejaVu Sans y ffprobe. El motor usa el texto real del guion, paleta de marca y clips asignados; no genera voz ni imágenes neuronales. El montaje es silencioso. No llama a proveedores externos; el razonamiento anterior conserva sus propias políticas de gasto. Revisar la pieza antes de publicar. No sustituye escenas de estilos cinematográfico o presentador.

### Locución local opcional
En el servidor de render instala `espeak` mediante el gestor de paquetes del sistema, si está disponible. Configura `allow_autonomous_render`, `allow_educational_render` y `allow_local_narration` a true y `local_narration_binary` a la ruta del ejecutable. Solo afecta a series motion. La voz es sintética clásica, no neuronal ni clonada. No realiza solicitudes externas. Si una locución supera la duración de escena, el trabajo falla explícitamente en lugar de recortar palabras. La pista reemplaza el audio original de los clips en este modo. Comprueba los permisos y disponibilidad en CDMON antes de activar. La prueba local requiere espeak, FFmpeg y ffprobe.

### Verificación de salida

Con las variables STUDIO_TEST_DSN, STUDIO_TEST_USER y STUDIO_TEST_PASS de la base desechable ya configuradas, y Playwright instalado, ejecutar `sh bin/release-check.sh`. No usar la base de producción: las pruebas eliminan las tablas de la base de pruebas. Esta comprobación utiliza fixtures locales y no autoriza compras ni publicación real.

### Dependencias de medios y alternativas
En Ubuntu/WSL: `sudo apt install ffmpeg espeak-ng` y después `sh bin/media-dependencies.sh` desde la raíz. Se detecta eSpeak clásico o NG; una ruta personalizada debe ser absoluta y ejecutable. En hosting compartido confirma disponibilidad y permisos con el proveedor. La ausencia del motor bloquea la prueba, no se contabiliza como éxito.

Superadministración → Infraestructura muestra el inventario de motores y alternativas. No activa servicios. Los modelos abiertos requieren revisar licencia de pesos y dependencias, derechos de referencias y coste de cómputo. No usar MusicGen ni XTTS-v2 para producción comercial sin licencia adicional. No se presupone que una cuota gratuita permita uso ilimitado. Los adaptadores existentes requieren credenciales, permisos y autorización económica; los candidatos no integrados están identificados.

### Modo gratuito (predeterminado)
Si `generation_free_only` no existe en config.php, se interpreta como true. Bloquea nuevas operaciones facturables de SpendGuard incluso con autorizaciones anteriores. No cancela trabajos remotos ya enviados. Para texto se admiten rutas free_quota con declaración vigente de cuenta no facturable y Ollama local con `ollama_owned_hardware_confirmed => true`. OpenRouter exige variante :free o openrouter/free y precio máximo cero. No activar recargas automáticas ni tarjetas en cuentas gratuitas. Las cuotas pueden agotarse; no se sustituye por un modelo de pago. El operador puede cambiar explícitamente el modo en el futuro con `generation_free_only => false`, manteniendo SpendGuard. Sound Studio permite crear WAV de locución básica en CA/ES/EN con eSpeak, guardarlos y reutilizarlos. Requiere `sudo apt install espeak-ng ffmpeg` en Ubuntu; no es clonación vocal. Los motores neuronales abiertos requieren hardware y no están desplegados por este ZIP.

### SDXL propio: imagen y variación de fotografía

Opcional, sin API de pago. Instala ComfyUI siguiendo https://github.com/comfyanonymous/ComfyUI (en el mismo equipo que PHP), revisa la licencia de los pesos https://huggingface.co/stabilityai/stable-diffusion-xl-base-1.0 y ejecuta `sh deployment/comfyui/download-sdxl.sh /ruta/ComfyUI` (aprox. 7 GB). Arranca ComfyUI con `python main.py --listen 127.0.0.1 --port 8188` en su entorno Python. Solo si es hardware propio sin facturación externa, añade `'sdxl_owned_confirmed'=>true,` a config.php. No habilites esta opción para túneles hacia servicios facturables. En Generar IA aparecerán dos workflows integrados; ejecuta el worker habitual para procesarlos. Los resultados se guardan en la biblioteca de marca y pueden utilizarse en Dirección artística. No se incluyen pesos ni se ha probado inferencia neuronal en esta entrega. No es un motor ejecutable en hosting compartido sin recursos adecuados.

### SDXL en otro servidor (sin facturación por uso)

CDMON conserva PHP, MySQL y los recursos. En un equipo propio o cedido sin facturación externa, instala ComfyUI y descarga SDXL con `sh deployment/comfyui/download-sdxl.sh /ruta/ComfyUI`. Arranca ComfyUI escuchando exclusivamente en 127.0.0.1:8188. Configura Caddy con `deployment/comfyui/Caddyfile.example`, un dominio DNS que apunte al equipo, y las variables STUDIO_GPU_DOMAIN y STUDIO_GPU_TOKEN (genera el token con `openssl rand -hex 32`). No expongas el puerto 8188. Usa una instancia dedicada a Studio; no compartas el token con clientes. Configura el servicio para reinicio automático y restringe el acceso al servidor. En config.php de Studio añade:

```php
'sdxl_owned_confirmed' => true,
'sdxl_remote' => [
 'url' => 'https://gpu.tudominio.com',
 'token' => 'TOKEN_GENERADO',
 'owned_confirmed' => true,
 'no_external_billing_confirmed' => true,
],
```

Las confirmaciones solo son válidas para infraestructura sin facturación externa; no las uses para eludir Free First en alquileres GPU. Ejecuta `php bin/image-engine-check.php` para comprobar conectividad y checkpoint sin inferencia. Después genera una imagen desde Generar IA y verifica el resultado en la biblioteca. El gateway es una configuración de ejemplo, no un servicio instalado; requiere Caddy y ComfyUI operativos. No hay prueba real de inferencia incluida en esta revisión.

### Infraestructura neuronal externa (6/12/2026)
Mantener CDMON como aplicación y datos. Para pruebas gratuitas, usar únicamente infraestructura propia autorizada o experimentar manualmente con contenido no confidencial en Hugging Face. ZeroGPU no garantiza capacidad privada gratuita para producción. No declarar un alquiler GPU como hardware propio gratuito.

Para un futuro piloto de pago, comparar RunPod Serverless 24 GB (0,75 USD/h publicados) con Pod A5000 (0,27 USD/h publicados) y Vast.ai (variable). Configurar cero workers activos, máximo uno inicialmente, región adecuada, límite de cuenta y revisar almacenamiento/arranque. El adaptador RunPod existente corresponde a voz; no conectar workflows ComfyUI a ese adaptador como si fueran compatibles. Para SDXL usar el gateway HTTPS de deployment/comfyui sobre hardware autorizado. El modo Free First permanece activo; no se provisiona ni factura automáticamente.

### Selección creativa automática
En Generar IA el cliente elige imagen o vídeo y prioridad. Studio selecciona únicamente rutas autorizadas sin facturación externa, compatibles con la referencia. Los valores opcionales `quality_score` y `speed_score` (0–100) son prioridades administrativas, no benchmarks medidos. Sin motor compatible se bloquea el encargo. No se activa un proveedor comercial como fallback.
Para un futuro endpoint RunPod Flex: mínimo 0, máximo 1 worker inicialmente, timeout 600 s, idle 5 s; revisar coste de arranque y almacenamiento. No se provisiona ni activa automáticamente.

### Aceptación real del motor gráfico
En un equipo Linux propio con GPU NVIDIA, `sh deployment/comfyui/install-owned.sh /ruta/ComfyUI COMMIT_REVISADO` instala ComfyUI en un entorno virtual y comprueba CUDA y el checkpoint. Requiere seleccionar un commit revisado y acceso a Internet. No ejecutar en CDMON compartido. Tras configurar el gateway HTTPS y confirmar hardware propio sin facturación externa, ejecutar `php bin/image-engine-check.php` y `php bin/image-engine-acceptance.php --generate`. Esta última prueba genera realmente una imagen, valida dimensiones y formato y muestra el hash. No habilita proveedores facturables.

### Pizarras educativas
Acceso `teaching.php` desde Estudio creativo. Selecciona marca, red, proporción y estilo, escribe el título y entre dos y seis pasos (uno por línea). Opcionalmente solicita una propuesta de texto con IA; usa el motor LLM y sus autorizaciones existentes. Revisa el texto y crea el documento editable. La vista previa animada es conceptual; el documento contiene páginas acumulativas para exportar imágenes. No requiere migraciones ni claves adicionales. El logo se selecciona en Mi marca desde la biblioteca de recursos.

Pizarras: abre teaching.php, elige formato, estilo y pasos. Ajusta duración y zoom, pulsa sobre el lienzo para seleccionar el foco manual. Reproduce y exporta manteniendo la pestaña visible. El navegador determina MP4/WebM; para publicar un WebM conviértelo a MP4 compatible antes de adjuntarlo. La presentación editable se guarda con el botón Crear presentación editable. No necesita GPU ni IA para el modo manual.

### Audio de pizarras
Importa una locución o graba con el micrófono (HTTPS o localhost), añade música y ajusta volúmenes. La exportación mezcla pistas mediante Web Audio API y MediaRecorder. La clonación vocal sigue dependiendo del motor configurado en Voz; descarga su resultado e impórtalo. La duración se puede ajustar al audio completo, no a cada frase. Exportación en primer plano; MP4 o WebM según navegador.


## Redes sociales independientes (Instagram Login, Facebook Login, TikTok y LinkedIn)

Cada conexión se guarda cifrada por cliente, marca y red. No es obligatorio vincular todas las redes. Las aplicaciones OAuth pertenecen al operador de Studio; el cliente solo concede acceso a su cuenta en el proveedor. En Conexiones se confirma la identidad, se reconecta o se desconecta cada red. La desconexión local bloquea los envíos programados de esa red; no revoca los permisos en el proveedor. Las cuentas antiguas definidas en config.php deben retirarse allí antes de desconectarlas.

### Instagram sin Facebook

En https://developers.facebook.com/apps/ configura el producto Instagram con Instagram Business Login. Usa el ID y secreto específicos de Instagram, no los de Facebook Login. Registra como callback exacto:
`https://studio.eveliax.com/instagram-connect.php`

Solicita `instagram_business_basic` y `instagram_business_content_publish`. Para cuentas de clientes externos al equipo de la app necesitas los accesos avanzados y revisiones que exija Meta. El cliente debe usar una cuenta profesional; la publicación de stories requiere tipo empresa confirmado. El inicio de sesión independiente no solicita permisos de anuncios, mensajes ni insights.

En local, configura `instagram_app_id`, `instagram_app_secret` e `instagram_graph_version` en config.php, sin incorporarlos a Git. El OAuth real necesita el dominio HTTPS autorizado. Una cuenta conectada no implica permisos de publicación verificados. Los medios se entregan mediante URLs firmadas accesibles públicamente por Meta.

### Coolify (web y worker)

Variables opcionales, vacías por defecto:
- STUDIO_INSTAGRAM_APP_ID, STUDIO_INSTAGRAM_APP_SECRET, STUDIO_INSTAGRAM_GRAPH_VERSION
- STUDIO_META_APP_ID, STUDIO_META_APP_SECRET, STUDIO_META_GRAPH_VERSION (Facebook o Meta conjunto)
- STUDIO_TIKTOK_CLIENT_KEY, STUDIO_TIKTOK_CLIENT_SECRET
- STUDIO_LINKEDIN_CLIENT_ID, STUDIO_LINKEDIN_CLIENT_SECRET, STUDIO_LINKEDIN_API_VERSION

Callbacks exactos para el dominio de cada entorno: /instagram-connect.php, /meta-connect.php, /connections.php (TikTok) y /linkedin-connect.php. Configura únicamente los proveedores que uses. No copies secretos en documentación ni commits.

STUDIO_ALLOW_PUBLISH=0 por defecto: permite preparar borradores y conectar cuentas, sin enviar contenido. Activa STUDIO_ALLOW_PUBLISH=1 y STUDIO_WORKER_ENABLED=1 solo tras revisar permisos, URL pública, cola de publicaciones, worker y destinatarios. El worker procesa cada publicación por su marca y plataforma; conectar Instagram no crea una conexión Facebook. Los tokens directos de Instagram se intentan renovar durante los ciclos del publicador antes de su caducidad; los revocados o caducados necesitan reconexión. Verifica una publicación autorizada en una cuenta de prueba antes del uso comercial.

TikTok conserva el flujo de consentimiento del creador y privacidad exigido por su API; LinkedIn actualmente conecta perfiles personales. No se afirma que todas las funciones nativas estén disponibles por API.


### Instagram Unified Login (aplicaciones nuevas)
Usa App ID y App Secret de Meta (Configuración básica), y el Configuration ID compatible con Instagram. Registra el callback HTTPS exacto `https://studio.eveliax.com/instagram-connect.php`; para pruebas con túnel usa la URL HTTPS del túnel en public_url y registra su callback exacto. En local config.php: meta_app_id, meta_app_secret, meta_instagram_config_id, meta_graph_version (v27.0 si está disponible). En Coolify, web y worker:
```dotenv
STUDIO_META_APP_ID=
STUDIO_META_APP_SECRET=
STUDIO_META_INSTAGRAM_CONFIG_ID=
STUDIO_META_GRAPH_VERSION=v27.0
STUDIO_ALLOW_PUBLISH=0
STUDIO_WORKER_ENABLED=1
```
Con config_id no se necesitan STUDIO_INSTAGRAM_APP_ID ni STUDIO_INSTAGRAM_APP_SECRET. Sin config_id se conserva el conector anterior. Configura los permisos requeridos por la plantilla, instagram_content_publish y opcionalmente instagram_manage_insights; no autorices activos de publicidad que no uses. Meta permite escoger Instagram o Facebook, pero Studio guarda únicamente Instagram. Elige la cuenta exacta en Conexiones y comprueba su identidad en Diagnóstico. Los tokens SUAT se guardan cifrados con business ID, config ID y versión; no usan ig_refresh_token. Si son revocados, reconectar; la rotación BISU no está implementada. Stories requieren tipo empresa confirmado; si Graph no expone ese dato quedan asistidas/bloqueadas. Los webhooks y la revisión avanzada para clientes externos requieren configuración y pruebas adicionales. Verificar OAuth, permisos y publicación real antes de habilitar envíos. No hace falta introducir el token de prueba en Coolify.
Referencia: https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-unified-login/get-started

### Operador SaaS y conexión de clientes
Superadministración > Integraciones muestra las cuatro configuraciones globales, claves pendientes (solo nombres), callbacks exactos y requisitos de revisión. Los secretos siguen en config.php local o variables privadas de Coolify; no se guardan desde el navegador. El estado configurado no certifica aprobación externa.
El cliente (incluida Eveliax) entra en su espacio, abre Conexiones, pulsa la red deseada, autoriza en el proveedor y confirma la cuenta. No necesita Meta Developers ni generar tokens. Se cifra también la credencial provisional de selección; la autorización se vincula a usuario, cliente y marca. Diagnóstico de solo lectura para las cuatro redes. Cambiar una cuenta bloquea publicaciones programadas para revisión; desconectar o sustituir mientras existan envíos en curso o inciertos requiere resolverlos primero.
La conexión conjunta anterior no se ofrece en la interfaz del cliente; las conexiones guardadas se conservan. Se conserva OAuth anterior para apps compatibles. Los proveedores no configurados se muestran deshabilitados. No se requiere migración para esta entrega.
Antes de comercializar, comprobar con cuentas reales la revisión y aprobación de Meta, auditoría TikTok y permisos LinkedIn. LinkedIn se limita a perfiles personales; la API de páginas requiere acceso separado. La revocación en proveedor, rotación SUAT y renovación LinkedIn no están automatizadas; reconectar si caduca o se revoca. No activar allow_publish hasta validar los medios HTTPS, las autorizaciones y los destinos. No hay costes ni nuevos servicios.

### Grabar reels con teleprompter
Editor de vídeo > Grabar reel con cámara y teleprompter (talking-reel.php). Elige marca, escribe guion y graba con cámara/micrófono o sube un MP4/WebM/MOV (50 MB, 90 segundos). Requiere HTTPS o localhost, autorización del navegador, FFmpeg/ffprobe y espacio privado. Se convierte en MP4 H.264/AAC vertical 720×1280 conservando la voz y se crea un proyecto manual editable; no publica ni entrena modelos. Las escenas duran hasta 30 s, con precisión de medio segundo. La alternativa sin cámara crea escenas de texto con duración inicial estimada. El guion se guarda separado del caption. Los subtítulos de una toma de cámara no se inventan: edítalos o usa transcripción existente.
Audio del editor permite generar Ona/Pau con Piper si el servicio privado deployment/speech está configurado (speech_url/speech_token). No son la voz de Evelia. Se conservan las licencias y se pide revisar derechos. ZipVoice-CA (Apache-2.0 según model card https://huggingface.co/ebellob/ZipVoice-CA) es la ruta de voz personal con consentimiento y referencia activa; no se descarga ni entrena ningún modelo desde esta funcionalidad. Revisar deployment/zipvoice/README.md antes de desplegar; no activar RunPod ni APIs pagadas. Revisar atribución FestCat/UPC y condiciones CC BY-SA 3.0 ES de los modelos Piper, así como las licencias de dependencias antes de comercializar. No requiere migraciones.

### Recuperación de propuestas multimedia de campaña
Diagnóstico de solo lectura: php bin/campaign-media-status.php. En desarrollo ligero, bash bin/dev-worker.sh --campaign-media ejecuta un ciclo acotado: selección y encolado de hasta cuatro piezas, una operación de imagen y una de motor propio vinculada a campaña. Repetir para avanzar dependencias; producción utiliza el worker habitual. No activa publicación, facturación, RunPod ni motores pagados. La generación neuronal sigue supeditada a campaign_auto_images, fuentes autorizadas de la marca y motores gratuitos/propios configurados. Una imagen de referencia de un reel no es vídeo. Las piezas fallidas o inciertas no se reenvían sin intervención: revisar el motor y usar Buscar recurso automáticamente para una nueva revisión, salvo resultado incierto. No se requiere migración.

Reels de campaña: cada pieza nueva tiene storyboard de 3–8 planos distintos de 2–10 s. Las campañas antiguas sin escenas se planifican mediante el motor de texto propio autorizado. El worker obtiene clips permitidos o encola vídeo neuronal por escena, directamente o con imagen de partida. Solo presenta un MP4 final tras comprobar duraciones, clips distintos y montaje vertical H.264/AAC; conserva sonido de origen si existe. No sintetiza automáticamente música ni voz ni incrusta subtítulos de guion en esta entrega; se conservan las indicaciones del storyboard. Los vídeos existentes se conservan. Para desarrollo, bash bin/dev-worker.sh --campaign-media --watch (Ctrl+C para detener). No activa gasto ni publicación. Los resultados inciertos y fallidos requieren diagnóstico; no se reenvían ciegamente.

### Entrega de pizarras
Formación visual permite descargar el vídeo o preparar un borrador MP4 directamente. Se mantienen composición, filtro y mezcla del lienzo. Biblioteca de audio por marca con revisión de licencia y efecto sonoro temporizado. No se integra automáticamente el catálogo musical oficial de las redes. La exportación a publicación requiere FFmpeg/ffprobe, allow_media_conversion=true (en Coolify ya está activado), límite PHP de subida de 50 MB y pestaña visible durante la grabación. No activa publicación automática.

Pack inicial de sonidos originales de Studio: dos fondos procedurales y cuatro efectos, importados de forma explícita a la biblioteca de la marca. Sin samples externos ni llamadas de pago. CC0 declarado para estos recursos propios, no para el catálogo musical de las redes.

Propuestas: las tarjetas de campaña abren la preparación del borrador y conservan el MP4 existente; una idea sin vídeo puede convertirse en borrador sin publicarse. El editor importa un único MP4 adjunto, mide su duración y conserva el original. Solo puede sustituir el adjunto original exacto o su propia exportación previa, con revisión de licencias. Los bloqueos de envío incluyen acciones de recuperación. Guardar texto sin elegir otro recurso no desactiva la generación. No cambia la autorización global de publicación.

### Exploración y propuestas guardadas
Aplicar las migraciones 20261212_003 y 004 (php bin/migrate.php). Los corazones guardan por marca: los recursos acabados se copian a un almacén privado independiente y los conceptos se guardan como texto/metadatos. Quitar el favorito elimina únicamente sus copias; los borradores y publicaciones se independizan al prepararse. Biblioteca muestra una colección de guardados, separada del catálogo y los archivos originales. Los resultados automáticos sin publicación se ocultan del listado principal de biblioteca; el almacenamiento temporal y la eliminación segura de todos los resultados originales de producción aún requieren una política de retención con trazabilidad de referencias. No purgar manualmente brand_resources. El explorador carga páginas progresivamente y permite solicitar cuatro lotes adicionales por marca y día UTC, uno pendiente a la vez; ideas usa solo el motor de texto propio y no renderiza archivos. Los posts, stories y reels utilizan el worker existente y sus límites gratuitos; los carruseles nuevos se plantean como ideas para completar en el estudio gráfico. En producción, el worker general de Coolify ya ejecuta auto_proposals_tick y production_tick. En desarrollo ligero, bash bin/dev-worker.sh --proposals --watch ejecuta exclusivamente lotes automáticos no compartidos y dependencias de imágenes/vídeo propias. No activa publicación, facturación, voz ni GPU de pago. Si no existen motores autorizados, se muestra el bloqueo.


### Seguridad de producción: TLS, Cloudflare y auditoría (12/12/2026)

- En Coolify, mantén los secretos de proveedor en variables privadas del servidor y el fichero config.php fuera de public/. Nunca uses prefijos de exposición al frontend. No regeneres las claves de cifrado existentes. Los tokens OAuth por marca se almacenan cifrados. No subas secretos a Git; si hubo una exposición, revoca y rota la credencial.
- Raíz web exclusivamente public/. Comprueba desde fuera que /.env, /config.php, /src/core.php, /private-assets/ y /private-voices/ responden 403/404. No expongas MySQL, FFmpeg workers ni ComfyUI a Internet directamente.
- Cloudflare: activar proxy para studio, configurar Full (strict) con certificado válido en el origen, redirección HTTP a HTTPS en el borde y WAF compatible con el plan. Restringir acceso directo al origen cuando la topología lo permita. No cambiar nameservers sin copiar y comprobar previamente todos los registros del dominio, incluidos correo y otros subdominios.
- Antes de activar la exigencia HTTPS, verificar cómo llega TLS a PHP. Si el proxy inmediato termina TLS y PHP recibe HTTP, configurar STUDIO_TRUSTED_PROXIES con las IP exactas del proxy inmediato (separadas por comas), asegurarse de que este reemplaza X-Forwarded-Proto y que no existe acceso directo no autorizado al backend. No confiar en cabeceras enviadas por clientes, rangos abiertos ni en una IP de Cloudflare si el salto inmediato es otro proxy. Después de verificar cookies Secure y la conexión TLS, activar STUDIO_REQUIRE_HTTPS=1 en el servicio web. Si cambia la IP del proxy, actualizar la configuración o usar terminación TLS reconocida por PHP. No activar estas opciones en HTTP local.
- CSP base activa en las páginas con sesión: base-uri self, object-src none, frame-ancestors none. STUDIO_CSP_REPORT_ONLY=1 permite detectar infracciones de una política más estricta en la consola del navegador, sin romper editores. No es una CSP estricta efectiva hasta eliminar scripts/estilos incompatibles y ensayar las integraciones. HSTS solo en solicitudes TLS reconocidas. No activar preload/includeSubDomains sin verificar todos los subdominios.
- Bot Fight Mode gratuito no permite excepciones por reglas WAF. Puede bloquear webhooks, APIs y las descargas de medios por Meta/TikTok: probar las rutas OAuth, medios firmados y webhooks desde proveedores reales; no activar desafíos indiscriminadamente. Mantener rate limiting de aplicación y validar firmas de webhooks.
- MySQL/MariaDB no ofrecen el mecanismo RLS de PostgreSQL. Mantener filtros de tenant_id y brand_id en las consultas y validación de roles en servidor, incluyendo colas y recursos. No interpretar un filtro de UI como autorización; comprobar sistemáticamente accesos cruzados con cuentas de prueba.
- Auditoría: php tests/security_hardening.php; sh bin/test.sh contra la BD desechable. Para SAST, ejecutar el workflow Security audit (opt-in) desde GitHub Actions; para activarlo automáticamente en develop, definir STUDIO_SECURITY_CI_ENABLED=1 en las variables del repositorio solo después de comprobar la cuota de minutos y el presupuesto. El workflow usa Semgrep CLI con métricas desactivadas, no requiere cuenta de Semgrep, y falla si encuentra hallazgos; revisar falsos positivos y corregir los reales. El conjunto OWASP es una guía, no una certificación. No se ha certificado el dominio, las integraciones en vivo ni la ausencia de vulnerabilidades.
- Propuestas: dirección artística determinista y diversa por lote, instrucciones visuales y movimiento mejorados. El motor de imagen admite perfil y semilla explícitos; el mismo encargo sigue siendo idempotente, una semilla nueva solicita una variante nueva. El límite diario se serializa por cliente y no por marca. Estas mejoras no añaden modelos ni habilitan GPU de pago. La calidad perceptual de imágenes/vídeos aún necesita comparación con outputs reales de motores autorizados.


### Aceptación de servicios desde el servidor (sin GPU de pago)

Desde el contenedor **web** o **worker** de Creative Studio, con la configuración real y las migraciones aplicadas:

```sh
php bin/model-acceptance.php --probe-runpod
php bin/model-acceptance.php --help
```

El diagnóstico anterior solo comprueba configuración, salud y conexiones; no genera ni cambia credenciales. Para acreditar inferencia de motores gratuitos o de infraestructura propia, usa un ID de usuario activo de superadministración y elige los motores explícitamente:

```sh
php bin/model-acceptance.php --actor=ID --run=cloudflare-klein,cloudflare-schnell,image-worker
php bin/model-acceptance.php --actor=ID --run=speech:ca-ona,zipvoice
php bin/model-acceptance.php --actor=ID --run=qwen3.5:4b,qwen3.5:9b
php bin/model-acceptance.php --actor=ID --run=qwen3-embedding:0.6b,qwen3-embedding:4b
```

Sustituye `ID` por el identificador real. Ejecuta las pruebas de CPU de una en una si el servidor está ocupado. Las pruebas de imagen consumen la cuota autorizada; el worker reserva una petición por cada operación. El diagnóstico no instala pesos ni crea endpoints, no activa facturación, no utiliza material de clientes y no cambia autorizaciones. Un fallo o una configuración ausente requiere revisar el servicio indicado, no forzar un estado verde. Los resultados técnicos se registran en el centro de modelos; no acreditan calidad creativa. La prueba de ZipVoice mide inteligibilidad con una referencia sintética, no el parecido de la voz personal.

RunPod: comprobar primero la conexión, el endpoint compatible, la tarifa, el techo/saldo, el presupuesto y la autorización por cliente. Solicitar después la prueba individual desde **Centro de modelos → GPU · preparación operativa**, con el importe máximo visible. El trabajo pasa por la cola real y SpendGuard. No existe un modo de aceptación masiva facturable. La ruta RunPod de imagen es opcional: FLUX y el worker de retoque son independientes. No desplegar modelos de uso no comercial ni sustituir resultados ausentes por ejemplos ficticios.


### Clips de reacción y memes (biblioteca de marca)

- Biblioteca → Clips, memes y reacciones: Pixabay para vídeos cuando existe una clave; Wikimedia Commons (CC0 o dominio público explícito) funciona sin clave; Openverse para imágenes. Pexels es opcional, no es requisito.
- Configura la clave de Pixabay desde Superadministración → Servicios (cifrada), o en `provider_keys['pixabay']` en config.php privado. La variable de entorno indicada por el catálogo de servicios es `STUDIO_PIXABAY_API_KEY`; debe llegar a la configuración del proceso web/worker. Nunca se versionan claves.
- Busca una escena o reacción, previsualiza los vídeos de Pixabay, revisa la ficha y licencia original, y elige importar el vídeo o recortar un intervalo de inicio 0–3600 s y duración 1–30 s (ambos campos obligatorios para recortar). Se guarda un MP4 H.264 en el almacenamiento privado de la marca, conservando el identificador de origen, autor, licencia y rango. Commons sin recorte se convierte como máximo a 60 s.
- El recorte requiere FFmpeg/ffprobe instalados. Límite de descarga y de archivo: 50 MiB. No se admiten URLs arbitrarias ni descargas masivas. Pixabay exige caché durante 24 horas y búsquedas humanas; el catálogo no se precarga.
- Para escenas de películas o series que no aparezcan en las fuentes admitidas, utiliza la subida múltiple existente con archivos obtenidos lícitamente. La procedencia y la autorización de publicación comercial deben revisarse antes de publicar; un clip corto no es una licencia.
- Prueba unitaria: `php tests/reaction-clips.php`. Para aceptación real, prueba una búsqueda y dos intervalos del mismo vídeo en una marca de pruebas, verifica que aparecen en Mi biblioteca y que otro cliente no puede abrirlos.
