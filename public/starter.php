<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/StarterProposals.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){header('Location: index.php');exit;}
$id=is_string($_GET['id']??null)?$_GET['id']:'';
try{$p=starter_proposal($id);}catch(InvalidArgumentException $e){http_response_code(404);exit;}
$tenant=(int)$ctx['tenant'];$editable=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();
header("Content-Security-Policy: default-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'");
$hasVideo=$p['kind']==='reel'&&is_file(__DIR__.'/starter-media/'.$id.'.mp4');
if(!empty($p['library'])){require __DIR__.'/partials/starter-library-detail.php';exit;}
$networks=studio_proposal_networks(studio_proposal_kind($p['kind'],$p['platform']));$target=is_string($_GET['network']??null)&&in_array($_GET['network'],$networks,true)?$_GET['network']:$networks[0];
$kind=['post'=>'Publicación','story'=>'Story','carousel'=>'Secuencia / carrusel','reel'=>'Vídeo / storyboard'][$p['kind']];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($p['title'])?> · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="creative-workspace-v3.css"><link rel="stylesheet" href="starter.css"><script src="studio.js" defer></script></head><body class="creative-workspace"><main><?=auth_banner($db)?><header class="cw-header"><div><a href="proposals.php">← Propuestas</a><h1><?=h($p['title'])?></h1><p>Multicanal · <?=h($kind)?> · Inspiración sin marca</p></div></header>
<div class="starter-detail"><?php if($hasVideo):?><video controls playsinline preload="metadata" poster="starter-preview.php?id=<?=h($id)?>" src="starter-media/<?=h($id)?>.mp4"></video><?php else:?><img src="starter-preview.php?id=<?=h($id)?>" alt="<?=h($p['title'])?>"><?php endif;?><section class="panel"><h2>Concepto editorial</h2><p><?=h($p['caption'])?></p><p>Ilustración original de Studio. No contiene fotografías de terceros ni representa un archivo neuronal generado.</p>
<?php if($p['kind']==='reel'):?><h3>Secuencia de producción</h3><ol><li>Gancho visual y titular (0–3 s).</li><li>Demostración o proceso (3–12 s).</li><li>Resultado y cierre (12–15 s).</li></ol><p><?= $hasVideo?'Ejemplo MP4 de motion graphics creado con FFmpeg; no es vídeo neuronal. Adapta y produce el contenido final desde el asistente.':'La portada es un storyboard; el vídeo de ejemplo se renderiza una sola vez al instalar.' ?></p><?php endif;?>
<?php if(isset($p['points'])):?><h3>Contenido</h3><ol><?php foreach($p['points'] as $point):?><li><?=h($point)?></li><?php endforeach;?></ol><?php endif;?>
<?php if($editable&&$brands):?><form method="get" action="<?=$p['kind']==='reel'?'assistant.php':'graphic-create.php'?>"><input type="hidden" name="starter" value="<?=h($id)?>"><label>Personalizar para una marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>"><?=h($b['name'])?></option><?php endforeach;?></select></label><label>Red de destino<select name="network"><?php foreach($networks as $n):?><option value="<?=h($n)?>" <?=$target===$n?'selected':''?>><?=h(studio_network($n)['name'])?></option><?php endforeach;?></select></label><button>Adaptar esta propuesta</button></form>
<?php elseif($editable):?><p>Explora todas las ideas libremente. Solo se requiere un espacio de marca para guardar y programar contenido propio.</p><a class="cw-primary" href="index.php?view=brands">Crear mi marca cuando quiera</a><?php endif;?>
<p><a href="proposals.php">Más ideas multicanal →</a></p></section></div></main></body></html>