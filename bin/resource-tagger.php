<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/ResourceTagger.php';
// Bounded pass: pixel analysis of new resources, then up to 3 vision analyses on free routes.
echo json_encode(resource_tag_batch(db(),studio_config(),3),JSON_THROW_ON_ERROR).PHP_EOL;
