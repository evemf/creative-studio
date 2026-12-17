<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SocialCuration.php';
session_boot();$db=db();$ctx=auth_require_role($db,'viewer');$tenant=(int)$ctx['tenant'];
if($tenant<1){http_response_code(403);exit('Selecciona un espacio de cliente.');}
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
header('Referrer-Policy: no-referrer');header('Cache-Control: no-store');
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$s=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name');$s->execute([$tenant]);$brands=$s->fetchAll();
$brand=(int)($_POST['brand']??$_GET['brand']??($brands[0]['id']??0));if(!in_array($brand,array_map('intval',array_column($brands,'id')),true))$brand=0;
$view=($_GET['view']??'')==='shares'?'shares':'references';
$editable=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 auth_require_role($db,'editor');if(!$brand||!hash_equals($csrf,(string)($_POST['csrf']??''))){http_response_code(403);exit;}
 try{
 $action=$_POST['action']??'';
 if($action==='add')curation_add($db,$tenant,$brand,(int)$ctx['user']['id'],(string)($_POST['url']??''),(string)($_POST['author']??''),(string)($_POST['notes']??''),(string)($_POST['format']??'post'));
 elseif($action==='review')curation_review($db,$tenant,$brand,(int)($_POST['id']??0),(string)($_POST['status']??''));
 elseif($action==='schedule')curation_schedule($db,$tenant,$brand,(int)($_POST['id']??0),(string)($_POST['when']??''),($_POST['confirmed']??'')==='1');
 elseif($action==='complete')curation_complete($db,$tenant,$brand,(int)($_POST['id']??0),(int)$ctx['user']['id'],($_POST['confirmed']??'')==='1');
 elseif($action==='delete')$db->prepare('DELETE FROM social_curation WHERE tenant_id=? AND brand_id=? AND id=? AND completed_at IS NULL')->execute([$tenant,$brand,(int)($_POST['id']??0)]);
 else throw new InvalidArgumentException('Acción no válida.');
 header('Location: curation.php?brand='.$brand.'&view='.$view);exit;
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar la referencia.';}
}
$rows=$brand?curation_rows($db,$tenant,$brand):[];
if($view==='shares')$rows=array_values(array_filter($rows,static fn($r)=>in_array($r['status'],['native_share','pending'],true)));
$tz=new DateTimeZone('Europe/Madrid');
$labels=['pending'=>'Por revisar','inspiration'=>'Inspiración aprobada','native_share'=>'Compartir desde la red','rejected'=>'Descartada'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Curación editorial · Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="curation.css"><script src="studio.js?v=27" defer></script></head><body><main class="campaign-workspace curation"><?=auth_banner($db)?><header><small>INVESTIGACIÓN · POR MARCA</small><h1><?=$view==='shares'?'Propuestas de republicación':'Curación editorial'?></h1><p>Referencias de tu nicho para inspirar publicaciones originales o compartir mediante la función oficial de cada red.</p><a href="research.php">Investigación</a> · <a href="social.php">Observatorio social</a></header>
<nav aria-label="Tipo de propuestas"><a href="proposals.php?brand=<?=$brand?>">Contenido original</a> · <a href="curation.php?brand=<?=$brand?>&amp;view=shares" <?=$view==='shares'?'aria-current="page"':''?>>Republicaciones</a> · <a href="curation.php?brand=<?=$brand?>" <?=$view==='references'?'aria-current="page"':''?>>Referencias</a></nav><form method="get" class="curation-form"><input type="hidden" name="view" value="<?=h($view)?>"><label>Marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Seleccionar</button></form>
<?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?>
<?php if($editable&&$brand):?><section><h2>Añadir referencia</h2><form method="post" class="curation-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="action" value="add"><label>Enlace original<input name="url" type="url" maxlength="500" required></label><label>Formato<select name="format"><option value="post">Post</option><option value="reel">Reel</option><option value="carousel">Carrusel</option><option value="story">Story</option></select></label><label>Autor o perfil<input name="author" maxlength="120" required></label><label>Qué funciona y por qué (observación propia)<textarea name="notes" maxlength="600" required rows="3"></textarea></label><button>Guardar para revisar</button></form></section><?php endif;?>
<p>Una publicación pública no concede derechos de descarga, adaptación ni redistribución. El estado «Compartir desde la red» es una tarea manual, no un envío ni una autorización legal. Comprueba en la red original que se permite compartir.</p>
<div class="curation-grid"><?php foreach($rows as $r):?><article id="reference-<?=(int)$r['id']?>"><small><?=h($r['platform'])?> · <?=h($r['content_format'])?> · <?=h($labels[$r['status']]??'Por revisar')?></small><h2><?=h($r['author'])?></h2><p><?=h($r['notes'])?></p><a href="<?=h($r['url'])?>" target="_blank" rel="noopener noreferrer">Abrir publicación original ↗</a><?php if($editable&&!$r['completed_at']):?><form method="post" class="curation-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><label>Revisión<select name="status"><?php foreach($labels as $k=>$label):?><option value="<?=h($k)?>" <?=$r['status']===$k?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label><button name="action" value="review">Guardar revisión</button><button name="action" value="delete" class="secondary">Eliminar</button></form><?php endif;?>
<?php if($r['completed_at']):?><p>Compartido manualmente según confirmación del operador; no verificado por API.</p>
<?php elseif($r['status']==='native_share'):?>
<p><?=$r['scheduled_at']?'Previsto: '.h((new DateTimeImmutable($r['scheduled_at'],new DateTimeZone('UTC')))->setTimezone($tz)->format('d/m/Y H:i')):'Pendiente de planificar'?> · Compartir manualmente en la red de origen.</p>
<?php if($editable):?><form method="post" class="curation-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="schedule"><label>Fecha y hora (Europe/Madrid)<input name="when" type="datetime-local" required></label><label><input type="checkbox" name="confirmed" value="1" required> He comprobado que se permite compartir mediante la función nativa.</label><button>Planificar en calendario</button></form>
<?php if($r['scheduled_at']):?><form method="post" class="curation-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="complete"><label><input type="checkbox" name="confirmed" value="1" required> Ya he compartido esta pieza en la red.</label><button>Confirmar republicación manual</button></form><?php endif;endif;endif;?></article><?php endforeach;?></div><?php if(!$rows):?><p>No hay referencias para esta marca. Añade publicaciones relevantes para iniciar el repertorio.</p><?php endif;?></main></body></html>
