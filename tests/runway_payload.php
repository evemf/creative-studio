<?php
require_once __DIR__.'/../src/Runway.php';
$p=runway_payload('Una escena de prueba');if($p['model']!=='gen4.5'||$p['duration']!==5||$p['ratio']!=='720:1280')exit(1);try{runway_payload('');exit(1);}catch(InvalidArgumentException $e){}echo "OK runway payload\n";
