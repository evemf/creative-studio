<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
session_boot();$db=db();$ctx=auth_context($db);
if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];$galleryCanEdit=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
$_SESSION['csrf']??=bin2hex(random_bytes(32));
header("Content-Security-Policy: default-src 'self'; media-src 'self'; img-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
$s=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().brand_access_sql().' ORDER BY name');$s->execute([$tenant]);$brandOptions=$s->fetchAll();
$explicitGlobal=($_GET['origin']??null)==='shared'||(($_GET['templates']??'')==='1'&&!isset($_GET['origin']))||(!$brandOptions&&($_GET['origin']??null)!=='mine');
$requestedBrand=(int)($_GET['brand']??0);if($requestedBrand&&in_array($requestedBrand,array_map('intval',array_column($brandOptions,'id')),true))$_SESSION['brand_selection'][$tenant]=$requestedBrand;
$brand=$explicitGlobal?0:(int)($_GET['brand']??$_SESSION['brand_selection'][$tenant]??(count($brandOptions)===1?(int)$brandOptions[0]['id']:0));if($brand&&!in_array($brand,array_map('intval',array_column($brandOptions,'id')),true)){http_response_code(404);exit('Marca no encontrada');}
require_once __DIR__.'/../src/AutoProposals.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
$error='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 try{
  if(!$galleryCanEdit||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new InvalidArgumentException('Sesión o permisos inválidos');
  if(($_POST['action']??'')==='keyword_collection'){
   $topic=creative_discovery_brief($_POST['search_brief']??null);$genre=is_string($_POST['editorial_genre']??null)?$_POST['editorial_genre']:'auto';$brief=editorial_request_encode($genre,$topic);$target=(int)($_POST['brand']??0);
   $kind=is_string($_POST['kind']??null)?$_POST['kind']:'post';$network=is_string($_POST['platform']??null)?$_POST['platform']:'all';
   $locale=content_language_validate($_POST['language']??'');
   if(($_POST['brand']??null)==='0'){
    if($genre==='document')throw new InvalidArgumentException('Los documentos de marca son privados. No se pueden usar para generar el catálogo global.');
    if(!auth_can_browse_global_library($ctx))throw new InvalidArgumentException('Solo superadministración puede ampliar el catálogo global.');
    $result=auto_catalogue_generate($db,(int)$ctx['user']['id'],$kind,'mixed',$locale?:STUDIO_CONTENT_DEFAULT_LOCALE,$brief,$network,(string)($_POST['creative_source']??'neural'));
    if(empty($result['created']))$_SESSION['proposal_gallery_notice']=$result['message'];
    studio_local_redirect('catalogue-admin.php',[],'');
   }
   if(!brand_access_allows($target,'editor'))throw new InvalidArgumentException('Marca no autorizada.');
   $mode=($_POST['output_mode']??'')==='ideas'?'ideas':'auto';
   $result=auto_proposal_more($db,$tenant,$target,(int)$ctx['user']['id'],$network,$mode,$kind,false,false,$locale,$brief);
   if(!empty($result['busy']))throw new InvalidArgumentException($result['message']);
   studio_local_redirect('proposals.php',['brand'=>$target,'origin'=>'mine','templates'=>$mode==='ideas'?1:0,'batch'=>(int)$result['batch'],'language'=>$locale?:'default','format'=>$kind,'q'=>$topic],'recent-auto-batches');
  }
  if(($_POST['action']??'')==='retry_editorial'){
   auto_proposal_retry_editorial($db,$tenant,(int)($_POST['batch']??0),(int)$ctx['user']['id']);
   header('Location: proposals.php?recent=1#recent-auto-batches');exit;
  }
  $batch=auto_proposal_enqueue($db,$tenant,(int)($_POST['brand']??0),(int)$ctx['user']['id'],(string)($_POST['platform']??'instagram'),(string)($_POST['topic']??''),(string)($_POST['mode']??'auto'));
  header('Location: proposals.php?batch='.$batch);exit;
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo encolar. Comprueba migraciones.';}
}
$batches=[];if(!$explicitGlobal)try{
 $q=$db->prepare("SELECT a.id,a.platform,a.topic,a.status,a.order_id,a.error,a.sequence,a.mode,a.search_brief,a.brand_id,b.name brand_name,o.status order_status FROM auto_proposal_batches a JOIN brands b ON b.id=a.brand_id AND b.tenant_id=a.tenant_id LEFT JOIN production_orders o ON o.id=a.order_id AND o.tenant_id=a.tenant_id AND o.brand_id=a.brand_id WHERE a.tenant_id=? AND a.shared=0 AND (?=0 OR a.brand_id=?) AND ".workspace_public_brand_sql('b').brand_access_sql('b')." ORDER BY a.id DESC LIMIT 8");$q->execute([$tenant,$brand,$brand]);$batches=$q->fetchAll();
}catch(PDOException $e){}
$galleryFull=true;
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Propuestas de contenido · Eveliax Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=13"><link rel="stylesheet" href="creative-workspace-v3.css?v=5"><link rel="stylesheet" href="assistant-landing.css?v=20261221r1"><script src="studio.js?v=20261222content" defer></script><link rel="stylesheet" href="platform-badges.css?v=1"><link rel="stylesheet" href="proposal-mobile.css?v=20261218r1"><link rel="stylesheet" href="social-preview.css?v=20261225identity"><script src="social-preview.js?v=20261225identity" defer></script><script src="proposal-mobile.js?v=20261225identity" defer></script><link rel="stylesheet" href="proposals-page.css?v=20261223r2"><script src="proposal-bulk.js?v=3" defer></script></head><body class="creative-workspace proposals-page"><main data-workspace-brand="<?=$brand?>"><?=auth_banner($db)?>
<?php $brandName='';foreach($brandOptions as $bo)if((int)$bo['id']===$brand)$brandName=$bo['name'];?>
<header class="cw-header proposals-head"><div class="proposals-title"><h1>Propuestas</h1><span class="proposals-brand"><?=h($explicitGlobal?'Catálogo global':($brandName!==''?$brandName:($brandOptions?'Espacio de trabajo':'Catálogo global')))?></span></div>
<nav class="proposals-views" aria-label="Vistas"><a href="contents.php?brand=<?=$brand?>">Mis contenidos</a><a href="saved-proposals.php?brand=<?=$brand?>">Guardados</a><a href="curation.php?view=shares<?= $brand?'&amp;brand='.$brand:''?>">Republicaciones</a><?php if($galleryCanEdit):?><a href="creative-packs.php?brand=<?=$brand?>">Colecciones</a><?php endif;?></nav>
<details class="proposals-extra-tools"><summary>Más recursos</summary><div class="proposals-extra-panel"><a href="resources.php?brand=<?=$brand?>">Biblioteca privada</a><?php if(auth_can_browse_global_library($ctx)):?><a href="resources.php?view=shared">Biblioteca global</a><a href="catalogue-admin.php">Gestionar catálogo global</a><a href="workspaces.php">Espacios de clientes</a><?php endif;?><?php if($galleryCanEdit):?><a class="cw-secondary" href="<?=h('stock.php?'.http_build_query(['kind'=>'image']+($brand?['brand'=>$brand]:[])))?>">Buscar imágenes externas</a><a class="cw-secondary" href="<?=h('stock.php?'.http_build_query(['kind'=>'video','provider'=>'commons']+($brand?['brand'=>$brand]:[])))?>">Buscar vídeos externos</a><?php endif;?><a class="cw-secondary" href="seasonal-campaigns.php">Campañas de temporada</a><?php if($galleryCanEdit):?><a class="cw-secondary" href="reel.php?template=presenter&amp;brand=<?=$brand?>">Microformaciones · vídeo editable</a><a class="cw-secondary" href="teaching.php?brand=<?=$brand?>">Plantillas de pizarras y formación</a><?php endif;?></div></details><?php if($galleryCanEdit):?><a class="cw-primary" href="assistant.php?brand=<?=$brand?>#creative-composer">+ Crear contenido</a><?php endif;?></header>
<?php if($error):?><p role="alert" class="assistant-error"><?=h($error)?></p><?php endif;?><?php if(isset($_SESSION['proposal_gallery_notice'])):?><p role="alert" class="assistant-error"><?=h($_SESSION['proposal_gallery_notice'])?></p><?php unset($_SESSION['proposal_gallery_notice']);endif;?>

