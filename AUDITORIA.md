# Auditoría de entrega 0.22.0

Base: 0.21.0. No se eliminan tablas ni columnas. Se añade design_revisions mediante create_all. Los cambios conservan rutas y formatos anteriores. No se han importado datos reales del cliente.

- 23 pruebas pytest superadas, incluida restauración de una revisión y sincronización de la primera diapositiva con el contenido.
- Sintaxis JavaScript y scripts shell comprobada.
- Auditoría de integridad de solo lectura: relaciones de marca, claves foráneas SQLite, posiciones duplicadas y existencia de archivos. No constituye una auditoría de seguridad completa.
- Las ediciones de metadatos de carruseles ya no reemplazan la imagen de portada por una story.
- Las revisiones conservan documentos y archivos previos. No hay política automática de purga.
- Docker, navegador, restauración de backup real, GPU y publicación externa no comprobados en este entorno. No se han incorporado los repositorios externos propuestos.

## Actualización desde 0.20/0.21
Desde ~/Projectes/creative-studio, revisar git status, ejecutar bash scripts/backup.sh y comprobar el archivo generado. Detener web y scheduler. Extraer el ZIP sobre ~/Projectes, conservando .env y .git. Ejecutar docker compose up -d --build --wait y docker compose exec -T web python -m studio.integrity. Si falla, no desplegar en producción. No usar down -v. Mantener el backup y el commit previo. El script de actualización por Git requiere rama develop limpia y que el código ya esté en origin/develop.
