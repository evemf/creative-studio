<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
session_boot();
$db=db();
$ctx=auth_context($db);
if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];
$canEdit=!empty($ctx['user']['platform_admin']) || (ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$brandsQuery=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');
$brandsQuery->execute([$tenant]);$brands=$brandsQuery->fetchAll();
$brand=max(0,(int)($_GET['brand']??0));
if($brand && !in_array($brand,array_map('intval',array_column($brands,'id')),true)){http_response_code(404);exit('Marca no encontrada');}
$search=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,120):'';
$type=is_string($_GET['type']??null)?$_GET['type']:'';
if(!in_array($type,['','image','video','audio','pending'],true))$type='';
$page=max(1,min(100000,(int)($_GET['page']??1)));$size=24;
// No generation, publication or provider calls: only existing tenant-owned records.
$union="SELECT 'order' origin,i.id item_id,i.order_id parent_id,i.brand_id,b.name brand_name,i.kind format,i.status,o.request caption,i.updated_at,r.id asset_id,r.mime,0 asset_count,JSON_UNQUOTE(JSON_EXTRACT(i.spec,'$.platform')) platform
 FROM production_items i JOIN production_orders o ON o.id=i.order_id AND o.tenant_id=i.tenant_id AND o.brand_id=i.brand_id
 JOIN brands b ON b.id=i.brand_id AND b.tenant_id=i.tenant_id
 LEFT JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id
 WHERE i.tenant_id=? AND ".workspace_public_brand_sql('b')." AND ".workspace_private_order_sql('o')."
 UNION ALL
 SELECT 'publication',p.id,p.id,p.brand_id,b.name,p.format,p.status,p.caption,p.updated_at,a.id,a.mime,
 (SELECT COUNT(*) FROM publication_assets n WHERE n.publication_id=p.id AND n.tenant_id=p.tenant_id),p.platform
 FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id
 LEFT JOIN publication_assets a ON a.id=(SELECT pa.id FROM publication_assets pa WHERE pa.publication_id=p.id AND pa.tenant_id=p.tenant_id ORDER BY pa.position,pa.id LIMIT 1) AND a.tenant_id=p.tenant_id
 WHERE p.tenant_id=? AND ".workspace_public_brand_sql('b')." AND p.status NOT IN ('trashed','purged')";
