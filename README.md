# Eveliax Creative Studio

**Estudio creativo multiempresa, ejecutable localmente, con generación real de stories PNG y reels MP4 sobre CPU, planificación semanal y adaptador Postiz opcional.**

> Estado honesto: versión 0.6.0, **piloto funcional de producción creativa**, NO producto SaaS listo para despliegue público sin revisión ni sistema completo de publicación. La publicación en Instagram, TikTok y Facebook está disponible mediante un adaptador opcional a una instancia Postiz ya autorizada, pero **no se ha verificado con cuentas reales**. El calendario, por sí mismo, solo guarda fechas internas. Ver `PROJECT_STATE.md`.

## Qué funciona

- Inicio de sesión privado con scrypt y sesión firmada, protección CSRF, headers y host allowlist.
- Alta y edición de marcas, Brand Kit, tonos, paleta, briefs y cuotas semanales por marca.
- Biblioteca de imágenes con decodificación, límites y re-encoding a PNG.
- Agentes diferenciados en `studio/agents/` y registro de ejecuciones.
- Plan editorial y guiones con Ollama local opcional. Si Ollama no está disponible, utiliza un texto basado en el brief y registra el fallback. **No se presenta el fallback como IA**.
- Story 1080×1920 (Pillow) y reel H.264 MP4 1080×1920 (FFmpeg, animación de zoom y fundidos), descargables.
- Vista previa, edición, aprobación y calendario de contenido.
- Planificador semanal autónomo en servicio `scheduler`, opt-in por marca, idempotente por semana y con máximo 12 piezas por marca/semana. Crea borradores, no publicaciones sin autorización.
- Logo original superpuesto en las creatividades cuando se configura correctamente.
- Adaptador para listar integraciones autorizadas, subir medios y solicitar programación a Postiz autohospedado, inicialmente deshabilitado. TikTok utiliza `UPLOAD`: exige terminar la publicación manualmente en la app.
- Dashboard y diseño responsive, con un estilo oscuro y acento lima.

## Arranque rápido con Docker

```bash
cp .env.example .env
python3 -c 'import secrets; print(secrets.token_hex(32))' # pega el resultado en APP_SECRET
# Edita .env: ADMIN_EMAIL y ADMIN_PASSWORD, APP_SECRET
# En .env local: ALLOWED_HOSTS=localhost,127.0.0.1
# En .env local: DATABASE_URL=sqlite:////data/creative.db
docker compose up --build -d
curl http://localhost:8095/health
```

Abre http://localhost:8095 e inicia sesión con el correo y contraseña de `.env`.

El puerto solo está vinculado a 127.0.0.1 por seguridad. No exponemos esta aplicación directamente en internet.

## Desarrollo sin Docker

```bash
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
cp .env.example .env
# Ajusta DATABASE_URL=sqlite:///./runtime/studio.sqlite y genera las credenciales
set -a; source .env; set +a
uvicorn studio.main:app --reload --host 127.0.0.1 --port 8095
```

## Pruebas

```bash
pip install -r requirements-dev.txt
pytest -q
```

## Probarlo con Doble Turno

1. Crear la marca **Doble Turno** sin inventar sus colores ni claims.
2. Subir logotipo, fotografía original y referencias autorizadas.
3. Configurar el Brand Kit y generar una story y un reel desde **Studio**.
4. Revisar resultados, aprobar y descargar los archivos.
5. Crear un plan editorial con el botón **Generar plan**. Con Ollama activo se generan titulares IA; sin Ollama se crean borradores deterministas.
6. Comprobar el registro de agentes en **Agentes IA**.

El logotipo puede cargarse y seleccionarse en Brand Kit y se superpone como archivo original en los renders. El motor usa fotografía aportada o una composición gráfica CPU. No genera fotografía realista mediante IA.

## Organización

`studio/main.py` contiene las rutas, vistas y controles de autorización. `studio/db.py` define modelos persistentes. `studio/agents/` contiene agentes diferenciados (estrategia, investigación, guión, diseño, edición, copy, calidad, publicación y analítica). `studio/creative/renderer.py` renderiza historias y reels. `studio/templates` y `studio/static` contienen la UI. `tests` contiene tests de integración.

## Repositorio y ramas

Destino: https://github.com/evemf/creative-studio

Se recomienda trabajar sobre `develop` y promover cambios revisados a `main` y finalmente `production`, cuando exista entorno productivo validado. No realizar despliegue automático de este piloto a producción.

## Condiciones

