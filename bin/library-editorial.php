<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/LibraryEditorial.php';echo 'Nuevas propuestas: '.library_editorial_refresh(db()).PHP_EOL;
