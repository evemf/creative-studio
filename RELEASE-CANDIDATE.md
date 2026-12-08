# Candidata a piloto comercial — no certificada
Base: creative-studio-revision-visual.zip. Se conservan todos los recursos originales, incluidos retratos, cuerpos y sprites. No se generan nuevas poses en esta revisión.

## Cambios
- Navegación compartida: acceso directo a publicaciones, integraciones y cuenta; estado activo, contador de incidencias y accesibilidad del plegado. Logo enlaza al inicio. Estilos comunes con jerarquía y contraste revisados.
- Preparación del sistema: lista explícita de ocho pruebas de aceptación comercial, sin confundir configuración con evidencia.
- Centro de operaciones: distingue política gratuita de rutas potencialmente facturables.

## Actualización
Copia de seguridad del código, base de datos, configuración privada y recursos persistentes. Comparar y aplicar los archivos sobre develop, sin eliminar config.php ni datos. No hay migraciones nuevas en esta revisión. Ejecutar las migraciones anteriores pendientes según la documentación existente. No activar proveedores de pago. No ejecutar instaladores de modelos.

## Validación
PHP lint y node --check ejecutados. Auditoría local: 68 PASS, 0 FAIL, 6 BLOCKED (mbstring, pdo_mysql, curl, gd, prueba de composición y suite de integración sin DSN aislado). No se ejecutó navegador autenticado, publicación real, inferencia real ni facturación. No es una certificación de producción.

## Puerta de salida
En entorno aislado ejecutar `bash bin/check-commercial.sh`, `sh bin/test.sh --browser` con la base de pruebas documentada. Validar `readiness.php` como administrador. Registrar resultados y artefactos reales de carrusel, reel, publicación y recuperación. Antes de piloto de 50 reels/semana, medir calidad, latencia, tasa de errores y coste autorizado. No ofrecer equivalencia con herramientas comerciales hasta superar las pruebas. Pendientes: oficina ilustrada, cuatro poses genuinas por personaje, calidad neuronal real, publicación, facturación, licencias y carga.
