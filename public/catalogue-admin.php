<?php
declare(strict_types=1);
/* Global catalogue production (superadministration). Moved out of proposals.php:
 * it enqueues library or neural batches in the internal catalogue workspace, never in a
 * client brand, and admits new neural results only after QA and human approval. */
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminNavigation.php';
require_once __DIR__.'/../src/AutoProposals.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
session_boot();$db=db();$ctx=auth_require_platform_admin($db);$uid=(int)$ctx['user']['id'];
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; media-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$notice='';$action='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Sesión no válida');
  $action=(string)($_POST['action']??'');
  if($action==='catalogue'){auto_catalogue_bootstrap($db,$uid);$_SESSION['catalogue_notice']='Colección inicial solicitada.';}
  elseif($action==='refresh_catalogue'){$r=auto_catalogue_refresh($db,$uid);$_SESSION['catalogue_notice']=$r['created']?'Nueva colección solicitada.':'La colección adicional de hoy ya está solicitada.';}
  elseif($action==='generate_format'){$r=auto_catalogue_generate($db,$uid,(string)($_POST['kind']??''),(string)($_POST['theme']??'mixed'),(string)($_POST['content_language']??'es'),is_string($_POST['search_brief']??null)?trim($_POST['search_brief']):'', 'all', (string)($_POST['creative_source']??'neural'));$_SESSION['catalogue_notice']=$r['message'];}
  elseif($action==='approve_sample'){
   if(($_POST['rights_confirmed']??'')!=='1')throw new InvalidArgumentException('Confirma la revisión visual, derechos y ausencia de datos privados.');
   auto_proposal_share($db,(int)($_POST['item']??0),$uid,studio_config(),(string)($_POST['sha']??''),($_POST['approve_originals']??'')==='1');
   $_SESSION['catalogue_notice']='Propuesta aprobada. Solo los originales expresamente autorizados podrán incorporarse a la biblioteca.';
  }
  elseif($action==='reject_sample'){auto_catalogue_reject($db,$uid,(int)($_POST['item']??0),(string)($_POST['sha']??''));$_SESSION['catalogue_notice']='Muestra rechazada; no se compartirá.';}
  elseif($action==='retry_catalogue_validation'){$_SESSION['catalogue_notice']=auto_catalogue_retry_admission($db,$uid,(int)($_POST['item']??0))?'Se revisará de nuevo en el próximo ciclo.':'La muestra ya no necesita revisión.';}
  else throw new InvalidArgumentException('Acción no válida');
 }catch(InvalidArgumentException $e){$_SESSION['catalogue_notice']=$e->getMessage();}
 catch(Throwable $e){error_log('catalogue-admin: '.$e->getMessage());$_SESSION['catalogue_notice']='No se pudo completar la acción.';}
 if($action==='generate_format'&&($_POST['return']??'')==='proposals'){
  $_SESSION['proposal_gallery_notice']=$_SESSION['catalogue_notice'];unset($_SESSION['catalogue_notice']);
  header('Location: proposals.php?origin=shared&language=all#gallery-title');exit;
 }
 header('Location: catalogue-admin.php');exit;
}
if(isset($_SESSION['catalogue_notice'])){$notice=(string)$_SESSION['catalogue_notice'];unset($_SESSION['catalogue_notice']);}
$rows=[];try{$rows=auto_catalogue_operator_rows($db,$uid);}catch(PDOException $e){error_log('catalogue-admin rows: '.$e->getMessage());}
$ready=[];$pending=[];$attention=[];$editorial=[];$review=[];$rejected=[];
foreach($rows as $r){
 $state=$r['status']??$r['batch_status'];
 if(($r['mode']??'')==='auto'&&$state==='completed')$editorial[]=$r;
 elseif(($r['admission_state']??'')==='awaiting_human')$review[]=$r;
 elseif(($r['admission_state']??'')==='rejected')$rejected[]=$r;
 elseif(!empty($r['shared_id'])&&!empty($r['result_resource_id']))$ready[]=$r;
 elseif(($r['admission_state']??'')==='attention'||in_array($state,['failed','blocked','authorization'],true))$attention[]=$r;
 else $pending[]=$r;
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Catálogo global · Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="identity.css?v=11"><link rel="stylesheet" href="creative-workspace-v3.css?v=5"><link rel="stylesheet" href="assistant-landing.css?v=20261217"><link rel="stylesheet" href="platform-badges.css?v=1"><link rel="stylesheet" href="platform-nav.css?v=2"><link rel="stylesheet" href="catalogue-admin.css?v=1"><script src="studio.js?v=27" defer></script></head>
<body class="creative-workspace"><main><?=auth_banner($db)?><?=platform_navigation($db,'catalogue-admin.php')?>
<header class="cw-header catalogue-admin-head"><div><h1>Producción creativa</h1><p class="landing-subtitle">Catálogo global de Studio · Los agentes preparan y validan nuevas muestras. Tú decides cuáles se incorporan al catálogo y cuáles de sus originales se pueden reutilizar.</p><a href="resources.php?view=shared">Ver biblioteca compartida</a></div>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button class="cw-primary" name="action" value="<?=$rows?'refresh_catalogue':'catalogue'?>"><?=$rows?'Nueva colección':'Generar colección inicial'?></button></form></header>
<form method="post" class="proposal-generation-actions"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="generate_format"><label>Ampliar catálogo<select name="kind"><option value="post">Imágenes y posts</option><option value="story">Historias de imagen</option><option value="reel">Reels</option><option value="carousel">Carruseles (biblioteca)</option></select></label><label>Recursos creativos<select name="creative_source"><option value="library">Reutilizar biblioteca aprobada</option><option value="neural">Generar recursos nuevos con IA</option></select></label><label><span class="visually-hidden">Temática</span><select name="theme"><option value="culture">Cultura y curiosidades</option><option value="mixed">Temas variados</option></select></label><label>Tema concreto (opcional)<input name="search_brief" maxlength="240" placeholder="Ej. aprendizaje, diseño, cultura"></label><label>Idioma del contenido<select name="content_language"><?php foreach(STUDIO_CONTENT_LANGUAGES as $locale=>$label):?><option value="<?=h($locale)?>"><?=h($label)?></option><?php endforeach;?></select></label><button class="cw-primary">Generar propuestas</button></form>
<?php if($notice!==''):?><p role="status" class="catalogue-notice"><?=h($notice)?></p><?php endif;?>
<nav class="catalogue-admin-counts" aria-label="Estado"><a href="#human-review"><strong><?=count($review)?></strong> pendientes de tu aprobación</a><a href="#ready"><strong><?=count($ready)?></strong> disponibles</a><a href="#pending"><strong><?=count($pending)?></strong> en preparación</a><a href="#attention"><strong><?=count($attention)?></strong> para mejorar</a></nav>
<?php if($editorial):?><section><h2>Encargos editoriales procesados</h2><ul class="catalogue-issues"><?php foreach($editorial as $r):?><li><div><strong><?=h(($r['search_brief']??'')?:($r['requested_kind']??'Encargo editorial'))?></strong><small><?=h((string)$r['batch_error'])?></small></div><a href="proposals.php?origin=shared&amp;language=all">Ver propuestas globales</a></li><?php endforeach;?></ul></section><?php endif;?>
<section id="human-review" aria-labelledby="human-title"><h2 id="human-title">Pendientes de tu aprobación</h2>
<p>El control técnico no sustituye tu revisión de calidad, privacidad ni derechos comerciales. Las muestras pendientes no se ofrecen a los clientes.</p>
<?php if(!$review):?><p class="catalogue-empty">No hay muestras pendientes.</p><?php else:?><div class="catalogue-admin-grid"><?php foreach($review as $r):$id=(int)$r['item_id'];$video=in_array($r['kind'],['reel_video','story_video'],true);?><article class="catalogue-admin-card"><div class="catalogue-admin-media"><?php if($video):?><video controls preload="none" playsinline src="catalogue-review.php?id=<?=$id?>"></video><?php else:?><img loading="lazy" src="catalogue-review.php?id=<?=$id?>" alt="Muestra para revisión"><?php endif;?></div><h3><?=h($r['creative_title']?:'Muestra original')?></h3>
<p><a href="catalogue-review.php?id=<?=$id?>&amp;original=image" target="_blank" rel="noopener">Ver imagen original</a><?php if($video):?> · <a href="catalogue-review.php?id=<?=$id?>&amp;original=video" target="_blank" rel="noopener">Ver vídeo original</a><?php endif;?></p>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="item" value="<?=$id?>"><input type="hidden" name="sha" value="<?=h($r['result_sha256'])?>"><label><input type="checkbox" name="rights_confirmed" value="1" required> He revisado la calidad, los derechos y que no contiene material privado.</label><label><input type="checkbox" name="approve_originals" value="1"> También autorizo los originales revisados para la biblioteca global.</label><button name="action" value="approve_sample" class="cw-primary">Aprobar propuesta</button></form>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="item" value="<?=$id?>"><input type="hidden" name="sha" value="<?=h($r['result_sha256'])?>"><button name="action" value="reject_sample" class="cw-secondary">Rechazar</button></form></article><?php endforeach;?></div><?php endif;?></section>
<?php if($rejected):?><p>Rechazadas: <?=count($rejected)?> (no compartidas).</p><?php endif;?>
<section id="ready" aria-labelledby="ready-title"><h2 id="ready-title">Disponibles en la biblioteca compartida</h2>
<?php if($ready):?><div class="catalogue-admin-grid">
<?php foreach($ready as $r):
 $rawKind=(string)($r['kind']??'');$isVideo=in_array($rawKind,['reel_video','story_video'],true);
 $kind=studio_proposal_kind(match($rawKind){'reel_video'=>'reel','story_video','story_image'=>'story','post'=>'post','carousel'=>'carousel',default=>''},(string)$r['platform'],$isVideo?'video/mp4':'image/png');
 $kindLabel=match($kind){'reel'=>'Vídeo','story'=>'Story','post'=>'Post','carousel'=>'Carrusel',default=>'Recurso'};
 $title=trim((string)($r['creative_title']??''))?:$kindLabel;$id=(int)$r['item_id'];
?><article class="catalogue-admin-card" data-format="<?=h($kind)?>"><div class="catalogue-admin-media"><?php if($isVideo):?><video controls playsinline preload="none" poster="catalogue-review.php?id=<?=$id?>&amp;poster=1" src="catalogue-review.php?id=<?=$id?>"></video><?php else:?><img loading="lazy" src="catalogue-review.php?id=<?=$id?>" alt="<?=h($title)?>"><?php endif;?></div>
 <div class="catalogue-admin-meta"><span><?=platform_badges(studio_proposal_networks($kind))?></span><small><?=h($kindLabel)?></small></div><h3><?=h($title)?></h3></article>
<?php endforeach;?></div>
<?php else:?><p class="catalogue-empty">Aún no hay recursos validados.</p><?php endif;?></section>
<?php if($pending):?><section id="pending"><h2>En preparación</h2><ul class="catalogue-issues"><?php foreach($pending as $r):?><li><div><strong><?=h(trim((string)($r['creative_title']??''))?:($r['search_brief']??AUTO_STOCK_TOPICS[$r['topic']]??'Recurso'))?></strong><small><?=h(match((string)($r['status']??$r['batch_status'])){'queued'=>'En cola','running'=>'Generando','waiting','pending'=>'Esperando dependencias','review','done'=>'Pendiente de admisión',default=>(string)($r['status']??$r['batch_status'])})?></small></div></li><?php endforeach;?></ul></section><?php endif;?>
<?php if($attention):?><section id="attention"><h2>Para mejorar</h2><ul class="catalogue-issues"><?php foreach($attention as $r):
 $reason=(string)($r['admission_reason']??$r['error']??$r['batch_error']??'');
 $static=str_contains($reason,'animación de imagen')||str_contains($reason,'no es neuronal')||str_contains($reason,'no es un clip neuronal');
 $message=$static?'Necesita una secuencia con movimiento real.':(str_contains($reason,'movimiento')||str_contains($reason,'resolución')?'Necesita mejorar el movimiento o la nitidez.':'No está listo para el catálogo.');
?><li><div><strong><?=h(trim((string)($r['creative_title']??''))?:($r['search_brief']??AUTO_STOCK_TOPICS[$r['topic']]??'Recurso'))?></strong><small><?=h($message)?></small><?php if($reason!==''):?><details><summary>Motivo</summary><p><?=h($reason)?></p></details><?php endif;?></div>
 <?php if(!empty($r['result_resource_id'])&&!empty($r['item_id'])):?><a href="catalogue-review.php?id=<?=(int)$r['item_id']?>" target="_blank" rel="noopener">Ver muestra</a><?php endif;?>
 <?php if(!$static&&($r['admission_state']??'')==='attention'&&!empty($r['item_id'])):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="item" value="<?=(int)$r['item_id']?>"><button name="action" value="retry_catalogue_validation" class="cw-secondary">Revisar de nuevo</button></form><?php endif;?></li><?php endforeach;?></ul></section><?php endif;?>
</main></body></html>
