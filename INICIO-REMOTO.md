# Creative Studio: instalación ligera

Conserva config.php y la base de datos. No instales modelos ni Docker de IA en el portátil. La aplicación PHP usa su configuración existente; no lee automáticamente un .env. El dominio de producción es studio.eveliax.com.

## Worker de imágenes
Contrata únicamente si autorizas una máquina Linux x86_64 con Docker, cuota mensual fija, sin escalado automático ni cargos por petición. Como punto de partida para pruebas CPU: 4 vCPU, 8 GB RAM, 30 GB disco; rendimiento no medido. No es un motor de generación de vídeo ni de texto a imagen. No se ha contratado ningún recurso.

En DNS crea un registro A para worker.eveliax.com apuntando al servidor (no cambies studio.eveliax.com). Copia este proyecto al servidor y ejecuta allí `bash bin/deploy-image-remote.sh worker.eveliax.com`. Abre TCP 80/443 y restringe SSH. Consulta el token con `cat .image-worker.env` en privado. Comprueba `curl -fsS https://worker.eveliax.com/health`.

En Creative Studio > Superadministración > Motores de imagen: selecciona worker propio, URL https://worker.eveliax.com, declaración servidor de cuota fija autorizado, evidencia del contrato, límite inicial 100 peticiones diarias, guarda el token y activa el motor. Ejecuta la prueba real del panel.

En WSL ejecuta `bash bin/test-remote-image.sh` y responde a las preguntas. El token no se escribe en el historial ni en un archivo local. La prueba usa la base de datos desechable del proyecto.

## Actualización local
Desde la carpeta del proyecto, guarda cambios y copia de seguridad antes de extraer el ZIP. Ejecuta `php bin/preflight.php`, `php bin/migrate.php`, `bash bin/audit-local.sh`. No sobrescribas config.php. No habilites publicación ni pagos reales hasta validarlos.

La prueba gráfica contiene ahora información de diagnóstico del trabajo fallido (heredada de la revisión anterior); no se ha podido reproducir aquí con MySQL/GD. No se certifica comercialización: faltan pruebas reales de motores, publicación y facturación. No se ha ejecutado inferencia ni se han generado cargos.