$where=[];$params=[$tenant,$tenant];
if($brand){$where[]='c.brand_id=?';$params[]=$brand;}
if($search!==''){$where[]='(LOCATE(?,c.caption)>0 OR LOCATE(?,c.brand_name)>0 OR LOCATE(?,c.format)>0)';array_push($params,$search,$search,$search);}
if($type==='pending')$where[]='c.asset_id IS NULL';
elseif($type!==''){$where[]='c.mime LIKE ?';$params[]=$type.'/%';}
$sql=' FROM ('.$union.') c'.($where?' WHERE '.implode(' AND ',$where):'');
$unavailable=false;$rows=[];$total=0;
try {
 $s=$db->prepare('SELECT COUNT(*)'.$sql);$s->execute($params);$total=(int)$s->fetchColumn();
 $page=min($page,max(1,(int)ceil($total/$size)));$offset=($page-1)*$size;
 $s=$db->prepare('SELECT c.*'.$sql.' ORDER BY c.updated_at DESC,c.origin,c.item_id DESC LIMIT '.$size.' OFFSET '.$offset);
 $s->execute($params);$rows=$s->fetchAll();
}catch(PDOException $e){error_log('Content gallery query unavailable');$unavailable=true;}
$statuses=['pending'=>'En cola','waiting'=>'Generando','blocked'=>'Bloqueado','authorization'=>'Requiere autorización','failed'=>'Sin completar','review'=>'Para revisar','approved'=>'Aprobado','published'=>'Publicado','draft'=>'Borrador','scheduled'=>'Programado','cancelled'=>'Cancelado','uncertain'=>'Por confirmar','error'=>'Error','publishing'=>'Publicando'];
$formats=['feed'=>'Post','carousel'=>'Carrusel','story'=>'Story','reel'=>'Reel','story_video'=>'Story en vídeo','story_image'=>'Story','reel_video'=>'Reel','meme'=>'Meme','image'=>'Imagen','video'=>'Vídeo','audio'=>'Audio'];
function gallery_page(int $page,int $brand,string $search,string $type): string{return 'contents.php?'.http_build_query(['page'=>$page,'brand'=>$brand,'q'=>$search,'type'=>$type]);}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mis contenidos · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="navigation-v2.css"><link rel="stylesheet" href="contents.css?v=1"><script src="studio.js?v=26" defer></script><link rel="stylesheet" href="platform-badges.css?v=1"></head><body>
<main class="content-library" id="workspace-main"><?=auth_banner($db)?>
<header class="content-heading"><div><p class="content-eyebrow">Tu estudio creativo</p><h1>Mis contenidos</h1><?php if($canEdit):?><p><a href="drafts.php">Gestionar borradores y papelera</a></p><?php endif;?><p>Encuentra tus encargos y publicaciones, revisa los archivos y continúa donde lo dejaste.</p></div><?php if($canEdit):?><a class="button" href="assistant.php">+ Crear contenido</a><?php endif;?></header>
<nav class="content-links" aria-label="Otras colecciones"><a href="index.php">Propuestas y proyectos</a><a href="resources.php">Biblioteca de recursos</a><a href="publications.php">Publicaciones</a></nav>
<form method="get" class="content-filters" role="search"><label>Marca<select name="brand"><option value="0">Todas las marcas</option><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label>
<label>Buscar<input type="search" name="q" value="<?=h($search)?>" placeholder="Texto, formato o marca"></label>
<label>Archivo<select name="type"><?php foreach([''=>'Todos','image'=>'Imágenes','video'=>'Vídeos','audio'=>'Audio','pending'=>'Sin archivo disponible'] as $k=>$label):?><option value="<?=h($k)?>" <?=$type===$k?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label><button>Filtrar</button><a href="contents.php">Limpiar</a></form>
<?php if($unavailable):?><p role="alert">No se pudo consultar la colección. Comprueba que las migraciones estén aplicadas.</p>
<?php else:?><p class="content-count" role="status"><?=$total?> registros · más recientes primero</p>
<?php if(!$rows):?><section class="content-empty"><h2>No hay contenidos en esta selección</h2><p><?=($search!==''||$type!==''||$brand)?'Prueba otros filtros.':'Tus encargos y publicaciones aparecerán aquí cuando existan.'?></p></section><?php endif;?>
<section class="content-grid" aria-label="Colección de contenidos"><?php foreach($rows as $r):
$direct=$r['origin']==='order';$asset=(int)$r['asset_id'];$mime=(string)$r['mime'];
$url=$direct?'resources.php?file='.$asset:'assets.php?id='.$asset;
$detail=$direct?'assistant.php?order='.(int)$r['parent_id'].'#order':'publications.php#post-'.(int)$r['parent_id'];
$format=$formats[$r['format']]??$r['format'];$status=$statuses[$r['status']]??$r['status'];
?><article class="content-card">
<div class="content-preview"><?php if($asset&&str_starts_with($mime,'image/')):?><img loading="lazy" decoding="async" src="<?=h($url)?>" alt="<?=h($format.' · '.$r['brand_name'])?>">
<?php elseif($asset&&str_starts_with($mime,'video/')):?><video controls playsinline preload="none" src="<?=h($url)?>"></video>
<?php elseif($asset&&str_starts_with($mime,'audio/')):?><audio controls preload="none" src="<?=h($url)?>"></audio>
<?php else:?><div class="content-no-preview"><?=$asset?'Archivo disponible para descargar':'Sin archivo generado'?></div><?php endif;?>
<?php if((int)$r['asset_count']>1):?><span class="content-multiple"><?=(int)$r['asset_count']?> archivos</span><?php endif;?></div>
<div class="content-body"><div class="content-meta"><?php if(!empty($r['platform'])):?><?=platform_badge($r['platform'])?><?php endif;?><span><?=h($format)?></span><span class="content-status"><?=h($status)?></span></div>
<h2><?=h($r['brand_name'])?></h2><p><?=h(mb_strimwidth((string)$r['caption'],0,180,'…'))?></p>
<small><?=h((string)$r['updated_at'])?> UTC · <?=$direct?'Encargo':'Publicación'?> #<?=(int)$r['parent_id']?></small>
<div class="content-actions"><?php if(!$direct||$canEdit):?><a href="<?=h($detail)?>">Abrir <?=$direct?'encargo':'publicación'?></a><?php endif;?><?php if($asset):?><a href="<?=h($url.'&download=1')?>">Descargar<?=$r['asset_count']>1?' portada':''?></a><?php endif;?></div></div></article><?php endforeach;?></section>
<?php $pages=(int)ceil($total/$size);if($pages>1):?><nav class="content-pagination" aria-label="Paginación"><?php if($page>1):?><a href="<?=h(gallery_page($page-1,$brand,$search,$type))?>">Anterior</a><?php endif;?><span>Página <?=$page?> de <?=$pages?></span><?php if($page<$pages):?><a href="<?=h(gallery_page($page+1,$brand,$search,$type))?>">Siguiente</a><?php endif;?></nav><?php endif;?>
<?php endif;?></main></body></html>
