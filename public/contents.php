<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CustomerWorkspace.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
require_once __DIR__.'/../src/Assets.php';
session_boot();
$db=db();
$ctx=auth_context($db);
if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];
$canEdit=!empty($ctx['user']['platform_admin']) || (ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$brandsQuery=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');
$brandsQuery->execute([$tenant]);$brands=$brandsQuery->fetchAll();
$brand=customer_workspace_brand($brands,$_GET['brand']??0);
if(isset($_GET['brand'])&&!in_array($_GET['brand'],[0,'0',''],true)&&!$brand){http_response_code(404);exit('Marca no encontrada');}
$contentLink=static fn(string $url):string=>customer_workspace_link($url,$brand);
$search=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,120):'';
$type=is_string($_GET['type']??null)?$_GET['type']:'';
if(!in_array($type,['','image','video','audio','pending'],true))$type='';
$page=max(1,min(100000,(int)($_GET['page']??1)));$size=24;
// No generation, publication or provider calls: only existing tenant-owned records.
require_once __DIR__.'/../src/ContentLanguage.php';require_once __DIR__.'/../src/LanguageDetect.php';
$union="SELECT 'publication' origin,p.id item_id,p.id parent_id,p.brand_id,b.name brand_name,p.format,p.status,p.caption,p.updated_at,p.scheduled_at,p.published_at,a.id asset_id,a.mime,
 (SELECT COUNT(*) FROM publication_assets n WHERE n.publication_id=p.id AND n.tenant_id=p.tenant_id) asset_count,p.platform,p.content_language,(EXISTS(SELECT 1 FROM studio_documents sd WHERE sd.publication_id=p.id AND sd.tenant_id=p.tenant_id)) has_design,(SELECT JSON_LENGTH(sd.document,'$.pages') FROM studio_documents sd WHERE sd.publication_id=p.id AND sd.tenant_id=p.tenant_id) design_pages,(SELECT sd.revision FROM studio_documents sd WHERE sd.publication_id=p.id AND sd.tenant_id=p.tenant_id) design_revision
 FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id
 LEFT JOIN publication_assets a ON a.id=(SELECT pa.id FROM publication_assets pa WHERE pa.publication_id=p.id AND pa.tenant_id=p.tenant_id ORDER BY pa.position,pa.id LIMIT 1) AND a.tenant_id=p.tenant_id
 WHERE p.tenant_id=? AND ".workspace_public_brand_sql('b')." AND ".workspace_own_publication_sql('p');
