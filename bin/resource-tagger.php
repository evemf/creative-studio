<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/ResourceTagger.php';echo json_encode(resource_tag_batch(db(),studio_config(),1),JSON_THROW_ON_ERROR).PHP_EOL;
