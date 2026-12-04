# Despliegue — Eveliax Creative Studio

## Entornos

- **Local:** `~/Projectes/creative-studio` en Ubuntu WSL, Docker Compose, http://localhost:8095
- **GitHub:** `evemf/creative-studio`, ramas `develop` → `main` → `production`
- **Producción propuesta:** `studio.eveliax.com`, **no desplegada**

## Requisitos para un entorno público

Esta versión **no debe exponerse directamente a internet**. Para despliegue real faltan, como mínimo: revisión de seguridad independiente, migraciones de esquema con Alembic o equivalente, cuentas y roles multiusuario por tenant, límites de concurrencia y cola separada de trabajos FFmpeg, servicio de copias de seguridad y restauración probada, políticas de retención/privacidad, observabilidad, gestión de credenciales y renovación OAuth, validación de la instancia Postiz, permisos de OAuth y seguimiento de entrega real en redes; revisión legal de los recursos.

Si CDMON es hosting compartido sin Docker ni trabajadores persistentes, utiliza un VPS compatible para la aplicación y el renderer, dejando el DNS/subdominio en CDMON. No se debe asumir que CDMON compartido soporta Docker.

## Entorno local inicial

```bash
cd ~/Projectes
git clone git@github.com:evemf/creative-studio.git
cd creative-studio
git switch develop  # cuando exista
cp .env.example .env
# Genera secretos, configura .env
docker compose up -d --build
docker compose ps
curl -f http://localhost:8095/health
```

## Seguridad de red

Compose publica por defecto `127.0.0.1:8095`, nunca `0.0.0.0`. Para producción se requiere proxy inverso HTTPS, `SESSION_HTTPS_ONLY=true`, `ALLOWED_HOSTS=studio.eveliax.com`, políticas de cabeceras, limitación de intentos de login y control de autenticación apropiado.

## Git

No incluyas en Git: `.env`, bases de datos, fotos o vídeos de clientes, secretos, tokens. Validar `git status` y `git diff --cached` antes del commit.

## Publicación social

La aplicación puede hablar con Postiz mediante su API pública, pero **no incluye Postiz ni sus credenciales en el ZIP**. La instalación autohospedada tiene requisitos de PostgreSQL, Redis y otros servicios propios: consulta https://docs.postiz.com/guide/installation. La cuenta de Meta/TikTok puede necesitar revisión de aplicación antes de publicar para terceros. No habilites `ENABLE_SOCIAL_PUBLISHING` sin pruebas y aprobación.

## Servicio de planificación

`docker compose` levanta `web` y `scheduler` sobre un volumen común. El scheduler examina una vez por hora las marcas con autopilot activado. El proceso no debe duplicarse en distintos hosts sin pasar a un mecanismo de bloqueo transaccional sobre PostgreSQL.

## Perfil HTTPS incluido (0.18.0)

Requiere VPS Linux con Docker Compose, puertos 80/443 libres y DNS A de studio.eveliax.com apuntando al VPS. No utilizar hosting compartido sin Docker. Cambiar GitHub a privado antes de subir. En el VPS configurar una clave SSH de despliegue de solo lectura y clonar rama production. Ejecutar `python3 scripts/setup.py` y `bash scripts/deploy.sh`. El perfil de producción configura Caddy y HTTPS automáticamente. No habilita publicación social automáticamente. No usar el perfil en local. Si ya hay proxy en el servidor, adaptar la configuración sin ocupar sus puertos.

Copias: `bash scripts/backup.sh` detiene temporalmente web y scheduler y guarda datos y configuración en backups/ (excluido de Git). Conservar copia cifrada fuera del VPS; probar restauración en entorno aislado. No se ha probado el perfil Docker ni la restauración en este entorno. No exponer a clientes hasta completar revisión de seguridad y pruebas reales.
