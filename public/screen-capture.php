<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/WorkspaceScope.php';
require_once __DIR__.'/../src/CustomerWorkspace.php';
require_once __DIR__.'/../src/ScreenCapture.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');$q->execute([$tenant]);$brands=array_values(array_filter($q->fetchAll(),static fn($b)=>brand_access_allows((int)$b['id'],'editor')));
$brand=customer_workspace_brand($brands,$_POST['brand']??$_GET['brand']??$_SESSION['brand_selection'][$tenant]??($brands[0]['id']??0));
header("Content-Security-Policy: default-src 'self'; media-src 'self' blob:; img-src 'self' blob:; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
header('Permissions-Policy: display-capture=(self), microphone=(self), camera=()');
header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']==='POST'){
 header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])||!$brand||($_POST['consent']??'')!=='yes')throw new InvalidArgumentException('Confirma marca, sesión y permiso de uso.');
  $file=$_FILES['capture']??[];if(($file['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??''))throw new InvalidArgumentException('Archivo incompleto o demasiado grande.');
  session_write_close();
  $id=screen_capture_store($db,$tenant,$brand,(int)$ctx['user']['id'],$file['tmp_name']);
  echo json_encode(['ok'=>true,'id'=>(int)$id,'url'=>sprintf('resources.php?brand=%d#resource-%d',(int)$brand,(int)$id)],JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
 }catch(Throwable $e){http_response_code(400);echo json_encode(['ok'=>false,'error'=>$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar la captura. Puedes descargar el original localmente.'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
 exit;
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Captura de pantalla · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="publishing-hub.css"><link rel="stylesheet" href="screen-capture.css"><script src="studio.js" defer></script><script src="screen-capture.js" defer></script></head><body><main class="ph-shell capture-shell" data-workspace-brand="<?=$brand?>"><?=auth_banner($db)?><nav class="ph-nav"><a href="tools.php?brand=<?=$brand?>">Herramientas</a><a href="resources.php?brand=<?=$brand?>">Mi biblioteca</a></nav><header class="ph-heading"><div><small>CAPTURA AUDIOVISUAL</small><h1>Grabar o capturar pantalla</h1><p>Elige una pantalla, ventana o pestaña. La captura permanece en tu dispositivo hasta que decidas guardarla en la biblioteca.</p></div></header>
<section class="ph-panel capture-controls" id="capture-app"><fieldset><legend>1. Selecciona la fuente</legend><label><input id="capture-system" type="checkbox"> Sonido compartido de la pestaña o pantalla (si el navegador lo permite)</label><label><input id="capture-mic" type="checkbox"> Micrófono</label><p class="ph-note">No se activa el micrófono sin permiso. Evita capturar contraseñas, datos personales o conversaciones sin autorización.</p><button id="capture-share" type="button">Elegir pantalla o ventana</button></fieldset>
<video id="capture-preview" muted playsinline autoplay hidden></video>
<fieldset><legend>2. Captura</legend><label><input id="capture-disk" type="checkbox"> Grabación larga directamente a un archivo local (navegadores compatibles)</label><p class="ph-note">Este modo no tiene un límite artificial de duración; depende del espacio y permisos de tu dispositivo. Para editar, importa después el archivo en la biblioteca.</p><div class="ph-actions"><button type="button" id="capture-shot" disabled>Capturar imagen PNG</button><button type="button" id="capture-record" disabled>Grabar vídeo</button><button type="button" id="capture-pause" disabled>Pausar</button><button type="button" id="capture-stop" disabled>Detener grabación</button><button type="button" id="capture-release" disabled>Dejar de compartir</button></div><p id="capture-status" role="status" aria-live="polite">Selecciona una fuente para comenzar.</p></fieldset>
<section id="capture-result" hidden><h2>3. Tu captura</h2><img id="capture-image" alt="Vista previa de la captura" hidden><video id="capture-video" controls playsinline hidden></video><p id="capture-size"></p><div class="ph-actions"><a id="capture-download" class="button" download>Descargar archivo</a><button type="button" id="capture-discard" class="secondary">Descartar</button></div>
<form id="capture-save"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><label>Guardar en marca<select name="brand" required><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><label><input type="checkbox" name="consent" value="yes" required> Tengo permiso para conservar y utilizar esta captura.</label><button <?=$brands?'':'disabled'?>>Guardar en biblioteca privada</button><p class="ph-note">El servidor convierte el vídeo a MP4 compatible con el editor. Guardado directo en biblioteca: máximo 50 MiB y cinco minutos de vídeo; las grabaciones largas se descargan localmente. Revisión de derechos antes de publicación.</p></form><p id="capture-save-status" role="status"></p><a id="capture-library" hidden>Ver recurso en biblioteca</a></section></section>
<p class="ph-note">La captura requiere HTTPS y un navegador compatible con compartir pantalla. En móviles, usa la grabación nativa del dispositivo si no está disponible y sube el archivo a <a href="resources.php?brand=<?=$brand?>">Mi biblioteca</a>.</p></main></body></html>
