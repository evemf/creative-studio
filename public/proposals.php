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
$galleryFull=true;
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Propuestas de contenido · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=11"><link rel="stylesheet" href="creative-workspace-v3.css?v=1"><link rel="stylesheet" href="assistant-landing.css?v=3"><script src="studio.js?v=27" defer></script></head><body class="creative-workspace"><main><?=auth_banner($db)?>
<header class="cw-header"><div><p class="landing-kicker">PLANIFICACIÓN CREATIVA</p><h1>Propuestas de contenido</h1><p class="landing-subtitle">Ideas para las redes de tu negocio, preparadas para revisar, editar o programar.</p></div><?php if($galleryCanEdit):?><a class="cw-primary" href="assistant.php?brand=<?=$brand?>#creative-composer">+ Crear contenido</a><?php endif;?></header>
<?php require __DIR__.'/partials/editorial-gallery.php';?>
</main></body></html>
