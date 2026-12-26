<?php
declare(strict_types=1);
/** Evidence checklist: no external calls and no automatic commercial certification. */
function commercial_acceptance_items(): array {
 return [
 ['Producción gráfica','Crear un carrusel de marca, editar capas y exportar todas las páginas sin artefactos.','graphic-create.php'],
 ['Producción audiovisual','Exportar un reel vertical con voz, subtítulos y audio; comprobar duración y sincronía.','reel.php'],
 ['Investigación','Contrastar afirmaciones y comprobar enlaces de las fuentes antes de publicar.','research.php'],
 ['Publicación','Validar permisos, publicar en cuenta de prueba y comprobar resultado remoto.','connections.php'],
 ['Coste y capacidad','Medir un lote representativo sin activar gasto no autorizado.','spend.php'],
 ['Seguridad y recuperación','Verificar aislamiento entre clientes, restauración de copia y recuperación de contraseña.','account.php'],
 ['Calidad visual','Validar acceso directo desde móvil, mapa y directorio táctiles, cámara y avatar simultáneos, cuatro poses originales y oficina ilustrada; comprobar iOS y Android reales.','agents.php'],
 ['Licencias y facturación','Revisar licencias de modelos y recursos, y validar facturación antes de cobrar.','billing.php'],
 ];
}
