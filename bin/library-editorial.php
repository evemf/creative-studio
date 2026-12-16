<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/LibraryAgent.php';
// Derive clean cut-outs and phases, then render up to 6 pending library proposals (no paid services).
$db=db();$derived=library_derive_batch($db,3);$composed=library_editorial_refresh($db,6);
echo 'Derivados: '.$derived.' · nuevas propuestas: '.$composed.PHP_EOL;
