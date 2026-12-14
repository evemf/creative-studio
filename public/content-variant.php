<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ContentVariants.php';
session_boot();$db=db();$ctx=auth_context($db);
if(!$ctx){header('Location: index.php');exit;}
if(empty($ctx['user']['platform_admin'])&&(ROLES[$ctx['user']['role']]??0)<ROLES['editor']){http_response_code(403);exit('Permisos insuficientes.');}
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$source=is_string($_POST['source']??$_GET['source']??null)?($_POST['source']??$_GET['source']):'';$id=(int)($_POST['id']??$_GET['id']??0);$error='';$origin=null;
try{
 $origin=content_variant_source($db,$tenant,$source,$id);
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Solicitud no válida.');
  $target=content_language_validate($_POST['language']??null);
  $pub=content_variant_create($db,studio_config(),$tenant,$actor,$source,$id,$target);
  header('Location: design.php?id='.$pub);exit;
 }
}catch(InvalidArgumentException|RuntimeException $e){$error=$e instanceof PDOException?'No se pudo crear la variante. Revisa las migraciones.':$e->getMessage();}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Idioma del contenido</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"></head><body><main><?=auth_banner($db)?><section class="panel"><h1>Versión en otro idioma</h1><p>Conserva las imágenes, las capas y la composición. Se crea un borrador independiente para revisar y editar antes de publicar.</p><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><?php if($origin):?><p><?=h($origin['name'])?> · <?=h(STUDIO_CONTENT_LANGUAGES[$origin['language']??'']??'Idioma sin confirmar')?></p><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="source" value="<?=h($source)?>"><input type="hidden" name="id" value="<?=$id?>"><label>Idioma de la nueva versión<select name="language" required><option value="">Selecciona…</option><?php foreach(STUDIO_CONTENT_LANGUAGES as $k=>$label):?><option value="<?=h($k)?>"><?=h($label)?></option><?php endforeach;?></select></label><button>Generar variante editable</button></form><?php endif;?><p><a href="proposals.php">Volver a propuestas</a></p></section></main></body></html>
