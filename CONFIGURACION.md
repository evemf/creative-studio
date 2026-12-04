# Configuración de Creative Studio

1. Copia `.env.example` a `.env` y sustituye los secretos. Genera `APP_SECRET` mediante `python3 -c "import secrets;print(secrets.token_hex(32))"`.
2. Configura `ADMIN_EMAIL` y `ADMIN_PASSWORD` (mínimo 14 caracteres). La aplicación crea este administrador en el primer arranque. Cambiar la contraseña de `.env` después del primer inicio **no** actualiza su hash en la base de datos.
3. Mantén `SESSION_HTTPS_ONLY=false` **solo en localhost**. Bajo HTTPS configura `true` y `ALLOWED_HOSTS` con el hostname real.
4. Por defecto, la base de datos SQLite reside en `/data/creative.db` con Docker, conservada en un volumen. Para despliegues con varios workers, migrar a PostgreSQL y aplicar migraciones/versionado.
5. Ollama es opcional: define `OLLAMA_URL` y `OLLAMA_MODEL`. Ejecuta un modelo en tu máquina y asegúrate de que la URL sea accesible desde Docker. Si no está accesible, el guionista funciona en modo borrador determinista y lo registra.
6. La integración con Postiz se activa con `POSTIZ_BASE_URL`, `POSTIZ_API_KEY` y `ENABLE_SOCIAL_PUBLISHING=true`. Mantén este último en `false` hasta autorizar cuentas reales, comprobar el dominio público de medios y validar cada permiso. Creative Studio guarda identificadores de canales, **no** tokens OAuth de redes sociales.

### Convenciones

- Contenido: `idea` → `draft` → `approved` → `scheduled`. **Scheduled** significa solamente que la fecha está guardada. No significa publicado.
- Los agentes `publisher` y `analyst` son contratos/preflight pendientes de OAuth y APIs. No tienen capacidad de publicación ni reportan métricas ficticias.
- Recursos alojados en `/data/media`. Backups del volumen deben incluir tanto base de datos como imágenes y vídeos.
- Los uploads aceptan imágenes JPEG, PNG y WebP válidas, limitadas a 12 MiB, re-guardadas como PNG.

### Autopilot semanal

Cada marca tiene un control **Activar producción semanal** y dos cuotas independientes para reels y stories. El proceso `scheduler` en Docker revisa cada hora qué marcas están habilitadas; una tabla `weekly_plans` impide generar dos veces la misma semana. El límite de seguridad es 12 borradores semanales por marca. Cada creatividad generada queda en `draft` para revisión humana. Si un render individual falla, se registra y no se marca como realizado.

### Programación externa

Los posts se gestionan mediante el API REST de Postiz. La acción se realiza solo al seleccionar una plataforma y confirmar una fecha. Instagram Stories solo funciona con los tipos de cuenta y permisos que autoriza Meta. TikTok utiliza `UPLOAD` para completar manualmente la publicación. No utilizar servicios de generación musical/visual sin revisar sus licencias.

## Cambios 0.8.0
Para instalación nueva copiar `.env.example` a `.env` y configurar secretos. Ollama está declarado en Compose; `model-init` descarga el modelo. Comprobar `docker compose logs model-init` y `/api/v1/services` tras iniciar sesión. Para instalaciones existentes cambiar OLLAMA_URL a http://ollama:11434. ENABLE_NARRATION=true activa eSpeak NG (voz sintética básica). ComfyUI requiere URL, archivo workflow API accesible dentro del contenedor y COMFYUI_PROMPT_NODE (nodo CLIPTextEncode de texto positivo). SearXNG requiere URL de instancia con formato JSON habilitado. Ninguno de estos dos servicios se instala automáticamente. No exponer servicios IA a Internet.

### Audio e investigación (v0.11.0)
Para instalaciones nuevas, copiar `.env.example` a `.env`. En instalaciones existentes, añadir `SEARXNG_URL=http://searxng:8080`, `PIPER_MODEL=/data/voices/es_ES-davefx-medium.onnx` y `ENABLE_MUSIC=true` si se desean estas funciones. La primera descarga de voz se ejecuta en `voice-init`. Para desactivar la voz neuronal, dejar `PIPER_MODEL` vacío. SearXNG no expone puertos al host.

