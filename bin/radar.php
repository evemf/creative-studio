<?php
require __DIR__.'/../src/core.php';require __DIR__.'/../src/TechnologyRadar.php';if(PHP_SAPI!=='cli')exit(1);radar_refresh(db());echo "Radar: ciclo terminado (máximo uno diario).\n";
