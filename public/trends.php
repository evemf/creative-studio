<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/DirectProduction.php';
require_once __DIR__.'/../src/ViralProduction.php';
require_once __DIR__.'/../src/Agents/SocialPractice.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; img-src 'self'; media-src 'self'; form-action 'self'; frame-ancestors 'none'");
$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$c=studio_config();$error='';$results=null;$plan=null;$measured=null;
$network='all';$query='';$url='';$notes='';$topic='';$language='es';$duration=15;$brand=0;$resource=0;
$s=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');$s->execute([$tenant]);$brands=$s->fetchAll();
$s=$db->prepare("SELECT r.id,r.brand_id,r.original_name FROM brand_resources r JOIN brands b ON b.id=r.brand_id AND b.tenant_id=r.tenant_id WHERE r.tenant_id=? AND r.mime='video/mp4' ORDER BY r.id DESC LIMIT 200");$s->execute([$tenant]);$videos=$s->fetchAll();
$names=array_column($brands,'name','id');
if(count($brands)===1){$brand=(int)$brands[0]['id'];$language=content_language_resolve(brand_profile($db,$tenant,$brand));}
if(is_string($_GET['url']??null))$url=viral_watch_url($_GET['url'])??'';
$project=isset($_GET['project'])?viral_project_get($db,$tenant,(int)$_GET['project']):null;
if($project&&!isset($names[$project['brand_id']]))$project=null;
if(isset($_GET['project'])&&!$project){http_response_code(404);$error='Análisis no disponible.';}

