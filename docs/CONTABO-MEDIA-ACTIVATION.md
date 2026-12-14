# Activación multimedia en Contabo

El worker de retoque es independiente del worker PHP de producción. No exponer sus puertos.
Cloudflare FLUX genera imágenes; PHP GD solo procesa píxeles. El worker CPU añade IS-Net,
Real-ESRGAN y retoque fotográfico OpenCV (no generativo).

## Instalar o actualizar los servicios privados desde el contenedor desplegado
```bash
(
set -euo pipefail
WEB=$(sudo docker ps -q --filter name=web-kbzljqekq1as8atlkyapvhqj)
test -n "$WEB"
sudo install -d -m 700 /opt/eveliax/studio-services
sudo docker exec "$WEB" tar -C /app --exclude=.env -cf - deployment/contabo deployment/speech deployment/image-cpu gpu-workers/image | sudo tar -xf - -C /opt/eveliax/studio-services
sudo bash /opt/eveliax/studio-services/deployment/contabo/install.sh speech image
)
```
Conservar los .env existentes. No reinstalar Ollama ni SearXNG.
Si falla, leer /tmp/studio-speech-install.log o /tmp/studio-image-build.log sin compartir tokens.

## Conectar a Studio
- Coolify (web y worker): STUDIO_SPEECH_URL=http://eveliax-speech:8000 y
  STUDIO_SPEECH_TOKEN (SPEECH_TOKEN del .env privado de deployment/speech).
- Superadministración → Motores de imagen → Worker propio:
  URL http://eveliax-image:7860, token WORKER_TOKEN del .env privado de deployment/image-cpu,
  500 peticiones/día, declaración servidor de cuota fija autorizado, evidencia real.
  Activar retoque OpenCV solo después de actualizar el worker. Guardar y probar.
- La prueba comprueba recorte y ampliación, y retoque si se habilita. No acredita calidad artística.
- No compartir tokens, ni copiar bases de datos entre integración y producción.
- RunPod: mantener GPU deshabilitadas hasta validar precios, builds y autorización.
- Cloudflare: cuenta Workers Free y cuota total compartida entre entornos, no sumar cuotas independientes.
- Activar revisión visual Qwen opcionalmente con STUDIO_VISUAL_REVIEW_ENABLED=1 y STUDIO_VISUAL_REVIEW_MODEL=qwen3.5:4b; medir latencia.

Verificar en el contenedor web: php /app/bin/models.php health. Crear una marca, probar contenido
real de extremo a extremo y revisar su calidad antes de promover a production.
