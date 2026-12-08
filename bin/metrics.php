<?php
if(PHP_SAPI!=='cli')exit(1);require __DIR__.'/../src/core.php';require __DIR__.'/../src/Metrics.php';metrics_collect(db(),studio_config());
