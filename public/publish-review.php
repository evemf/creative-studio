<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Agents/Publisher.php';
require_once __DIR__.'/../src/ManualPublishing.php';
require_once __DIR__.'/../src/LicenseRegistry.php';
session_boot();
$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$id=(int)($_GET['id']??0);
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare('SELECT p.*,b.name brand FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=?');
$q->execute([$id,$tenant]);$p=$q->fetch();if(!$p){http_response_code(404);exit('Publicación no disponible');}
$c=studio_config();$assets=asset_list($db,$tenant,$id);$error='';$sources=studio_publication_sources($db,$tenant,$id);
function review_blockers(PDO $db,array $c,array $p,array $assets):array {
 $r=[];if(empty($c['allow_publish']))$r[]='La publicación por API está desactivada por administración.';
 if(!function_exists('curl_init'))$r[]='El servidor necesita PHP cURL.';
 try{studio_license_assert_sources(studio_publication_sources($db,(int)$p['tenant_id'],(int)$p['id']));social_assert_auto($p);
  if($p['platform']==='tiktok'){
   if(count($assets)!==1||$assets[0]['mime']!=='video/mp4')throw new InvalidArgumentException('TikTok necesita un vídeo MP4.');
   tt_key($c);if(empty($c['tiktok_client_key'])||empty($c['tiktok_client_secret']))throw new InvalidArgumentException('Configura TikTok.');
   $s=$db->prepare("SELECT credential FROM social_connections WHERE tenant_id=? AND brand_id=? AND platform='tiktok'");$s->execute([$p['tenant_id'],$p['brand_id']]);$v=$s->fetchColumn();if(!$v)throw new InvalidArgumentException('Conecta TikTok.');
   $token=tt_open($v,$c);if(empty($token['access_token'])||(($token['expires_at']??0)<=time()&&empty($token['refresh_token'])))throw new InvalidArgumentException('Reconecta TikTok.');
   instagram_asset_url($assets[0],$c);
  }elseif($p['platform']==='linkedin'){$a=li_account($db,$c,(int)$p['tenant_id'],(int)$p['brand_id']);if($assets)li_image_plan($p,$a,$assets,$c);else li_payload($p,$a,[]);}
  elseif(in_array($p['platform'],['instagram','facebook'],true)){
   $a=meta_account($db,$c,(int)$p['tenant_id'],(int)$p['brand_id'],$p['platform']);
   if($p['platform']==='instagram')instagram_plan($p,$a,$assets,fn($asset)=>instagram_asset_url($asset,$c));
   else facebook_media_plan($p,$a,$assets);
  }else throw new InvalidArgumentException('Red no compatible.');
 }catch(InvalidArgumentException $e){$r[]=$e->getMessage();}catch(Throwable){$r[]='No se pudo validar la configuración local. Revisa las conexiones.';}
 return $r;
}
$previewPost=$p;if(trim((string)$previewPost['caption'])==='')$previewPost['caption']='Texto pendiente de revisión';
$blockers=review_blockers($db,$c,$previewPost,$assets);
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('Sesión caducada');}
  if($p['status']!=='draft')throw new InvalidArgumentException('Solo puedes editar un borrador.');
  if(!is_string($_POST['revision']??null)||!hash_equals((string)$p['updated_at'],$_POST['revision']))throw new InvalidArgumentException('El borrador ha cambiado; recarga la página.');
  $op=$_POST['action']??'';if(!in_array($op,['now','schedule','save'],true))throw new InvalidArgumentException('Acción no válida.');
  $caption=trim((string)($_POST['caption']??''));if(mb_strlen($caption)>2200||($op!=='save'&&$caption===''&&$p['format']!=='story'))throw new InvalidArgumentException('Revisa el texto (máximo 2.200 caracteres).');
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
$admin=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['admin'];
$manual=$p['status']==='published'?manual_publication_evidence($db,$tenant,$id):null;
$labels=['draft'=>'Borrador','scheduled'=>'En cola / programada','sending'=>'Enviando','processing'=>'Procesando','published'=>'Publicada','blocked'=>'Bloqueada','uncertain'=>'Resultado sin confirmar','failed'=>'Error'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Publicar · Eveliax Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><link rel="stylesheet" href="publishing-hub.css"><script src="studio.js?v=27" defer></script></head><body><main class="ph-shell"><?=auth_banner($db)?><nav class="ph-nav"><a href="proposals.php">Propuestas</a><a href="calendar.php">Calendario</a><a href="account.php#setup">Configuración</a></nav><header class="ph-heading"><div><small>PUBLICACIÓN</small><h1>Revisar y publicar</h1><p><?=h($p['brand'])?> · <?=h(ucfirst($p['platform']))?> · <?=h($p['format'])?></p></div><strong class="ph-status"><?=h($labels[$p['status']]??$p['status'])?></strong></header>
<?php if(isset($_SESSION['quick_notice'])):?><p role="alert" class="ph-warning"><?=h($_SESSION['quick_notice'])?></p><?php unset($_SESSION['quick_notice']);endif;?>
<?php if($error):?><p role="alert" class="ph-warning"><?=h($error)?></p><?php endif;?>
<div class="ph-grid"><section class="ph-panel"><h2>Vista previa</h2><div class="ph-media"><?php foreach($assets as $a):?><?php if(str_starts_with($a['mime'],'image/')):?><img src="assets.php?id=<?=(int)$a['id']?>" alt="Pieza de publicación"><?php else:?><video controls playsinline preload="metadata" src="assets.php?id=<?=(int)$a['id']?>"></video><?php endif;?><?php endforeach;?></div><?php if(!$assets):?><p>Sin archivos adjuntos.</p><?php endif;?><p><?=nl2br(h($p['caption']))?></p><details class="publication-sources"><summary>Derechos y procedencia registrada (<?=count($sources)?>)</summary><p>La ficha es parcial: comprueba también música, personas, marcas, referencias y recursos no registrados.</p><?php foreach($sources as $r):?><p><strong><?=h($r['name'])?></strong> · <?=h($r['license']?:'Licencia pendiente de revisión')?> · <?=h(['declared'=>'Declarada','review'=>'Revisar','blocked'=>'Restringida'][$r['state']]??'Revisar')?></p><?php endforeach;?><a href="licenses.php">Consultar biblioteca de derechos</a></details><?php if(in_array($p['status'],['draft','published'],true)):?><p><a class="ph-link" href="distribute.php?id=<?=$id?>">Preparar para otras redes</a></p><?php endif;?><a href="journey.php?id=<?=$id?>">Editar contenido y recursos</a> · <a href="publications.php?post=<?=$id?>#post-<?=$id?>">Cambiar destino y metadatos</a></section>
<section class="ph-panel"><h2>Destino y envío</h2><?php if($p['status']==='draft'):?><?php if($blockers):?><div class="ph-warning"><strong>Antes de publicar por API</strong><ul><?php foreach($blockers as $reason):?><li><?=h($reason)?></li><?php endforeach;?></ul><a href="account.php#setup">Resolver configuración</a></div><?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="revision" value="<?=h($p['updated_at'])?>"><label>Texto final<textarea name="caption" rows="5" maxlength="2200"><?=h($p['caption'])?></textarea></label><button name="action" value="save" class="secondary" formnovalidate>Guardar texto sin publicar</button><label><input type="checkbox" name="confirm" value="yes" required> He revisado el contenido, destino y derechos de uso.</label><button name="action" value="now" <?=$blockers||($p['platform']==='tiktok'&&!$admin)?'disabled':''?>>Publicar ahora</button><p class="ph-note">Se encola para el próximo ciclo del publicador; no se marca como publicada hasta recibir confirmación de la API.</p><label id="schedule">Fecha y hora (Europe/Madrid)<input type="datetime-local" name="when" value="<?=h(empty($p['scheduled_at'])?'':(new DateTimeImmutable($p['scheduled_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Madrid'))->format('Y-m-d\TH:i'))?>" min="<?=h((new DateTimeImmutable('+1 minute',new DateTimeZone('Europe/Madrid')))->format('Y-m-d\TH:i'))?>"></label><button name="action" value="schedule" <?=$blockers||($p['platform']==='tiktok'&&!$admin)?'disabled':''?>>Programar</button></form>
<?php if($p['platform']==='tiktok'):?><p>El siguiente paso solicita privacidad y consentimiento específico de TikTok. Requiere administración.</p><?php endif;?><hr><h3>Publicación manual</h3><p>Descarga las piezas y copia el texto para completar el envío en la red oficial, incluso sin API configurada.</p><a class="ph-link" href="social-assist.php?id=<?=$id?>">Preparar publicación manual</a><?php else:?><p>Estado real del envío: <?=h($labels[$p['status']]??$p['status'])?>. No vuelvas a enviar un resultado incierto sin comprobar primero la red.</p><?php if($manual):?><p><strong>Confirmada por el usuario (no por API).</strong></p><p><a href="<?=h(manual_publication_url($p['platform'],$manual['url']))?>" target="_blank" rel="noopener noreferrer">Ver publicación registrada</a></p><?php elseif(in_array($p['status'],['blocked','uncertain'],true)):?><p><a href="social-assist.php?id=<?=$id?>">Registrar resultado si ya está publicada</a></p><?php endif;?><a href="publications.php?post=<?=$id?>#post-<?=$id?>">Consultar historial</a> · <a href="publish-review.php?id=<?=$id?>">Actualizar estado</a><?php endif;?></section></div></main></body></html>