<?php if($batches):?><details class="proposals-batches" id="recent-auto-batches"<?=isset($_GET['batch'])||isset($_GET['recent'])?' open':''?>><summary>Encargos recientes <span><?=count($batches)?></span></summary><ul><?php foreach($batches as $b):
$status=$b['order_status']??$b['status'];$statusLabel=match($status){'queued'=>'En cola','producing','planned'=>'En producción','review'=>'Para revisar','failed'=>'Requiere atención','approved'=>'Aprobado','completed'=>'Completado',default=>$status};
?><li data-state="<?=h((string)$status)?>"><?=platform_badge($b['platform'])?><span class="pb-title"><strong><?=h($b['brand_name'])?></strong> · <?=h($b['search_brief']??((int)$b['sequence']>0?'Editorial de marca':(AUTO_STOCK_TOPICS[$b['topic']]??$b['topic'])))?></span><span class="pb-state"><?=h($statusLabel)?></span><?php if(!empty($b['search_brief'])):?><a href="<?=h('proposals.php?'.http_build_query(['brand'=>(int)$b['brand_id'],'origin'=>'mine','q'=>editorial_request_decode((string)$b['search_brief'])['topic'],'templates'=>$b['mode']==='ideas'?1:0,'language'=>'default']).'#gallery-title')?>">Ver resultados por tema</a><?php endif;?><?php if($b['order_id']):?><a href="assistant.php?order=<?=(int)$b['order_id']?>#order">Ver piezas</a><?php endif;?>
<?php if($b['error']):?><small class="pb-error"><?=h($b['error'])?></small><?php endif;?>
<?php if($galleryCanEdit&&brand_access_allows((int)$b['brand_id'],'editor')&&$b['status']==='failed'&&!$b['order_id']&&$b['mode']!=='ideas'):?><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="batch" value="<?=(int)$b['id']?>"><button name="action" value="retry_editorial" class="cw-secondary">Reintentar</button></form><?php endif;?></li><?php endforeach;?></ul></details><?php endif;?>
<?php require __DIR__.'/partials/editorial-gallery.php';?>
<?php if($galleryCanEdit&&$brandOptions&&$galleryOrigin!=='shared'):?><details class="proposals-auto" id="auto-proposal-create"><summary>Lote automático</summary><p class="proposals-auto-note">Un lote diario por canal. Sin autorización de gasto no se usa GPU facturable.</p><form method="post" class="landing-brand-filter"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><label>Marca<select name="brand"><?php foreach($brandOptions as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$brand)?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><div class="proposal-neutral-note"><strong>Multicanal</strong><small>Elige las redes al personalizar cada pieza.</small></div><label>Tema<select name="topic"><?php foreach(AUTO_STOCK_TOPICS as $k=>$label):?><option value="<?=h($k)?>"><?=h($label)?></option><?php endforeach;?></select></label><label>Recursos<select name="mode"><option value="auto">Biblioteca / CC0 / generación</option><option value="neural">Original neuronal</option></select></label><button>Crear lote</button></form></details><?php endif;?>


</main></body></html>
