<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/PrivateVoice.php';
require_once __DIR__.'/../src/PersonalVoice.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];
header("Content-Security-Policy: default-src 'self'; media-src 'self' blob:; frame-ancestors 'none'; form-action 'self'");header('Cache-Control: no-store');
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll(PDO::FETCH_ASSOC);
$brand=(int)($_POST['brand']??$_GET['brand']??($brands[0]['id']??0));$error='';$result=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!hash_equals($csrf,(string)($_POST['csrf']??''))||!private_voice_actor($db,$tenant,$brand,$actor))throw new InvalidArgumentException('Marca o sesión inválida.');
  $action=$_POST['action']??'';$id=(int)($_POST['profile']??0);
  if($action==='transcribe'){
   session_write_close();
   $draft=private_voice_transcription($db,$tenant,$brand,$actor,$_FILES['sample']??[],($_POST['consent']??'')==='yes');
   header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');studio_json_response(['text'=>$draft],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;
  }
  if($action==='create')private_voice_create($db,$tenant,$brand,$actor,(string)($_POST['label']??''),(string)($_POST['transcript']??''),$_FILES['sample']??[],($_POST['consent']??'')==='yes');
  elseif($action==='revoke')private_voice_revoke($db,$tenant,$brand,$actor,$id);
  elseif($action==='synthesize'){$r=private_voice_synthesize($db,$tenant,$brand,$actor,$id,(string)($_POST['text']??''),['mp3'=>true]);$result=personal_voice_store($db,$tenant,$brand,$r,'Voz privada');}
  else throw new InvalidArgumentException('Acción no válida.');
  if(!$result){header('Location: private-voice.php?brand='.$brand);exit;}
 }catch(InvalidArgumentException|RuntimeException $e){
  if(($_POST['action']??'')==='transcribe'){http_response_code(422);header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');studio_json_response(['error'=>$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo transcribir. Introduce el texto manualmente.'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;}
  $error=$e->getMessage();
 }
}
$profiles=private_voice_profiles($db,$tenant,$actor,$brand);$token=fn()=>'<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="brand" value="'.$brand.'">';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mi voz privada · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="voice.css"><link rel="stylesheet" href="studio-steps.css"><script src="studio.js?v=20261223studios" defer></script><script src="private-voice-recorder.js?v=2" defer></script></head><body><main class="voice-workspace" data-workspace-brand="<?=$brand&&private_voice_actor($db,$tenant,$brand,$actor)?$brand:0?>"><?=auth_banner($db)?><header class="voice-heading"><div><h1>Mi voz privada</h1><p>Clonación por referencia en catalán. Tus grabaciones no se comparten con otros clientes.</p></div><a href="voice.php?brand=<?=$brand?>">Volver a voces</a></header>
<?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?>
<form method="get"><label>Marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Seleccionar</button></form>
<?php if($brand&&private_voice_actor($db,$tenant,$brand,$actor)):?>
<nav class="studio-steps" aria-label="Pasos para crear tu identidad audiovisual"><a href="#create-voice"><strong>1. Graba tu voz</strong><small>Una muestra corta en catalán</small></a><a href="#test-voice"><strong>2. Escucha el resultado</strong><small>Prueba un texto diferente</small></a><a href="avatar.php?brand=<?=$brand?>#personal"><strong>3. Crea tu avatar</strong><small>Fotos o cámara</small></a><a href="digital-double.php?brand=<?=$brand?>"><strong>4. Crea un vídeo</strong><small>Combina identidad y locución</small></a></nav>
<section class="panel studio-step-target" id="create-voice"><h2>1. Crear perfil de voz</h2><p>Lee una frase con naturalidad, escucha la muestra y revisa que coincida exactamente con tu texto. El perfil usa clonación por referencia; no entrena nuevos pesos.</p><form method="post" enctype="multipart/form-data"><?=$token()?><input type="hidden" name="action" value="create"><label>Nombre<input name="label" required maxlength="100"></label><p><strong>Consejo:</strong> graba 5–9 segundos de voz clara, sin música ni ruido. Una muestra breve y una transcripción exacta favorecen la clonación.</p><label>Grabación en catalán (3–30 segundos)<input id="private-voice-sample" type="file" name="sample" accept="audio/*,video/webm" required></label><div class="voice-record-controls" data-private-recorder hidden><button type="button" data-record-start>Grabar con micrófono</button><button type="button" data-record-stop disabled>Detener</button><button type="button" data-record-clear class="secondary" disabled>Descartar</button><audio controls hidden></audio><p role="status" aria-live="polite"></p></div><label>Transcripción exacta<textarea name="transcript" maxlength="400" required rows="3">Avui comença una nova història. M’agrada descobrir coses noves, compartir idees i explicar el món amb una veu natural i propera.</textarea></label><label><input type="checkbox" name="consent" value="yes" required> <?=h(PRIVATE_VOICE_CONSENT)?></label><div class="voice-record-controls"><button type="button" data-transcribe-sample hidden>Transcribir mi muestra en catalán</button><span data-transcribe-status role="status" aria-live="polite"></span></div><p>Revisa el texto antes de guardar. La transcripción automática es una ayuda, no una confirmación de exactitud.</p><button>Crear voz privada</button></form></section>
<section class="panel studio-step-target" id="test-voice"><h2>2. Prueba y utiliza tus voces</h2><p><?=catalan_voice_service()?'Motor configurado; pendiente de verificar mediante síntesis.':'Servicio privado ZipVoice-CA no configurado.'?></p>
<?php if(!$profiles):?><p>Todavía no tienes una voz privada. Crea una muestra arriba para empezar.</p><?php endif;?><?php foreach($profiles as $v):?><article><h3><?=h($v['label'])?></h3><form method="post"><?=$token()?><input type="hidden" name="profile" value="<?=(int)$v['id']?>"><input type="hidden" name="action" value="synthesize"><label>Texto en catalán<textarea name="text" maxlength="2000" rows="4" required></textarea></label><button <?=catalan_voice_service()?'':'disabled'?>>Generar WAV y MP3</button></form><form method="post"><?=$token()?><input type="hidden" name="profile" value="<?=(int)$v['id']?>"><input type="hidden" name="action" value="revoke"><button>Revocar y eliminar referencia</button></form></article><?php endforeach;?>
<?php if($result):?><p>Audio generado.</p><audio controls src="resources.php?file=<?=(int)$result['wav']?>"></audio><a href="resources.php?file=<?=(int)$result['mp3']?>&amp;download=1">Descargar MP3</a><?php endif;?>
<p><a href="podcasts.php">Crear un pódcast con mi voz →</a></p></section><?php endif;?></main></body></html>