if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('Sesión caducada.');}
 try{
  $action=$_POST['action']??'';
  if($action==='search'){
   $query=viral_text($_POST['query']??null,120);$network=viral_text($_POST['network']??null,20);
   $yt=$network==='youtube'&&($c['viral_youtube_quota_only']??false)===true&&!empty($c['viral_youtube_api_key']);
   if($yt){
    $cacheKey=hash('sha256',$query);$ck='viral_yt_'.$tenant.'_'.(int)$ctx['user']['id'];$cached=$_SESSION[$ck]??null;
    if(is_array($cached)&&($cached['key']??null)===$cacheKey&&($cached['time']??0)>time()-600)$results=$cached['results'];
    else{if(is_array($cached)&&($cached['time']??0)>time()-30)throw new InvalidArgumentException('Espera 30 segundos entre búsquedas de YouTube.');$_SESSION[$ck]=['key'=>'','time'=>time(),'results'=>[]];$results=viral_youtube_search($c,$query);$_SESSION[$ck]=['key'=>$cacheKey,'time'=>time(),'results'=>$results];}
   }else $results=viral_search($c,$query,$network);
  }elseif($action==='select'){
   $url=viral_watch_url(viral_text($_POST['url']??null,1000))??throw new InvalidArgumentException('Enlace no válido.');
  }elseif($action==='analyze'){
   $brand=(int)($_POST['brand']??0);$resource=(int)($_POST['resource']??0);$url=is_string($_POST['url']??null)?mb_substr($_POST['url'],0,1000):'';$topic=is_string($_POST['topic']??null)?mb_substr($_POST['topic'],0,300):'';$notes=is_string($_POST['notes']??null)?mb_substr($_POST['notes'],0,1800):'';$language=is_string($_POST['language']??null)?$_POST['language']:'es';$duration=(int)($_POST['duration']??15);
   $id=viral_project_enqueue($db,$tenant,$brand,(int)$ctx['user']['id'],$_POST);
   header('Location: trends.php?project='.$id.'#analysis');exit;
  }elseif($action==='delete'){
   $id=(int)($_POST['project']??0);$r=viral_project_get($db,$tenant,$id);if(!$r||!isset($names[$r['brand_id']]))throw new InvalidArgumentException('Análisis no disponible.');
   if(viral_orders($db,$tenant,$id))throw new InvalidArgumentException('Conserva este análisis: tiene producciones asociadas.');
   $s=$db->prepare("DELETE FROM viral_projects WHERE id=? AND tenant_id=? AND status IN ('ready','failed','queued') AND lease_token IS NULL");$s->execute([$id,$tenant]);if(!$s->rowCount())throw new InvalidArgumentException('El análisis está ejecutándose.');
   header('Location: trends.php');exit;
  }elseif(in_array($action,['prepare','save'],true)){
   $id=(int)($_POST['project']??0);$r=viral_project_get($db,$tenant,$id);if(!$r||$r['status']!=='ready'||!isset($names[$r['brand_id']]))throw new InvalidArgumentException('Análisis no disponible.');
   $in=json_decode($r['input'],true,32,JSON_THROW_ON_ERROR);$p=json_decode($r['plan'],true,32,JSON_THROW_ON_ERROR);
   $p['concept']=viral_text($_POST['concept']??null,500);$p['caption']=viral_text($_POST['caption']??null,500);$p['direction']=viral_text($_POST['direction']??null,500);
   $p['image_prompt']=viral_text($_POST['image_prompt']??null,900);$p['video_prompt']=viral_text($_POST['video_prompt']??null,700);
   $submitted=$_POST['scenes']??[];if(!is_array($submitted)||count($submitted)!==count($p['scenes']))throw new InvalidArgumentException('Escenas no válidas.');
   foreach($p['scenes'] as $i=>&$scene){$e=$submitted[$i]??[];foreach(['visual'=>300,'motion'=>200,'overlay'=>100,'narration'=>250] as $k=>$max)$scene[$k]=viral_text($e[$k]??null,$max,in_array($k,['visual','motion'],true));}unset($scene);
   $p['storyboard']=mb_substr(implode("\n",array_map(static fn($scene)=>$scene['start'].'–'.($scene['start']+$scene['seconds']).' s: '.$scene['visual'].' · '.$scene['motion'],$p['scenes'])),0,1400);
   $s=$db->prepare("UPDATE viral_projects SET plan=? WHERE id=? AND tenant_id=? AND status='ready'");$s->execute([json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id,$tenant]);
   if($action==='save'){header('Location: trends.php?project='.$id.'#analysis');exit;}
   $brand=(int)$r['brand_id'];$cfg=$c;$cfg['_user']=(int)$ctx['user']['id'];
   $plan=viral_make_production_plan($db,$cfg,$tenant,$brand,$id,$in,$p);
   $_SESSION['production_plan_'.$tenant.'_'.(int)$ctx['user']['id']]=['token'=>bin2hex(random_bytes(16)),'brand'=>$brand,'plan'=>$plan];header('Location: assistant.php#plan');exit;
  }elseif($action==='editor'){
   $id=(int)($_POST['project']??0);$r=viral_project_get($db,$tenant,$id);if(!$r||!isset($names[$r['brand_id']]))throw new InvalidArgumentException('Análisis no disponible.');
   $job=viral_open_editor($db,$c,$tenant,$id,(int)($_POST['order']??0),(int)$ctx['user']['id']);header('Location: reel.php?id='.$job);exit;
  }elseif($action==='retry_analysis'){
   $id=(int)($_POST['project']??0);$r=viral_project_get($db,$tenant,$id);if(!$r||!isset($names[$r['brand_id']]))throw new InvalidArgumentException('Análisis no disponible.');
   $db->beginTransaction();try{
    $s=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Cliente no disponible.');
    $s=$db->prepare("SELECT COUNT(*) FROM viral_projects WHERE tenant_id=? AND status IN ('queued','running')");$s->execute([$tenant]);if((int)$s->fetchColumn()>=3)throw new InvalidArgumentException('Hay tres análisis pendientes.');
    $s=$db->prepare("UPDATE viral_projects SET status='queued',stage='measure',evidence=NULL,error=NULL,plan=NULL WHERE id=? AND tenant_id=? AND status='failed' AND lease_token IS NULL AND updated_at<=UTC_TIMESTAMP()-INTERVAL 1 MINUTE");$s->execute([$id,$tenant]);if(!$s->rowCount())throw new InvalidArgumentException('Espera al menos un minuto antes de reintentar.');
    $db->commit();
   }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
   header('Location: trends.php?project='.$id.'#analysis');exit;
  }else throw new InvalidArgumentException('Acción no válida.');
 }catch(InvalidArgumentException $e){$error=$e->getMessage();}catch(Throwable $e){$error='No se pudo completar la operación. Revisa SearXNG, FFmpeg o los modelos propios autorizados y vuelve a intentarlo.';error_log('ViralRadar: '.get_class($e));}
}
$s=$db->prepare('SELECT id,brand_id,stage,status,created_at,input FROM viral_projects WHERE tenant_id=? ORDER BY id DESC LIMIT 30');$s->execute([$tenant]);$history=$s->fetchAll();
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Radar viral</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="generate.css"><script src="studio.js?v=24" defer></script></head><body><main><?=auth_banner($db)?><header><small>INVESTIGACIÓN Y CREACIÓN</small><h1>Radar viral</h1><p>Descubre referencias y transforma su fórmula creativa en un reel original para tu marca.</p><nav class="generation-actions"><a href="assistant.php">Asistente creativo</a><a href="resources.php">Biblioteca</a><a href="social.php">Observatorio social</a></nav></header>
<?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?>
<div class="generation-layout"><section><h2>1. Encuentra una referencia</h2><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><label>Tema o búsqueda<input name="query" maxlength="120" required value="<?=h($query)?>" placeholder="Curiosidades históricas, animación..."></label><label>Red<select name="network"><?php foreach(['all'=>'Todas','youtube'=>'YouTube','instagram'=>'Instagram','tiktok'=>'TikTok'] as $k=>$label):?><option value="<?=h($k)?>" <?=$network===$k?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></label><button name="action" value="search">Buscar vídeos</button></form>
<p>SearXNG encuentra referencias públicas sin métricas verificadas. Si administración ha activado la API oficial de YouTube, el filtro YouTube muestra vídeos cortos de los últimos 30 días ordenados por reproducciones medias diarias; es un indicador de alcance, no una garantía de viralidad. No se descargan vídeos de terceros.</p>
<?php if($results!==null&&!$results):?><p role="status">No hay referencias indexadas. Pega un enlace o consulta las fuentes oficiales.</p><?php endif;?>
<?php foreach($results??[] as $r):?><article><strong><?=h($r['title']?:'Vídeo')?></strong><p><?=h($r['note'])?></p><?php if($r['metrics_verified']):?><small><?=number_format($r['views'],0,',','.')?> reproducciones · ≈ <?=number_format($r['views_per_day'],0,',','.')?>/día · publicado <?=h($r['published'])?> · API oficial, consultado <?=h($r['observed_at'])?></small><?php else:?><small>Viralidad no verificada</small><?php endif;?><p><a href="<?=h($r['url'])?>" target="_blank" rel="noopener noreferrer">Ver vídeo original</a></p><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="url" value="<?=h($r['url'])?>"><button name="action" value="select">Usar como inspiración</button></form></article><?php endforeach;?>
<details><summary>Fuentes oficiales de tendencias</summary><?php foreach(social_channel_guidance() as $n=>$g):?><p><a href="<?=h($g['source'])?>" target="_blank" rel="noopener noreferrer"><?=h(ucfirst($n))?></a> · <?=h($g['method'])?></p><?php endforeach;?></details></section>
<section><h2>2. Extrae la fórmula y crea tu idea</h2><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><label>Marca<select name="brand" required><option value="">Selecciona una marca</option><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><label>Enlace de referencia (opcional)<input type="url" name="url" maxlength="1000" value="<?=h($url)?>"></label><label>Vídeo autorizado de la biblioteca (opcional)<select name="resource"><option value="0">Sin archivo</option><?php foreach($videos as $v):if(!isset($names[$v['brand_id']]))continue;?><option value="<?=(int)$v['id']?>" <?=$resource===(int)$v['id']?'selected':''?>><?=h($names[$v['brand_id']].' · '.$v['original_name'])?></option><?php endforeach;?></select></label><p><a href="resources.php">Subir un vídeo propio o autorizado</a>. El worker mide el montaje y analiza fotogramas mediante visión propia. Si está autorizada la transcripción, también estudia la voz de los primeros 60 segundos.</p><label><input type="checkbox" name="consent" value="yes"> Tengo permiso para analizar el archivo seleccionado.</label><label>Observaciones (opcionales)<textarea name="notes" rows="4" maxlength="1800" placeholder="Animación 2D, gancho inesperado, cortes rápidos, humor visual..."><?=h($notes)?></textarea></label><label>Tu tema o mensaje (opcional si hay vídeo o notas)<textarea name="topic" maxlength="300" rows="2"><?=h($topic)?></textarea></label><label>Idioma<select name="language"><?php foreach(['ca'=>'Català','es'=>'Castellano','en'=>'English','fr'=>'Français'] as $k=>$v):?><option value="<?=$k?>" <?=$language===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></label><label>Duración<select name="duration"><?php foreach([10,15,20,30] as $v):?><option value="<?=$v?>" <?=$duration===$v?'selected':''?>><?=$v?> segundos</option><?php endforeach;?></select></label><button name="action" value="analyze" <?=!$brands?'disabled':''?>>Analizar y crear guion</button></form></section></div>
<section id="analysis"><h2>3. Tus análisis y guiones</h2>
<?php if($project): $ev=json_decode($project['evidence']??'{}',true)?:[];$p=json_decode($project['plan']??'{}',true)?:[];?>
<article><h3><?=h(viral_stage_label($project['stage']))?> · #<?=(int)$project['id']?></h3>
<?php if(in_array($project['status'],['queued','running'],true)):?><p role="status">El análisis está en la cola de trabajo. Puedes cerrar esta página; el resultado se conserva.</p><a class="button" href="trends.php?project=<?=(int)$project['id']?>#analysis">Actualizar estado</a><?php endif;?>
<?php if($project['error']):?><p role="alert"><?=h($project['error'])?></p><?php endif;?>
<?php if($project['source_url']):?><p><a href="<?=h($project['source_url'])?>" target="_blank" rel="noopener noreferrer">Referencia original</a> · <?=h($ev['link']['title']??'Sin metadatos de contenido')?></p><?php endif;?>
<?php if(isset($ev['technical'])):?><p><?=h((string)$ev['technical']['duration_seconds'])?> s · <?=(int)$ev['technical']['width']?> × <?=(int)$ev['technical']['height']?> · <?=count($ev['technical']['visual_changes_seconds'])?> cambios visuales aproximados</p><?php endif;?>
<p>Visión: <?=($ev['vision']['status']??'')==='observed'?'fotogramas analizados':'sin evidencia visual'?> · Voz: <?=h(['observed'=>'transcripción parcial','no_speech_detected'=>'sin voz detectada','unavailable'=>'no disponible'][$ev['speech']['status']??'']??'no analizada')?></p>
<?php if(isset($ev['vision']['observations'])):?><details><summary>Observaciones visuales</summary><?php foreach($ev['vision']['observations'] as $v):if($v==='')continue;?><p><?=h($v)?></p><?php endforeach;?></details><?php endif;?>
<?php if($project['status']==='ready'):?><h3>Fórmula creativa</h3><p><?=h($p['style'])?></p><p><strong>Gancho:</strong> <?=h($p['hook'])?></p>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="project" value="<?=(int)$project['id']?>"><label>Concepto<textarea name="concept" maxlength="500" required><?=h($p['concept'])?></textarea></label>
<h3>Storyboard editable</h3><?php foreach($p['scenes'] as $i=>$scene):?><fieldset><legend>Escena <?=$i+1?> · <?=$scene['start']?>–<?=$scene['start']+$scene['seconds']?> s</legend><?php foreach(['visual'=>'Imagen y acción','motion'=>'Movimiento y cámara','overlay'=>'Texto en pantalla','narration'=>'Locución'] as $k=>$v):?><label><?=h($v)?><textarea name="scenes[<?=$i?>][<?=$k?>]" maxlength="<?=['visual'=>300,'motion'=>200,'overlay'=>100,'narration'=>250][$k]?>"><?=h($scene[$k])?></textarea></label><?php endforeach;?></fieldset><?php endforeach;?>
<label>Dirección artística<textarea name="direction" maxlength="500" required><?=h($p['direction'])?></textarea></label><label>Texto de publicación y hashtags<textarea name="caption" maxlength="500" required><?=h($p['caption'])?></textarea></label>
<details><summary>Prompts para los motores neuronales</summary><label>Imagen inicial<textarea name="image_prompt" maxlength="900" required><?=h($p['image_prompt'])?></textarea></label><label>Movimiento de la toma principal<textarea name="video_prompt" maxlength="700" required><?=h($p['video_prompt'])?></textarea></label></details>
<p>Se generan tomas independientes para todas las escenas y se preparan en el editor de vídeo, con textos editables y guion de locución. La duración real de cada clip se comprueba antes del montaje.</p><button name="action" value="save" class="secondary">Guardar cambios</button> <button name="action" value="prepare">Preparar todas las tomas</button></form><?php endif;?>
<?php if($project['status']==='failed'):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="project" value="<?=(int)$project['id']?>"><button name="action" value="retry_analysis">Reintentar análisis</button></form><?php endif;?>
<?php if($project['status']==='ready'):?><h3>Producciones de esta referencia</h3><?php foreach(viral_orders($db,$tenant,(int)$project['id']) as $o):?><article><p><strong>Producción #<?=(int)$o['id']?></strong> · <?=(int)$o['ready']?>/<?=(int)$o['total']?> tomas listas<?php if((int)$o['blocked']):?> · <?=(int)$o['blocked']?> requieren revisión<?php endif;?></p><a href="assistant.php?order=<?=(int)$o['id']?>#order">Ver estado y reintentar tomas</a><?php if((int)$o['ready']===(int)$o['total']):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="project" value="<?=(int)$project['id']?>"><input type="hidden" name="order" value="<?=(int)$o['id']?>"><button name="action" value="editor">Abrir montaje editable</button></form><?php endif;?></article><?php endforeach;?><?php endif;?>
<?php if($project['status']!=='running'):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="project" value="<?=(int)$project['id']?>"><button name="action" value="delete" class="secondary">Eliminar análisis</button></form><?php endif;?></article><?php endif;?>
<?php foreach($history as $r):if(!isset($names[$r['brand_id']]))continue;$i=json_decode($r['input'],true)?:[];?><p><a href="trends.php?project=<?=(int)$r['id']?>#analysis">#<?=(int)$r['id']?> · <?=h($i['topic']?:'Referencia audiovisual')?> · <?=h($names[$r['brand_id']])?></a> · <?=h(['queued'=>'En cola','running'=>'En proceso','ready'=>'Listo','failed'=>'Error'][$r['status']]??$r['status'])?></p><?php endforeach;?>
</section></main></body></html>
