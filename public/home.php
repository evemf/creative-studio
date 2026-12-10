<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
session_boot();$db=db();$ctx=auth_context($db);
if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];$canEdit=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$count=static function(string $sql)use($db,$tenant):?int{try{$s=$db->prepare($sql);$s->execute([$tenant]);return (int)$s->fetchColumn();}catch(PDOException $e){error_log('Home count unavailable');return null;}};
$stats=[
 ['Encargos para revisar',$count("SELECT COUNT(*) FROM production_items WHERE tenant_id=? AND status='review'"),'contents.php'],
 ['Campañas para revisar',$count("SELECT COUNT(*) FROM jobs WHERE tenant_id=? AND status='review'"),'index.php?status=review'],
 ['Publicaciones programadas',$count("SELECT COUNT(*) FROM publications WHERE tenant_id=? AND status='scheduled'"),'calendar.php'],
 ['Automatizaciones activas',$count("SELECT COUNT(*) FROM content_series WHERE tenant_id=? AND active=1"),$canEdit?'series.php':'calendar.php']
];
$upcoming=[];$calendarError=false;
try{$s=$db->prepare("SELECT p.id,p.caption,p.platform,p.scheduled_at,b.name FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.tenant_id=? AND p.status='scheduled' AND p.scheduled_at IS NOT NULL ORDER BY p.scheduled_at,p.id LIMIT 6");$s->execute([$tenant]);$upcoming=$s->fetchAll();}catch(PDOException $e){$calendarError=true;error_log('Home calendar unavailable');}
$recent=[];$recentError=false;
try{$s=$db->prepare("SELECT o.id,o.request,o.status,o.updated_at,b.name FROM production_orders o JOIN brands b ON b.id=o.brand_id AND b.tenant_id=o.tenant_id WHERE o.tenant_id=? ORDER BY o.updated_at DESC,o.id DESC LIMIT 6");$s->execute([$tenant]);$recent=$s->fetchAll();}catch(PDOException $e){$recentError=true;error_log('Home recent orders unavailable');}
$labels=['planned'=>'Planificado','producing'=>'En producción','review'=>'Para revisar','approved'=>'Aprobado','failed'=>'Sin completar','published'=>'Publicado','blocked'=>'Bloqueado','authorization'=>'Requiere autorización'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Inicio · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="navigation-v2.css"><link rel="stylesheet" href="home.css?v=1"><script src="studio.js?v=26" defer></script></head><body><main class="customer-home"><?=auth_banner($db)?>
<header class="home-heading"><p class="home-eyebrow">Tu estudio creativo</p><h1>Tu negocio, en marcha</h1><p>Consulta qué está listo para revisar, qué se publicará y en qué estás trabajando.</p></header>
<?php if($canEdit):?><section class="home-hero"><div><p class="home-eyebrow">Asistente creativo</p><h2>De la idea al contenido</h2><p>Describe lo que quieres crear. Revisa el encargo y confirma cuando esté listo.</p><a class="button" href="assistant.php">Crear contenido →</a></div><div class="home-hero-links"><a href="proposals.php">Ver propuestas <span aria-hidden="true">→</span></a><a href="series.php">Automatizar contenido <span aria-hidden="true">→</span></a><a href="brand.php">Configurar mi marca <span aria-hidden="true">→</span></a></div></section><?php endif;?>
<section class="home-stats" aria-label="Actividad del estudio"><?php foreach($stats as [$name,$n,$url]):?><a href="<?=h($url)?>" class="home-stat"><span><?=h($name)?></span><strong><?=$n===null?'—':$n?></strong><?php if($n===null):?><small>No disponible</small><?php else:?><small>Consultar →</small><?php endif;?></a><?php endforeach;?></section>
<div class="home-columns"><section class="home-panel"><header><h2>Próximas publicaciones</h2><a href="calendar.php">Calendario →</a></header><?php if($calendarError):?><p role="status">No se pudo consultar el calendario.</p><?php elseif(!$upcoming):?><p>No hay publicaciones programadas.</p><?php endif;?><ul class="home-list"><?php foreach($upcoming as $p):?><li><a href="publications.php#post-<?=(int)$p['id']?>"><strong><?=h($p['name'])?> · <?=h(ucfirst($p['platform']))?></strong><span><?=h(mb_strimwidth((string)$p['caption'],0,90,'…'))?></span><small><?=h((string)$p['scheduled_at'])?> UTC</small></a></li><?php endforeach;?></ul></section>
<section class="home-panel"><header><h2>Encargos recientes</h2><a href="contents.php">Mis contenidos →</a></header><?php if($recentError):?><p role="status">No se pudieron consultar los encargos.</p><?php elseif(!$recent):?><p>Tus encargos aparecerán aquí cuando los crees.</p><?php endif;?><ul class="home-list"><?php foreach($recent as $o):?><li><a href="<?=$canEdit?'assistant.php?order='.(int)$o['id'].'#order':'contents.php'?>"><strong><?=h(mb_strimwidth((string)$o['request'],0,90,'…'))?></strong><span><?=h($o['name'])?></span><small><?=h($labels[$o['status']]??$o['status'])?></small></a></li><?php endforeach;?></ul></section></div>
<nav class="home-bottom" aria-label="Gestión del estudio"><a href="resources.php">Biblioteca</a><a href="overview.php">Resultados</a><a href="settings.php">Configuración</a></nav>
</main></body></html>
