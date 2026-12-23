<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/NeuralJobs.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$cfg=studio_config();
header("Content-Security-Policy: default-src 'self'; img-src 'self'; media-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");header('Cache-Control: no-store');
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().brand_access_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();$names=array_column($brands,'name','id');
$brand=(int)($_POST['brand']??$_GET['brand']??($brands[0]['id']??0));if(!isset($names[$brand]))$brand=0;
$error='';$notice='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!$brand||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Marca o sesión inválida.');
  $action=$_POST['action']??'';
  if($action==='generate'){
   $ref=is_string($_POST['identity']??null)?$_POST['identity']:'';
   if(!preg_match('/^(personal|fictional):([1-9][0-9]{0,17})$/D',$ref,$m))throw new InvalidArgumentException('Elige tu identidad o personaje.');
   $id=avatar_speech_enqueue($db,$cfg,$tenant,$brand,$actor,$m[1]==='personal'?(int)$m[2]:0,$m[1]==='fictional'?(int)$m[2]:0,(int)($_POST['audio']??0),(string)($_POST['direction']??''),(string)($_POST['style']??'natural'),($_POST['consent']??'')==='yes',(string)($_POST['nonce']??''));
   header('Location: digital-double.php?brand='.$brand.'#job-'.$id,true,303);exit;
  }
  if($action==='captions'){
   require_once __DIR__.'/../src/ActorCaptions.php';
   $id=(int)($_POST['job']??0);session_write_close();actor_caption_prepare($db,$cfg,$tenant,$brand,$actor,$id);
   header('Location: digital-double.php?brand='.$brand.'#job-'.$id,true,303);exit;
  }
  if($action==='editor'){
   $id=(int)($_POST['job']??0);$platform=(string)($_POST['platform']??'instagram');$transcribe=($_POST['transcribe']??'')==='yes';
   session_write_close();$job=avatar_speech_editor($db,$cfg,$tenant,$brand,$actor,$id,$platform,$transcribe,(string)($_POST['format']??'reel'));
   header('Location: reel.php?id='.$job,true,303);exit;
  }
  throw new InvalidArgumentException('Acción no válida.');
 }catch(InvalidArgumentException $e){$error=$e->getMessage();}catch(Throwable $e){error_log('Digital double: '.get_class($e));$error='No se pudo completar. Comprueba los servicios autorizados y el archivo de voz.';}
}
$avatars=[];$fictional=[];$audio=[];$jobs=[];$why='Selecciona una marca.';$quote=null;$model='echo';
if($brand){
 $q=$db->prepare("SELECT a.id,a.name,r.id ref FROM avatar_identities a JOIN avatar_references r ON r.avatar_id=a.id AND r.pose='front' WHERE a.tenant_id=? AND a.brand_id=? AND a.owner_user_id=? AND a.revoked_at IS NULL ORDER BY a.id DESC");$q->execute([$tenant,$brand,$actor]);$avatars=$q->fetchAll();
 $q=$db->prepare("SELECT DISTINCT r.id,r.original_name FROM brand_resources r JOIN image_jobs j ON j.result_resource_id=r.id AND j.tenant_id=r.tenant_id AND j.brand_id=r.brand_id WHERE r.tenant_id=? AND r.brand_id=? AND j.user_id=? AND j.slot IN ('avatar-fiction','avatar-fiction-scene') AND j.status='completed' ORDER BY r.id DESC LIMIT 50");$q->execute([$tenant,$brand,$actor]);$fictional=$q->fetchAll();
 $q=$db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('audio/mpeg','audio/wav','audio/x-wav','audio/mp4','audio/x-m4a','audio/aac','audio/ogg','audio/webm') AND bytes<=4194304 ORDER BY id DESC LIMIT 100");$q->execute([$tenant,$brand]);$audio=$q->fetchAll();
 $q=$db->prepare("SELECT id,status,error,result_resource_id,speech_engine,created_at FROM neural_jobs WHERE tenant_id=? AND brand_id=? AND user_id=? AND workflow=? ORDER BY id DESC LIMIT 30");$q->execute([$tenant,$brand,$actor,AVATAR_SPEECH_ENGINE]);$jobs=$q->fetchAll();
 try{$model=avatar_speech_model($cfg);$why=neural_video_blocker($db,$cfg,'standard',AVATAR_SPEECH_ENGINE);$quote=neural_video_quote($db,'standard',AVATAR_SPEECH_ENGINE);}catch(Throwable){$why='Motor o tarifa no disponible.';}
}
$t=fn()=>'<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="brand" value="'.$brand.'">';
$labels=['queued'=>'En cola','running'=>'Generando actuación','authorization'=>'Autoriza el coste','done'=>'Lista para revisar','failed'=>'No completada','uncertain'=>'Resultado pendiente de conciliación','cancelled'=>'Cancelada'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mi doble digital · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><link rel="stylesheet" href="studio-steps.css"><link rel="stylesheet" href="digital-double.css"><script src="studio.js?v=20261223studios" defer></script></head><body><main class="double-studio" data-workspace-brand="<?=$brand?>"><?=auth_banner($db)?><header><small>ESTUDIO AUDIOVISUAL</small><h1>Tu doble digital</h1><p>Tu imagen, tu voz, una actuación neuronal. Crea reels, stories o vídeos de marca sin grabarte cada vez.</p><a href="avatar-presenter.php">Montar varias tomas personales</a> · <a href="reel.php">Volver a vídeos</a></header>
<?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?>
<form method="get" class="plain-form"><label>Marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Seleccionar</button></form>
<?php if($brand):?><nav class="studio-steps"><a href="avatar.php?brand=<?=$brand?>"><strong>1. Tu identidad</strong><small>Una referencia frontal o personaje</small></a><a href="private-voice.php?brand=<?=$brand?>"><strong>2. Tu voz</strong><small>Crea una voz propia en catalán</small></a><a href="voice.php?brand=<?=$brand?>"><strong>3. Tu locución</strong><small>Escribe el guion y genera el audio</small></a><a href="#create"><strong>4. Tu actuación</strong><small>Elige voz, gestos y escena</small></a><a href="#results"><strong>4. Edición</strong><small>Subtítulos y publicación</small></a></nav>
<section class="panel studio-step-target" id="create"><h2>Crear actuación</h2><p><?=h(AVATAR_SPEECH_MODELS[$model])?> · Locución de 1,5 a <?=$model==='echo'?8:12?> segundos. Utiliza varias tomas para vídeos más largos.</p>
<?php if($why):?><p role="status"><?=h($why)?></p><?php endif;?>
<?php if(!$avatars&&!$fictional):?><p><a href="avatar.php?brand=<?=$brand?>">Crea tu identidad o un personaje</a> para empezar.</p><?php endif;?>
<?php if(!$audio):?><p><a href="voice.php?brand=<?=$brand?>">Genera una locución</a> y guárdala en la biblioteca, o <a href="resources.php?brand=<?=$brand?>">sube audio autorizado</a>.</p><?php endif;?>
<form method="post" class="double-form"><?=$t()?><input type="hidden" name="nonce" value="<?=bin2hex(random_bytes(16))?>"><label>Quién aparece<select name="identity" required><option value="">Selecciona identidad</option><?php foreach($avatars as $a):?><option value="personal:<?=(int)$a['id']?>"><?=h($a['name'])?> · Personal</option><?php endforeach;?><?php foreach($fictional as $a):?><option value="fictional:<?=(int)$a['id']?>"><?=h($a['original_name'])?> · Ficticio</option><?php endforeach;?></select></label>
<label>Qué dice<select name="audio" required><option value="">Selecciona locución de la biblioteca</option><?php foreach($audio as $a):?><option value="<?=(int)$a['id']?>"><?=h($a['original_name'])?></option><?php endforeach;?></select></label>
<label>Interpretación<select name="style"><option value="natural">Conversación natural</option><option value="teacher">Explicación a cámara</option><option value="story">Narración expresiva</option><option value="product">Demostración de producto</option></select></label>
<label>Dirección artística<textarea name="direction" rows="3" maxlength="1000" required>Mira a cámara con naturalidad, gestos suaves, expresión cercana, postura relajada.</textarea></label>
<?php if($quote):?><p>Máximo de GPU por toma: <?=h(number_format($quote['max_total']/1000000,4,',','.').' '.$quote['currency'])?>. No incluye una locución generada aparte. Sujeto a autorización y saldo.</p><?php endif;?>
<label class="double-consent"><input type="checkbox" name="consent" value="yes" required><?=h(AVATAR_SPEECH_CONSENT)?></label>
<button name="action" value="generate" <?=$why||(!$avatars&&!$fictional)||!$audio?'disabled':''?>>Generar actuación con voz</button></form></section>
<section class="panel studio-step-target" id="results"><h2>Mis actuaciones <a class="secondary" href="digital-double.php?brand=<?=$brand?>#results">Actualizar</a></h2><p>Revisa el parecido, la actuación, la voz y los labios. No se publica automáticamente.</p>
<div class="double-results"><?php foreach($jobs as $j):?><article id="job-<?=(int)$j['id']?>"><strong><?=h($labels[$j['status']]??$j['status'])?> · #<?=(int)$j['id']?></strong><small><?=h(AVATAR_SPEECH_MODELS[$j['speech_engine']]??'Actuación digital')?></small><?php if($j['status']==='done'&&$j['result_resource_id']):?><video controls preload="metadata" playsinline src="resources.php?file=<?=(int)$j['result_resource_id']?>"><track kind="subtitles" label="Frases" src="actor-captions.php?brand=<?=$brand?>&amp;job=<?=(int)$j['id']?>&amp;mode=phrase"><track kind="subtitles" label="Palabra a palabra" src="actor-captions.php?brand=<?=$brand?>&amp;job=<?=(int)$j['id']?>&amp;mode=word"></video>
<form method="post"><?=$t()?><input type="hidden" name="job" value="<?=(int)$j['id']?>"><button class="secondary" name="action" value="captions" <?=empty($cfg['viral_speech_owned_confirmed'])?'disabled':''?>>Preparar subtítulos precisos (CPU)</button></form>
<p><a href="actor-captions.php?brand=<?=$brand?>&amp;job=<?=(int)$j['id']?>&amp;format=srt&amp;mode=phrase">Descargar SRT</a> · <a href="actor-captions.php?brand=<?=$brand?>&amp;job=<?=(int)$j['id']?>&amp;format=srt&amp;mode=word">SRT por palabra</a></p><small>La vista previa utiliza los tiempos reales de Whisper cuando existen; si faltan, mantiene las frases. No regenera el vídeo ni usa GPU.</small><form method="post"><?=$t()?><input type="hidden" name="job" value="<?=(int)$j['id']?>"><label>Destino<select name="platform"><option value="instagram">Instagram</option><option value="tiktok">TikTok</option><option value="facebook">Facebook</option><option value="linkedin">LinkedIn</option></select></label><label>Formato<select name="format"><option value="reel">Reel / vídeo</option><option value="story">Story (Instagram / Facebook)</option></select></label><label class="double-consent"><input type="checkbox" name="transcribe" value="yes" <?=!empty($cfg['viral_speech_owned_confirmed'])?'':'disabled'?>> Transcribir con Whisper privado</label><small>Si tu locución ya tiene segmentos temporizados, el editor los reutiliza. Puedes revisar y editar los textos.</small><button name="action" value="editor">Abrir en editor con subtítulos</button></form><?php elseif($j['status']==='authorization'):?><a href="consumo.php">Ver autorización</a><?php endif;?><?php if($j['error']):?><small><?=h($j['error'])?></small><?php endif;?></article><?php endforeach;?><?php if(!$jobs):?><p>Todavía no has generado actuaciones.</p><?php endif;?></div></section><?php else:?><p>Crea primero una marca.</p><?php endif;?></main></body></html>
