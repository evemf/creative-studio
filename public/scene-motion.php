<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SceneMotion.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; media-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
header('Cache-Control: no-store');
$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$uid=(int)$ctx['user']['id'];$cfg=studio_config();
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name');$q->execute([$tenant]);$brands=array_values(array_filter($q->fetchAll(),static fn($b)=>brand_access_allows((int)$b['id'],'editor')));
$brand=(int)($_POST['brand']??$_GET['brand']??($brands[0]['id']??0));
if(!in_array($brand,array_map('intval',array_column($brands,'id')),true))$brand=0;
$source=(int)($_POST['source']??$_GET['source']??0);
$state=scene_project_load($db,$tenant,$brand,$uid,$source);
if(($state['tenant']??0)!==$tenant||($state['user']??0)!==$uid||($state['brand']??0)!==$brand||($state['source']??0)!==$source)$state=[];
$error='';$notice=(string)($_SESSION['scene_flash']??'');unset($_SESSION['scene_flash']);
if($_SERVER['REQUEST_METHOD']==='POST'){
 $locked=false;$lock='scene:'.substr(hash('sha256',implode(':',[$tenant,$brand,$uid,$source])),0,48);
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Sesión caducada.');
  if(!$brand||!$source||($_POST['consent']??'')!=='yes')throw new InvalidArgumentException('Selecciona una imagen y confirma los derechos de uso.');
  $lq=$db->prepare('SELECT GET_LOCK(?,0)');$lq->execute([$lock]);$locked=(bool)$lq->fetchColumn();if(!$locked)throw new RuntimeException('Este proyecto tiene una operación activa.');
  $state=scene_project_load($db,$tenant,$brand,$uid,$source);
  @set_time_limit(300);
  $im=scene_source($db,$tenant,$brand,$source);
  $action=(string)($_POST['action']??'');
  if(in_array($action,['segment','manual'],true)){
   if(!empty($state['job'])){$old=media_owned_job($db,$tenant,$brand,(int)$state['job'],'video');if($old&&!in_array($old['status'],['failed','completed'],true))throw new InvalidArgumentException('Espera a que termine el encargo neuronal antes de sustituir las máscaras.');}
   $input=['image'=>$im['image']];
   if($action==='manual')$input['bbox']=array_map('intval',[$_POST['x']??0,$_POST['y']??0,$_POST['w']??0,$_POST['h']??0]);
   $res=scene_request($action,$input);
   if(strlen(json_encode($res,JSON_THROW_ON_ERROR))>8*1024*1024||!is_array($res['layers']??null)||count($res['layers'])>12)throw new RuntimeException('Máscaras demasiado grandes.');
   $state=['tenant'=>$tenant,'user'=>$uid,'brand'=>$brand,'source'=>$source,'hash'=>$im['hash'],'nonce'=>bin2hex(random_bytes(16)),'layers'=>$res['layers'],'width'=>$res['width'],'height'=>$res['height'],'engine'=>$res['engine']];
   scene_project_save($db,$tenant,$brand,$uid,$source,$state);
   $notice=$state['layers']?'Objetos preparados. Selecciona los que deseas editar.':'No se detectaron objetos útiles. Usa la selección manual.';
  }else{
   if(!$state||!hash_equals($state['hash'],$im['hash'])||!hash_equals($state['nonce'],(string)($_POST['scene_nonce']??'')))throw new InvalidArgumentException('Vuelve a segmentar la imagen.');
   $selected=$_POST['selected']??[];
   if(!is_array($selected)||!$selected||count($selected)>12)throw new InvalidArgumentException('Selecciona al menos un objeto.');
   $layers=[];$motion=[];foreach(array_unique($selected) as $i){
    if(!is_scalar($i)||!ctype_digit((string)$i)||!isset($state['layers'][(int)$i]))throw new InvalidArgumentException('Objeto no válido.');
    $l=$state['layers'][(int)$i];
    foreach(['dx','dy','angle'] as $k){
     $v=$_POST[$k][(int)$i]??0;if(!is_numeric($v)||!is_finite((float)$v))throw new InvalidArgumentException('Movimiento no válido.');
     $l[$k]=(float)$v;
    }
    $layers[]=$l;$motion[(int)$i]=array_intersect_key($l,array_flip(['dx','dy','angle']));
   }
   $state['selected']=array_map('intval',$selected);
   $state['motion']=$motion;
   $state['seconds']=max(1,min(8,(int)($_POST['seconds']??5)));
   $state['prompt']=mb_substr(trim((string)($_POST['prompt']??'')),0,800);
   if($action==='save'){$notice='Proyecto guardado.';}
   elseif($action==='cutout'){
    if(count($layers)!==1)throw new InvalidArgumentException('Selecciona un objeto para exportar su PNG.');
    $r=scene_request('cutout',['image'=>$im['image'],'mask'=>$layers[0]['mask']]);
    $state['cutout']=scene_store_png($db,$tenant,$brand,$source,$r['image'],'objeto');
    $notice='Objeto transparente guardado en la biblioteca.';
   }elseif($action==='render'){
    $sec=(int)($_POST['seconds']??5);
    $r=scene_request('render',['image'=>$im['image'],'layers'=>$layers,'seconds'=>$sec]);
    $state['video']=scene_store_video($db,$tenant,$brand,$source,$r['video'],$layers);
    $notice='Animación por capas guardada en la biblioteca.';
   }elseif($action==='neural'){
    $prompt=trim((string)($_POST['prompt']??''));if(mb_strlen($prompt)<3||mb_strlen($prompt)>800)throw new InvalidArgumentException('Describe el movimiento (3–800 caracteres).');
    $excluded=[];
    if(!empty($state['job'])){
     $previous=media_owned_job($db,$tenant,$brand,(int)$state['job'],'video');
     if(!$previous||!in_array($previous['status'],['failed','completed'],true))throw new InvalidArgumentException('Ya hay una generación activa o de estado incierto.');
     if($previous['status']==='failed')$excluded[]=$previous['engine'];
    }
    $route=scene_neural_route($cfg,$im['width'],$im['height'],$excluded);
    $routeConfig=media_generation_config($cfg,'video',$route);
    $r=scene_request('neural-reference',['image'=>$im['image'],'layers'=>$layers,'width'=>$routeConfig['width'],'height'=>$routeConfig['height']]);
    $ref=scene_store_png($db,$tenant,$brand,$source,$r['reference'],'control-neuronal');
    $state['job']=media_generation_enqueue($db,$tenant,$brand,'video','Locked camera, preserve background and subject identity. Animate the selected masked regions only. '.$prompt,$cfg,$route,$ref);
    $notice='Animación neuronal VACE en cola. El resultado depende del motor y requiere revisión.';
   }else throw new InvalidArgumentException('Acción no válida.');
   $state['nonce']=bin2hex(random_bytes(16));
   scene_project_save($db,$tenant,$brand,$uid,$source,$state);
   audit($db,$uid,$tenant,'scene.'.$action,'resource:'.$source);
  }
  $_SESSION['scene_flash']=$notice;
 }catch(Throwable $e){error_log('scene-motion: '.$e->getMessage());$error=$e instanceof InvalidArgumentException||($e instanceof RuntimeException&&!($e instanceof PDOException))?$e->getMessage():'No se pudo completar la operación.';}
 finally{if($locked){$lq=$db->prepare('SELECT RELEASE_LOCK(?)');$lq->execute([$lock]);}}
 if(!$error){header('Location: scene-motion.php?brand='.$brand.'&source='.$source,true,303);exit;}
}
$q=$db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/png','image/jpeg') ORDER BY id DESC LIMIT 200");$q->execute([$tenant,$brand]);$resources=$q->fetchAll();
if($source&&!in_array($source,array_map('intval',array_column($resources,'id')),true)){$q=$db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime IN ('image/png','image/jpeg')");$q->execute([$tenant,$brand,$source]);if($r=$q->fetch())array_unshift($resources,$r);else{$source=0;$state=[];}}
$job=!empty($state['job'])?media_owned_job($db,$tenant,$brand,(int)$state['job'],'video'):null;
$video=$job&&$job['status']==='completed'?$job['resource']:($state['video']??0);
$hidden=static function()use($csrf,$brand,$source){?><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="source" value="<?=$source?>"><?php };
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Animación de objetos</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="graphic-create.css"><link rel="stylesheet" href="scene-motion.css"></head><body><main class="gx"><?=auth_banner($db)?>
<header class="gx-head"><h1>Animación de objetos</h1><nav class="gx-links"><a href="image-studio.php">Imagen</a><a href="video-director.php">Director IA</a><a href="reel.php">Editor de vídeo</a><a href="resources.php">Biblioteca / subir imagen</a></nav></header>
<?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;if($notice):?><p role="status"><?=h($notice)?></p><?php endif;?>
<form method="get" class="gx-form"><label>Marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$brand?'selected':'')?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Cargar imágenes</button></form>
<?php if($brand):?><form method="get" class="gx-form"><input type="hidden" name="brand" value="<?=$brand?>"><label>Imagen<select name="source"><option value="0">Selecciona imagen</option><?php foreach($resources as $r):?><option value="<?=(int)$r['id']?>" <?=((int)$r['id']===$source?'selected':'')?>><?=h($r['original_name'])?></option><?php endforeach;?></select></label><button>Abrir</button></form><?php endif;?>
<?php if($source):?><section><h2>Imagen original</h2><img class="scene-original" src="resources.php?file=<?=$source?>" alt="Imagen de referencia">
<form method="post" class="gx-form"><?=$hidden()?> <label><input type="checkbox" name="consent" value="yes" required> Dispongo de derechos de uso y autorizo el procesamiento en los motores propios.</label><button name="action" value="segment">Detectar objetos con SAM 2</button><details><summary>Alternativa manual por coordenadas de píxel</summary><div class="scene-coordinates"><?php foreach(['x'=>'X','y'=>'Y','w'=>'Ancho','h'=>'Alto'] as $k=>$label):?><label><?=$label?><input type="number" min="0" max="1920" name="<?=$k?>" value="<?=in_array($k,['w','h'],true)?100:0?>"></label><?php endforeach;?></div><button name="action" value="manual">Crear máscara rectangular</button></details></form></section><?php endif;?>
<?php if(!empty($state['layers'])):?><form method="post" class="gx-form"><?=$hidden()?><input type="hidden" name="scene_nonce" value="<?=h($state['nonce'])?>"><h2>Capas detectadas (<?=h($state['engine'])?>)</h2><p>Blanco: región seleccionada. Para la animación por capas, indica el desplazamiento y el giro de cada objeto. El movimiento neuronal utiliza la instrucción y las máscaras, no estos valores.</p><div class="scene-layers">
<?php foreach($state['layers'] as $i=>$layer):?><fieldset><legend>Objeto <?=$i+1?></legend><img src="data:image/png;base64,<?=h($layer['mask'])?>" alt="Máscara <?=$i+1?>"><label><input type="checkbox" name="selected[]" value="<?=$i?>" <?=in_array($i,$state['selected']??[],true)?'checked':''?>> Seleccionar</label><small>Zona: <?=h(implode(', ',$layer['bbox']))?></small><?php foreach(['dx'=>['Horizontal (px)',floor($state['width']*.15)],'dy'=>['Vertical (px)',floor($state['height']*.15)],'angle'=>['Giro (°)',20]] as $k=>[$label,$max]):?><label><?=$label?><input type="number" name="<?=$k?>[<?=$i?>]" min="<?=-$max?>" max="<?=$max?>" value="<?=h((string)($state['motion'][$i][$k]??0))?>"></label><?php endforeach;?></fieldset><?php endforeach;?></div>
<label><input type="checkbox" name="consent" value="yes" required> Confirmo los derechos sobre esta imagen.</label><label>Duración por capas (segundos)<input type="number" name="seconds" min="1" max="8" value="<?=(int)($state['seconds']??5)?>"></label><button name="action" value="save">Guardar proyecto editable</button><button name="action" value="cutout">Guardar objeto PNG</button><button name="action" value="render">Renderizar por capas (sin IA generativa)</button><h2>Movimiento neuronal selectivo</h2><p>Wan VACE genera movimiento dentro de las regiones seleccionadas. El fondo exterior se recompone con la imagen original; el resultado visual se debe revisar. Solo se usa una ruta propia autorizada, nunca un proveedor de pago automático.</p><label>Movimiento<textarea name="prompt" maxlength="800" rows="3" placeholder="El gato mueve la cabeza y parpadea, cámara fija"><?=h($state['prompt']??'')?></textarea></label><button name="action" value="neural">Generar con Wan VACE</button></form><?php endif;?>
<?php if($job):?><section><h2>Generación neuronal #<?=(int)$job['id']?></h2><p><?=h($job['engine'].' · '.$job['status'])?></p><a href="?brand=<?=$brand?>&amp;source=<?=$source?>">Actualizar estado</a></section><?php endif;?>
<?php if($video):?><section><h2>Vídeo guardado</h2><video class="scene-original" src="resources.php?file=<?=(int)$video?>" controls preload="metadata"></video><form method="post" action="reel.php"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="resource" value="<?=(int)$video?>"><input type="hidden" name="title" value="Animación de objetos"><label>Formato<select name="aspect"><option>9:16</option><option>16:9</option><option>1:1</option></select></label><button>Abrir en editor de vídeo</button></form></section><?php endif;?>
<?php if(!empty($state['cutout'])):?><p><a href="resources.php?file=<?=(int)$state['cutout']?>">Ver objeto PNG guardado</a> · <a href="design.php">Abrir diseñador</a></p><?php endif;?>
</main></body></html>
