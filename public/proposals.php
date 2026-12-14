<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
session_boot();$db=db();$ctx=auth_context($db);
if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];$catalogueView=($_GET['catalogue']??'')==='1';
if($catalogueView&&empty($ctx['user']['platform_admin'])){http_response_code(403);exit('Solo superadministración');}
$galleryCanEdit=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
$_SESSION['csrf']??=bin2hex(random_bytes(32));
header("Content-Security-Policy: default-src 'self'; media-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$s=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');$s->execute([$tenant]);$brandOptions=$s->fetchAll();
$brand=(int)($_GET['brand']??0);if($brand&&!in_array($brand,array_map('intval',array_column($brandOptions,'id')),true)){http_response_code(404);exit('Marca no encontrada');}
require_once __DIR__.'/../src/AutoProposals.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
$error='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 try{
  if(!$galleryCanEdit||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new InvalidArgumentException('Sesión o permisos inválidos');
  if(($_POST['action']??'')==='catalogue'){
   auto_catalogue_bootstrap($db,(int)$ctx['user']['id']);
   $_SESSION['proposal_gallery_notice']='Colección genérica solicitada. Los recursos validados aparecerán en la galería.';
   header('Location: '.(($_POST['return_view']??'')==='generic'?'proposals.php?origin=shared&language=all#gallery-title':'proposals.php?catalogue=1#catalogue-production'));exit;
  }
  if(($_POST['action']??'')==='refresh_catalogue'){
   $refresh=auto_catalogue_refresh($db,(int)$ctx['user']['id']);
   $_SESSION['proposal_gallery_notice']=$refresh['created']?'Nueva colección solicitada.':'La colección adicional de hoy ya está solicitada.';
   header('Location: '.(($_POST['return_view']??'')==='generic'?'proposals.php?origin=shared&language=all#gallery-title':'proposals.php?catalogue=1#catalogue-production'));exit;
  }
  if(($_POST['action']??'')==='retry_catalogue_validation'){
   if(empty($ctx['user']['platform_admin']))throw new InvalidArgumentException('Solo administración');
   $item=(int)($_POST['item']??0);
   $allowed=array_column(auto_catalogue_operator_rows($db,(int)$ctx['user']['id']),'item_id');
   if(!in_array($item,array_map('intval',$allowed),true))throw new InvalidArgumentException('Muestra no disponible');
   $db->prepare("UPDATE production_items SET qa=JSON_REMOVE(qa,'$.catalogue_admission') WHERE id=? AND JSON_UNQUOTE(JSON_EXTRACT(qa,'$.catalogue_admission.state'))='attention'")->execute([$item]);
   header('Location: proposals.php?catalogue=1#catalogue-production');exit;
  }
  if(($_POST['action']??'')==='retry_editorial'){
   auto_proposal_retry_editorial($db,$tenant,(int)($_POST['batch']??0),(int)$ctx['user']['id']);
   header('Location: proposals.php#recent-auto-batches');exit;
  }
  $batch=auto_proposal_enqueue($db,$tenant,(int)($_POST['brand']??0),(int)$ctx['user']['id'],(string)($_POST['platform']??'instagram'),(string)($_POST['topic']??''),(string)($_POST['mode']??'auto'));
  header('Location: proposals.php?batch='.$batch);exit;
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo encolar. Comprueba migraciones.';}
}
$batches=[];try{
 $q=$db->prepare("SELECT a.id,a.platform,a.topic,a.status,a.order_id,a.error,a.sequence,a.mode,b.name brand_name,o.status order_status FROM auto_proposal_batches a JOIN brands b ON b.id=a.brand_id AND b.tenant_id=a.tenant_id LEFT JOIN production_orders o ON o.id=a.order_id AND o.tenant_id=a.tenant_id AND o.brand_id=a.brand_id WHERE a.tenant_id=? AND a.shared=0 AND (?=0 OR a.brand_id=?) ORDER BY a.id DESC LIMIT 8");$q->execute([$tenant,$brand,$brand]);$batches=$q->fetchAll();
}catch(PDOException $e){}
$catalogue=[];if(!empty($ctx['user']['platform_admin'])){try{$catalogue=auto_catalogue_operator_rows($db,(int)$ctx['user']['id']);}catch(PDOException){}}
$galleryFull=true;
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Propuestas de contenido · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=11"><link rel="stylesheet" href="creative-workspace-v3.css?v=5"><link rel="stylesheet" href="assistant-landing.css?v=20261214-proposals"><script src="studio.js?v=27" defer></script><link rel="stylesheet" href="platform-badges.css?v=1"><link rel="stylesheet" href="proposal-mobile.css?v=8"><script src="proposal-mobile.js?v=15" defer></script></head><body class="creative-workspace proposals-page"><main><?=auth_banner($db)?>
<header class="cw-header"><div><p class="landing-kicker">PLANIFICACIÓN CREATIVA</p><h1><?=$catalogueView?'Producción del catálogo':'Propuestas de contenido'?></h1><p class="landing-subtitle"><?=$catalogueView?'Gestiona originales compartidos y revisa incidencias de producción.':'Explora, edita y prepara contenido para tus marcas.'?></p></div><div class="proposal-header-actions">
<?php if($catalogueView):?><a class="cw-primary" href="proposals.php?origin=shared&amp;language=all#gallery-title">Ver propuestas genéricas</a><a class="cw-secondary" href="proposals.php">Volver a propuestas</a><?php else:?>
<?php if($galleryCanEdit):?><a class="cw-primary" href="assistant.php?brand=<?=$brand?>#creative-composer">+ Crear contenido</a><?php endif;?>
<a class="cw-secondary" href="curation.php?view=shares<?= $brand?'&amp;brand='.$brand:''?>">Republicaciones del nicho</a>
<?php if($galleryCanEdit):?><a class="cw-secondary" href="creative-packs.php?brand=<?=$brand?>">Colecciones y microformaciones</a><?php endif;?>
<?php if(!empty($ctx['user']['platform_admin'])):?><a class="cw-secondary" href="proposals.php?catalogue=1">Administrar catálogo</a><?php endif;?>
<?php endif;?></div></header>
<?php if($error):?><p role="alert" class="assistant-error"><?=h($error)?></p><?php endif;?><?php if(isset($_SESSION['proposal_gallery_notice'])):?><p role="alert" class="assistant-error"><?=h($_SESSION['proposal_gallery_notice'])?></p><?php unset($_SESSION['proposal_gallery_notice']);endif;?>

<?php if($catalogueView):
 $catalogueReady=[];$cataloguePending=[];$catalogueAttention=[];
 foreach($catalogue as $r){
  $state=$r['status']??$r['batch_status'];
  if(!empty($r['shared_id'])&&!empty($r['result_resource_id']))$catalogueReady[]=$r;
  elseif(($r['admission_state']??'')==='attention'||in_array($state,['failed','blocked','authorization'],true))$catalogueAttention[]=$r;
  else $cataloguePending[]=$r;
 }
?><section id="catalogue-production" class="assistant-card catalogue-admin" aria-label="Administración del catálogo">
 <div class="catalogue-toolbar"><p>Recursos originales para adaptar a cualquier marca.</p><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><button name="action" value="<?=$catalogue?'refresh_catalogue':'catalogue'?>"><?=$catalogue?'Nueva colección':'Generar recursos'?></button></form></div>
 <?php if($catalogueReady):?><div class="landing-grid catalogue-ready-grid">
 <?php foreach($catalogueReady as $r):
  $rawKind=(string)($r['kind']??'');$isVideo=in_array($rawKind,['reel_video','story_video'],true);
  $kind=studio_proposal_kind(match($rawKind){'reel_video'=>'reel','story_video','story_image'=>'story','post'=>'post','carousel'=>'carousel',default=>''},(string)$r['platform'],$isVideo?'video/mp4':'image/png');
  $kindLabel=match($kind){'reel'=>'Vídeo','story'=>'Story','post'=>'Post','carousel'=>'Carrusel',default=>'Recurso'};
  $title=trim((string)($r['creative_title']??''))?:$kindLabel;
 ?><article class="landing-card catalogue-ready-card" data-format="<?=h($kind)?>"><div class="landing-body">
  <div class="catalogue-card-meta"><span aria-label="Redes compatibles con adaptación"><?=platform_badges(studio_proposal_networks($kind))?></span><small><?=h($kindLabel)?></small></div>
  <div class="landing-preview"><?php if($isVideo):?><video controls playsinline preload="none" data-catalogue-video poster="catalogue-review.php?id=<?=(int)$r['item_id']?>&amp;poster=1" src="catalogue-review.php?id=<?=(int)$r['item_id']?>"></video><?php else:?><img loading="lazy" src="catalogue-review.php?id=<?=(int)$r['item_id']?>" alt="<?=h($title)?>"><?php endif;?></div>
  <h3><?=h($title)?></h3><a href="catalogue-review.php?id=<?=(int)$r['item_id']?>" target="_blank" rel="noopener">Ver recurso</a>
 </div></article><?php endforeach;?></div>
 <?php elseif(!$cataloguePending):?><p class="catalogue-empty">Todavía no hay nuevos recursos disponibles. Genera una colección para ampliar el catálogo.</p><?php endif;?>
 <?php if($cataloguePending||$catalogueAttention):?><details class="catalogue-production-details"><summary>Producción<?php if($cataloguePending):?> · <?=count($cataloguePending)?> en preparación<?php endif;?><?php if($catalogueAttention):?> · <?=count($catalogueAttention)?> para mejorar<?php endif;?></summary>
  <?php if($cataloguePending):?><p>Los nuevos recursos aparecerán cuando estén preparados.</p><?php endif;?>
  <?php if($catalogueAttention):?><ul class="catalogue-issues"><?php foreach($catalogueAttention as $r):
   $reason=(string)($r['admission_reason']??$r['error']??$r['batch_error']??'');
   $static=str_contains($reason,'animación de imagen')||str_contains($reason,'no es neuronal')||str_contains($reason,'no es un clip neuronal');
   $message=$static?'Necesita una secuencia con movimiento real.':(str_contains($reason,'movimiento')||str_contains($reason,'resolución')?'Necesita mejorar el movimiento o la nitidez.':'No está listo para el catálogo.');
  ?><li><div><strong><?=h(trim((string)($r['creative_title']??''))?:AUTO_STOCK_TOPICS[$r['topic']]??'Recurso')?></strong><small><?=h($message)?></small></div><?php if(!empty($r['result_resource_id'])&&!empty($r['item_id'])):?><a href="catalogue-review.php?id=<?=(int)$r['item_id']?>" target="_blank" rel="noopener">Ver muestra</a><?php endif;?>
  <?php if($reason!==''):?><details><summary>Detalles</summary><p><?=h($reason)?></p></details><?php endif;?>
  <?php if(!$static&&($r['admission_state']??'')==='attention'&&!empty($r['item_id'])):?><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="item" value="<?=(int)$r['item_id']?>"><button name="action" value="retry_catalogue_validation" class="cw-secondary">Revisar de nuevo</button></form><?php endif;?></li><?php endforeach;?></ul><?php endif;?>
 </details><?php endif;?>
</section><?php endif;?>
<?php if(!$catalogueView): require __DIR__.'/partials/editorial-gallery.php';?>
<?php if($galleryCanEdit&&$brandOptions):?><details class="assistant-card" id="auto-proposal-create"><summary>Opciones de generación por tema y recursos</summary><p>El equipo prepara ideas reutilizables sin elegir una red de publicación; el resultado llega a revisión. Sin autorización de gasto no se activa GPU facturable. El lote automático está limitado a uno diario por canal; puedes preparar nuevos encargos personalizados desde el asistente.</p><form method="post" class="landing-brand-filter"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><label>Marca<select name="brand"><?php foreach($brandOptions as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$brand)?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><div class="proposal-neutral-note"><strong>Multicanal</strong><small>Elige las redes al personalizar cada pieza.</small></div><label>Tema<select name="topic"><?php foreach(AUTO_STOCK_TOPICS as $k=>$label):?><option value="<?=h($k)?>"><?=h($label)?></option><?php endforeach;?></select></label><label>Recursos<select name="mode"><option value="auto">Biblioteca / CC0 / generación</option><option value="neural">Original neuronal</option></select></label><button>Crear lote</button></form></details><?php endif;?>
<?php if($batches):?><section class="assistant-card" id="recent-auto-batches"><h2>Encargos automáticos recientes</h2><?php foreach($batches as $b):
$status=$b['order_status']??$b['status'];$statusLabel=match($status){'queued'=>'En cola','producing','planned'=>'En producción','review'=>'Para revisar','failed'=>'Requiere atención','approved'=>'Aprobado','completed'=>'Completado',default=>$status};
?><div class="assistant-card"><p><?=platform_badge($b['platform'])?> · <strong><?=h($b['brand_name'])?></strong> · <?=h((int)$b['sequence']>0?'Editorial de marca':(AUTO_STOCK_TOPICS[$b['topic']]??$b['topic']))?> · <?=h($statusLabel)?> <?php if($b['order_id']):?><a href="assistant.php?order=<?=(int)$b['order_id']?>#order">Ver progreso y piezas</a><?php endif;?></p><?php if($b['error']):?><p class="landing-pending"><?=h($b['error'])?></p><?php endif;?>
<?php if($galleryCanEdit&&$b['status']==='failed'&&!$b['order_id']&&$b['mode']!=='ideas'):?><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="batch" value="<?=(int)$b['id']?>"><button name="action" value="retry_editorial" class="cw-secondary">Reintentar planificación</button></form><?php endif;?></div><?php endforeach;?></section><?php endif;?>

<?php endif; ?>
</main></body></html>
