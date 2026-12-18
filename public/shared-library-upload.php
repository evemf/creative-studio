<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SharedLibraryUpload.php';
require_once __DIR__.'/../src/AdminNavigation.php';
session_boot();$db=db();$ctx=auth_context($db);
$ajax=($_SERVER['HTTP_X_STUDIO_UPLOAD']??'')==='1';
if(empty($ctx['user']['platform_admin'])){http_response_code(403);if($ajax)studio_json_response(['ok'=>false,'message'=>'Sesión caducada o sin permisos. Vuelve a entrar como superadministradora.']);exit;}
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$message='';$error='';$ids=[];$errorCode=422;
$progressFile=static fn(string $token):?string=>shared_upload_progress_path(session_id(),$token);
if(isset($_GET['progress'])){session_write_close();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');$f=$progressFile((string)$_GET['progress']);$j=shared_upload_read_progress($f);$data=json_decode($j,true);studio_json_response(is_array($data)?['phase'=>(string)($data['phase']??'waiting'),'done'=>max(0,(int)($data['done']??0)),'total'=>max(0,(int)($data['total']??0))]:['phase'=>'waiting','done'=>0,'total'=>0]);exit;}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 $root=sys_get_temp_dir().'/studio-import-'.bin2hex(random_bytes(16));
 try{
 if(empty($_POST)&&empty($_FILES)&&!empty($_SERVER['CONTENT_LENGTH'])){$errorCode=413;throw new InvalidArgumentException('El servidor no ha recibido el cuerpo de la subida. Comprueba los límites y envía un archivo cada vez.');}
 if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])||($_POST['approve']??'')!=='yes')throw new InvalidArgumentException('Confirma los derechos y el uso compartido.');
 if(!mkdir($root,0700))throw new RuntimeException('No se pudo preparar importación.');
 $GLOBALS['studio_upload_progress_file']=$progressFile((string)($_POST['progress_token']??''));session_write_close();shared_upload_progress('receive');
 $zip=$_FILES['pack']??[];$mode=$_POST['mode']??'';
 if($mode==='zip'){
 $tmp=$zip['tmp_name']??'';if(($zip['error']??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($tmp)||filesize($tmp)>120000000)throw new InvalidArgumentException('ZIP no recibido o demasiado grande.');
 shared_upload_zip($tmp,$root);
 }elseif($mode==='images'){shared_upload_images($_FILES['images']??[],$root,(string)($_POST['category']??'other'),(string)($_POST['tags']??''));}
 else throw new InvalidArgumentException('Modo no válido.');
 $ids=reusable_background_import_pack($db,$root);audit($db,(int)$ctx['user']['id'],(int)$ctx['tenant'],'library.shared_upload','starter_assets',['ids'=>$ids]);
 shared_upload_progress('classify',count($ids),count($ids));$message=count(array_unique($ids)).' recursos disponibles (incluye los ya existentes). El agente de biblioteca los analizará y preparará propuestas en segundo plano.';
 }catch(Throwable $e){$ref=bin2hex(random_bytes(6));$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se completó la importación. Consulta el registro con referencia '.$ref.'.';if($ids)$error.=' Ya se guardaron '.count(array_unique($ids)).' recursos; comprueba la biblioteca antes de repetir.';error_log('shared upload '.$ref.': '.get_class($e));}finally{shared_upload_cleanup($root);shared_upload_clear_progress($GLOBALS['studio_upload_progress_file']??null);}
}
if($ajax&&($_SERVER['REQUEST_METHOD']??'')==='POST'){
 // A successful write must not become an ambiguous failure while refreshing the whole library.
 if($error)http_response_code($errorCode);
 studio_json_response(['ok'=>$error==='','message'=>$error?:$message,'ids'=>array_values(array_unique($ids))],JSON_UNESCAPED_UNICODE);exit;
}
$rows=reusable_background_rows($db);$categories=reusable_background_categories();$count=count($rows);$size=number_format(array_sum(array_column($rows,'bytes'))/1048576,1);
$tagged=count(array_filter($rows,static fn($r)=>(json_decode($r['provenance'],true)['semantic']['status']??'')==='ready'));
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Importar recursos · Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="platform-nav.css?v=2"><link rel="stylesheet" href="shared-upload.css?v=3"><script src="studio.js?v=contrast20261216" defer></script><script src="shared-upload.js?v=3" defer></script></head><body><main class="library-page upload-page"><?=auth_banner($db)?>
<header class="upload-header"><div><a href="resources.php?view=shared">Biblioteca compartida</a><h1>Importar recursos</h1><p>Importa originales para todas las marcas. Clasificación automática en segundo plano.</p></div><a class="upload-secondary" href="resources.php?view=shared">Ver biblioteca</a></header>
<div class="upload-stats"><div><small>Originales disponibles</small><strong data-total><?=$count?></strong></div><div><small>Almacenamiento</small><strong><span data-size><?=h($size)?></span> MiB</strong></div><div><small>Analizados visualmente</small><strong data-tagged><?=$tagged?></strong></div><div><small>Pendientes de análisis</small><strong data-pending><?=$count-$tagged?></strong></div></div>
<?php if($message):?><p role="status"><?=h($message)?></p><?php endif;?><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?>
<div class="upload-workspace"><section class="upload-panel"><h2>Tipo de importación</h2><div class="upload-modes" role="group" aria-label="Tipo de importación"><button type="button" data-mode="zip" aria-pressed="true"><strong>ZIP</strong><small>Carpetas comprimidas</small></button><button type="button" data-mode="files" aria-pressed="false"><strong>Archivos</strong><small>Imágenes y vídeos</small></button><button type="button" data-mode="folder" aria-pressed="false"><strong>Directorio</strong><small>Conservar estructura</small></button></div>
<form method="post" enctype="multipart/form-data" id="shared-upload-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="mode" value="zip">
<label class="upload-drop" data-drop><strong data-drop-title>Selecciona o arrastra un ZIP</strong><small data-drop-hint>Con o sin manifiesto · hasta 120 MB descomprimidos</small><input type="file" name="pack" accept=".zip" required><input type="file" name="images[]" accept="image/png,image/jpeg,video/mp4" multiple disabled hidden><input type="file" name="images[]" webkitdirectory multiple disabled hidden></label>
<div data-selection hidden><p data-selection-summary></p><ul data-file-list></ul></div>
<div data-options hidden><label>Categoría inicial<select name="category"><?php foreach($categories as $key=>$label):?><option value="<?=h($key)?>" <?=$key==='other'?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label><label>Etiquetas opcionales (el agente las ampliará)<input name="tags" maxlength="1000" placeholder="deporte, verano, naturaleza"></label></div>
<h2>Confirmación</h2><label class="upload-consent"><input type="checkbox" name="approve" value="yes" required><span>Confirmo que dispongo de los derechos necesarios y autorizo el uso compartido por todas las marcas.</span></label>
<div class="upload-actions"><button type="submit" class="upload-primary">Importar recursos</button><button type="button" data-cancel hidden>Cancelar transferencia</button></div>
<div class="upload-progress" data-progress hidden><div><strong data-phase>Subiendo archivos</strong><span data-percent>0 %</span></div><progress max="100" value="0"></progress><p data-status role="status" aria-live="polite"></p></div>
<div data-result role="status" aria-live="polite" hidden></div></form></section>
<aside class="upload-note"><h2>¿Qué ocurre después?</h2><p>Se verifican los archivos, se detectan duplicados y se guardan los originales. El agente añade palabras clave en castellano, catalán e inglés; en los vídeos analiza fotogramas y acciones visibles. Puedes consultar el resultado o el motivo de un reintento en la biblioteca global. El director creativo prepara propuestas compatibles posteriormente. La importación no publica contenido.</p></aside></div>
</main></body></html>