Software abierto de terceros sujeto a sus licencias correspondientes. No utilizar música, imágenes ni productos de clientes sin permisos. Proteger `.env`, los archivos de clientes y los tokens sociales. Ver documentación complementaria.

## Postiz autohospedado (opcional)

1. Despliega Postiz según su documentación oficial: https://docs.postiz.com/guide/installation
2. Configura tus propias aplicaciones de Meta y TikTok y autoriza las cuentas en Postiz.
3. Genera una API key en Postiz. Introduce `POSTIZ_BASE_URL` y `POSTIZ_API_KEY` **solo en `.env`**, nunca en Git.
4. Activa `ENABLE_SOCIAL_PUBLISHING=true` únicamente después de verificar permisos y funcionamiento.
5. En cada marca, vincula las integraciones devueltas por Postiz. Creative Studio verifica el ID y la red antes de guardarlo.
6. Aprueba una pieza, ábrela en **Editar** y utiliza **Enviar a Postiz** para programarla. Cada envío confirmado se registra en la BD.

No se confirma que el contenido esté finalmente publicado por la plataforma hasta comprobarlo desde Postiz y la red social. En TikTok se elige `UPLOAD` para revisión manual, no Direct Post.

## Presentación a Óscar

El recorrido recomendado está documentado en `docs/DEMO_OSCAR.md`. Las capturas de `docs/previews/` son **ejemplos de interfaz con datos de demostración**, no una cuenta real ni resultados comerciales.

### Piloto 0.7.0
Configura la marca, sube fotos autorizadas, guarda las cuotas semanales y activa Autopilot. Usa «Generar semana ahora» para iniciar el lote sin esperar al scheduler. Revisa los borradores y exporta o programa mediante Postiz configurado. No compartas la cuenta de operador con clientes independientes: actualmente puede acceder a todas las marcas. El repositorio es público; conserva datos y secretos fuera de Git.

## 0.8.0
Consultar PROJECT_STATE.md antes de desplegar: esta entrega no es una versión definitiva. Ollama se declara en Compose y se incorporan adaptadores opcionales de imagen/búsqueda y narración básica. Las cuentas sociales y servicios opcionales requieren configuración externa.

### Acceso de Óscar (v0.9.0)
Inicia sesión como administrador, crea Doble Turno y abre Equipo y accesos (`/team`). Crea una cuenta con correo y contraseña inicial robusta, asignada a esa marca. Comparte la contraseña por un canal seguro. El cliente puede gestionar sus contenidos y recursos; la configuración y publicación externa quedan reservadas al administrador. Revoca el acceso desde la misma pantalla. No exponer públicamente hasta completar la revisión de seguridad y el despliegue HTTPS.

## v0.10.0 — Producción audiovisual
Los reels ahora montan tres escenas (apertura, desarrollo y CTA), usando el recurso y logo de la marca. Con ENABLE_NARRATION=true cada escena incorpora voz y subtítulos temporizados. El motor incluido es eSpeak NG; Piper es opcional y requiere instalar su CLI y montar un modelo ONNX compatible. No se incluye todavía un modelo neuronal ni música. Las escenas son composiciones gráficas, no vídeo generativo. Los conectores externos y Docker completo siguen pendientes de validación real.

## v0.11.0 — Servicios y sonido

Docker Compose incorpora SearXNG privado y un inicializador de voz Piper en español. La web espera a que se descarguen los modelos de Ollama y Piper. La primera instalación requiere Internet y espacio en disco. `ENABLE_MUSIC=true` mezcla un acompañamiento instrumental procedural original (no es un generador musical neuronal). `PIPER_MODEL=` permite optar por eSpeak. Los fondos generados se reutilizan en las escenas del reel.

La imagen SearXNG usa una etiqueta flotante; debe fijarse a un digest tras validar el despliegue. No se ha ejecutado Docker ni descargado los modelos en el entorno de pruebas. Revisar la licencia de la voz antes de uso comercial. ComfyUI y Postiz siguen requiriendo servicios externos configurados y las autorizaciones sociales correspondientes.

### Inicio rápido (0.13.0)

Ejecuta `python3 scripts/setup.py` para crear `.env` con secretos aleatorios sin sobrescribir una configuración previa. Después ejecuta `docker compose up -d --build`. En Configuración se muestran comprobaciones de disponibilidad de los servicios. ComfyUI y Postiz siguen requiriendo instancias externas; la publicación y analítica reales no se han validado. Esta entrega no constituye una certificación de producción.
