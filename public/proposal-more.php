<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AutoProposals.php';
session_boot();$db=db();$ctx=auth_context($db);header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');header('Cache-Control: no-store');
try{
 if(!$ctx||($_SERVER['REQUEST_METHOD']??'')!=='POST'||empty($_SESSION['csrf'])||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])||(empty($ctx['user']['platform_admin'])&&(ROLES[$ctx['user']['role']]??0)<ROLES['editor'])){http_response_code(403);studio_json_response(['error'=>'Sesión o permisos insuficientes.'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;}
 $tenant=(int)$ctx['tenant'];$brand=(int)($_POST['brand']??0);$batch=(int)($_POST['batch']??0);$network=is_string($_POST['network']??null)?$_POST['network']:'all';
 // The shared catalogue is administered separately from private brand inventory.
 if(($_POST['scope']??'')==='shared'){
  if(empty($ctx['user']['platform_admin'])||!empty($ctx['acting'])){http_response_code(403);studio_json_response(['error'=>'Solo administración puede ampliar el catálogo compartido.'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;}
  $kind=is_string($_POST['kind']??null)?$_POST['kind']:'post';
  $result=auto_catalogue_generate($db,(int)$ctx['user']['id'],$kind,'mixed',content_language_validate($_POST['language']??'')?:STUDIO_CONTENT_DEFAULT_LOCALE,'','all',($_POST['automatic']??'')==='1'?'library':'neural');
  studio_json_response($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;
 }
 // The first request of a collection sends an empty list: explode('') would yield [''] and wrongly route it to progress tracking.
 $batchIds=is_string($_POST['batches']??null)&&strlen($_POST['batches'])<=100?array_values(array_filter(explode(',',$_POST['batches']),static fn($v)=>trim($v)!=='')):[];
 $result=$batchIds?auto_proposal_collection_progress($db,$tenant,$brand,$batchIds):($batch?auto_proposal_progress($db,$tenant,$brand,$batch):auto_proposal_more($db,$tenant,$brand,(int)$ctx['user']['id'],$network,is_string($_POST['mode']??null)?$_POST['mode']:'auto',is_string($_POST['kind']??null)?$_POST['kind']:'all',($_POST['automatic']??'')==='1',($_POST['collection']??'')==='1',content_language_validate($_POST['language']??'')));
 studio_json_response($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
}catch(Throwable $e){http_response_code(422);studio_json_response(['error'=>$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo preparar otro lote. Revisa las migraciones y el worker.'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
