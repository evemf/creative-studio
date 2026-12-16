<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SharedLibraryUpload.php';
require_once __DIR__.'/../src/AdminNavigation.php';
session_boot();$db=db();$ctx=auth_context($db);
if(empty($ctx['user']['platform_admin'])){http_response_code(403);exit;}
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$message='';$error='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 $root=sys_get_temp_dir().'/studio-import-'.bin2hex(random_bytes(16));
 try{
 if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])||($_POST['approve']??'')!=='yes')throw new InvalidArgumentException('Confirma los derechos y el uso compartido.');
 if(!mkdir($root,0700))throw new RuntimeException('No se pudo preparar importación.');
 $zip=$_FILES['pack']??[];$mode=$_POST['mode']??'';
 if($mode==='zip'){
 $tmp=$zip['tmp_name']??'';if(($zip['error']??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($tmp)||filesize($tmp)>120000000)throw new InvalidArgumentException('ZIP no recibido o demasiado grande.');
 shared_upload_zip($tmp,$root);
 }elseif($mode==='images'){shared_upload_images($_FILES['images']??[],$root,(string)($_POST['category']??'other'),(string)($_POST['tags']??''));}
 else throw new InvalidArgumentException('Modo no válido.');
 $ids=reusable_background_import_pack($db,$root);audit($db,(int)$ctx['user']['id'],(int)($ctx['user']['tenant_id']??0),'library.shared_upload','starter_assets',['ids'=>$ids]);
 $message=count(array_unique($ids)).' recursos disponibles (incluye los ya existentes).';
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se completó la importación. Revisa el archivo, el espacio y el registro del servidor.';error_log('shared upload: '.get_class($e));}finally{shared_upload_cleanup($root);}
}
$rows=reusable_background_rows($db);$categories=reusable_background_categories();
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Importar recursos compartidos</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="platform-nav.css"><main class="library-page"><?=auth_banner($db)?><?=platform_navigation($db,'shared-library-upload.php')?><h1>Importar recursos compartidos</h1><p><?=count($rows)?> originales disponibles · <?=number_format(array_sum(array_column($rows,'bytes'))/1048576,1)?> MiB</p><p><a href="resources.php?view=shared">Volver a la biblioteca</a></p><?php if($message):?><p role="status"><?=h($message)?></p><?php endif;?><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?>
<section><h2>Importar ZIP o carpetas comprimidas</h2><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="mode" value="zip"><label>ZIP con o sin manifest.json (máximo 120 MB descomprimido)<input type="file" name="pack" accept=".zip" required></label><label><input type="checkbox" name="approve" value="yes" required> Autorizo el uso de estos recursos genéricos por todas las marcas y confirmo que dispongo de los derechos necesarios.</label><button>Importar paquete</button></form></section>
<section><h2>Subir imágenes y vídeos</h2><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="mode" value="images"><label>PNG, JPEG o MP4 (hasta 100)<input type="file" name="images[]" accept="image/png,image/jpeg,video/mp4" multiple required></label><label>Categoría <select name="category"><?php foreach($categories as $key=>$label):?><option value="<?=h($key)?>"><?=h($label)?></option><?php endforeach;?></select></label><label>Etiquetas separadas por comas<input name="tags" maxlength="1000"></label><label><input type="checkbox" name="approve" value="yes" required> Autorizo el uso compartido y confirmo los derechos.</label><button>Subir recursos</button></form><h2>Subir directorio completo</h2><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="mode" value="images"><label>Directorio<input type="file" name="images[]" webkitdirectory multiple required></label><label><input type="checkbox" name="approve" value="yes" required> Autorizo el uso compartido.</label><button>Importar directorio</button></form></section></main></html>