## Prueba personal de Instagram (v0.14)
Crea una marca desde Marcas, sube fotos propias y entra en Studio. Selecciona Imagen o Carrusel; cada diapositiva tiene edición y descarga JPEG individual. Stories y reels mantienen el flujo anterior. El carrusel todavía no se envía a redes: exporta las cinco diapositivas manualmente.

Para publicar mediante Postiz, configura POSTIZ_URL y POSTIZ_API_KEY según tu instalación y vincula la cuenta profesional de Instagram desde Postiz. No introduzcas tu contraseña de Instagram en Creative Studio. La integración directa Meta y la publicación automática de carruseles aún no están disponibles.

GPU: no contrates una instancia permanente para esta prueba. Para ComfyUI remoto configura COMFYUI_URL y COMFYUI_WORKFLOW (ruta de workflow API compatible); utiliza un túnel privado, nunca expongas ComfyUI sin autenticación. Vast.ai y RunPod permiten alquiler por horas; comprueba el precio final, almacenamiento y licencia del modelo antes de contratar. Las APIs de imagen bajo demanda todavía no están integradas. No hay un límite de gasto automático implementado: no habilites recargas automáticas.

### Instalación asistida
Ejecuta `./install.sh` desde la raíz con Docker Compose v2 y Python 3 instalados. Para publicar carruseles, conecta Instagram en Postiz, vincula su identificador a la marca, aprueba el contenido y programa desde el editor. Comprueba el resultado en Postiz. La prueba automatizada simula la API; no verifica permisos reales.

## Instagram directo (sin Postiz)
1. Usa una cuenta profesional; para stories utiliza una cuenta de empresa.
2. En https://developers.facebook.com/ crea una app con Instagram API con Instagram Login. Autoriza tu cuenta de prueba y obtiene su ID y token con instagram_business_basic e instagram_business_content_publish. Para clientes externos revisa el acceso avanzado y revisión de Meta.
3. En `.env`, sustituye `1` por el ID numérico de la marca (visible en la URL /brands/1), introduce `INSTAGRAM_1_USER_ID` y `INSTAGRAM_1_TOKEN`. Nunca compartas el token. Renueva antes de caducar.
4. Configura PUBLIC_BASE_URL con HTTPS público que llegue a la aplicación (no localhost), ALLOWED_HOSTS con el dominio y SESSION_HTTPS_ONLY=true. Recrea web y scheduler. Meta descarga los archivos por URLs firmadas temporales.
5. Genera y aprueba una pieza, selecciona Instagram directo y programa la fecha. El scheduler consulta cada 30 segundos, salvo cuando está ocupado produciendo. Si el envío queda indeterminado comprueba la cuenta antes de repetir: no hay reenvío automático.
6. Verifica una imagen, carrusel, story y reel por separado. Esta integración no ha sido probada contra una cuenta real. La versión de Graph API es configurable.

## Operaciones por marca (0.17)
Desde Marcas → Operaciones y analítica, el administrador puede guardar ID y token de Instagram cifrados. No se muestran después de guardar. Opcionalmente define `VAULT_KEY` (clave Fernet generada con `python -c 'from cryptography.fernet import Fernet; print(Fernet.generate_key().decode())'`); consérvala junto con APP_SECRET en una copia segura. No cambies la clave sin migrar los secretos. Las variables Instagram anteriores siguen funcionando si no hay registro cifrado.
La publicación automática es opt-in y afecta a nuevos reels y stories semanales, separados tres horas. Desactivarla no cancela trabajos ya programados. La actualización manual de resultados obtiene likes y comentarios de publicaciones directas de Instagram cuando Meta los devuelve. El presupuesto en céntimos USD y las reservas transaccionales constituyen una base para proveedores de pago: todavía no hay un proveedor de pago conectado a las reservas, ni facturación real.

### Gestión de clientes
En Equipo y accesos crea una cuenta con contraseña inicial de al menos 14 caracteres y asigna una marca. Entrega la contraseña por un canal seguro; el cliente puede cambiarla en Mi cuenta. Desde administración puedes suspender, reactivar, asignar marcas, restablecer contraseñas y cerrar todas las sesiones. No requiere SMTP. La suspensión no cancela publicaciones ya programadas.

### Dirección artística
Abre un borrador de imagen o carrusel, entra en Canvas Studio y selecciona Editorial, Cartel tipográfico o Composición dividida. Generar composición guarda un JPEG y sus capas editables. Usa los colores de la marca y la fotografía asignada a la diapositiva, si existe. Reemplaza el diseño anterior. No necesita GPU ni API externa.
