<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CampaignArt.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];
$id=(int)($_GET['id']??0);$i=(int)($_GET['piece']??-1);$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare('SELECT brand_id,results FROM jobs WHERE tenant_id=? AND id=?');$q->execute([$tenant,$id]);$job=$q->fetch();
if($job&&!brand_access_allows((int)$job['brand_id'],'editor')){http_response_code(403);exit('Permiso insuficiente');}
$p=$job?(campaign_edit_items($db,$tenant,$id,json_decode($job['results'],true)?:[])[$i]??null):null;
if(!$p){http_response_code(404);exit('Propuesta no disponible');}
$brand=(int)$job['brand_id'];$config=studio_config();$error='';
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']==='GET'&&isset($_GET['status'])){
 header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');
 studio_json_response(campaign_art_image_state($p),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('Sesión inválida');}
 try{
  campaign_art_save($db,$config,$tenant,$id,$i,$_POST);
  header('Location: campaign-art.php?'.http_build_query(['id'=>$id,'piece'=>$i,'saved'=>1]));exit;
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||($e instanceof RuntimeException&&!($e instanceof PDOException))?$e->getMessage():'No se pudo guardar la propuesta.';}
}
$isVideo=in_array(strtolower($p['type']),['reel','reels','tiktok','short','shorts'],true);$state=campaign_art_image_state($p);$linked=(int)($p['media_job_id']??0);
try{$routes=campaign_art_routes($config);}catch(Throwable $e){$routes=[];}
$q=$db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png') ORDER BY (id=?) DESC,id DESC LIMIT 200");
$imported=max(0,(int)($_GET['imported']??0));$q->execute([$tenant,$brand,$imported?:$state['resource']]);$photos=$q->fetchAll();if(!in_array($imported,array_map('intval',array_column($photos,'id')),true))$imported=0;
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Editar propuesta</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><link rel="stylesheet" href="campaign-dense.css?v=3"><link rel="stylesheet" href="campaign-art.css?v=2"><script src="studio.js?v=26" defer></script><script src="campaign-art.js?v=1" defer></script></head><body><main class="campaign-art-page"><?=auth_banner($db)?>
<header class="ca-header"><div><a href="campaign.php?id=<?=$id?>#piece-<?=$i?>">← Campaña</a><h1>Editar propuesta</h1></div><?php if($isVideo):?><a class="ca-button" href="quick.php?campaign=<?=$id?>&amp;piece=<?=$i?>">Preparar borrador de vídeo →</a><?php else:?><a class="ca-button" href="graphic-create.php?campaign=<?=$id?>&amp;piece=<?=$i?>">Abrir estudio gráfico →</a><?php endif;?></header>
<?php if($error):?><p role="alert" class="ca-alert"><?=h($error)?></p><?php elseif(isset($_GET['saved'])):?><p role="status" class="ca-notice">Cambios guardados.</p><?php endif;?>
<form method="post" class="art-editor ca-form" data-status-url="<?=h('campaign-art.php?'.http_build_query(['id'=>$id,'piece'=>$i,'status'=>1]))?>">
<input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="generation_revision" value="<?=$linked?>">
<section class="ca-text"><h2>Contenido</h2>
<label>Titular<input name="title" required maxlength="240" value="<?=h($p['title'])?>"></label>
<label>Texto de la publicación<textarea name="caption" rows="4" maxlength="4000"><?=h($p['caption'])?></textarea></label>
<label>Guion<textarea name="script" rows="3" maxlength="10000"><?=h($p['script'])?></textarea></label>
<label>Concepto visual<textarea name="visuals" rows="3" maxlength="1000"><?=h($p['visuals'])?></textarea></label>
<label>Estilo<select name="art_style"><?php foreach(['editorial'=>'Editorial','collage'=>'Collage','minimal'=>'Minimalista','poster'=>'Cartel'] as $k=>$v):?><option value="<?=$k?>" <?=($p['art_style']??'editorial')===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></label>
<button name="action" value="save">Guardar propuesta</button></section>
<section class="ca-visual"><h2>Recurso visual</h2><?php if(empty($p['reel_scenes'])):?><a class="ca-button" href="<?=h('stock.php?'.http_build_query(['return'=>'campaign','campaign'=>$id,'piece'=>$i,'brand'=>$brand]))?>">Buscar imágenes y bases de memes externas</a><?php endif;?> <a href="stock.php?brand=<?=$brand?>&amp;kind=video&amp;provider=commons">Explorar clips externos</a><?php if($imported):?><p role="status">Recurso importado a tu biblioteca y seleccionado. Pulsa Guardar propuesta para aplicarlo.</p><?php endif;?><p class="ca-muted">La selección automática utiliza las fuentes permitidas de tu marca. <a href="brand.php?brand=<?=$brand?>&amp;section=library">Configurar fuentes</a>.</p><button name="action" value="auto" class="secondary">Completar o reintentar recursos automáticamente</button><small>La búsqueda se procesará en el siguiente ciclo del servicio de producción.</small>
<div class="ca-preview" data-image-preview><img data-result-image alt="Imagen de la propuesta" <?php if($state['resource']):?>src="resources.php?file=<?=$state['resource']?>"<?php else:?>hidden<?php endif;?>><div class="ca-empty" data-image-empty <?=$state['resource']?'hidden':''?>><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M3 4h18v16H3zM3 16l5-5 4 4 3-3 6 6M16 8h.01"/></svg><span>Sin imagen disponible</span></div></div>
<?php if(!empty($p['reel_scenes'])):?><div class="ca-storyboard"><h3>Storyboard · <?=count($p['reel_scenes'])?> planos</h3><p class="ca-muted">Edita y regenera un plano sin repetir los demás. Las continuaciones dependientes se actualizan juntas; los recursos anteriores quedan en la biblioteca.</p><input type="hidden" name="storyboard_revision" value="<?=h(campaign_reel_revision($p['reel_scenes']))?>"><div class="ca-shot-grid"><?php foreach($p['reel_scenes'] as $idx=>$s):?><article class="ca-shot"><header><strong>Plano <?=$idx+1?></strong><small><?=h((string)$s['duration_seconds'])?> s · <?=($s['continuity']??'cut')==='continue'?'Continuación':'Corte'?></small></header><?php if(!empty($s['resource'])):?><video controls playsinline preload="none" src="resources.php?file=<?=(int)$s['resource']?>"></video><?php elseif(!empty($s['image_resource'])):?><img loading="lazy" alt="Referencia del plano" src="resources.php?file=<?=(int)$s['image_resource']?>"><?php else:?><div class="ca-shot-empty"><?=!empty($s['regenerate_requested'])?'Regeneración solicitada':'Sin clip disponible'?></div><?php endif;?><label>Acción y ambiente<textarea name="scene_visual[<?=$idx?>]" maxlength="700" rows="3"><?=h($s['visual'])?></textarea></label><label>Encuadre y cámara<input name="scene_shot[<?=$idx?>]" maxlength="100" value="<?=h($s['shot']??'')?>"></label><button name="action" value="regenerate_scene:<?=$idx?>" class="secondary" formnovalidate>Regenerar plano<?=isset($p['reel_scenes'][$idx+1])&&($p['reel_scenes'][$idx+1]['continuity']??'cut')==='continue'?' y continuaciones':''?></button></article><?php endforeach;?></div><?php if(!empty($p['creative_error'])):?><p role="alert"><?=h($p['creative_error'])?></p><?php endif;?><?php if(!empty($p['video_id'])):?><h4>Montaje final</h4><video class="ca-final-video" controls playsinline preload="metadata" src="resources.php?file=<?=(int)$p['video_id']?>"></video><?php endif;?></div><?php endif;?><p role="status" data-image-state data-pending="<?=$state['pending']?'1':'0'?>"><?=h($state['label'])?></p>
<?php if($linked&&$state['pending']):?><a href="campaign-art.php?id=<?=$id?>&amp;piece=<?=$i?>">Actualizar estado</a><?php endif;?>
<?php if(!$isVideo&&$routes):?><div class="ca-generate"><label>Motor de imagen<select name="route"><?php foreach($routes as $k=>$r):?><option value="<?=h($k)?>"><?=h($r['label'])?></option><?php endforeach;?></select></label><button name="action" value="generate" data-generate <?=$linked&&$state['blocked']?'disabled':''?>><?=$linked?'Generar otra imagen':'Generar imagen'?></button></div><?php elseif(!$isVideo):?><p class="ca-muted">No hay un motor propio de imagen autorizado. <a href="generate.php">Motores</a></p><?php endif;?>
<details class="ca-library" <?=$imported?'open':''?>><summary>Elegir de mi biblioteca</summary><div class="art-picker">
<?php if($linked):?><label><input type="radio" name="image_id" value="-1" <?=$imported?'':'checked'?>>Conservar generación vinculada</label><?php endif;?>
<label><input type="radio" name="image_id" value="-1" <?=!$linked&&!$imported?'checked':''?>>Mantener selección automática o actual</label><label><input type="radio" name="image_id" value="0">Sin imagen (desactivar selección automática)</label>
<?php foreach($photos as $ph):?><label><input type="radio" name="image_id" value="<?=(int)$ph['id']?>" <?=$imported===(int)$ph['id']?'checked':''?>><img loading="lazy" src="resources.php?file=<?=(int)$ph['id']?>" alt="<?=h($ph['original_name'])?>"></label><?php endforeach;?></div></details>
</section></form></main></body></html>
