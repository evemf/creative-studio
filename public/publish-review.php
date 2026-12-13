<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Agents/Publisher.php';
require_once __DIR__.'/../src/ManualPublishing.php';
require_once __DIR__.'/../src/LicenseRegistry.php';
require_once __DIR__.'/../src/PublishReadiness.php';
require_once __DIR__.'/../src/BrandKit.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
require_once __DIR__.'/../src/RuntimeHealth.php';
session_boot();
$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$id=(int)($_GET['id']??0);
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare('SELECT p.*,b.name brand FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=?');
$q->execute([$id,$tenant]);$p=$q->fetch();if($p&&in_array($p['status'],['trashed','purged'],true)){header('Location: drafts.php?view=trash');exit;}if(!$p){http_response_code(404);exit('Publicación no disponible');}
$captionLimit=studio_network_caption_limit($p['platform']);$c=studio_config();$assets=asset_list($db,$tenant,$id);$error='';$sources=studio_publication_sources($db,$tenant,$id);
$previewPost=$p;if(trim((string)$previewPost['caption'])==='')$previewPost['caption']='Texto pendiente de revisión';
$blockers=review_blockers($db,$c,$previewPost,$assets);
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('Sesión caducada');}
  if($p['status']!=='draft')throw new InvalidArgumentException('Solo puedes editar un borrador.');
  if(!is_string($_POST['revision']??null)||!hash_equals((string)$p['updated_at'],$_POST['revision']))throw new InvalidArgumentException('El borrador ha cambiado; recarga la página.');
  $op=$_POST['action']??'';if(!in_array($op,['now','schedule','save'],true))throw new InvalidArgumentException('Acción no válida.');
  $caption=trim((string)($_POST['caption']??''));if(mb_strlen($caption)>$captionLimit||($op!=='save'&&$caption===''&&$p['format']!=='story'))throw new InvalidArgumentException('Revisa el texto (máximo '.$captionLimit.' caracteres).');
  if($op==='save'){$q=$db->prepare("UPDATE publications SET caption=? WHERE id=? AND tenant_id=? AND status='draft' AND updated_at=?");$q->execute([$caption,$id,$tenant,$p['updated_at']]);header('Location: publish-review.php?id='.$id);exit;}
  if(($_POST['confirm']??'')!=='yes')throw new InvalidArgumentException('Confirma el borrador y los derechos de publicación.');
  $p['caption']=$caption;$blockers=review_blockers($db,$c,$p,$assets);if($blockers)throw new InvalidArgumentException(implode(' ',$blockers));
  $when=null;
  if($op==='schedule'){
   $raw=(string)($_POST['when']??'');$tz=new DateTimeZone('Europe/Madrid');$local=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,$tz);
   if(!$local||$local->format('Y-m-d\TH:i')!==$raw||$local<=new DateTimeImmutable('now',$tz))throw new InvalidArgumentException('Selecciona una fecha futura válida.');
   $when=$local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
  }
  if($p['platform']==='tiktok')auth_require_role($db,'admin');
  $db->beginTransaction();
  $q=$db->prepare("SELECT status,updated_at FROM publications WHERE id=? AND tenant_id=? FOR UPDATE");$q->execute([$id,$tenant]);$current=$q->fetch();
  if(!$current||$current['status']!=='draft'||$current['updated_at']!==$p['updated_at'])throw new InvalidArgumentException('El borrador ha cambiado; recarga la página.');
  if(asset_list($db,$tenant,$id)!==$assets)throw new InvalidArgumentException('Los recursos han cambiado; recarga la página.');
  if($p['platform']==='tiktok'){
   // TikTok requires creator-specific privacy and explicit consent in its own form.
   $q=$db->prepare("UPDATE publications SET caption=?,scheduled_at=COALESCE(?,UTC_TIMESTAMP()+INTERVAL 5 MINUTE) WHERE id=? AND tenant_id=? AND status='draft'");
   $q->execute([$caption,$when,$id,$tenant]);$db->commit();header('Location: tiktok.php?id='.$id.($op==='now'?'&now=1':''));exit;
  }
  $q=$db->prepare("UPDATE publications SET caption=?,scheduled_at=COALESCE(?,UTC_TIMESTAMP()),status='scheduled' WHERE id=? AND tenant_id=? AND status='draft'");
  $q->execute([$caption,$when,$id,$tenant]);if($q->rowCount()!==1)throw new InvalidArgumentException('Borrador no disponible.');
  audit($db,(int)$ctx['user']['id'],$tenant,'publication.queue','publication:'.$id,['mode'=>$op,'platform'=>$p['platform'],'rights_confirmed'=>true,'sources'=>array_slice($sources,0,200)]);$db->commit();
  header('Location: publish-review.php?id='.$id);exit;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo preparar el envío.';}
}
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$admin=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['admin'];if($p['platform']==='tiktok'&&!$admin)$blockers[]='TikTok requiere que un administrador confirme la privacidad y el envío.';$blockers=array_values(array_unique($blockers));$blockedText=implode(' ',$blockers);
$manual=$p['status']==='published'?manual_publication_evidence($db,$tenant,$id):null;
$labels=['draft'=>'Borrador','scheduled'=>'En cola / programada','sending'=>'Enviando','processing'=>'Procesando','published'=>'Publicada','blocked'=>'Bloqueada','uncertain'=>'Resultado sin confirmar','failed'=>'Error'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Publicar · Eveliax Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><link rel="stylesheet" href="publishing-hub.css?v=2"><script src="studio.js?v=27" defer></script><script src="social-phone.js?v=1" defer></script><link rel="stylesheet" href="platform-badges.css?v=1"></head><body><main class="ph-shell"><?=auth_banner($db)?><nav class="ph-nav"><a href="proposals.php">Propuestas</a><a href="calendar.php">Calendario</a><a href="account.php#setup">Configuración</a></nav><header class="ph-heading"><div><small>PUBLICACIÓN</small><h1>Revisar y publicar</h1><p><?=platform_badge($p['platform'])?> <?=h($p['brand'])?> · <?=h($p['format'])?></p></div><strong class="ph-status"><?=h($labels[$p['status']]??$p['status'])?></strong></header>
<?php if(isset($_SESSION['quick_notice'])):?><p role="alert" class="ph-warning"><?=h($_SESSION['quick_notice'])?></p><?php unset($_SESSION['quick_notice']);endif;?>
<?php if($error):?><p role="alert" class="ph-warning"><?=h($error)?></p><?php endif;?>
<div class="ph-grid"><section class="ph-panel"><h2>Vista móvil</h2><p class="ph-note">Simulación de <?=h(ucfirst($p['platform']))?>. Muestra los archivos finales; la interfaz real puede variar.</p>
<div class="social-phone" data-network="<?=h($p['platform'])?>" data-format="<?=h($p['format'])?>">
<div class="social-phone-top"><span>9:41</span><span aria-hidden="true">●●● ▰</span></div>
<div class="social-phone-account"><?php $kit=brand_kit($db,$tenant,(int)$p['brand_id']);if(!empty($kit['logo'])):?><img src="resources.php?file=<?=(int)$kit['logo']?>" alt=""><?php else:?><span class="social-phone-initial"><?=h(mb_strtoupper(mb_substr($p['brand'],0,1)))?></span><?php endif;?><div><strong><?=h($p['brand'])?></strong><small><?=platform_badge($p['platform'])?> <?=h($p['format'])?></small></div></div>
<div class="social-phone-media" data-social-slides><?php foreach($assets as $i=>$a):?><div data-social-slide <?=$i?'hidden':''?>><?php if(str_starts_with($a['mime'],'image/')):?><img src="assets.php?id=<?=(int)$a['id']?>" alt="Pieza <?=$i+1?> de <?=count($assets)?>"><?php elseif(str_starts_with($a['mime'],'video/')):?><video controls playsinline preload="metadata" src="assets.php?id=<?=(int)$a['id']?>"></video><?php else:?><p>Archivo adjunto: <?=h($a['mime'])?></p><?php endif;?></div><?php endforeach;?><?php if(!$assets):?><p class="social-phone-empty">Sin recursos adjuntos. Si el formato permite texto, se mostrará debajo.</p><?php endif;?></div>
<?php if(count($assets)>1):?><div class="social-phone-controls"><button type="button" class="secondary" data-social-prev aria-label="Pieza anterior">‹</button><span data-social-position aria-live="polite">1 / <?=count($assets)?></span><button type="button" class="secondary" data-social-next aria-label="Pieza siguiente">›</button></div><?php endif;?>
<div class="social-phone-copy"><strong><?=h($p['brand'])?></strong><p id="social-preview-caption"><?=h($p['caption'])?></p></div><div class="social-phone-bottom" aria-hidden="true"></div></div>
<details class="publication-sources"><summary>Derechos y procedencia registrada (<?=count($sources)?>)</summary><p>La ficha es parcial: comprueba también música, personas, marcas, referencias y recursos no registrados.</p><?php foreach($sources as $r):?><p><strong><?=h($r['name'])?></strong> · <?=h($r['license']?:'Licencia pendiente de revisión')?> · <?=h(['declared'=>'Declarada','review'=>'Revisar','blocked'=>'Restringida'][$r['state']]??'Revisar')?></p><?php endforeach;?><a href="licenses.php">Consultar biblioteca de derechos</a></details><?php if(in_array($p['status'],['draft','published'],true)):?><p><a class="ph-link" href="distribute.php?id=<?=$id?>">Preparar para otras redes</a></p><?php endif;?><a href="journey.php?id=<?=$id?>">Editar contenido y recursos</a><?php if($p['status']==='draft'&&count($assets)===1&&$assets[0]['mime']==='video/mp4'):?> · <form method="post" action="journey.php?id=<?=$id?>"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button class="secondary">Editar vídeo existente</button></form><?php endif;?> · <a href="publications.php?post=<?=$id?>#post-<?=$id?>">Cambiar destino y metadatos</a></section>
<section class="ph-panel"><h2>Destino y envío</h2><?php if($p['status']==='draft'):?><?php if($blockers):?><div class="ph-warning" id="publish-blockers" role="status"><strong>Qué falta para publicar por API</strong><ul><?php foreach($blockers as $reason):$help=review_blocker_help($reason,$id,(int)$p['brand_id']);?><li><?=h($reason)?> <a href="<?=h($help['url'])?>"><?=h($help['label'])?> →</a></li><?php endforeach;?></ul><p>Puedes seguir editando o guardando. No se ha enviado nada a la red.</p></div><?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="revision" value="<?=h($p['updated_at'])?>"><label>Texto final · máximo <?=$captionLimit?> caracteres<textarea name="caption" rows="5" maxlength="<?=$captionLimit?>"><?=h($error&&is_string($_POST['caption']??null)?$_POST['caption']:$p['caption'])?></textarea></label><button name="action" value="save" class="secondary" formnovalidate>Guardar texto sin publicar</button><label><input type="checkbox" name="confirm" value="yes" required> He revisado el contenido, destino y derechos de uso.</label><?php if($blockers):?><a class="ph-link" href="#publish-blockers">Ver por qué no puedes publicar todavía</a><?php endif;?><button name="action" value="now" <?=$blockers?'disabled aria-describedby="publish-blockers"':''?> title="<?=h($blockedText?:'Requiere confirmación explícita de contenido y derechos.')?>">Publicar ahora</button><p class="ph-note">Se encola para el próximo ciclo del publicador; no se marca como publicada hasta recibir confirmación de la API. <?php if(!empty($c['allow_publish'])&&runtime_health_status('publisher')['state']!=='recent'):?>Todavía no hay señal reciente del publicador. La entrega puede quedar en cola hasta que se ejecute. <a href="account.php#setup">Comprobar el servicio</a>.<?php endif;?></p><label id="schedule">Fecha y hora (Europe/Madrid)<input type="datetime-local" name="when" value="<?=h(empty($p['scheduled_at'])?'':(new DateTimeImmutable($p['scheduled_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Madrid'))->format('Y-m-d\TH:i'))?>" min="<?=h((new DateTimeImmutable('+1 minute',new DateTimeZone('Europe/Madrid')))->format('Y-m-d\TH:i'))?>"></label><button name="action" value="schedule" <?=$blockers?'disabled aria-describedby="publish-blockers"':''?> title="<?=h($blockedText?:'Requiere confirmación explícita de contenido y derechos.')?>">Programar</button></form>
<?php if($p['platform']==='tiktok'):?><p>El siguiente paso solicita privacidad y consentimiento específico de TikTok. Requiere administración.</p><?php endif;?><hr><h3>Publicación manual</h3><p>Descarga las piezas y copia el texto para completar el envío en la red oficial, incluso sin API configurada.</p><a class="ph-link" href="social-assist.php?id=<?=$id?>">Preparar publicación manual</a><?php else:?><p>Estado real del envío: <?=h($labels[$p['status']]??$p['status'])?>. No vuelvas a enviar un resultado incierto sin comprobar primero la red.</p><?php if($manual):?><p><strong>Confirmada por el usuario (no por API).</strong></p><p><a href="<?=h(manual_publication_url($p['platform'],$manual['url']))?>" target="_blank" rel="noopener noreferrer">Ver publicación registrada</a></p><?php elseif(in_array($p['status'],['blocked','uncertain'],true)):?><p><a href="social-assist.php?id=<?=$id?>">Registrar resultado si ya está publicada</a></p><?php endif;?><a href="publications.php?post=<?=$id?>#post-<?=$id?>">Consultar historial</a> · <a href="publish-review.php?id=<?=$id?>">Actualizar estado</a><?php endif;?></section></div></main></body></html>
