<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/StarterProposals.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){header('Location: index.php');exit;}
$id=is_string($_GET['id']??null)?$_GET['id']:'';
try{$p=starter_proposal($id);}catch(InvalidArgumentException $e){http_response_code(404);exit;}
$tenant=(int)$ctx['tenant'];$editable=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();
header("Content-Security-Policy: default-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'");
$hasVideo=$p['kind']==='reel'&&is_file(__DIR__.'/starter-media/'.$id.'.mp4');
if(!empty($p['library'])){require __DIR__.'/partials/starter-library-detail.php';exit;}
$networks=studio_proposal_networks(studio_proposal_kind($p['kind'],$p['platform']));$target=is_string($_GET['network']??null)&&in_array($_GET['network'],$networks,true)?$_GET['network']:$networks[0];
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$error='';
$selectedBrand=(int)($_GET['brand']??0);if(!in_array($selectedBrand,array_map('intval',array_column($brands,'id')),true))$selectedBrand=(int)($brands[0]['id']??0);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 try{
  if(!$editable||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Sesión o permisos inválidos.');
  $brand=(int)($_POST['brand']??0);$network=$_POST['network']??'';
  if(!in_array($brand,array_map('intval',array_column($brands,'id')),true)||!is_string($network)||!in_array($network,$networks,true))throw new InvalidArgumentException('Elige una marca y una red válidas.');
  $kind=studio_proposal_kind($p['kind'],$p['platform']);
  if($kind==='reel'){header('Location: assistant.php?'.http_build_query(['starter'=>$id,'brand'=>$brand,'network'=>$network]).'#creative-composer');exit;}
  require_once __DIR__.'/../src/DesignProposals.php';
  $cfg=studio_config();$format=studio_network_format($network,studio_proposal_format($kind,$network));
  $brief=design_brief_create($db,$cfg,$tenant,$brand,(int)$ctx['user']['id'],['piece'=>$kind==='carousel'?'educational':'post','format'=>$format,'platform'=>$network,'headline'=>implode(' ',$p['lines']),'body'=>'','points'=>starter_editor_points($p),'image_mode'=>'none','reuse_only'=>true,'social_caption'=>$p['caption']]);
  $q=$db->prepare("SELECT id,document,meta FROM design_proposals WHERE brief_id=? AND tenant_id=? ORDER BY position");$q->execute([$brief,$tenant]);$best=null;$score=-INF;
  foreach($q->fetchAll() as $row){$d=json_decode($row['document'],true)?:[];$m=json_decode($row['meta'],true)?:[];if($kind==='carousel'&&count($d['pages']??[])<2)continue;$quality=$m['quality']??[];$rank=(float)($quality['score']??0)-100*(int)($quality['errors']??0);if($rank>$score){$best=(int)$row['id'];$score=$rank;}}
  if(!$best)throw new RuntimeException('No se pudo preparar un diseño multipágina.');
  $pub=design_proposal_choose($db,$cfg,$tenant,(int)$ctx['user']['id'],$best,null,null,null,true);
  header('Location: design.php?id='.$pub);exit;
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo abrir el editor. Revisa la configuración.';}
}
$kind=['post'=>'Publicación','story'=>'Story','carousel'=>'Secuencia / carrusel','reel'=>'Vídeo / storyboard'][$p['kind']];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($p['title'])?> · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="creative-workspace-v3.css"><link rel="stylesheet" href="starter.css?v=5"><script src="studio.js" defer></script><script src="starter-viewer.js" defer></script></head><body class="creative-workspace"><main><?=auth_banner($db)?><header class="cw-header"><div><a href="proposals.php">← Propuestas</a><h1><?=h($p['title'])?></h1><p>Multicanal · <?=h($kind)?> · Inspiración sin marca</p></div></header>
<?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><div class="starter-detail"><div class="starter-media"><?php if($hasVideo):?><video controls playsinline preload="metadata" poster="starter-preview.php?id=<?=h($id)?>" src="starter-media/<?=h($id)?>.mp4"></video><?php elseif($p['kind']==='carousel'):$count=starter_page_count($p);?><div class="starter-viewer" data-viewer tabindex="0"><div class="starter-stage"><?php for($i=0;$i<$count;$i++):?><img data-slide <?=$i?'hidden':''?> src="starter-preview.php?id=<?=h($id)?>&amp;page=<?=$i?>&amp;v=3" alt="Página <?=$i+1?> de <?=$count?>" loading="<?=$i?'lazy':'eager'?>"><?php endfor;?></div><div class="starter-viewer-controls"><button type="button" data-prev aria-label="Página anterior">←</button><span data-position role="status">1 / <?=$count?></span><button type="button" data-next aria-label="Página siguiente">→</button></div><div class="starter-thumbnails" aria-label="Páginas del carrusel"><?php for($i=0;$i<$count;$i++):?><button type="button" data-page="<?=$i?>" aria-label="Ver página <?=$i+1?>" aria-pressed="<?=$i===0?'true':'false'?>"><img src="starter-preview.php?id=<?=h($id)?>&amp;page=<?=$i?>&amp;v=3" alt="" loading="lazy"><span><?=$i===0?'Portada':$i?></span></button><?php endfor;?></div></div><?php else:?><img src="starter-preview.php?id=<?=h($id)?>" alt="<?=h($p['title'])?>"><?php endif;?></div><section class="panel starter-info"><h2>Personaliza esta idea</h2><p><?=h($p['caption'])?></p><p class="starter-art-label"><?=$p['kind']==='carousel'?starter_page_count($p).' páginas · ':''?>Plantilla editable · sin nueva generación IA</p>
<?php if($p['kind']==='reel'):?><h3>Secuencia de producción</h3><ol><li>Gancho visual y titular (0–3 s).</li><li>Demostración o proceso (3–12 s).</li><li>Resultado y cierre (12–15 s).</li></ol><p><?= $hasVideo?'Ejemplo MP4 de motion graphics creado con FFmpeg; no es vídeo neuronal. Adapta y produce el contenido final desde el asistente.':'La portada es un storyboard; el vídeo de ejemplo se renderiza una sola vez al instalar.' ?></p><?php endif;?>
<?php if(isset($p['points'])):?><h3>Contenido</h3><ol><?php foreach(starter_editor_points($p) as $point):?><li><?=h($point)?></li><?php endforeach;?></ol><?php endif;?>
<?php if($editable&&$brands):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><label>Personalizar para una marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$selectedBrand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><label>Red de destino<select name="network"><?php foreach($networks as $n):?><option value="<?=h($n)?>" <?=$target===$n?'selected':''?>><?=h(studio_network($n)['name'])?></option><?php endforeach;?></select></label><button class="cw-primary"><?=$p['kind']==='reel'?'Preparar proyecto de vídeo':'Abrir editor'?></button><small><?=$p['kind']==='reel'?'Configura el vídeo en el asistente.':'Crea un borrador editable con los colores de la marca, sin publicar.'?></small></form><div class="starter-flow"><strong>Después de editar</strong><p>Guardar → Preparar publicación → Programar o publicar. Si la red no está conectada, podrás descargar los archivos y publicar manualmente.</p><small><?=h(studio_proposal_route($target,studio_proposal_kind($p['kind'],$p['platform'])))?></small></div>
<?php elseif($editable):?><p>Explora todas las ideas libremente. Solo se requiere un espacio de marca para guardar y programar contenido propio.</p><a class="cw-primary" href="index.php?view=brands">Crear mi marca cuando quiera</a><?php endif;?>
<p><a href="proposals.php">Más ideas multicanal →</a></p></section></div></main></body></html>