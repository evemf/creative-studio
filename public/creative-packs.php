<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CreativePacks.php';
require_once __DIR__.'/../src/DesignProposals.php';
require_once __DIR__.'/../src/DirectProduction.php';
require_once __DIR__.'/../src/PersonalVoice.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$uid=(int)$ctx['user']['id'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
header("Content-Security-Policy: default-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
require_once __DIR__.'/../src/WorkspaceScope.php';
$examples=creative_pack_examples();$style=(string)($_POST['style']??$_GET['style']??'editorial_series');if(!isset($examples[$style]))$style='editorial_series';
$q=$db->prepare('SELECT id,name,context FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();$ids=array_map('intval',array_column($brands,'id'));$brand=(int)($_POST['brand']??$_GET['brand']??($ids[0]??0));if(!in_array($brand,$ids,true))$brand=$ids[0]??0;
$values=$examples[$style]+['social_caption'=>'','hashtags'=>'','visual'=>'','image_mode'=>'none'];$network='instagram';$error='';$language='es';$photo=0;$topic='';$preview='';
$q=$db->prepare("SELECT id,brand_id,original_name FROM brand_resources WHERE tenant_id=? AND mime IN ('image/jpeg','image/png') ORDER BY id DESC LIMIT 200");$q->execute([$tenant]);$photos=$q->fetchAll();
if(isset($_GET['brief'])){
 $q=$db->prepare('SELECT brand_id,brief FROM design_briefs WHERE id=? AND tenant_id=?');$q->execute([(int)$_GET['brief'],$tenant]);if($row=$q->fetch()){
  $b=json_decode($row['brief'],true)?:[];$brand=(int)$row['brand_id'];$network=$b['platform']??'instagram';
  if(isset($examples[$b['pack_style']??'']))$style=$b['pack_style'];
  foreach(['headline','body','points','cta','offer','kicker'] as $k)if(isset($b[$k]))$values[$k]=$b[$k];$photo=(int)($b['photos'][0]??0);
 }
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Sesión caducada. Recarga la página.');
  $output=(string)($_POST['output']??'');if(!in_array($output,['suggest','preview'],true)&&!in_array((int)($_POST['brand']??0),$ids,true))throw new InvalidArgumentException('Selecciona una marca para guardar una pieza.');
  foreach(['headline','body','points','cta','offer','kicker'] as $k){if(!is_string($_POST[$k]??null))throw new InvalidArgumentException('Texto no válido');$values[$k]=$_POST[$k];}
  $network=(string)($_POST['network']??'');studio_network($network);$language=(string)($_POST['language']??'es');
  $topic=trim((string)($_POST['topic']??''));foreach(['social_caption','hashtags','visual','image_mode'] as $k)$values[$k]=(string)($_POST[$k]??'');$values['content_language']=$language;
  if(!in_array($language,['ca','es','en','fr'],true))throw new InvalidArgumentException('Idioma no válido.');
  if($output==='suggest'){$selected=[];foreach($brands as $br)if((int)$br['id']===$brand)$selected=$br;$values=array_replace($values,creative_pack_ai_copy($db,studio_config(),$tenant,$style,$network,$language,$topic,$selected));}
  if(in_array($output,['suggest','preview'],true)){$values['photos']=[];$sample=creative_pack_sample($style,$values);$preview=bin2hex(random_bytes(8));$_SESSION['creative_pack_preview']=['key'=>$preview,'document'=>$sample];}
  else {
  if(!in_array($output,['carousel','post','story','reel','reel_short','narrated'],true))throw new InvalidArgumentException('Formato no disponible.');
  $format=match($output){'carousel'=>'carousel','story'=>'story','post'=>studio_network_default($network,'portrait'),default=>studio_network_default($network,'portrait')};
  $photo=in_array($style,['promo_series','editorial_series'],true)?(int)($_POST['photo']??0):0;
  if($photo){$q=$db->prepare("SELECT id FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");$q->execute([$photo,$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('La fotografía no pertenece a esta marca.');}
  $values['photos']=$photo?[$photo]:[];$b=creative_pack_brief($values,$style,$network,$format);$b['social_caption']=studio_network_editorial_caption($network,creative_pack_copy($b),$values['hashtags']);$config=studio_config();if($b['image_mode']==='generate'&&in_array($output,['reel','reel_short'],true))throw new InvalidArgumentException('Genera la imagen en el editor gráfico antes de usarla en vídeo.');if($b['image_mode']==='generate'&&!design_engine_available($db,$config))throw new InvalidArgumentException('Motor de imagen no disponible.');
  if(in_array($output,['reel','reel_short'],true)){
   $doc=creative_pack_reel($b,brand_kit($db,$tenant,$brand),$output==='reel_short'?10:30);
   $db->beginTransaction();try{
    $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results,status,stage) VALUES(?,?,?,?,'manual',9)")->execute([$tenant,$brand,$b['headline'],json_encode(['copy'=>['caption'=>$doc['caption']],'pack'=>$style],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    $id=(int)$db->lastInsertId();$db->prepare('INSERT INTO creative_projects(job_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$id,$tenant,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    audit($db,$uid,$tenant,'pack.reel','job:'.$id,['style'=>$style,'platform'=>$network]);$db->commit();
   }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
   header('Location: reel.php?id='.$id);exit;
  }
  if($output==='narrated'){
   $personal=($_POST['voice']??'')==='personal';if($personal){$v=personal_voice_status($db,$tenant,$uid);if(!$v['ok'])throw new InvalidArgumentException($v['reason']);}
   $plan=creative_pack_auto_plan($b,$language,$personal);$id=production_create($db,$tenant,$brand,$uid,$plan);
   header('Location: assistant.php?order='.$id.'#order');exit;
  }
  // Internal format vertical_carousel is mapped only once at the network boundary.
// nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string -- not SQL: a Location redirect to a fixed internal page with an integer id returned by the server.
  $id=design_brief_create($db,$config,$tenant,$brand,$uid,$b+['reuse_only'=>$b['image_mode']!=='generate']);header('Location: graphic-create.php?brief='.$id);exit;
  }
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo crear el contenido. Comprueba el registro del servidor.';error_log('creative-packs: '.get_class($e));}
}
$points=is_array($values['points'])?implode("\n",$values['points']):$values['points'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Colecciones creativas · Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=11"><link rel="stylesheet" href="creative-workspace-v3.css"><link rel="stylesheet" href="creative-packs.css?v=1"><script src="studio.js" defer></script><script src="creative-packs.js?v=2" defer></script></head><body class="creative-workspace"><main><?=auth_banner($db)?>
<header class="cw-header"><div><a href="proposals.php">← Propuestas</a><h1>Colecciones creativas</h1><p>Diseña una historia visual para redes: carrusel, post, story o reel. Las pizarras son solo un estilo de tutorial.</p></div></header>
<?php if($error):?><p role="alert" class="pack-error"><?=h($error)?></p><?php endif;?>
<nav class="pack-choices" aria-label="Colección"><?php foreach($examples as $key=>$ex):?><a href="creative-packs.php?style=<?=h($key)?>&amp;brand=<?=$brand?>" <?=$style===$key?'aria-current="page"':''?>><?=h($ex['name'])?></a><?php endforeach;?></nav>
<div class="pack-layout"><section class="pack-showcase"><h2>Vista de la colección</h2><p><?=$preview?'Vista de tus textos (paleta de ejemplo; sin generar imágenes).':'Ejemplo editable, no una publicación generada.'?></p><div class="pack-board"><div class="pack-phone"><div class="pack-phone-head">9:41 · Instagram</div><div class="pack-account">Tu marca · Vista de ejemplo</div><img src="pack-preview.php?style=<?=h($style)?>&amp;page=0<?= $preview?'&amp;preview='.h($preview):''?>" alt="Portada de ejemplo"><div class="pack-phone-foot">♡　　▢　　↗</div></div><div class="pack-pages"><?php for($i=1,$total=$preview?count($sample['pages']):5;$i<$total;$i++):?><figure><img loading="lazy" src="pack-preview.php?style=<?=h($style)?>&amp;page=<?=$i?><?= $preview?'&amp;preview='.h($preview):''?>" alt="Página de ejemplo <?=$i+1?>"><figcaption><?=$i+1?> / <?=$total?></figcaption></figure><?php endfor;?></div></div><small>La muestra no se publica: los textos, colores y elementos del diseño final son editables.</small></section>
<section class="pack-form"><h2>Adapta la idea</h2><?php if(!$brands):?><p>Explora y modifica sin marca. Para guardar una pieza privada, <a href="brand.php">configura una marca</a>.</p><?php endif;?><form method="post" id="pack-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="style" value="<?=h($style)?>">
<div class="pack-fields"><label>Marca<select name="brand"><?php if(!$brands):?><option value="0">Sin marca · inspiración</option><?php endif;?><?php foreach($brands as $br):?><option value="<?=(int)$br['id']?>" <?=$brand===(int)$br['id']?'selected':''?>><?=h($br['name'])?></option><?php endforeach;?></select></label><label>Red de destino<select name="network"><?php foreach(STUDIO_NETWORK_PROFILES as $k=>$p):?><option value="<?=h($k)?>" <?=$network===$k?'selected':''?>><?=h($p['name'])?></option><?php endforeach;?></select></label></div>
<label>Tema u objetivo<input name="topic" maxlength="500" value="<?=h($topic)?>" placeholder="Ej. Cómo elegir un café de especialidad"></label><label>Idioma<select name="language"><?php foreach(['es'=>'Castellano','ca'=>'Català','en'=>'English','fr'=>'Français'] as $k=>$l):?><option value="<?=$k?>" <?=$language===$k?'selected':''?>><?=h($l)?></option><?php endforeach;?></select></label><button name="output" value="suggest" formnovalidate>Proponer textos y hashtags con IA</button><small>Motor de texto propio. No se publica ni se solicita GPU.</small><label>Gancho de apertura<input name="headline" maxlength="120" required value="<?=h($values['headline'])?>"></label><label>Antetítulo<input name="kicker" maxlength="40" value="<?=h($values['kicker'])?>"></label><label>Texto de apoyo<textarea name="body" maxlength="400" rows="2"><?=h($values['body'])?></textarea></label><label>Ideas o pasos (uno por línea)<textarea name="points" rows="4" required><?=h($points)?></textarea></label>
<div class="pack-fields"><label>Llamada a la acción<input name="cta" maxlength="40" value="<?=h($values['cta'])?>"></label><?php if($style==='promo_series'):?><label>Oferta real (opcional)<input name="offer" maxlength="16" value="<?=h($values['offer'])?>"></label><?php else:?><input type="hidden" name="offer" value=""><?php endif;?></div>
<?php if(in_array($style,['promo_series','editorial_series'],true)):?><label>Fotografía de la marca (opcional)<select name="photo"><option value="0">Composición gráfica sin foto</option><?php foreach($photos as $ph):?><option data-brand="<?=(int)$ph['brand_id']?>" value="<?=(int)$ph['id']?>" <?=$photo===(int)$ph['id']?'selected':''?>><?=h($ph['original_name'])?></option><?php endforeach;?></select></label><small>Reutiliza una fotografía de la marca.</small><?php endif;?><?php if($style==='editorial_series'):?><label>Imagen de portada<select name="image_mode"><option value="none">Composición gráfica</option><option value="brand" <?=$values['image_mode']==='brand'?'selected':''?>>Reutilizar foto seleccionada</option><option value="generate" <?=$values['image_mode']==='generate'?'selected':''?>>Generar con IA (post, story o carrusel)</option></select></label><?php endif;?><label>Dirección visual<textarea name="visual" maxlength="500" rows="2"><?=h($values['visual'])?></textarea></label><label>Texto de la publicación<textarea name="social_caption" maxlength="2200" rows="4"><?=h($values['social_caption'])?></textarea></label><label>Hashtags relevantes<input name="hashtags" maxlength="400" value="<?=h($values['hashtags'])?>"></label><p class="pack-hint"><?=h(studio_network_copy_hint($network))?> · Los hashtags son sugerencias, no garantizan alcance.</p><button name="output" value="preview">Actualizar vista previa</button><h3>¿Qué quieres crear?</h3><div class="pack-output"><button name="output" value="carousel">Carrusel editable</button><button name="output" value="post">Post editable</button><button name="output" value="story">Story editable</button><button name="output" value="reel">Reel editable · 30 s</button><?php if($style==='airport_board'):?><button name="output" value="reel_short">Reel editable · 10 s (2 × 5 s)</button><?php endif;?></div><?php if($style==='airport_board'):?><small>Para el reel de 10 s, escribe exactamente dos ideas de hasta 90 caracteres, una por línea. El fondo permanece fijo y cada idea dura 5 segundos.</small><?php endif;?><p class="pack-hint" id="pack-network-note">Los formatos disponibles dependen de la red. Cada acción crea una pieza nueva sin publicar nada.</p>
<?php if($style==='whiteboard'):?><details><summary>Producción automática con voz y subtítulos</summary><p>Renderizado en el servidor. La duración real depende de la locución; el objetivo es 30 segundos. No se solicita GPU facturable.</p><div class="pack-fields"><label>Voz<select name="voice"><option value="default">Voz del sistema</option><option value="personal">Veu Eveliax · català (si autorizada)</option></select></label></div><button name="output" value="narrated">Encolar vídeo narrado</button></details><?php endif;?>
</form></section></div></main></body></html>
