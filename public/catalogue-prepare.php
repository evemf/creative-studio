<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CatalogueDraft.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||empty($_SESSION['csrf'])||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(400);$message='La sesión ha caducado. Vuelve a la colección, recarga y repite la acción.';goto recovery;}
try{
 foreach(['source','id','network','op'] as $k)if(!is_string($_POST[$k]??null))throw new InvalidArgumentException('Datos no válidos.');
 $op=$_POST['op'];if(!in_array($op,['publish','schedule','distribute','edit'],true))throw new InvalidArgumentException('Acción no válida.');
 $brand=filter_var($_POST['brand']??null,FILTER_VALIDATE_INT);if(!$brand)throw new InvalidArgumentException('Selecciona una marca.');
 $pub=catalogue_prepare_draft($db,(int)$ctx['tenant'],$brand,(int)$ctx['user']['id'],$_POST['source'],$_POST['id'],$_POST['network'],is_string($_POST['caption_override']??null)?$_POST['caption_override']:null);
 if($op==='edit'){require_once __DIR__.'/../src/PublicationVideo.php';header('Location: '.publication_direct_editor($db,(int)$ctx['tenant'],$pub));exit;}
 // A piece in another language than the brand publishes in: offer the editable translation first.
 if($language=catalogue_language_mismatch($db,(int)$ctx['tenant'],$brand,$pub)){header('Location: content-variant.php?'.http_build_query(['source'=>'publication','id'=>$pub,'language'=>$language,'then'=>$op]));exit;}
 header('Location: '.($op==='distribute'?'distribute.php':'publish-review.php').'?id='.$pub.($op==='schedule'?'#schedule':''));exit;
}catch(Throwable $e){error_log('Catalogue preparation: '.get_class($e));$message=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo preparar la publicación. Comprueba los recursos y vuelve a intentarlo.';http_response_code(422);}
recovery:
$backPage=($_POST['source']??'')==='saved'?'saved-proposals.php':'proposals.php';
$backBrand=filter_var($_POST['brand']??null,FILTER_VALIDATE_INT);
$backUrl=$backPage.'?'.http_build_query(['brand'=>max(0,(int)$backBrand)]);
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'self'");
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Preparar publicación · Studio</title><link rel="stylesheet" href="style.css"></head><body><main><h1>No se pudo preparar la propuesta</h1><p role="alert"><?=htmlspecialchars($message)?></p><a href="<?=htmlspecialchars($backUrl)?>">Volver a la colección de la marca</a><p>No se ha publicado nada. Puedes seguir editando o elegir otra propuesta.</p></main></body></html>
