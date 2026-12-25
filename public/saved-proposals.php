<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SavedProposals.php';
require_once __DIR__.'/../src/CustomerWorkspace.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];$canEdit=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
header("Content-Security-Policy: default-src 'self'; media-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().brand_access_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();
$brand=customer_workspace_brand($brands,$_GET['brand']??0);
if(isset($_GET['brand'])&&!in_array($_GET['brand'],[0,'0',''],true)&&!$brand){http_response_code(404);exit('Marca no encontrada');}
$contentLink=static fn(string $url):string=>customer_workspace_link($url,$brand);
$contentView='saved';$error='';$rows=[];
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!$canEdit||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);throw new InvalidArgumentException('Sesión o permisos insuficientes.');}
  $q=$db->prepare('SELECT s.* FROM saved_proposals s JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE s.id=? AND s.tenant_id=? AND '.workspace_public_brand_sql('b'));$q->execute([(int)($_POST['saved']??0),$tenant]);$s=$q->fetch();
  if(!$s){http_response_code(404);throw new InvalidArgumentException('Guardado no disponible.');}
  if(!brand_access_allows((int)$s['brand_id'],'editor')){http_response_code(403);throw new InvalidArgumentException('No tienes permiso para modificar esta marca.');}
  saved_proposal_set($db,$tenant,(int)$s['brand_id'],$actor,$s['source'],$s['source_id'],$s['network'],false);header('Location: saved-proposals.php?brand='.$brand);exit;
 }
 $rows=saved_proposal_rows($db,$tenant,$brand);
}catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudieron cargar los guardados. Vuelve a intentarlo.';}
$search=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,120):'';
if($search!=='')$rows=array_values(array_filter($rows,static fn($s)=>mb_stripos($s['title'].' '.$s['caption'].' '.$s['brand_name'],$search)!==false));
$total=count($rows);$size=24;$pages=max(1,(int)ceil($total/$size));$page=max(1,min($pages,(int)($_GET['page']??1)));$rows=array_slice($rows,($page-1)*$size,$size);
$kindLabels=['post'=>'Post','story'=>'Story','reel'=>'Reel','carousel'=>'Carrusel'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Guardados · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=11"><link rel="stylesheet" href="navigation-v2.css"><link rel="stylesheet" href="contents.css?v=20261222content"><link rel="stylesheet" href="creation-flow.css?v=1"><link rel="stylesheet" href="platform-badges.css?v=1"><script src="studio.js?v=20261222content" defer></script><script src="content-carousel.js?v=1" defer></script></head><body>
<main class="content-library" data-workspace-brand="<?=$brand?>"><?=auth_banner($db)?>
<header class="content-heading"><div><h1>Mis contenidos</h1><p>Ideas que has guardado para tu marca. Confirma cuáles quieres convertir en contenido editable. Guardar una idea no crea ni publica contenido.</p></div><a class="button" href="<?=h($contentLink('proposals.php'))?>">Explorar propuestas</a></header>
<?php require __DIR__.'/partials/content-tabs.php';?>
<form method="get" class="content-filters" role="search"><label>Marca<select name="brand"><option value="0">Todas las marcas</option><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><label>Buscar<input type="search" name="q" value="<?=h($search)?>" placeholder="Título, texto o marca"></label><button>Filtrar</button><a href="<?=h($contentLink('saved-proposals.php'))?>">Limpiar filtros</a></form>
<?php if($error):?><p role="alert"><?=h($error)?></p><?php else:?><p class="content-count" role="status"><?=$total?> propuestas guardadas</p><?php endif;?>
<?php if(!$rows&&!$error):?><section class="content-empty"><h2><?=$search!==''?'No hay propuestas que coincidan':'Todavía no tienes propuestas guardadas'?></h2><p><?=$search!==''?'Prueba otra búsqueda.':'Pulsa el corazón de una propuesta para añadirla aquí sin crear un borrador ni publicar nada.'?></p><div class="content-empty-actions"><a class="button" href="<?=h($search!==''?$contentLink('saved-proposals.php'):$contentLink('proposals.php'))?>"><?=$search!==''?'Limpiar filtros':'Explorar propuestas'?></a></div></section><?php endif;?>
<section class="content-grid" aria-label="Propuestas guardadas"><?php foreach($rows as $s):
 $files=saved_proposal_files($db,$tenant,(int)$s['id']);$snap=json_decode($s['snapshot'],true)?:[];
 $editUrl=$snap['edit']??'';if($editUrl){$parts=explode('#',$editUrl,2);$editUrl=$parts[0].(str_contains($parts[0],'?')?'&':'?').http_build_query(['brand'=>$s['brand_id'],'network'=>$s['network']]).(isset($parts[1])?'#'.$parts[1]:'');}
 $cardEdit=$canEdit&&brand_access_allows((int)$s['brand_id'],'editor');$format=$s['kind']==='reel'?studio_video_label((string)$s['network']):($kindLabels[$s['kind']]??$s['kind']);$mediaSlides=[];
 foreach($files as $i=>$file)$mediaSlides[]=['url'=>'proposal-favorite.php?file='.(int)$file['id'],'mime'=>$file['mime'],'alt'=>$s['title'].' · '.($i+1)];
 if(!$files&&!empty($snap['preview']))$mediaSlides[]=['url'=>$snap['preview'],'mime'=>'image/jpeg','alt'=>$s['title']];
 $mediaEmpty='Idea sin archivo final';
?><article class="content-card" data-saved-proposal="<?=(int)$s['id']?>">
<div class="content-preview"><?php require __DIR__.'/partials/content-media.php';?></div>
<div class="content-body"><div class="content-meta"><?=platform_badge($s['network'])?><span><?=h($format)?></span><span class="content-status">Guardada</span></div><h2><?=h($s['title'])?></h2><small><?=h($s['brand_name'])?> · <?=count($files)?> archivos</small>
<?php if($s['caption']!==''):?><details><summary>Ver texto</summary><p><?=nl2br(h($s['caption']))?></p></details><?php endif;?>
<?php if($files):?><div class="content-saved-files"><?php foreach($files as $i=>$file):?><a href="proposal-favorite.php?file=<?=(int)$file['id']?>&amp;download=1">Descargar <?=$i+1?></a><?php endforeach;?></div><?php else:?><p>Sin archivo final. Personaliza la idea para producir el contenido.</p><?php endif;?>
<div class="content-actions"><?php if($cardEdit&&$files):?><form method="post" action="catalogue-prepare.php"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="source" value="saved"><input type="hidden" name="id" value="<?=(int)$s['id']?>"><input type="hidden" name="brand" value="<?=(int)$s['brand_id']?>"><label>Destino<select name="network"><?php foreach(studio_proposal_networks($s['kind']) as $n):?><option value="<?=h($n)?>" <?=$s['network']===$n?'selected':''?>><?=h(studio_network($n)['name'])?></option><?php endforeach;?></select></label><button name="op" value="edit">Confirmar y editar contenido</button><button class="secondary" name="op" value="publish">Crear borrador para revisión</button><button name="op" value="schedule">Programar</button></form><?php endif;?>
<?php if($cardEdit&&$editUrl):?><a href="<?=h($editUrl)?>"><?=$s['source']==='design'?'Abrir diseño original':'Personalizar idea'?></a><?php endif;?>
<?php if($cardEdit):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="saved" value="<?=(int)$s['id']?>"><button type="submit" class="content-remove" title="Elimina únicamente esta copia; tus borradores y publicaciones se conservan">♥ Quitar de guardados</button></form><?php endif;?></div></div></article><?php endforeach;?></section>
<?php if($pages>1):?><nav class="content-pagination" aria-label="Paginación"><?php if($page>1):?><a href="<?=h('saved-proposals.php?'.http_build_query(['page'=>$page-1,'brand'=>$brand,'q'=>$search]))?>">Anterior</a><?php endif;?><span>Página <?=$page?> de <?=$pages?></span><?php if($page<$pages):?><a href="<?=h('saved-proposals.php?'.http_build_query(['page'=>$page+1,'brand'=>$brand,'q'=>$search]))?>">Siguiente</a><?php endif;?></nav><?php endif;?>
</main></body></html>
