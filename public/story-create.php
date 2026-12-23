<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/StoryProposals.php';
require_once __DIR__.'/../src/DesignRender.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
$db=db();$ctx=auth_context($db);if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$error='';
$canEdit=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();
$allowed=array_map('intval',array_column($brands,'id'));
$draft=$_SESSION['story_alternatives']??null;
// The comparison belongs to this session, tenant and an accessible brand; anything else is forgotten.
if(!is_array($draft)||($draft['tenant']??0)!==$tenant||!in_array($draft['brand']??0,$allowed,true))$draft=null;
if(isset($_GET['preview'])){
 $doc=$draft['options'][(int)$_GET['preview']]['document']??null;if(!$doc||!hash_equals((string)$draft['key'],(string)($_GET['k']??''))){http_response_code(404);exit;}
 $brand=(int)$draft['brand'];session_write_close();
 try{$bytes=studio_cached_png(hash('sha256','story|'.$tenant.'|'.$brand.'|'.json_encode($doc)).'.png',static function()use($db,$tenant,$brand,$doc):string{$r=new DesignRenderer(design_media_resolver($db,$tenant,$brand));$im=$r->page($doc,0,540,2);try{return $r->encode($im,'png');}finally{imagedestroy($im);}});
  header('Cache-Control: private, max-age=3600');studio_raster_response($bytes,'image/png');}catch(Throwable $e){error_log('Story preview: '.get_class($e));http_response_code(404);}
 exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 auth_require_role($db,'editor');if(!hash_equals($csrf,(string)($_POST['csrf']??''))){http_response_code(403);exit;}
 try{
  $action=(string)($_POST['action']??'compose');
  if($action==='choose'){
   $pick=$draft['options'][(int)($_POST['option']??-1)]??null;
   if(!$pick||!hash_equals((string)$draft['key'],(string)($_POST['key']??'')))throw new InvalidArgumentException('Estas propuestas ya no están disponibles. Vuelve a prepararlas.');
   $db->beginTransaction();
   $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$draft['brand'],$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
   if($draft['resource']){$q=$db->prepare("SELECT id FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? FOR UPDATE");$q->execute([$draft['resource'],$tenant,$draft['brand']]);if(!$q->fetchColumn())throw new InvalidArgumentException('La imagen elegida ya no está disponible.');}
   $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) VALUES(?,?,?,'instagram','story','draft')")->execute([$tenant,$draft['brand'],$draft['text']]);$id=(int)$db->lastInsertId();
   $db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$id,$tenant,json_encode($pick['document'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
   $db->commit();unset($_SESSION['story_alternatives']);header('Location: design.php?id='.$id);exit;
  }
  $brand=(int)($_POST['brand']??0);$resource=(int)($_POST['resource']??0);$text=trim((string)($_POST['text']??''));
  if(!in_array($brand,$allowed,true))throw new InvalidArgumentException('Marca no disponible');
  if($resource){$q=$db->prepare("SELECT id FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");$q->execute([$resource,$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Selecciona una imagen de tu marca.');}
  $same=$draft&&$draft['brand']===$brand&&$draft['resource']===$resource&&$draft['text']===$text;$round=$same?($draft['round']+1)%50:0;
  $history=array_merge($same?array_column($draft['options'],'family'):[],composition_design_history($db,$tenant,$brand));
  $options=story_alternatives(brand_visual_kit($db,$tenant,$brand),$text,$resource,design_media_resolver($db,$tenant,$brand),$history,$round);
  if(!$options)throw new InvalidArgumentException('No hemos encontrado una composición legible para este mensaje. Acórtalo un poco o prueba otra imagen.');
  $_SESSION['story_alternatives']=['key'=>bin2hex(random_bytes(12)),'tenant'=>$tenant,'brand'=>$brand,'resource'=>$resource,'text'=>$text,'round'=>$round,'options'=>$options];
  studio_local_redirect('story-create.php',['brand'=>$brand],'propuestas');
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se ha podido preparar la story. Inténtalo de nuevo.';if(!$e instanceof InvalidArgumentException)error_log('Story create: '.$e->getMessage());}
}
$selected=(int)($_POST['brand']??$_GET['brand']??$draft['brand']??($allowed[0]??0));if(!in_array($selected,$allowed,true))$selected=$allowed[0]??0;
if($draft&&$draft['brand']!==$selected)$draft=null;
$q=$db->prepare("SELECT r.id,r.brand_id,r.original_name FROM brand_resources r JOIN brands b ON b.id=r.brand_id AND b.tenant_id=r.tenant_id WHERE r.tenant_id=? AND ".workspace_public_brand_sql('b')." AND r.mime IN ('image/jpeg','image/png') AND COALESCE(r.provenance,'') NOT LIKE '%\"scene_plate\"%' ORDER BY r.id DESC LIMIT 200");$q->execute([$tenant]);$images=$q->fetchAll();
$text=(string)($_POST['text']??$draft['text']??'');$photo=(int)($_POST['resource']??$draft['resource']??0);
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Crear story · Eveliax Studio</title><link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="story-create.css?v=2"><script src="studio.js?v=24" defer></script><script src="story-create.js?v=2" defer></script></head><body><main class="story-page" data-workspace-brand="<?=$selected?>"><?=auth_banner($db)?>
<header><h1>Crear story</h1><p>Escribe el mensaje y compara tres composiciones con la identidad de tu marca. La que elijas se abre en el editor, sin consumir créditos.</p></header>
<?php if($error):?><p class="notice error" role="alert"><?=h($error)?></p><?php endif;?>
<?php if(!$brands):?><section class="story-start"><h2>Primero, tu marca</h2><p>Con los colores, la tipografía y el tono de tu marca podremos componer stories propias.</p><a class="button" href="brand.php">Crear mi marca</a></section><?php elseif(!$canEdit):?><p>Tu acceso es de consulta. Pide a quien administra el espacio permiso para crear contenido.</p><?php else:?>
<div class="story-flow"><form method="post" class="story-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="compose">
<label>Marca<select name="brand" id="story-brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=(int)$b['id']===$selected?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label>
<label>Mensaje<textarea name="text" id="story-text" maxlength="180" rows="4" required aria-describedby="story-count"><?=h($text)?></textarea></label><p class="story-hint"><span id="story-count">Hasta 180 caracteres.</span> Si escribes dos frases, la primera será el titular.</p>
<label>Imagen<select name="resource" id="story-resource"><option value="0">Sin fotografía: formas y tipografía de la marca</option><?php foreach($images as $i):?><option data-brand="<?=(int)$i['brand_id']?>" value="<?=(int)$i['id']?>" <?=(int)$i['id']===$photo?'selected':''?>><?=h($i['original_name'])?></option><?php endforeach;?></select></label>
<img id="story-photo" class="story-photo" hidden alt="Imagen seleccionada"><p class="story-hint"><a href="resources.php">Subir una imagen</a></p>
<button><?=$draft?'Preparar otras tres':'Ver tres propuestas'?></button></form>
<section class="story-options" id="propuestas" aria-label="Propuestas"><?php if($draft):?><div class="story-grid"><?php foreach($draft['options'] as $i=>$o):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="choose"><input type="hidden" name="key" value="<?=h($draft['key'])?>"><input type="hidden" name="option" value="<?=$i?>"><figure><img src="story-create.php?preview=<?=$i?>&amp;k=<?=h($draft['key'])?>" width="540" height="960" alt="Propuesta <?=$i+1?>: <?=h($draft['text'])?>"><figcaption><?=h($o['label'])?></figcaption></figure><button class="secondary" aria-label="Usar la propuesta <?=$i+1?>">Usar esta</button></form><?php endforeach;?></div><?php else:?><div class="story-start"><h2>Aquí verás tus propuestas</h2><p>Cada una tendrá una estructura distinta, dentro de la zona segura de las stories.</p></div><?php endif;?></section></div><?php endif;?></main></body></html>
