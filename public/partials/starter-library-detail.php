<?php
// Detail of a shared library concept: real files, measured quality and provenance; adaptation reuses the same files.
require_once __DIR__.'/../../src/StarterLibrary.php';
$c=starter_library_catalog()[$id];
$assets=[];foreach(starter_library_assets($db,$id) as $a)$assets[$a['role']][]=$a;
$variant=null;$final=$c['kind']==='reel'?'video':'composite';
if(!empty($assets[$final])){$vs=array_values(array_unique(array_map(fn($a)=>(int)$a['variant'],$assets[$final])));$variant=$vs[crc32($tenant.'|'.gmdate('o-W').'|'.$id)%count($vs)];}
$pick=fn(string $role)=>array_values(array_filter($assets[$role]??[],fn($a)=>(int)$a['variant']===$variant));
$finals=$pick($final);$sources=$c['kind']==='reel'?$pick('shot'):$pick('hero');
$kindLabel=['post'=>'Publicación','story'=>'Story','carousel'=>'Carrusel','reel'=>'Reel / vídeo'][$c['kind']];
$goal=['comercial'=>'Comercial','educativo'=>'Educativo','informativo'=>'Informativo','entretenimiento'=>'Entretenimiento','branding'=>'Branding','merchandising'=>'Merchandising','packaging'=>'Packaging'][$c['goal']]??$c['goal'];
header("Content-Security-Policy: default-src 'self'; img-src 'self'; media-src 'self'; frame-ancestors 'none'; form-action 'self'");
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($c['title'])?> · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="creative-workspace-v3.css"><link rel="stylesheet" href="starter.css?v=2"><script src="studio.js" defer></script></head><body class="creative-workspace"><main><?=auth_banner($db)?>
<header class="cw-header"><div><a href="proposals.php">← Propuestas</a><h1><?=h($c['title'])?></h1><p><?=h(ucfirst($c['platform']))?> · <?=h($kindLabel)?> · <?=h($goal)?> · Biblioteca inicial</p></div></header>
<div class="starter-detail">
<div class="starter-media">
<?php if(!$finals):?><p class="panel">Este concepto aún se está preparando en la biblioteca.</p>
<?php elseif($final==='video'):?><video controls playsinline preload="metadata" <?php if($sources):?>poster="starter-asset.php?id=<?=(int)$sources[0]['id']?>"<?php endif;?> src="starter-asset.php?id=<?=(int)$finals[0]['id']?>"></video>
<?php else:foreach($finals as $f):?><img src="starter-asset.php?id=<?=(int)$f['id']?>" alt="<?=h($c['title'])?> · página <?=(int)$f['page']+1?>" loading="lazy"><?php endforeach;endif;?>
</div>
<section class="panel"><h2>Concepto</h2><p><?=h($c['body']??implode(' · ',$c['lines']??[]))?></p>
<?php if(!empty($c['points'])):?><ol><?php foreach($c['points'] as $pt):?><li><?=h($pt)?></li><?php endforeach;?></ol><?php endif;?>
<?php if($c['style']==='mockup'):?><p><strong>Mockup de presentación.</strong> Sirve para enseñar cómo quedaría la marca; no es un archivo de impresión. Al personalizarlo se coloca el logotipo original sin redibujarlo.</p><?php endif;?>
<h3>Origen y licencia</h3><ul class="starter-provenance">
<?php foreach($sources as $src):$q=json_decode((string)$src['quality'],true)?:[];?><li><img src="starter-asset.php?id=<?=(int)$src['id']?>" alt="" loading="lazy"><span><strong>Generado con IA</strong> · <?=h($src['engine'])?> · semilla <?=h((string)$src['seed'])?><br><?=h($src['license'])?><br>Revisión visual: <?=h((string)($q['score']??'—'))?>/10<?=!empty($q['summary'])?' · '.h($q['summary']):''?> · <?=(int)$src['width']?>×<?=(int)$src['height']?> px</span></li><?php endforeach;?>
<?php if($final==='video'&&$finals):$pv=json_decode((string)$finals[0]['provenance'],true)?:[];?><li><span>Vídeo de <?=number_format($finals[0]['duration_ms']/1000,1,',','')?> s, 1080×1920, montado con FFmpeg a partir de estas imágenes<?=!empty($pv['music'])?' con música original':' (sin audio)'?>. <?=empty($pv['neural_motion'])?'El movimiento es de cámara, no animación neuronal.':'Incluye animación neuronal.'?></span></li><?php endif;?>
</ul>
<p class="starter-note">Al publicar contenido generado con IA, las redes pueden exigir etiquetarlo como tal. Studio lo marca automáticamente.</p>
<?php if($editable&&$brands&&$sources):?><form method="post" action="starter-adapt.php"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf']??='')?>"><input type="hidden" name="concept" value="<?=h($id)?>"><label>Personalizar para una marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>"><?=h($b['name'])?></option><?php endforeach;?></select></label><button class="cw-primary">Adaptar a mi marca</button><small>Reutiliza estas imágenes con tus colores, tipografías y logotipo. No consume generación nueva.</small></form>
<?php elseif($editable):?><p>Explora las ideas libremente. Para adaptarlas con tus colores y tu logotipo crea tu espacio de marca.</p><a class="cw-primary" href="index.php?view=brands">Crear mi marca</a><?php endif;?>
<p><a href="proposals.php?platform=<?=h($c['platform'])?>">Más ideas para <?=h(ucfirst($c['platform']))?> →</a></p></section></div></main></body></html>
