# Actualización local WSL (puerto 8094)
Conserva el MySQL existente en 3309 y config.php. No ejecutes install.php ni borres volúmenes. Guarda las copias privadas fuera del repositorio con permisos restrictivos.

```bash
cd ~/Projectes/creative-studio
php bin/preflight.php
php bin/migrate.php
bash bin/start-local.sh
```
Deja abierta la terminal. El servidor de desarrollo no es apto para producción. Si preflight falla, corrige la dependencia indicada antes de continuar. El script no activa workers, publicaciones ni gastos. Si hay otro servidor en 8094 no lo detiene.
