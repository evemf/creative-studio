<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/OpenResearch.php';require_once __DIR__.'/../src/MediaGeneration.php';require_once __DIR__.'/../src/ReleaseHealth.php';
try{$c=studio_config();if(in_array('--deployment',$argv,true)){
 require_once __DIR__.'/../src/RuntimeHealth.php';
 $identity=release_runtime_identity($c);
 $identity['worker']=runtime_health_status('worker');
 try{db()->query('SELECT 1');$identity['database']='available';}catch(Throwable $e){$identity['database']='blocked';}
 echo json_encode($identity,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;exit(0);
 }$r=release_health($c);try{db()->query('SELECT 1');$r['MySQL']='available';}catch(Throwable $e){$r['MySQL']='blocked';}foreach($r as $k=>$v)echo "$k: $v\n";echo "No se han ejecutado generaciones ni cargos.\n";exit(in_array('blocked',$r,true)||in_array('not_configured',$r,true)?1:0);}catch(Throwable $e){fwrite(STDERR,"Configuración no disponible\n");exit(1);}
