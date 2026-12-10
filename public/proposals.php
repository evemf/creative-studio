<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
session_boot();$db=db();$ctx=auth_context($db);
if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];
$canEdit=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$st=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name');$st->execute([$tenant]);$brands=$st->fetchAll();
$brand=max(0,(int)($_GET['brand']??0));if($brand&&!in_array($brand,array_map('intval',array_column($brands,'id')),true)){http_response_code(404);exit('Marca no encontrada');}
$page=max(1,min(100000,(int)($_GET['page']??1)));$size=24;
$from=' FROM design_proposals p JOIN design_briefs d ON d.id=p.brief_id AND d.tenant_id=p.tenant_id JOIN brands b ON b.id=d.brand_id AND b.tenant_id=d.tenant_id LEFT JOIN publications pub ON pub.id=p.publication_id AND pub.tenant_id=p.tenant_id AND pub.brand_id=d.brand_id WHERE p.tenant_id=?';
$args=[$tenant];if($brand){$from.=' AND d.brand_id=?';$args[]=$brand;}
$rows=[];$total=0;$error=false;
try{
 $st=$db->prepare('SELECT COUNT(*)'.$from);$st->execute($args);$total=(int)$st->fetchColumn();
 $page=min($page,max(1,(int)ceil($total/$size)));$offset=($page-1)*$size;
 $st=$db->prepare('SELECT p.id,p.brief_id,p.revision,p.document,p.meta,p.updated_at,p.publication_id,pub.status publication_status,b.name brand_name,d.brief'.$from.' ORDER BY p.updated_at DESC,p.id DESC LIMIT '.$size.' OFFSET '.$offset);
 $st->execute($args);$rows=$st->fetchAll();
}catch(PDOException $e){error_log('Proposal collection unavailable');$error=true;}
function proposal_page(int $page,int $brand):string{return 'proposals.php?'.http_build_query(['brand'=>$brand,'page'=>$page]);}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Propuestas · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="navigation-v2.css"><link rel="stylesheet" href="contents.css?v=1"><link rel="stylesheet" href="proposals.css?v=1"><script src="studio.js?v=26" defer></script></head><body><main class="content-library proposal-library"><?=auth_banner($db)?>
<header class="content-heading"><div><p class="content-eyebrow">Dirección creativa</p><h1>Propuestas</h1><p>Revisa las composiciones de tu marca antes de convertirlas en publicaciones.</p></div><?php if($canEdit):?><a class="button" href="graphic-create.php">+ Crear propuestas gráficas</a><?php endif;?></header>
<nav class="content-links" aria-label="Colecciones creativas"><a href="index.php">Campañas y propuestas editoriales</a><a href="contents.php">Encargos y publicaciones</a><a href="assistant.php">Asistente creativo</a></nav>
<form method="get" class="proposal-filter"><label>Marca<select name="brand"><option value="0">Todas las marcas</option><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Filtrar</button></form>
<?php if($error):?><p role="alert">No se pudo consultar la colección. Comprueba las migraciones.</p>
<?php else:?><p class="content-count" role="status"><?=$total?> propuestas gráficas · vistas renderizadas del diseño, no publicaciones confirmadas</p>
<?php if(!$rows):?><section class="content-empty"><h2>No hay propuestas gráficas en esta selección</h2><p>Las composiciones guardadas en el estudio gráfico se mostrarán aquí. Las ideas de campaña se consultan en <a href="index.php">campañas y propuestas editoriales</a>.</p></section><?php endif;?>
<section class="content-grid" aria-label="Propuestas gráficas"><?php foreach($rows as $r):
$doc=json_decode($r['document'],true)?:[];$meta=json_decode($r['meta'],true)?:[];$brief=json_decode($r['brief'],true)?:[];
$pending=0;$pages=$doc['pages']??[];
foreach($pages as $pg)foreach($pg['layers']??[] as $l)if(($l['type']??'')==='rect'&&str_starts_with((string)($l['name']??''),'slot:'))$pending++;
$title=(string)($meta['name']??$brief['headline']??'Propuesta gráfica');
$status=$r['publication_status']==='published'?'Publicada':($pending?'Imagen pendiente':($r['publication_id']?'Con borrador asociado':'Diseño para revisar'));
?><article class="content-card proposal-card"><div class="content-preview"><img loading="lazy" decoding="async" src="graphic-preview.php?proposal=<?=(int)$r['id']?>&amp;page=0&amp;w=540&amp;r=<?=(int)$r['revision']?>" alt="<?=h($title)?>"><?php if(count($pages)>1):?><span class="content-multiple"><?=count($pages)?> páginas</span><?php endif;?></div>
<?php if(count($pages)>1):?><div class="proposal-pages" aria-label="Páginas adicionales"><?php foreach(array_slice($pages,1,5,true) as $i=>$_):?><a href="graphic-preview.php?proposal=<?=(int)$r['id']?>&amp;page=<?=(int)$i?>&amp;w=1080&amp;r=<?=(int)$r['revision']?>" target="_blank" rel="noopener"><img loading="lazy" src="graphic-preview.php?proposal=<?=(int)$r['id']?>&amp;page=<?=(int)$i?>&amp;w=180&amp;r=<?=(int)$r['revision']?>" alt="Página <?=((int)$i+1)?>"></a><?php endforeach;?></div><?php endif;?>
<div class="content-body"><div class="content-meta"><span><?=h($r['brand_name'])?></span><span class="content-status"><?=h($status)?></span></div><h2><?=h($title)?></h2><p><?=h((string)($brief['headline']??''))?></p>
<?php if($pending):?><p>Faltan <?=$pending?> imágenes del diseño. La composición es provisional.</p><?php endif;?>
<small>Revisión <?=(int)$r['revision']?> · <?=h((string)$r['updated_at'])?> UTC</small>
<div class="content-actions"><a href="graphic-preview.php?proposal=<?=(int)$r['id']?>&amp;page=0&amp;w=1080&amp;r=<?=(int)$r['revision']?>" target="_blank" rel="noopener">Ampliar</a><?php if($canEdit):?><a href="graphic-create.php?brief=<?=(int)$r['brief_id']?>">Revisar y editar</a><?php endif;?><?php if($r['publication_id']):?><a href="publications.php#post-<?=(int)$r['publication_id']?>">Publicación</a><?php endif;?></div></div></article><?php endforeach;?></section>
<?php $pagesCount=(int)ceil($total/$size);if($pagesCount>1):?><nav class="content-pagination" aria-label="Paginación"><?php if($page>1):?><a href="<?=h(proposal_page($page-1,$brand))?>">Anterior</a><?php endif;?><span>Página <?=$page?> de <?=$pagesCount?></span><?php if($page<$pagesCount):?><a href="<?=h(proposal_page($page+1,$brand))?>">Siguiente</a><?php endif;?></nav><?php endif;?>
<?php endif;?></main></body></html>
