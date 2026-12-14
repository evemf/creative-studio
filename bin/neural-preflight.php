<?php
declare(strict_types=1);
require_once __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/MediaGeneration.php';
$config=studio_config();
$routes=media_generation_routes($config);
require_once __DIR__.'/../src/ReleaseHealth.php';
$remote=release_neural_report(db(),$config);
echo json_encode($remote,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
if(!$routes){echo "Gateway propio opcional; ComfyUI de RunPod se ejecuta dentro de su worker. No se han enviado generaciones.\n";exit($remote['ready_for_test']?0:2);}
$failed=0;
foreach($routes as $key=>$route){
 [$kind,$id]=explode(':',$key,2);
 try{
  $report=media_neural_preflight($config,$kind,$id);
  echo json_encode($report,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
  if(!$report['ready_for_test'])$failed++;
 }catch(Throwable $e){
  $failed++;
  echo json_encode(['route'=>$id,'kind'=>$kind,'ready_for_test'=>false,'error'=>'No se pudo verificar el motor'],JSON_UNESCAPED_UNICODE).PHP_EOL;
 }
}
exit($failed?1:0);
