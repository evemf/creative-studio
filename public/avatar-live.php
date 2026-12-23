<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/TalkingReel.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$nonce=bin2hex(random_bytes(16));
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce' 'wasm-unsafe-eval'; connect-src 'self' blob: data:; worker-src 'self' blob:; media-src 'self' blob:; img-src 'self' blob: data:; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
header('Permissions-Policy: camera=(self), microphone=(self)');
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();$ids=array_map('intval',array_column($brands,'id'));$brand=(int)($_POST['brand']??$_GET['brand']??($ids[0]??0));$error='';$title=(string)($_POST['title']??'');$script=(string)($_POST['script']??'');$platform=(string)($_POST['platform']??'instagram');$aspect=(string)($_POST['aspect']??'9:16');
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])||!in_array($brand,$ids,true))throw new InvalidArgumentException('Marca o sesión no válida.');
  if(($_POST['consent']??'')!=='yes')throw new InvalidArgumentException('Confirma los derechos sobre el personaje y la voz.');
  $id=talking_reel_create($db,$tenant,$brand,$actor,$title,$script,$_FILES['video']??[],studio_config(),$platform,$aspect,'local_avatar_performance');
  header('Location: reel.php?id='.$id,true,303);exit;
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo preparar el vídeo. Conserva una copia local y vuelve a subirla.';error_log('Avatar live: '.get_class($e));}
}
$brandColors=[];foreach($brands as $b){$kit=brand_kit($db,$tenant,(int)$b['id']);$color=$kit['colors'][0]??'';if($kit['configured']&&is_string($color)&&preg_match('/^#[a-f0-9]{6}$/iD',$color))$brandColors[(int)$b['id']]=$color;}
$assets=is_file(__DIR__.'/vendor/avatar-live/vision/face_landmarker.task')&&is_file(__DIR__.'/vendor/avatar-live/three/build/three.module.js');
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Interpretación 3D · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><link rel="stylesheet" href="avatar-live.css?v=1"><script type="importmap" nonce="<?=h($nonce)?>">{"imports":{"three":"./vendor/avatar-live/three/build/three.module.js","three/addons/":"./vendor/avatar-live/three/examples/jsm/"}}</script><script type="module" src="avatar-live.mjs?v=2"></script></head><body><main class="live-studio"><?=auth_banner($db)?><header class="live-head"><div><small>ESTUDIO DE AVATARES · CAPTURA LOCAL</small><h1>Tu interpretación, otro personaje.</h1><p>Controla un personaje 3D con tu cara y graba su actuación para tus redes. No enviamos tu cámara ni los coeficientes faciales al servidor.</p></div><a href="avatar.php?brand=<?=$brand?>">Volver a avatares</a></header>
<?php if($error):?><p role="alert" class="notice"><?=h($error)?></p><?php endif;?>
<?php if(!$assets):?><p role="status" class="notice">Los recursos de captura facial aún no están instalados en este entorno. El estudio anterior sigue disponible.</p><?php endif;?>
<form id="live-form" method="post" enctype="multipart/form-data" data-ready="<?=$assets?'1':'0'?>"><input type="hidden" name="csrf" value="<?=h($csrf)?>">
<div class="live-grid"><section class="live-panel"><h2>Dirección de escena</h2>
<label>Marca<select name="brand" required><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" data-color="<?=h($brandColors[(int)$b['id']]??'')?>" <?=((int)$b['id']===$brand?'selected':'')?>><?=h($b['name'])?></option><?php endforeach;?></select></label>
<label>Red social<select id="live-platform" name="platform"><?php foreach(['instagram'=>'Instagram','facebook'=>'Facebook','tiktok'=>'TikTok','linkedin'=>'LinkedIn'] as $k=>$label):?><option value="<?=h($k)?>" <?=$platform===$k?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label>
<label>Encuadre<select id="live-aspect" name="aspect"><?php foreach(['9:16'=>'9:16 · vertical','4:5'=>'4:5 · feed','1:1'=>'1:1 · cuadrado','16:9'=>'16:9 · horizontal'] as $k=>$label):?><option value="<?=h($k)?>" <?=$aspect===$k?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label>
<label>Personaje GLB propio (opcional, máximo 25 MB)<input type="file" id="live-model" accept=".glb,model/gltf-binary"></label><p class="live-note">Usa un personaje con licencia, mirando hacia +Z, con morph targets faciales compatibles (jawOpen, eyeBlinkLeft, mouthSmileLeft…). Los modelos sin rig facial no permiten reproducir expresiones. El personaje de demostración es original y estilizado.</p>
<button type="button" id="live-default" class="secondary">Volver al personaje de prueba</button>
<label>Fondo de estudio<input id="live-color" type="color" value="<?=h($brandColors[$brand]??'#172d3a')?>"></label>
<label>Encuadre de cámara <input id="live-zoom" type="range" min="0.8" max="1.5" step="0.05" value="1"></label>
<label>Expresividad <input id="live-strength" type="range" min="0.6" max="1.6" step="0.1" value="1"></label>
<label>Título del proyecto<input name="title" maxlength="200" required value="<?=h($title)?>" placeholder="Mi personaje presenta..."></label>
<label>Guion / copy<textarea name="script" rows="4" maxlength="2200"><?=h($script)?></textarea></label>
<label class="live-consent"><input type="checkbox" name="consent" value="yes" required> Tengo permiso para usar el personaje, mi interpretación y la voz. Entiendo que el vídeo contiene un personaje sintético.</label>
<div class="live-actions"><button type="button" id="live-start" disabled>Activar cámara y micro</button><button type="button" class="secondary" id="live-calibrate" disabled>Calibrar rostro neutro</button><button type="button" id="live-record" disabled>Grabar personaje</button><button type="button" class="secondary" id="live-stop" disabled>Detener</button><button type="button" class="secondary" id="live-off" disabled>Apagar cámara</button></div>
<p role="status" id="live-status">Preparando el estudio.</p>
<label>Subir una toma exportada (opcional)<input name="video" id="live-file" type="file" accept="video/webm,video/mp4,video/quicktime"></label>
<button id="live-save" type="submit" <?=!$brands?'disabled':''?>>Abrir toma en el editor de vídeo</button><p class="live-note">Solo al guardar se sube el vídeo del personaje y su audio. No se publica automáticamente. El editor permite añadir marca, textos, subtítulos, música y revisar el formato social.</p></section>
<section class="live-monitor"><div class="live-stage" id="live-stage"><canvas id="live-canvas" width="720" height="1280" aria-label="Personaje 3D"></canvas></div><video id="live-camera" muted autoplay playsinline hidden></video><div class="live-actions"><button type="button" class="secondary" id="live-full" disabled>Pantalla completa</button><span id="live-indicator" role="status">Sin seguimiento</span></div><div id="live-playback" hidden><h2>Revisión de la toma</h2><video id="live-preview" controls playsinline></video><a id="live-download" download="avatar.webm">Guardar copia local</a><button type="button" id="live-discard" class="secondary">Descartar</button></div></section></div></form></main></body></html>