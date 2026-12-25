# Importador audiovisual YouTube

Disponible desde Mi biblioteca y el directorio de herramientas. Usa yt-dlp 2026.12.12, FFmpeg y Node en la imagen runtime. MP3 a 192 kb/s objetivo o MP4 H.264 a 360/720/1080p como máximo. Solo un enlace individual, hasta 10 minutos y 50 MiB, una importación concurrente por base de datos. No utiliza RunPod, API de pago, cookies, credenciales ni listas.

Activación explícita: STUDIO_YOUTUBE_IMPORT_ENABLED=1 en Coolify y reconstruir la imagen. Por defecto está desactivado; verificar que las condiciones de YouTube y la autorización del titular permiten el uso previsto. La confirmación del usuario no sustituye la revisión de derechos. No es un servicio de descarga de cualquier contenido. Los recursos quedan en la marca, disponibles para los selectores existentes y sujetos a revisión de licencias. Si YouTube rechaza la descarga, no se intenta eludir sus restricciones: utilizar el original autorizado.

Validación: php tests/youtube_import.php; comprobar en preproducción con un vídeo propio expresamente autorizado. Confirmar MP3/MP4, vista previa, descarga, selección en el editor, aislamiento de marcas y bloqueo de publicación hasta revisión. La descarga real depende de disponibilidad del origen, formatos, red y versión de yt-dlp. No se han ejecutado estas pruebas de aceptación al publicar este cambio.