$stateGroups=['draft'=>['draft'],'scheduled'=>['scheduled','publishing'],'published'=>['published'],'attention'=>['failed','error','uncertain']];
$state=is_string($_GET['state']??null)&&isset($stateGroups[$_GET['state']])?$_GET['state']:'';
$where=[];$params=[$tenant];
if($state!==''){$where[]='c.status IN ('.implode(',',array_fill(0,count($stateGroups[$state]),'?')).')';array_push($params,...$stateGroups[$state]);}
if($brand){$where[]='c.brand_id=?';$params[]=$brand;}
if($search!==''){$where[]='(LOCATE(?,c.caption)>0 OR LOCATE(?,c.brand_name)>0 OR LOCATE(?,c.format)>0)';array_push($params,$search,$search,$search);}
if($type==='pending')$where[]='c.asset_id IS NULL';
elseif($type!==''){$where[]='c.mime LIKE ?';$params[]=$type.'/%';}
$sql=' FROM ('.$union.') c'.($where?' WHERE '.implode(' AND ',$where):'');
$unavailable=false;$rows=[];$total=0;
try {
 $s=$db->prepare('SELECT COUNT(*)'.$sql);$s->execute($params);$total=(int)$s->fetchColumn();
 $page=min($page,max(1,(int)ceil($total/$size)));$offset=($page-1)*$size;
 $s=$db->prepare('SELECT c.*'.$sql.' ORDER BY c.updated_at DESC,c.origin,c.item_id DESC LIMIT ? OFFSET ?');
 foreach($params as $i=>$value)$s->bindValue($i+1,$value,is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR);
 $s->bindValue(count($params)+1,$size,PDO::PARAM_INT);$s->bindValue(count($params)+2,$offset,PDO::PARAM_INT);
 $s->execute();$rows=$s->fetchAll();
}catch(PDOException $e){error_log('Content gallery query unavailable');$unavailable=true;}
$galleryAssets=asset_list_many($db,$tenant,array_column($rows,'item_id'));
$statuses=['pending'=>'En cola','waiting'=>'Generando','blocked'=>'Bloqueado','authorization'=>'Requiere autorización','failed'=>'Sin completar','review'=>'Para revisar','approved'=>'Aprobado','published'=>'Publicado','draft'=>'Borrador','scheduled'=>'Programado','cancelled'=>'Cancelado','uncertain'=>'Por confirmar','error'=>'Error','publishing'=>'Publicando'];
$formats=['feed'=>'Post','carousel'=>'Carrusel','story'=>'Story','reel'=>'Reel','story_video'=>'Story en vídeo','story_image'=>'Story','reel_video'=>'Reel','meme'=>'Meme','image'=>'Imagen','video'=>'Vídeo','audio'=>'Audio'];
function gallery_page(int $page,int $brand,string $search,string $type,string $state=''): string{return 'contents.php?'.http_build_query(['page'=>$page,'brand'=>$brand,'q'=>$search,'type'=>$type,'state'=>$state]);}
$madrid=new DateTimeZone('Europe/Madrid');$when=static fn(?string $v):string=>$v?(new DateTimeImmutable($v,new DateTimeZone('UTC')))->setTimezone($madrid)->format('d/m/Y H:i'):'';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mis contenidos · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="navigation-v2.css"><link rel="stylesheet" href="contents.css?v=20261222content"><link rel="stylesheet" href="creation-flow.css?v=1"><script src="studio.js?v=20261222content" defer></script><script src="content-carousel.js?v=1" defer></script><link rel="stylesheet" href="platform-badges.css?v=1"></head><body>
<main class="content-library" id="workspace-main" data-workspace-brand="<?=$brand?>"><?=auth_banner($db)?>
<header class="content-heading"><div><h1>Mis contenidos</h1><?php if($canEdit):?><p><a href="drafts.php">Gestionar borradores y papelera</a></p><?php endif;?><p>Tus propuestas guardadas, borradores y publicaciones en un mismo lugar.</p></div><?php if($canEdit):?><a class="button" href="<?=h($contentLink('assistant.php'))?>">+ Crear contenido</a><?php endif;?></header>
<?php $productionView=$canEdit&&($_GET['view']??'')==='production';$contentView=$productionView?'production':'publications';require __DIR__.'/partials/content-tabs.php';?>
<?php if($productionView){require __DIR__.'/partials/content-production.php';echo '</main></body></html>';exit;}?>
<nav class="content-links" aria-label="Acciones de publicación"><a href="<?=h($contentLink('calendar.php'))?>">Calendario</a><a href="publications.php">Historial y gestión de envíos</a></nav>
<form method="get" class="content-filters" role="search"><label>Marca<select name="brand"><option value="0">Todas las marcas</option><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label>
<label>Buscar<input type="search" name="q" value="<?=h($search)?>" placeholder="Texto, formato o marca"></label>
<label>Estado<select name="state"><?php foreach([''=>'Todos','draft'=>'Borradores','scheduled'=>'Programadas','published'=>'Publicadas','attention'=>'Requieren atención'] as $k=>$label):?><option value="<?=h($k)?>" <?=$state===$k?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label><label>Archivo<select name="type"><?php foreach([''=>'Todos','image'=>'Imágenes','video'=>'Vídeos','audio'=>'Audio','pending'=>'Sin archivo disponible'] as $k=>$label):?><option value="<?=h($k)?>" <?=$type===$k?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label><button>Filtrar</button><a href="<?=h($contentLink('contents.php'))?>">Limpiar filtros</a></form>
<?php if($unavailable):?><p role="alert">No se pudo consultar la colección. Comprueba que las migraciones estén aplicadas.</p>
<?php else:?><p class="content-count" role="status"><?=$total?> registros · más recientes primero</p>
<?php if(!$rows):?><section class="content-empty"><h2>No hay contenidos en esta selección</h2><p><?=($search!==''||$type!==''||$state!=='')?'Prueba otros filtros.':'Prepara una publicación desde Guardados o crea contenido nuevo para verlo aquí.'?></p><div class="content-empty-actions"><?php if($search!==''||$type!==''||$state!==''):?><a href="<?=h($contentLink('contents.php'))?>">Limpiar filtros</a><?php else:?><a class="button" href="<?=h($contentLink('proposals.php'))?>">Explorar propuestas</a><?php if($canEdit):?><a href="<?=h($contentLink('assistant.php'))?>">Crear contenido</a><?php endif;?><?php endif;?></div></section><?php endif;?>
<section class="content-grid" aria-label="Colección de contenidos"><?php foreach($rows as $r):
$direct=$r['origin']==='order';$asset=(int)$r['asset_id'];$mime=(string)$r['mime'];
$url=$direct?'resources.php?file='.$asset:'assets.php?id='.$asset;
$detail='journey.php?id='.(int)$r['parent_id'];
$formatKey=$r['format'];if($formatKey==='feed'){$formatKey=(int)$r['asset_count']>1?'carousel':(str_starts_with($mime,'video/')?(in_array($r['platform'],['instagram','facebook','tiktok'],true)?'reel':'video'):(str_starts_with($mime,'audio/')?'audio':'feed'));}
$format=in_array($formatKey,['reel','reel_video'],true)?studio_video_label((string)$r['platform']):($formats[$formatKey]??$formatKey);$status=$statuses[$r['status']]??$r['status'];
$mediaSlides=[];foreach($galleryAssets[(int)$r['item_id']]??[] as $i=>$a)$mediaSlides[]=['url'=>'assets.php?id='.(int)$a['id'],'mime'=>$a['mime'],'alt'=>$format.' · '.$r['brand_name'].' · '.($i+1)];
if(!$mediaSlides&&!empty($r['has_design'])){$n=max(1,min(20,(int)$r['design_pages']));for($i=0;$i<$n;$i++)$mediaSlides[]=['url'=>'design-preview.php?id='.(int)$r['item_id'].'&page='.$i.'&v='.(int)$r['design_revision'],'mime'=>'image/png','alt'=>'Diseño en borrador · '.$r['brand_name'].' · '.($i+1)];}
$mediaEmpty='Aún sin imagen ni vídeo';
?><article class="content-card">
<div class="content-preview"><?php require __DIR__.'/partials/content-media.php';?></div>
<div class="content-body"><div class="content-meta"><?php if(!empty($r['platform'])):?><?=platform_badge($r['platform'])?><?php endif;?><span><?=h($format)?></span><span class="content-status" data-state="<?=h((string)$r['status'])?>"><?=h($status)?></span></div>
<h2><?=h($r['brand_name'])?></h2><small>Idioma: <?=h(STUDIO_CONTENT_LANGUAGES[$r['content_language']??studio_detect_language((string)$r['caption'])??'']??'Sin identificar')?></small><?php if($canEdit&&brand_access_allows((int)$r['brand_id'],'editor')&&!empty($r['has_design'])):?><a class="cw-secondary" href="content-variant.php?source=publication&amp;id=<?=(int)$r['item_id']?>">Cambiar idioma</a><?php endif;?><p><?=h(mb_strimwidth((string)$r['caption'],0,180,'…'))?></p>
<?php if(in_array($r['status'],['scheduled','publishing'],true)&&!empty($r['scheduled_at'])):?><p class="content-when" data-scheduled>Programada para el <time datetime="<?=h((string)$r['scheduled_at'])?>Z"><?=h($when($r['scheduled_at']))?></time> (hora peninsular)</p><?php elseif($r['status']==='published'&&!empty($r['published_at'])):?><p class="content-when">Publicada el <time datetime="<?=h((string)$r['published_at'])?>Z"><?=h($when($r['published_at']))?></time></p><?php endif;?><small>Última edición: <time datetime="<?=h((string)$r['updated_at'])?>Z"><?=h($when($r['updated_at']))?></time></small>
<div class="content-actions"><?php if(!$direct||$canEdit):?><a href="<?=h($detail)?>">Abrir <?=$direct?'encargo':'publicación'?></a><?php endif;?><?php if(in_array($r['status'],['scheduled','draft'],true)&&!empty($r['scheduled_at'])):?><a href="calendar.php?view=day&amp;date=<?=h((new DateTimeImmutable((string)$r['scheduled_at'],new DateTimeZone('UTC')))->setTimezone($madrid)->format('Y-m-d'))?>">Ver en calendario</a><?php endif;?><?php if($asset):?><a href="<?=h($url.'&download=1')?>">Descargar<?=$r['asset_count']>1?' portada':''?></a><?php endif;?></div></div></article><?php endforeach;?></section>
<?php $pages=(int)ceil($total/$size);if($pages>1):?><nav class="content-pagination" aria-label="Paginación"><?php if($page>1):?><a href="<?=h(gallery_page($page-1,$brand,$search,$type,$state))?>">Anterior</a><?php endif;?><span>Página <?=$page?> de <?=$pages?></span><?php if($page<$pages):?><a href="<?=h(gallery_page($page+1,$brand,$search,$type,$state))?>">Siguiente</a><?php endif;?></nav><?php endif;?>
<?php endif;?></main></body></html>
