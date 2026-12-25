# Sistema de diseño de Creative Studio

La identidad de la aplicación es común a clientes, superadministración y acceso delegado. El rol y el espacio efectivo determinan permisos y navegación, nunca los colores de las acciones creativas.

- **Dorado** (`--studio-accent`, texto `--studio-on-accent`): acciones primarias, selección y controles activos; `--studio-accent-hover` en hover.
- **Negro cálido**: navegación, texto y acciones destacadas de navegación (incluido el acceso lateral a creación).
- **Crema**: fondos, superficies y estados de selección suaves; las tarjetas y los campos pueden ser blancos por legibilidad.
- **Azul oscuro**: identificación del contexto de plataforma en la barra administrativa; no sobrescribe tokens del cuerpo, acciones ni selección. El acceso delegado mantiene su identificación explícita.
- Los estados semánticos (error, peligro, éxito), acciones secundarias y controles deshabilitados conservan su tratamiento específico.

`theme.css` define los tokens de marca. `studio-design-system.css` define los controles compartidos y `ui-contrast.css` lo importa, sin duplicar reglas. El inicio identifica explícitamente «Crear contenido» y «Explorar propuestas» como acciones primarias. No modificar paletas de cliente, composiciones ni controles densos de los editores. Validar contraste, teclado, lectores de pantalla, zoom y adaptación móvil; esto no constituye certificación WCAG.
