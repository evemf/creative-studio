<?php
declare(strict_types=1);
require_once __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/MediaGeneration.php';
$config=studio_config();
$routes=media_generation_routes($config);
$expected=['image:sdxl-portrait','image:sdxl-reference','video:wan21-t2v','video:wan21-i2v'];
foreach($expected as $key)if(!isset($routes[$key]))echo json_encode(['capability'=>$key,'state'=>'not_configured','generation_verified'=>false],JSON_UNESCAPED_UNICODE).PHP_EOL;
if(!$routes){fwrite(STDERR,"No hay motores neuronales autorizados configurados. No se ha enviado ninguna generación.\n");exit(2);}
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
