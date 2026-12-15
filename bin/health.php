<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/OpenResearch.php';require_once __DIR__.'/../src/MediaGeneration.php';require_once __DIR__.'/../src/ReleaseHealth.php';
// External deployment check from any machine: php bin/health.php --public=https://studio-dev.eveliax.com [--expect=<sha>]
foreach($argv as $a)if(str_starts_with($a,'--public=')){$exp=null;foreach($argv as $b)if(str_starts_with($b,'--expect='))$exp=substr($b,9);try{$r=release_public_probe(substr($a,9),$exp);}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(2);}echo json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;exit($r['ok']?0:1);}
try{$c=studio_config();if(in_array('--deployment',$argv,true)||in_array('--neural',$argv,true)){
 require_once __DIR__.'/../src/RuntimeHealth.php';
 $identity=release_runtime_identity($c);
 $identity['worker']=runtime_health_status('worker');
 $identity['code_fingerprint']=hash_file('sha256',__FILE__);
 try{db()->query('SELECT 1');$identity['database']='available';}catch(Throwable $e){$identity['database']='blocked';}
 if(in_array('--neural',$argv,true)){try{$identity['neural']=release_neural_report(db(),$c);}catch(Throwable){$identity['neural']=['state'=>'diagnostic_failed','detail'=>'No se pudo consultar la configuración neural; revisa conexión y migraciones.'];}}
 echo json_encode($identity,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;exit(0);
 }$r=release_health($c);try{db()->query('SELECT 1');$r['MySQL']='available';}catch(Throwable $e){$r['MySQL']='blocked';}foreach($r as $k=>$v){if($k==='ComfyUI'&&$v==='not_configured'){echo "ComfyUI propio: opcional, sin gateway (RunPod se comprueba por separado con --neural)\n";continue;}echo "$k: $v\n";}echo "No se han ejecutado generaciones ni cargos.\n";exit(in_array('blocked',$r,true)||in_array('not_configured',array_diff_key($r,['ComfyUI'=>true]),true)?1:0);}catch(Throwable $e){fwrite(STDERR,"Configuración no disponible\n");exit(1);}
