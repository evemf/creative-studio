<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
session_boot();$db=db();$ctx=auth_context($db);
if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];$galleryCanEdit=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
$_SESSION['csrf']??=bin2hex(random_bytes(32));
header("Content-Security-Policy: default-src 'self'; media-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$s=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name');$s->execute([$tenant]);$brandOptions=$s->fetchAll();
$brand=(int)($_GET['brand']??0);if($brand&&!in_array($brand,array_map('intval',array_column($brandOptions,'id')),true)){http_response_code(404);exit('Marca no encontrada');}
require_once __DIR__.'/../src/AutoProposals.php';
$error='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 try{
  if(!$galleryCanEdit||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new InvalidArgumentException('Sesión o permisos inválidos');
  $batch=auto_proposal_enqueue($db,$tenant,(int)($_POST['brand']??0),(int)$ctx['user']['id'],(string)($_POST['platform']??''),(string)($_POST['topic']??''),(string)($_POST['mode']??'auto'));
  header('Location: proposals.php?batch='.$batch);exit;
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo encolar. Comprueba migraciones.';}
}
$batches=[];try{
 $q=$db->prepare("SELECT a.id,a.platform,a.topic,a.status,a.order_id,a.error,o.status order_status FROM auto_proposal_batches a LEFT JOIN production_orders o ON o.id=a.order_id AND o.tenant_id=a.tenant_id AND o.brand_id=a.brand_id WHERE a.tenant_id=? AND a.shared=0 ORDER BY a.id DESC LIMIT 5");$q->execute([$tenant]);$batches=$q->fetchAll();
}catch(PDOException $e){}
$galleryFull=true;
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Propuestas de contenido · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=11"><link rel="stylesheet" href="creative-workspace-v3.css?v=1"><link rel="stylesheet" href="assistant-landing.css?v=3"><script src="studio.js?v=27" defer></script></head><body class="creative-workspace"><main><?=auth_banner($db)?>
<header class="cw-header"><div><p class="landing-kicker">PLANIFICACIÓN CREATIVA</p><h1>Propuestas de contenido</h1><p class="landing-subtitle">Ideas para las redes de tu negocio, preparadas para revisar, editar o programar.</p></div><?php if($galleryCanEdit):?><a class="cw-primary" href="assistant.php?brand=<?=$brand?>#creative-composer">+ Crear contenido</a><?php endif;?></header>
<?php if($error):?><p role="alert" class="assistant-error"><?=h($error)?></p><?php endif;?>
<?php if($galleryCanEdit&&$brandOptions):?><details class="assistant-card"><summary>Crear propuestas automáticamente</summary><p>El equipo selecciona recursos adecuados o genera imágenes originales; el resultado llega a revisión. Sin autorización de gasto no se activa GPU facturable.</p><form method="post" class="landing-brand-filter"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><label>Marca<select name="brand"><?php foreach($brandOptions as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$brand)?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><label>Red<select name="platform"><?php foreach(AUTO_PROPOSAL_CHANNELS as $channel):?><option value="<?=h($channel)?>"><?=h(ucfirst($channel))?></option><?php endforeach;?></select></label><label>Tema<select name="topic"><?php foreach(AUTO_STOCK_TOPICS as $k=>$label):?><option value="<?=h($k)?>"><?=h($label)?></option><?php endforeach;?></select></label><label>Recursos<select name="mode"><option value="auto">Biblioteca / CC0 / generación</option><option value="neural">Original neuronal</option></select></label><button>Crear lote</button></form></details><?php endif;?>
<?php if($batches):?><section class="assistant-card"><h2>Encargos automáticos recientes</h2><?php foreach($batches as $b):?><p><?=h(ucfirst($b['platform']))?> · <?=h(AUTO_STOCK_TOPICS[$b['topic']]??$b['topic'])?> · <?=h($b['order_status']??$b['status'])?> <?php if($b['order_id']):?><a href="assistant.php?order=<?=(int)$b['order_id']?>#order">Ver progreso y piezas</a><?php endif;?> <?php if($b['error']):?><?=h($b['error'])?><?php endif;?></p><?php endforeach;?></section><?php endif;?>
<?php require __DIR__.'/partials/editorial-gallery.php';?>
</main></body></html>
