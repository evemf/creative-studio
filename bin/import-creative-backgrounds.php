<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ReusableBackgrounds.php';
if(count($argv)!==3||$argv[2]!=='--approve-shared'){fwrite(STDERR,"Uso: php bin/import-creative-backgrounds.php /ruta/paquete-extraido --approve-shared\nConfirma que las imágenes son genéricas y autorizadas para todas las marcas.\n");exit(2);}
try{$ids=reusable_background_import_pack(db(),$argv[1]);echo 'Fondos disponibles: '.count($ids).' (IDs '.implode(', ',$ids).')'.PHP_EOL;}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
