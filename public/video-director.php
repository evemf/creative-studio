<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/VideoDirector.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; media-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'");
$db=db();auth_require_role($db,'editor');$ctx=auth_context($db);
if(!$ctx){http_response_code(403);exit;}
$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];$cfg=studio_config();
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$id=(int)($_GET['id']??0);$error='';
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll(PDO::FETCH_ASSOC);
$brand=(int)($_GET['brand']??($brands[0]['id']??0));
if(!in_array($brand,array_map('intval',array_column($brands,'id')),true))$brand=0;
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Sesión no válida.');
  $action=$_POST['action']??'';
  if($action==='create'&&!$id){
   $shots=$_POST['shots']??[];if(!is_array($shots))throw new InvalidArgumentException('Plan inválido.');
   $shots=array_values(array_filter($shots,static fn($s)=>is_array($s)&&is_string($s['action']??null)&&trim($s['action'])!==''));
   $input=$_POST;$input['shots']=$shots?:[['action'=>$_POST['brief']??null,'reference'=>$_POST['reference']??0]];
   $new=director_create($db,$tenant,(int)($_POST['brand']??0),$actor,(string)($_POST['nonce']??''),$input,($_POST['consent']??'')==='yes');
   header('Location: video-director.php?id='.$new);exit;
  }
  if($action==='generate'&&$id){director_generate($db,$cfg,$tenant,$actor,$id,(int)($_POST['index']??-1),(int)($_POST['expected']??-1),$_POST,($_POST['consent']??'')==='yes');header('Location: video-director.php?id='.$id.'#shot-'.(int)$_POST['index']);exit;}
  if($action==='editor'&&$id&&($_POST['reviewed']??'')==='yes'){$new=director_editor($db,$cfg,$tenant,$actor,$id);header('Location: reel.php?id='.$new);exit;}
  throw new InvalidArgumentException('Acción no válida.');
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo completar la operación. Comprueba el motor propio y el límite de encargos.';}
}
$p=null;if($id){try{$p=director_get($db,$tenant,$actor,$id);$brand=(int)$p['brand_id'];}catch(Throwable){http_response_code(404);exit('Proyecto no disponible.');}}
$q=$db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png') ORDER BY id DESC LIMIT 200");$q->execute([$tenant,$brand]);$refs=$q->fetchAll(PDO::FETCH_ASSOC);
$q=$db->prepare('SELECT id,document FROM video_director_projects WHERE tenant_id=? AND user_id=? ORDER BY id DESC LIMIT 50');$q->execute([$tenant,$actor]);$projects=$q->fetchAll(PDO::FETCH_ASSOC);
$token=static fn()=>'<input type="hidden" name="csrf" value="'.h($csrf).'">';
$reference=static function(string $name,int $selected=0)use($refs):void{?><label>Imagen inicial<select name="<?=h($name)?>"><option value="0">Sin imagen (texto a vídeo)</option><?php foreach($refs as $r):?><option value="<?=(int)$r['id']?>" <?=$selected===(int)$r['id']?'selected':''?>><?=h($r['original_name'])?></option><?php endforeach;?></select></label><?php };
$fields=static function(array $s,string $prefix='')use($reference):void{
 $name=static fn(string $k)=>$prefix===''?$k:$prefix.'['.$k.']';
 ?><label>Acción del plano<textarea name="<?=h($name('action'))?>" maxlength="650" rows="2" placeholder="La protagonista camina hacia la cámara…"><?=h($s['action']??'')?></textarea></label>
 <label>Cámara<select name="<?=h($name('camera'))?>"><?php foreach(cinematic_camera_options() as $key=>$option):?><option value="<?=h($key)?>" <?=($s['camera']??'locked')===$key?'selected':''?>><?=h($option[0])?></option><?php endforeach;?></select></label>
 <label>Encuadre<select name="<?=h($name('framing'))?>"><?php foreach(cinematic_framing_options() as $key=>$option):?><option value="<?=h($key)?>" <?=($s['framing']??'auto')===$key?'selected':''?>><?=h($option[0])?></option><?php endforeach;?></select></label><?php $reference($name('reference'),$s['reference']??0);
};
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Director de vídeo IA</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="generate.css"><link rel="stylesheet" href="video-director.css"></head><body><main class="director"><?=auth_banner($db)?>
<header><small>VIDEO STUDIO</small><h1>Director de vídeo IA</h1><p>Describe tu historia, dirige cada plano y convierte las tomas en un vídeo editable.</p><nav><a href="video-director.php">Nuevo proyecto</a> · <a href="reel.php">Editor de vídeo</a> · <a href="resources.php">Biblioteca</a> · <a href="avatar-presenter.php">Personajes con voz</a> · <a href="scene-motion.php">Animar objetos</a></nav></header>
<p class="notice">Solo Wan en ComfyUI propio autorizado, sin suscripción ni cobro externo por generación. La duración y resolución nativas dependen del motor instalado. Si no hay hardware compatible, no se enviará el encargo a otro proveedor.</p>
<?php if($error):?><p role="alert" class="notice"><?=h($error)?></p><?php endif;?>
<?php if(!$p):?>
<section><h2>Describe tu vídeo</h2><?php if(!$brands):?><p>Crea primero una marca.</p><?php else:?>
<form method="get"><label>Marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$brand)?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Cargar recursos de la marca</button></form>
<?php if($brand):?><form method="post"><?=$token()?><input type="hidden" name="action" value="create"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="nonce" value="<?=bin2hex(random_bytes(16))?>">
<label>Título<input name="title" maxlength="160" required></label><label>Historia, personaje, lugar y estilo<textarea name="brief" required maxlength="300" rows="3" placeholder="Una viajera en una terraza frente al Mediterráneo, luz natural, estilo cinematográfico"></textarea></label>
<?php $reference('reference');?>
<label>Formato del montaje<select name="aspect"><?php foreach(REEL_ASPECTS as $a):?><option><?=h($a)?></option><?php endforeach;?></select></label>
<label>Prioridad<select name="profile"><option value="quality">Calidad</option><option value="balanced">Equilibrada</option><option value="economy">Rapidez</option></select></label>
<details><summary>Opcional: dirigir varios planos</summary><p>Rellena solo los planos que necesites. Si defines planos, selecciona su referencia individual. Reutiliza una imagen para reforzar la coherencia.</p>
<div class="director-grid"><?php for($i=0;$i<8;$i++):?><fieldset><legend>Plano <?=$i+1?></legend><?php $fields([], 'shots['.$i.']');?></fieldset><?php endfor;?></div></details>
<label><input type="checkbox" name="consent" value="yes" required> Tengo derechos sobre las imágenes y autorizo su uso en este proyecto.</label><button>Guardar guion visual</button></form><?php endif;endif;?></section>
<?php else:$doc=$p['doc'];$complete=true;?>
<section><h2><?=h($doc['title'])?></h2><p><?=h($doc['brief'])?> · <?=h($doc['aspect'])?></p><a href="?id=<?=$id?>">Actualizar estado</a>
<div class="director-grid"><?php foreach($doc['shots'] as $i=>$shot):$status=director_status($db,$tenant,$brand,$shot);$state=$status['status']??'new';if($state!=='completed'||empty($status['resource']))$complete=false;?>
<article id="shot-<?=$i?>"><h3>Plano <?=$i+1?></h3><p><?=h(['new'=>'Sin generar','queued'=>'En cola','submitting'=>'Enviando','running'=>'Generando','completed'=>'Listo para revisar','failed'=>'No completado','uncertain'=>'Revisión técnica necesaria'][$state]??'Revisión necesaria')?></p>
<?php if($state==='completed'&&!empty($status['resource'])):?><video controls playsinline preload="metadata" src="resources.php?file=<?=$status['resource']?>"></video><?php endif;?>
<?php if(!$p['editor_job_id']&&in_array($state,['new','failed','completed'],true)):?><form method="post"><?=$token()?><input type="hidden" name="action" value="generate"><input type="hidden" name="index" value="<?=$i?>"><input type="hidden" name="expected" value="<?=$shot['job']?>"><?php $fields($shot);?>
<label><input type="checkbox" name="consent" value="yes" required> Autorizo esta toma y su referencia en el motor propio.</label><button><?=$state==='completed'?'Regenerar solo este plano':'Generar plano'?></button></form><?php else:?><p><?=h($shot['action'])?></p><?php endif;?></article><?php endforeach;?></div>
<?php if($p['editor_job_id']):?><a class="button" href="reel.php?id=<?=(int)$p['editor_job_id']?>">Abrir montaje editable</a><?php elseif($complete):?><form method="post"><?=$token()?><input type="hidden" name="action" value="editor"><label><input type="checkbox" name="reviewed" value="yes" required> He revisado la calidad, continuidad y derechos de todas las tomas.</label><button>Montar vídeo en el editor</button></form><?php else:?><p>Genera y revisa los planos para montar el vídeo. Cada resultado se guarda en la biblioteca de tu marca.</p><?php endif;?></section><?php endif;?>
<section><h2>Mis proyectos</h2><?php foreach($projects as $r):$d=json_decode($r['document'],true);?><p><a href="?id=<?=(int)$r['id']?>"><?=h($d['title']??'Proyecto')?></a></p><?php endforeach;?></section></main></body></html>
