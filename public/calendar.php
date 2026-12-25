<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Campaigns.php';
require_once __DIR__.'/../src/Editorial.php';
require_once __DIR__.'/../src/CalendarView.php';
require_once __DIR__.'/../src/SocialCuration.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){http_response_code(403);exit;}
$tenant=(int)$ctx['tenant'];$canEdit=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']??'']??0)>=ROLES['editor'];
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$tz=new DateTimeZone('Europe/Madrid');$utc=new DateTimeZone('UTC');
$today=(new DateTimeImmutable('now',$tz))->format('Y-m-d');
$view=$_GET['view']??'month';if(!in_array($view,['year','month','week','day'],true))$view='month';
$date=$_GET['date']??$today;$anchor=is_string($date)?DateTimeImmutable::createFromFormat('!Y-m-d',$date,$tz):false;
if(!$anchor||$anchor->format('Y-m-d')!==$date){http_response_code(400);exit('Fecha no válida');}
$start=match($view){'year'=>$anchor->setDate((int)$anchor->format('Y'),1,1),'month'=>$anchor->modify('first day of this month'),'week'=>$anchor->modify('monday this week'),default=>$anchor};
$step=match($view){'year'=>'1 year','month'=>'1 month','week'=>'7 days',default=>'1 day'};$end=$start->modify('+'.$step);
$categories=editorial_categories();$scope=$_GET['scope']??'ca';if(!in_array($scope,['global','es','ca'],true))$scope='ca';
$category=$_GET['category']??'all';if(!is_string($category)||($category!=='all'&&!isset($categories[$category])))$category='all';
$state=$_GET['state']??'all';$labels=['idea'=>'Propuesta por preparar','draft'=>'Borrador por validar','scheduled'=>'Programada','published'=>'Publicada','sending'=>'Enviando','incident'=>'Incidencia','holiday'=>'Festividad / tradición','observance'=>'Efeméride','custom'=>'Evento propio','share_task'=>'Republicación manual pendiente','share_done'=>'Republicación confirmada manualmente'];
if(!is_string($state)||($state!=='all'&&!isset($labels[$state])))$state='all';
$network=$_GET['network']??'all';if(!in_array($network,['all','instagram','facebook','linkedin','tiktok'],true))$network='all';
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=?'.brand_access_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();$brand=(int)($_GET['brand']??0);if(!in_array($brand,array_map('intval',array_column($brands,'id')),true))$brand=0;
$mode=($_GET['layout']??'')==='expanded'?'expanded':'compact';
$params=['view'=>$view,'date'=>$date,'scope'=>$scope,'category'=>$category,'state'=>$state,'network'=>$network,'brand'=>$brand,'layout'=>$mode];
$url=static fn(array $extra=[])=>'calendar.php?'.http_build_query(array_replace($params,$extra));
$error='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 auth_require_role($db,'editor');if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit;}
 try{
  $action=$_POST['action']??'move';
  if($action==='event'){
   $title=trim((string)($_POST['title']??''));$ed=(string)($_POST['event_date']??'');$valid=DateTimeImmutable::createFromFormat('!Y-m-d',$ed,$tz);
   if(!$valid||$valid->format('Y-m-d')!==$ed||$title===''||mb_strlen($title)>180)throw new InvalidArgumentException('Evento inválido.');
   $db->prepare('INSERT INTO editorial_events(tenant_id,event_date,title) VALUES(?,?,?)')->execute([$tenant,$ed,$title]);
  }elseif($action==='delete_event'){
   $db->prepare('DELETE FROM editorial_events WHERE tenant_id=? AND id=?')->execute([$tenant,(int)($_POST['event_id']??0)]);
  }elseif($action==='move'){
   $raw=$_POST['when']??'';$d=is_string($raw)?DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,$tz):false;
   if(!$d||$d->format('Y-m-d\TH:i')!==$raw||$d<=new DateTimeImmutable('now',$tz))throw new InvalidArgumentException('Selecciona una fecha futura válida.');
   $q=$db->prepare("UPDATE publications p SET scheduled_at=? WHERE id=? AND tenant_id=? AND (status='draft' OR (status='scheduled' AND platform<>'tiktok')) AND NOT EXISTS (SELECT 1 FROM tiktok_dispatch t WHERE t.publication_id=p.id)");
   $q->execute([$d->setTimezone($utc)->format('Y-m-d H:i:s'),(int)($_POST['id']??0),$tenant]);
   if(!$q->rowCount())throw new InvalidArgumentException('Sin cambios o publicación no editable. Los envíos TikTok se gestionan desde su flujo propio.');
  }else throw new InvalidArgumentException('Acción no válida.');
  header('Location: '.$url());exit;
 }catch(InvalidArgumentException $e){$error=$e->getMessage();}
}
$entries=[];$counts=array_fill_keys(array_keys($labels),0);$add=static function(string $day,array $e)use(&$entries,&$counts,$state,$network,$brand):void{
 if($network!=='all'&&!empty($e['networks'])&&!in_array($network,$e['networks'],true))return;
 if($brand&&!empty($e['brand'])&&$brand!==$e['brand'])return;
 $counts[$e['state']]++;
 if($state!=='all'&&$state!==$e['state'])return;
 $entries[$day][]=$e;
};
// Actual publication date for sent posts; planned date for everything else.
$effective="CASE WHEN p.status='published' THEN COALESCE(p.published_at,p.scheduled_at) ELSE p.scheduled_at END";
$previewSql="(SELECT a.id FROM publication_assets a WHERE a.tenant_id=p.tenant_id AND a.publication_id=p.id AND a.mime IN ('image/jpeg','image/png','image/webp') ORDER BY a.position,a.id LIMIT 1)";
$q=$db->prepare("SELECT p.*,b.name,$effective calendar_at,$previewSql preview_id FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.tenant_id=?".brand_access_sql('b')." AND p.status NOT IN ('trashed','purged') AND $effective>=? AND $effective<? ORDER BY calendar_at,p.id");
$q->execute([$tenant,$start->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s')]);
foreach($q as $p){
 $time=(new DateTimeImmutable($p['calendar_at'],$utc))->setTimezone($tz);
 $add($time->format('Y-m-d'),['state'=>calendar_state($p['status']),'label'=>calendar_state_label($p['status']),'title'=>trim((string)$p['caption'])!==''?mb_strimwidth((string)$p['caption'],0,110,'…'):$p['name'].' · '.($p['format']==='story'?'Story':'Sin texto'),'time'=>$time->format('H:i'),'networks'=>[$p['platform']],'brand'=>(int)$p['brand_id'],'brand_name'=>$p['name'],'url'=>$p['status']==='draft'&&$canEdit?'publish-review.php?id='.(int)$p['id']:'journey.php?id='.(int)$p['id'],'id'=>(int)$p['id'],'preview_id'=>(int)$p['preview_id'],'move'=>calendar_can_move($p,$canEdit),'when'=>$time->format('Y-m-d\TH:i')]);
}
foreach(curation_calendar($db,$tenant,$start->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s')) as $r){
 $time=(new DateTimeImmutable($r['scheduled_at'],$utc))->setTimezone($tz);
 $add($time->format('Y-m-d'),['state'=>$r['completed_at']?'share_done':'share_task','label'=>$r['completed_at']?'Confirmada manualmente':'Republicación manual pendiente','title'=>(($r['share_mode']??'native')==='story'?'Story compartida':$r['content_format']).' · '.$r['author'],'time'=>$time->format('H:i'),'networks'=>[$r['platform']],'brand'=>(int)$r['brand_id'],'brand_name'=>$r['name'],'url'=>'curation.php?view=shares&brand='.(int)$r['brand_id'].'#reference-'.(int)$r['id'],'move'=>false]);
}
$prepared=[];try{
 $q=$db->prepare("SELECT m.job_id,m.piece,p.id,p.status,p.scheduled_at,p.platform FROM campaign_piece_publications m JOIN publications p ON p.id=m.publication_id AND p.tenant_id=m.tenant_id WHERE m.tenant_id=?");$q->execute([$tenant]);
 foreach($q as $p)$prepared[$p['job_id'].':'.$p['piece']]=$p;
}catch(PDOException){}
$q=$db->prepare('SELECT s.job_id FROM seasonal_campaign_slots s JOIN seasonal_campaigns c ON c.id=s.campaign_id WHERE c.tenant_id=? AND s.job_id IS NOT NULL');$q->execute([$tenant]);$seasonalJobs=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
$q=$db->prepare("SELECT s.id,s.job_id,s.planned_at,s.title,c.id campaign_id,c.brand_id,c.platforms,b.name brand_name FROM seasonal_campaign_slots s JOIN seasonal_campaigns c ON c.id=s.campaign_id LEFT JOIN brands b ON b.id=c.brand_id AND b.tenant_id=c.tenant_id WHERE c.tenant_id=? AND s.planned_at>=? AND s.planned_at<?");
$q->execute([$tenant,$start->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s')]);
foreach($q as $s){
 $linked=$s['job_id']?($prepared[$s['job_id'].':0']??null):null;
 if($linked&&(!in_array($linked['status'],['cancelled','purged'],true))&&($linked['scheduled_at']||$linked['status']!=='draft'))continue;
 $draft=$linked&&$linked['status']==='draft';
 if($brand&&$brand!==(int)$s['brand_id'])continue;
 $time=(new DateTimeImmutable($s['planned_at'],$utc))->setTimezone($tz);
 $add($time->format('Y-m-d'),['state'=>$draft?'draft':'idea','label'=>$draft?'Borrador por validar':'Propuesta por preparar','title'=>$s['title'],'time'=>$time->format('H:i'),'networks'=>$draft?[$linked['platform']]:(json_decode($s['platforms'],true)?:[]),'brand'=>(int)$s['brand_id'],'brand_name'=>$s['brand_name']??'Sin marca','url'=>$draft?($canEdit?'publish-review.php?id=':'journey.php?id=').(int)$linked['id']:'seasonal-campaigns.php?id='.(int)$s['campaign_id'].'#slot-'.(int)$s['id'],'publication_preview'=>$draft?(int)$linked['id']:0,'move'=>false]);
}
$q=$db->prepare("SELECT id,brand_id,results FROM jobs WHERE tenant_id=?".brand_access_column_sql('brand_id')." AND status NOT IN ('cancelled','failed','published') ORDER BY id DESC");$q->execute([$tenant]);
foreach($q as $job){
 if(isset($seasonalJobs[(int)$job['id']]))continue;
 if($brand&&$brand!==(int)$job['brand_id'])continue;
 foreach(campaign_edit_items($db,$tenant,(int)$job['id'],json_decode($job['results'],true)?:[]) as $i=>$piece){
  $linked=$prepared[$job['id'].':'.$i]??null;
  if($linked&&($linked['scheduled_at']||!in_array($linked['status'],['draft','cancelled'],true)))continue;
  $pd=$piece['date']??'';if(!is_string($pd)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$pd)||$pd<$start->format('Y-m-d')||$pd>=$end->format('Y-m-d'))continue;
  $draft=$linked&&$linked['status']==='draft';
  $add($pd,['state'=>$draft?'draft':'idea','label'=>$draft?'Borrador por validar':'Propuesta por preparar','title'=>$piece['title'],'time'=>'','networks'=>$draft?[$linked['platform']]:array_values(array_filter($piece['platforms']??[],'is_string')),'brand'=>(int)$job['brand_id'],'url'=>$draft?($canEdit?'publish-review.php?id=':'journey.php?id=').(int)$linked['id']:($canEdit?'campaign-art.php?id='.(int)$job['id'].'&piece='.(int)$i:'index.php'),'publication_preview'=>$draft?(int)$linked['id']:0,'move'=>false]);
 }
}
foreach(range((int)$start->format('Y'),(int)$end->modify('-1 day')->format('Y')) as $yr)
 foreach(editorial_dates($yr) as $key=>$list){
  if($key<$start->format('Y-m-d')||$key>=$end->format('Y-m-d'))continue;
  foreach($list as $e)if(($category==='all'||$category===$e['category'])&&($e['scope']==='global'||$e['scope']===$scope||($scope==='ca'&&$e['scope']==='es')))
   $add($key,['state'=>calendar_event_state($e['category']),'label'=>$categories[$e['category']],'title'=>$e['title'],'time'=>'','url'=>$canEdit?'quick.php?'.http_build_query(['date'=>$key,'topic'=>$e['title']]):'','move'=>false]);
 }
if(in_array($category,['all','custom'],true)){
 $q=$db->prepare('SELECT id,event_date,title FROM editorial_events WHERE tenant_id=? AND event_date>=? AND event_date<?');$q->execute([$tenant,$start->format('Y-m-d'),$end->format('Y-m-d')]);
 foreach($q as $e)$add($e['event_date'],['state'=>'custom','label'=>'Evento propio','title'=>$e['title'],'time'=>'','url'=>$canEdit?'quick.php?'.http_build_query(['date'=>$e['event_date'],'topic'=>$e['title']]):'','event_id'=>(int)$e['id'],'move'=>false]);
}
// Unscheduled drafts remain drafts when a planned date is assigned.
$inbox=[];if($view!=='year'&&in_array($state,['all','draft'],true)){
 $q=$db->prepare("SELECT p.id,p.caption,p.platform,p.format,b.name,$previewSql preview_id FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.tenant_id=?".brand_access_sql('b')." AND p.status='draft' AND p.scheduled_at IS NULL AND (?=0 OR p.brand_id=?) AND (?='all' OR p.platform=?) AND NOT EXISTS (SELECT 1 FROM tiktok_dispatch t WHERE t.publication_id=p.id) ORDER BY p.updated_at DESC,p.id DESC LIMIT 41");
 $q->execute([$tenant,$brand,$brand,$network,$network]);$inbox=$q->fetchAll();
}
$priority=['incident'=>0,'sending'=>1,'scheduled'=>2,'published'=>3,'draft'=>4,'idea'=>5,'holiday'=>6,'observance'=>7,'custom'=>8,'share_task'=>4,'share_done'=>3];
foreach($entries as &$list){usort($list,fn($a,$b)=>($priority[$a['state']]<=>$priority[$b['state']])?:strcmp($a['time'],$b['time']));}unset($list);
$months=[1=>'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
$weekdays=['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
$heading=$view==='year'?$anchor->format('Y'):($view==='week'?$start->format('j').' '.$months[(int)$start->format('n')].' – '.$end->modify('-1 day')->format('j').' '.$months[(int)$end->modify('-1 day')->format('n')].' '.$end->modify('-1 day')->format('Y'):($view==='day'?$anchor->format('j').' de ':'').$months[(int)$anchor->format('n')].' '.$anchor->format('Y'));
$selected=null;$chosen=(int)($_GET['publication']??0);
if($chosen){$q=$db->prepare("SELECT p.*,b.name FROM publications p JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.status NOT IN ('trashed','purged')");$q->execute([$chosen,$tenant]);$selected=$q->fetch();}
$activeFilters=$brand||$network!=='all'||$category!=='all'||$scope!=='ca'||$state!=='all';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Calendario editorial · Eveliax Studio</title><link rel="icon" href="studio-eveliax.webp"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="workspace.css?v=1"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="calendar.css?v=20261215grid2"><script src="studio.js?v=20261221brand" defer></script><script src="calendar.js?v=20261215visual" defer></script><link rel="stylesheet" href="social-preview.css?v=20261223ads1"><script src="social-preview.js?v=20261223ads1" defer></script><script src="social-preview-launch.js?v=1" defer></script><link rel="stylesheet" href="platform-badges.css?v=1"></head><body><main class="planner calendar-workspace" data-workspace-brand="<?=$brand?>"><?=auth_banner($db)?>
<header class="calendar-heading"><div><h1>Calendario editorial</h1><p>Planifica y revisa tus publicaciones · Hora de Madrid</p></div><div class="calendar-header-actions"><a class="cal-secondary" href="index.php">Campañas</a><a class="cal-secondary" href="publications.php">Historial</a><?php if($canEdit):?><a class="cal-secondary" href="batch-publish.php">Programar en lote</a><a class="create-event" href="quick.php?date=<?=h($date)?>">＋ Publicación</a><?php endif;?></div></header>
<?php if($error):?><p class="cal-alert" role="alert"><?=h($error)?></p><?php endif;?>
<?php if(isset($_SESSION['calendar_schedule_error'])):?><p class="cal-alert" role="alert"><?=h($_SESSION['calendar_schedule_error'])?></p><?php unset($_SESSION['calendar_schedule_error']);endif;?>
<?php if($chosen):?><section class="calendar-prepare" id="prepare-publication"><?php if($selected):?><strong><?=platform_badge($selected['platform'])?> <?=h($selected['name'])?> · <?=h(calendar_state_label($selected['status']))?></strong><p>Selecciona la fecha y confirma el envío desde la revisión de publicación.</p><a class="create-event" href="<?=h(($selected['status']==='draft'&&$canEdit?'publish-review.php?id=':'journey.php?id=').$chosen)?>">Revisar publicación</a><?php else:?><p role="alert">Publicación no disponible.</p><?php endif;?></section><?php endif;?>
<div class="calendar-controls"><div class="period-control"><a aria-label="Periodo anterior" href="<?=h($url(['date'=>$start->modify('-'.$step)->format('Y-m-d')]))?>">‹</a><h2><?=h($heading)?></h2><a aria-label="Periodo siguiente" href="<?=h($url(['date'=>$end->format('Y-m-d')]))?>">›</a><a class="cal-today" href="<?=h($url(['date'=>$today]))?>">Hoy</a></div><div class="cal-view-actions"><nav class="calendar-views" aria-label="Vista del calendario"><?php foreach(['year'=>'Año','month'=>'Mes','week'=>'Semana','day'=>'Día'] as $v=>$label):?><a <?=$view===$v?'aria-current="page"':''?> href="<?=h($url(['view'=>$v]))?>"><?=h($label)?></a><?php endforeach;?></nav><?php if($view==='month'):?><a class="cal-secondary" href="<?=h($url(['layout'=>$mode==='compact'?'expanded':'compact']))?>"><?=$mode==='compact'?'Ampliar':'Ajustar a pantalla'?></a><?php endif;?></div></div>
<nav class="calendar-legend" aria-label="Filtrar por estado"><a href="<?=h($url(['state'=>'all']))?>" <?=$state==='all'?'aria-current="page"':''?>>Todo</a><?php foreach($labels as $key=>$label):?><a class="cal-key" data-state="<?=h($key)?>" href="<?=h($url(['state'=>$state===$key?'all':$key]))?>" <?=$state===$key?'aria-current="page"':''?> title="<?=h($label)?>"><i aria-hidden="true"></i><span><?=h(match($key){'idea'=>'Propuestas','draft'=>'Por validar','holiday'=>'Festividades','observance'=>'Efemérides','custom'=>'Propios','incident'=>'Incidencias',default=>$label})?></span><small><?=$counts[$key]?></small></a><?php endforeach;?></nav>
<div class="cal-tools"><details class="cal-filter"><summary>Filtros<?=$activeFilters?' · activos':''?></summary><form method="get" class="editorial-filter"><input type="hidden" name="view" value="<?=h($view)?>"><input type="hidden" name="date" value="<?=h($date)?>"><input type="hidden" name="layout" value="<?=h($mode)?>"><input type="hidden" name="state" value="<?=h($state)?>"><label>Marca<select name="brand"><option value="0">Todas</option><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><label>Red<select name="network"><?php foreach(['all'=>'Todas','instagram'=>'Instagram','facebook'=>'Facebook','linkedin'=>'LinkedIn','tiktok'=>'TikTok'] as $k=>$v):?><option value="<?=$k?>" <?=$network===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></label><label>Ámbito<select name="scope"><?php foreach(['global'=>'Internacional','es'=>'España','ca'=>'Catalunya'] as $k=>$v):?><option value="<?=$k?>" <?=$scope===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></label><label>Categoría<select name="category"><option value="all">Todas</option><?php foreach($categories as $k=>$v):?><option value="<?=h($k)?>" <?=$category===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></label><button>Aplicar</button><a href="<?=h($url(['brand'=>0,'network'=>'all','scope'=>'ca','category'=>'all','state'=>'all']))?>">Limpiar</a></form></details>
<?php if($canEdit):?><details class="editorial-custom"><summary>＋ Evento propio</summary><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="event"><label>Fecha<input type="date" name="event_date" required value="<?=h($date)?>"></label><label>Nombre<input name="title" maxlength="180" required></label><button>Guardar</button></form></details><?php endif;?><details class="cal-help"><summary>Información</summary><p>Festividades orientativas; confirma el calendario laboral y local. <a href="https://www.un.org/es/observances/list-days-weeks">Fuente de días internacionales</a>. Las propuestas y borradores no se envían automáticamente.</p></details></div>
<?php if($inbox):?><details class="cal-inbox"><summary>Borradores sin fecha · <?=min(40,count($inbox))?><?=count($inbox)>40?'+':''?></summary><p>Arrastra al día que prefieras para asignar las 09:00 (hora de Madrid). También puedes elegir fecha y hora desde la revisión. No se publica automáticamente.</p><div class="cal-inbox-list"><?php foreach(array_slice($inbox,0,40) as $p):?><article class="event cal-inbox-card" <?=$canEdit?'draggable="true"':''?> data-id="<?=(int)$p['id']?>" data-time="09:00"><a href="<?=h(($canEdit?'publish-review.php?id=':'journey.php?id=').(int)$p['id'])?>"><?php if($p['preview_id']):?><img loading="lazy" decoding="async" draggable="false" alt="" src="assets.php?id=<?=(int)$p['preview_id']?>"><?php endif;?><?=platform_badge($p['platform'])?><strong><?=h(trim((string)$p['caption'])!==''?mb_strimwidth((string)$p['caption'],0,95,'…'):$p['name'].' · Sin texto')?></strong><small><?=h($p['name'])?></small></a><button type="button" class="ssp-launch" data-social-publication="<?=(int)$p['id']?>">Vista en redes</button></article><?php endforeach;?></div><a href="drafts.php">Ver todos los borradores</a></details><?php endif;?>
<?php if($view==='year'):?><section class="year-grid" aria-label="Calendario anual"><?php for($m=1;$m<=12;$m++):$first=$start->setDate((int)$start->format('Y'),$m,1);$last=$first->modify('+1 month');?><article class="mini-month"><header><a href="<?=h($url(['view'=>'month','date'=>$first->format('Y-m-d')]))?>"><?=h($months[$m])?></a></header><div class="mini-grid"><?php foreach($weekdays as $w):?><span class="mini-weekday"><?=h(mb_substr($w,0,1))?></span><?php endforeach;for($i=1;$i<(int)$first->format('N');$i++)echo '<span></span>';for($x=$first;$x<$last;$x=$x->modify('+1 day')):$k=$x->format('Y-m-d');$list=$entries[$k]??[];?><a class="mini-day <?=$k===$today?'is-today':''?>" href="<?=h($url(['view'=>'day','date'=>$k]))?>" aria-label="<?=h($k.': '.count($list).' elementos')?>"><span><?=$x->format('j')?></span><span class="mini-dots"><?php foreach(array_unique(array_column($list,'state')) as $s):?><i class="cal-dot" data-state="<?=h($s)?>"></i><?php endforeach;?></span></a><?php endfor;?></div></article><?php endfor;?></section>
<?php else:$compact=$view==='month'&&$mode==='compact';$weeks=$view==='month'?calendar_month_weeks($start):1;?>
<section class="calendar <?=h($view)?> <?=$compact?'is-compact':''?> weeks-<?=$weeks?>" aria-label="Calendario <?=h($heading)?>">
<?php if($view!=='day')foreach($weekdays as $weekday):?><strong class="weekday"><span><?=h($weekday)?></span><abbr title="<?=h($weekday)?>"><?=h(mb_substr($weekday,0,2))?></abbr></strong><?php endforeach;?>
<?php if($view==='month')for($i=1;$i<(int)$start->format('N');$i++)echo '<div class="empty" aria-hidden="true"></div>';
for($d=$start;$d<$end;$d=$d->modify('+1 day')):$key=$d->format('Y-m-d');$list=$entries[$key]??[];$dayUrl=$url(['view'=>'day','date'=>$key]);?>
<div class="day <?=(int)$d->format('N')>=6?'weekend':''?> <?=$key===$today?'today':''?>" data-day="<?=h($key)?>">
<div class="day-heading"><a class="day-number" href="<?=h($dayUrl)?>" aria-label="<?=h($key.': '.count($list).' elementos')?>"><?=$d->format('j')?></a><?php if($view==='day'||$view==='week'):?><span class="cal-day-name"><?=h($weekdays[(int)$d->format('N')-1])?></span><?php endif;?><?php if($canEdit):?><a class="day-add" aria-label="Crear publicación el <?=$d->format('d/m')?>" href="quick.php?date=<?=h($key)?>">＋</a><?php endif;?></div>
<div class="cal-items"><?php foreach($list as $i=>$e):?><article class="event cal-entry" data-state="<?=h($e['state'])?>" <?=$compact&&$i>=1?'hidden':''?> <?php if(!empty($e['move'])):?>draggable="true" data-id="<?=(int)$e['id']?>" data-time="<?=h($e['time'])?>"<?php endif;?>>
<?php if($e['url']!==''):?><a class="cal-entry-link" href="<?=h($e['url'])?>" title="<?=h($e['label'].' · '.$e['title'].(!empty($e['networks'])?' · '.implode(', ',$e['networks']):''))?>" aria-label="<?=h($e['label'].' · '.$e['title'].(!empty($e['networks'])?' · '.implode(', ',$e['networks']):''))?>"><?php else:?><span class="cal-entry-link"><?php endif;?><span class="cal-dot" data-state="<?=h($e['state'])?>" aria-hidden="true"></span><?=platform_badges($e['networks']??[]) ?><?php if(!empty($e['preview_id'])):?><img class="cal-thumb" src="assets.php?id=<?=(int)$e['preview_id']?>" alt="" loading="lazy" decoding="async" draggable="false"><?php endif;?><span class="cal-entry-text"><?php if($compact):?><span class="cal-short-state"><?=h(match($e['state']){'idea'=>'Idea','draft'=>'Validar','scheduled'=>'Prog.','published'=>'Pub.','sending'=>'Envío','incident'=>'Aviso','holiday'=>'Fest.','observance'=>'Fecha','custom'=>'Evento','share_task'=>'Compartir','share_done'=>'Compartido'})?> · </span><?php endif;?><?php if($e['time']!==''):?><time><?=h($e['time'])?></time> <?php endif;?><span><?=h($e['title'])?></span></span><?php if($e['url']!==''):?></a><?php else:?></span><?php endif;?>
<?php $socialId=(int)($e['publication_preview']??$e['id']??0);if($socialId&&preg_match('~^(publish-review|journey)\\.php\\?id=\\d+$~D',$e['url'])):?><button type="button" class="ssp-launch" data-social-publication="<?=$socialId?>" aria-label="Vista en redes">Vista</button><?php endif;?>
<?php if(!$compact):?><small class="cal-entry-meta"><?=h($e['label'])?><?php if(!empty($e['brand_name'])):?> · <?=h($e['brand_name'])?><?php endif;?></small>
<?php if($e['url']!==''&&$canEdit):?><a class="cal-item-action" href="<?=h($e['url'])?>"><?=h(match($e['state']){'idea'=>'Preparar propuesta','draft'=>'Revisar y programar','share_task'=>'Abrir tarea de republicación','share_done'=>'Ver confirmación','holiday','observance','custom'=>'Crear contenido',default=>'Ver publicación'})?> →</a><?php endif;?>
<?php if(!empty($e['move'])):?><details><summary>Cambiar fecha prevista</summary><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="move"><input type="hidden" name="id" value="<?=(int)$e['id']?>"><input aria-label="Nueva fecha y hora" type="datetime-local" name="when" required value="<?=h($e['when'])?>"><button>Guardar fecha</button></form></details><?php endif;?>
<?php if($canEdit&&!empty($e['event_id'])):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="delete_event"><input type="hidden" name="event_id" value="<?=(int)$e['event_id']?>"><button class="cal-secondary">Eliminar evento</button></form><?php endif;endif;?></article><?php endforeach;?></div>
<?php if($compact&&count($list)>0):?><a class="cal-more" href="<?=h($dayUrl)?>" <?=count($list)===1?'hidden':''?>>+<?=max(0,count($list)-1)?> más</a><?php endif;?>
<?php if(!$compact&&!$list):?><p class="cal-no-items">Sin contenido previsto.</p><?php endif;?></div><?php endfor;
if($view==='month')for($i=0,$n=(7-(int)$end->modify('-1 day')->format('N'));$i<$n;$i++)echo '<div class="empty" aria-hidden="true"></div>';?>
</section><?php endif;?>
<form id="move" method="post" hidden><input name="csrf" value="<?=h($csrf)?>"><input name="action" value="move"><input name="id"><input name="when"></form></main></body></html>
