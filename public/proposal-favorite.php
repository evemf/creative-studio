<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SavedProposals.php';
session_boot();$db=db();$ctx=auth_context($db);
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
if(isset($_GET['file'])){
 if(!$ctx){http_response_code(403);exit;}
 $q=$db->prepare('SELECT f.* FROM saved_proposal_files f JOIN saved_proposals s ON s.id=f.saved_id JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE s.tenant_id=? AND f.id=? AND '.workspace_public_brand_sql('b'));$q->execute([(int)$ctx['tenant'],(int)$_GET['file']]);$f=$q->fetch();
 if(!$f||!is_file($path=saved_proposal_path($f['filename']))){http_response_code(404);exit;}
 session_write_close();header('Content-Type: '.$f['mime']);require_once __DIR__.'/../src/MediaStream.php';if($f['mime']==='video/mp4')header('Content-Disposition: '.media_mp4_disposition('propuesta-'.$f['id'],isset($_GET['download'])));elseif(isset($_GET['download']))header('Content-Disposition: attachment; filename="propuesta-'.(int)$f['id'].($f['mime']==='image/png'?'.png':'.jpg').'"');media_stream_file($path);exit;
}
header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');
try{
 if(!$ctx||($_SERVER['REQUEST_METHOD']??'')!=='POST'||empty($_SESSION['csrf'])||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])|| (empty($ctx['user']['platform_admin'])&&(ROLES[$ctx['user']['role']]??0)<ROLES['editor'])){http_response_code(403);studio_json_response(['error'=>'Sesión o permisos insuficientes. Recarga la página.'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;}
 foreach(['source','id','network','save'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Solicitud no válida.');
 if(!in_array($_POST['save'],['0','1'],true))throw new InvalidArgumentException('Acción no válida.');
 $result=saved_proposal_set($db,(int)$ctx['tenant'],(int)($_POST['brand']??0),(int)$ctx['user']['id'],$_POST['source'],$_POST['id'],$_POST['network'],$_POST['save']==='1');
 studio_json_response($result,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
}catch(Throwable $e){http_response_code(422);error_log('Proposal favourite: '.get_class($e));studio_json_response(['error'=>$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar. Comprueba el almacenamiento y las migraciones.'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
