<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AvatarIdentity.php';
require_once __DIR__.'/../src/ImageEngine.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
header("Content-Security-Policy: default-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'");header('Cache-Control: no-store');
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();
$brand=(int)($_POST['brand']??$_GET['brand']??($brands[0]['id']??0));if(!in_array($brand,array_map('intval',array_column($brands,'id')),true))$brand=0;
$id=(int)($_POST['avatar']??$_GET['avatar']??0);$flash='';
if(isset($_GET['reference'])){
 try{$a=avatar_owned($db,$tenant,$brand,$id,$actor);if($a['revoked_at']!==null)throw new RuntimeException('Revocado');$q=$db->prepare('SELECT * FROM avatar_references WHERE avatar_id=? AND id=?');$q->execute([$id,(int)$_GET['reference']]);$r=$q->fetch();if(!$r)throw new RuntimeException('No disponible');$path=avatar_reference_file($r);session_write_close();header('Content-Type: image/jpeg');header('X-Content-Type-Options: nosniff');readfile($path);exit;}catch(Throwable $e){http_response_code(404);exit;}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!$brand||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Marca o sesión inválida.');
  switch($_POST['action']??''){
   case 'create':$id=avatar_create($db,$tenant,$brand,$actor,(string)($_POST['name']??''),(string)($_POST['holder']??''),($_POST['consent']??'')==='yes');break;
   case 'reference':$f=$_FILES['photo']??[];if(($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']))throw new InvalidArgumentException('Subida incompleta.');avatar_save_reference($db,$tenant,$brand,$id,$actor,(string)($_POST['pose']??''),$f['tmp_name']);break;
   case 'revoke':if(($_POST['confirm']??'')!=='yes')throw new InvalidArgumentException('Confirma la revocación.');avatar_revoke($db,$tenant,$brand,$id,$actor);break;
   case 'generate':
    $scene=trim((string)($_POST['scene']??''));if(!preg_match('//u',$scene)||mb_strlen($scene)<3||mb_strlen($scene)>1400)throw new InvalidArgumentException('Describe la escena (3–1400 caracteres).');
    $formats=['portrait'=>[1024,1280],'story'=>[720,1280],'square'=>[1024,1024]];[$w,$h]=$formats[$_POST['format']??'portrait']??$formats['portrait'];
    $job=image_job_enqueue($db,studio_config(),$tenant,$brand,$actor,['operation'=>'reference','prompt'=>'Photorealistic professional photograph. Preserve the same adult person from all reference angles, facial proportions, skin texture and distinguishing features. Natural anatomy and lighting. Scene: '.$scene,'width'=>$w,'height'=>$h],$id);
    audit($db,$actor,$tenant,'avatar.generate','avatar:'.$id,['image_job'=>$job]);break;
   default:throw new InvalidArgumentException('Acción no válida.');
  }
  header('Location: avatar.php?'.http_build_query(['brand'=>$brand,'avatar'=>$id]));exit;
 }catch(InvalidArgumentException $e){$flash=$e->getMessage();}catch(Throwable $e){error_log('Avatar studio: '.$e->getMessage());$flash='No se pudo completar. Comprueba el motor, migraciones y almacenamiento.';}
}
$q=$db->prepare('SELECT id,name,revoked_at FROM avatar_identities WHERE tenant_id=? AND brand_id=? AND owner_user_id=? ORDER BY id DESC');$q->execute([$tenant,$brand,$actor]);$avatars=$q->fetchAll();
if(!$id&&$avatars)$id=(int)$avatars[0]['id'];$a=null;$refs=[];$jobs=[];$route=null;$blocker='';
if($id){try{$a=avatar_owned($db,$tenant,$brand,$id,$actor);$q=$db->prepare('SELECT id,pose,width,height FROM avatar_references WHERE avatar_id=?');$q->execute([$id]);foreach($q as $r)$refs[$r['pose']]=$r;$q=$db->prepare("SELECT id,status,error,result_resource_id,units_est,created_at FROM image_jobs WHERE tenant_id=? AND brand_id=? AND JSON_UNQUOTE(JSON_EXTRACT(params,'$.avatar_id'))=? ORDER BY id DESC LIMIT 12");$q->execute([$tenant,$brand,(string)$id]);$jobs=$q->fetchAll();
try{$ref=avatar_job_references($db,$tenant,$brand,$id);$route=image_engine_route($db,studio_config(),'reference',count($ref['paths']));}catch(Throwable $e){$blocker=$e->getMessage();}
}catch(Throwable $e){$flash='Identidad no disponible.';$a=null;}}
$t=fn()=>'<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="brand" value="'.$brand.'"><input type="hidden" name="avatar" value="'.$id.'">';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Avatares · Eveliax Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="avatar.css"><script src="studio.js?v=28" defer></script></head><body class="avatar-page"><main class="avatar-workspace"><?=auth_banner($db)?>
<header class="avatar-head"><div><h1>Avatares</h1><p>Tu identidad digital, tus fotografías y tu consentimiento.</p></div><a href="resources.php?brand=<?=$brand?>">Biblioteca →</a></header>
<?php if($flash):?><p role="alert" class="notice"><?=h($flash)?></p><?php endif;?>
<div class="avatar-toolbar"><form method="get" class="plain-form"><label>Marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Ver</button></form><nav aria-label="Identidades"><?php foreach($avatars as $v):?><a href="avatar.php?brand=<?=$brand?>&amp;avatar=<?=(int)$v['id']?>" <?=$id===(int)$v['id']?'aria-current="page"':''?>><?=h($v['name'])?><?=$v['revoked_at']?' · Revocada':''?></a><?php endforeach;?></nav></div>
<?php if(!$brand):?><p>Configura primero <a href="brand.php">tu marca</a>.</p><?php else:?>
<details class="avatar-panel" <?=!$a?'open':''?>><summary>Nueva identidad personal</summary><form method="post" class="avatar-form"><?=$t()?><input type="hidden" name="action" value="create"><label>Nombre del avatar<input name="name" maxlength="120" required></label><label>Nombre completo de la persona titular<input name="holder" maxlength="150" required></label><label class="avatar-wide"><input type="checkbox" name="consent" value="yes" required> <?=h(AVATAR_CONSENT)?></label><button>Registrar identidad</button></form></details>
<?php if($a):?><div class="avatar-columns"><section class="avatar-panel"><h2><?=h($a['name'])?> · <?=count($refs)?>/8 capturas</h2><p><?= $a['revoked_at']?'Consentimiento revocado':'Consentimiento registrado · '.h($a['consent_at']).' UTC'?></p>
<?php if(!$a['revoked_at']):?><div class="avatar-poses"><?php foreach(AVATAR_POSES as $key=>$label):?><article><?php if(isset($refs[$key])):?><img src="avatar.php?brand=<?=$brand?>&amp;avatar=<?=$id?>&amp;reference=<?=(int)$refs[$key]['id']?>" alt="<?=h($label)?>"><?php else:?><div class="avatar-placeholder" aria-hidden="true">+</div><?php endif;?><strong><?=h($label)?></strong><small><?=isset($refs[$key])?((int)$refs[$key]['width'].' × '.(int)$refs[$key]['height']):'Sin captura'?></small></article><?php endforeach;?></div>
<form method="post" enctype="multipart/form-data" class="avatar-form"><?=$t()?><input type="hidden" name="action" value="reference"><label>Captura<select name="pose"><?php foreach(AVATAR_POSES as $key=>$label):?><option value="<?=h($key)?>"><?=h($label)?></option><?php endforeach;?></select></label><label>Fotografía JPEG o PNG<input type="file" name="photo" accept="image/jpeg,image/png" required></label><button>Guardar captura</button></form>
<details><summary>Revocar consentimiento</summary><form method="post" class="plain-form"><?=$t()?><input type="hidden" name="action" value="revoke"><label><input type="checkbox" name="confirm" value="yes" required> Bloquear nuevas generaciones</label><button>Revocar</button></form></details><?php endif;?></section>
<section class="avatar-panel"><h2>Crear fotografía</h2><p>FLUX.2 Klein · Referencias privadas seleccionadas · Revisión visual necesaria.</p><?php if(!$route):?><p role="status"><?=h($blocker?:'Motor no disponible')?></p><?php endif;?>
<form method="post" class="avatar-form"><?=$t()?><input type="hidden" name="action" value="generate"><label class="avatar-wide">Escena, vestuario y fondo<textarea name="scene" required maxlength="1400" rows="3" placeholder="Retrato profesional en un estudio luminoso, camisa blanca…"></textarea></label><label>Formato<select name="format"><option value="portrait">Post 4:5</option><option value="story">Story 9:16</option><option value="square">Cuadrado</option></select></label><button <?=$route&&!$a['revoked_at']?'':'disabled'?>>Generar foto</button></form>
<h2>Resultados <a href="avatar.php?brand=<?=$brand?>&amp;avatar=<?=$id?>">Actualizar</a></h2><div class="avatar-results"><?php foreach($jobs as $j):?><article><?php if($j['status']==='completed'&&$j['result_resource_id']):?><a href="resources.php?file=<?=(int)$j['result_resource_id']?>"><img src="resources.php?file=<?=(int)$j['result_resource_id']?>" alt="Identidad sintética generada por IA"></a><?php endif;?><strong>#<?=(int)$j['id']?> · <?=h(['queued'=>'En cola','running'=>'Generando','completed'=>'Generada','failed'=>'Error'][$j['status']]??$j['status'])?></strong><small><?=(int)$j['units_est']?> unidades estimadas · <?=h((string)$j['error'])?></small></article><?php endforeach;if(!$jobs):?><p>Todavía no hay resultados.</p><?php endif;?></div><p>El vídeo hablante y el ajuste de pesos no están disponibles en esta versión.</p></section></div><?php endif;endif;?></main></body></html>
