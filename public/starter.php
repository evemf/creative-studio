<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/StarterProposals.php';
require_once __DIR__.'/../src/NetworkProfiles.php';
session_boot();$db=db();$ctx=auth_context($db);if(!$ctx){header('Location: index.php');exit;}
$id=is_string($_GET['id']??null)&&preg_match('/^[a-z0-9_-]{1,80}$/D',$_GET['id'])?$_GET['id']:'';
try{$p=starter_proposal($id,$db);}catch(InvalidArgumentException $e){http_response_code(404);exit;}
$tenant=(int)$ctx['tenant'];$editable=!empty($ctx['user']['platform_admin'])||(ROLES[$ctx['user']['role']]??0)>=ROLES['editor'];
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().' ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'");
// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- id restricted to [a-z0-9_-]{1,80} and must exist in the catalogue before reaching the path.
$hasVideo=$p['kind']==='reel'&&is_file(__DIR__.'/starter-media/'.$id.'.mp4');
if(!empty($p['library'])){require __DIR__.'/partials/starter-library-detail.php';exit;}
$networks=studio_proposal_networks(studio_proposal_kind($p['kind'],$p['platform']));$target=is_string($_GET['network']??null)&&in_array($_GET['network'],$networks,true)?$_GET['network']:$networks[0];
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$error='';$campaignChoice='';
$selectedBrand=(int)($_GET['brand']??0);if(!in_array($selectedBrand,array_map('intval',array_column($brands,'id')),true))$selectedBrand=(int)($brands[0]['id']??0);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 try{
  if(!$editable||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Sesión o permisos inválidos.');
  if($p['kind']!=='reel'&&isset($_POST['headline']))$p=starter_edit_copy($p,$_POST);
  if(($_POST['action']??'')==='preview'){
   if($p['kind']==='reel')throw new InvalidArgumentException('Edita los textos del vídeo en su proyecto.');
   $images=[];for($i=0;$i<starter_page_count($p);$i++)$images[]='data:image/svg+xml;base64,'.base64_encode(starter_svg_from_proposal($p,$i));
   header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode(['images'=>$images],JSON_THROW_ON_ERROR);exit;
  }
  $brand=(int)($_POST['brand']??0);$network=$_POST['network']??'';
  if(!in_array($brand,array_map('intval',array_column($brands,'id')),true)||!is_string($network)||!in_array($network,$networks,true))throw new InvalidArgumentException('Elige una marca y una red válidas.');
  $kind=studio_proposal_kind($p['kind'],$p['platform']);
  if($kind==='reel'){header('Location: assistant.php?'.http_build_query(['starter'=>$id,'brand'=>$brand,'network'=>$network]).'#creative-composer');exit;}
  require_once __DIR__.'/../src/DesignProposals.php';
  $cfg=studio_config();$format=studio_network_format($network,studio_proposal_format($kind,$network));
  $input=['piece'=>$kind==='carousel'?'educational':'post','format'=>$format,'platform'=>$network,'headline'=>implode(' ',$p['lines']),'body'=>'','points'=>starter_editor_points($p),'image_mode'=>'none','reuse_only'=>true,'social_caption'=>$p['caption']];
  $campaignChoice=is_string($_POST['campaign_piece']??null)?$_POST['campaign_piece']:'';
  $selectedBrand=$brand;$target=$network;
  if($campaignChoice!==''){
   if(!preg_match('/^([1-9][0-9]*):([0-9]+)$/D',$campaignChoice,$match))throw new InvalidArgumentException('Elige una pieza de campaña válida.');
   $job=(int)$match[1];$piece=(int)$match[2];
   $origin=campaign_origin($db,$tenant,$brand,$job,$piece);
   if(!starter_campaign_compatible($origin,$kind,$network))throw new InvalidArgumentException('La pieza no coincide con el formato y la red seleccionados.');
   $check=$db->prepare("SELECT j.id FROM jobs j WHERE j.id=? AND j.tenant_id=? AND j.brand_id=? AND j.status NOT IN ('cancelled','published') AND NOT EXISTS (SELECT 1 FROM campaign_piece_publications m JOIN publications pub ON pub.id=m.publication_id AND pub.tenant_id=m.tenant_id WHERE m.tenant_id=j.tenant_id AND m.job_id=j.id AND m.piece=? AND pub.status NOT IN ('purged','cancelled'))");
   $check->execute([$job,$tenant,$brand,$piece]);if(!$check->fetchColumn())throw new InvalidArgumentException('La pieza ya tiene una publicación o no está disponible.');
   $input['campaign_origin']=['job'=>$job,'piece'=>$piece];$input['starter_keep_caption']=true;
  }
  $brief=design_brief_create($db,$cfg,$tenant,$brand,(int)$ctx['user']['id'],$input);
  $q=$db->prepare("SELECT id,document,meta FROM design_proposals WHERE brief_id=? AND tenant_id=? ORDER BY position");$q->execute([$brief,$tenant]);$best=null;$score=-INF;
  foreach($q->fetchAll() as $row){$d=json_decode($row['document'],true)?:[];$m=json_decode($row['meta'],true)?:[];if($kind==='carousel'&&count($d['pages']??[])<2)continue;$quality=$m['quality']??[];$rank=(float)($quality['score']??0)-100*(int)($quality['errors']??0);if($rank>$score){$best=(int)$row['id'];$score=$rank;}}
  if(!$best)throw new RuntimeException('No se pudo preparar un diseño multipágina.');
  $pub=design_proposal_choose($db,$cfg,$tenant,(int)$ctx['user']['id'],$best,null,null,null,true);
  header('Location: design.php?id='.$pub);exit;
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo abrir el editor. Revisa la configuración.';if(($_POST['action']??'')==='preview'){http_response_code(422);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode(['error'=>$error]);exit;}}
}
$campaignChoices=[];
if($editable&&$brands&&$p['kind']!=='reel'){
 require_once __DIR__.'/../src/Campaigns.php';
 $q=$db->prepare("SELECT j.id,j.brand_id,j.brief,j.results,b.name brand_name FROM jobs j JOIN brands b ON b.id=j.brand_id AND b.tenant_id=j.tenant_id WHERE j.tenant_id=? AND j.status NOT IN ('cancelled','published') AND j.results IS NOT NULL ORDER BY j.id DESC LIMIT 100");
 $q->execute([$tenant]);$jobs=$q->fetchAll();
 $q=$db->prepare("SELECT m.job_id,m.piece FROM campaign_piece_publications m JOIN publications pub ON pub.id=m.publication_id AND pub.tenant_id=m.tenant_id WHERE m.tenant_id=? AND pub.status NOT IN ('purged','cancelled')");
 $q->execute([$tenant]);$used=[];foreach($q->fetchAll() as $row)$used[$row['job_id'].':'.$row['piece']]=true;
 $allowedBrands=array_map('intval',array_column($brands,'id'));
 foreach($jobs as $job){
  if(!in_array((int)$job['brand_id'],$allowedBrands,true))continue;
  foreach(campaign_items(json_decode((string)$job['results'],true)?:[]) as $i=>$item){
   $key=$job['id'].':'.$i;if(isset($used[$key]))continue;
   $compatible=array_values(array_filter($networks,fn($n)=>starter_campaign_compatible($item,studio_proposal_kind($p['kind'],$p['platform']),$n)));
   if(!$compatible)continue;
   $campaignChoices[]=['key'=>$key,'brand'=>(int)$job['brand_id'],'networks'=>implode(',',$compatible),'label'=>$job['brand_name'].' · '.mb_substr(campaign_human_brief((string)$job['brief']),0,70).' · '.$item['title'].($item['date']?' · '.$item['date']:'')];
  }
 }
}
$kind=['post'=>'Publicación','story'=>'Story','carousel'=>'Secuencia / carrusel','reel'=>'Vídeo / storyboard'][$p['kind']];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($p['title'])?> · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="creative-workspace-v3.css"><link rel="stylesheet" href="starter.css?v=7"><script src="studio.js" defer></script><script src="starter-viewer.js?v=3" defer></script></head><body class="creative-workspace"><main><?=auth_banner($db)?><header class="cw-header"><div><a href="proposals.php">← Propuestas</a><h1><?=h($p['title'])?></h1><p>Multicanal · <?=h($kind)?> · Inspiración sin marca</p></div></header>
<?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><div class="starter-detail"><div class="starter-media" data-starter-media><?php if($hasVideo):?><video controls playsinline preload="metadata" poster="starter-preview.php?id=<?=h($id)?>" src="starter-media/<?=h($id)?>.mp4"></video><?php elseif($p['kind']==='carousel'):$count=starter_page_count($p);?><div class="starter-viewer" data-viewer tabindex="0"><div class="starter-stage"><?php for($i=0;$i<$count;$i++):?><img data-slide <?=$i?'hidden':''?> src="starter-preview.php?id=<?=h($id)?>&amp;page=<?=$i?>&amp;v=5" alt="Página <?=$i+1?> de <?=$count?>" loading="<?=$i?'lazy':'eager'?>"><?php endfor;?></div><div class="starter-viewer-controls"><button type="button" data-prev aria-label="Página anterior">←</button><span data-position role="status">1 / <?=$count?></span><button type="button" data-next aria-label="Página siguiente">→</button></div><div class="starter-thumbnails" aria-label="Páginas del carrusel"><?php for($i=0;$i<$count;$i++):?><button type="button" data-page="<?=$i?>" aria-label="Ver página <?=$i+1?>" aria-pressed="<?=$i===0?'true':'false'?>"><img src="starter-preview.php?id=<?=h($id)?>&amp;page=<?=$i?>&amp;v=5" alt="" loading="lazy"><span><?=$i===0?'Portada':$i?></span></button><?php endfor;?></div></div><?php else:?><img src="starter-preview.php?id=<?=h($id)?>&amp;v=5" alt="<?=h($p['title'])?>"><?php endif;?></div><section class="panel starter-info"><h2><?=$editable&&$p['kind']!=='reel'?'Personaliza tu publicación':'Personaliza esta idea'?></h2><?php if(!$editable||$p['kind']==='reel'):?><p><?=h($p['caption'])?></p><?php endif;?><p class="starter-art-label"><?=$p['kind']==='carousel'?starter_page_count($p).' páginas · ':''?>Plantilla editable</p>
<?php if($p['kind']==='reel'):?><h3>Secuencia de producción</h3><ol><li>Gancho visual y titular (0–3 s).</li><li>Demostración o proceso (3–12 s).</li><li>Resultado y cierre (12–15 s).</li></ol><p><?= $hasVideo?'Ejemplo MP4 de motion graphics creado con FFmpeg; no es vídeo neuronal. Adapta y produce el contenido final desde el asistente.':'La portada es un storyboard; el vídeo de ejemplo se renderiza una sola vez al instalar.' ?></p><?php endif;?>
<?php if(isset($p['points'])&&!$editable):?><h3>Contenido</h3><ol><?php foreach(starter_editor_points($p) as $point):?><li><?=h($point)?></li><?php endforeach;?></ol><?php endif;?>
<?php if($editable&&$p['kind']!=='reel'):?>
<form method="post" data-starter-edit>
<input type="hidden" name="csrf" value="<?=h($csrf)?>">
<p class="starter-note">1. Edita el texto de cada página. Selecciona una miniatura para cambiar de página. Los cambios se reflejan en la vista previa sin recargar.</p>
<fieldset class="starter-edit-fields" <?=$p['kind']==='carousel'?'data-edit-page="0"':''?>><legend><?=$p['kind']==='carousel'?'Portada':'Texto de la imagen'?></legend><label>Titular<textarea name="headline" maxlength="80" rows="3" required><?=h(implode("\n",$p['lines']))?></textarea></label></fieldset>
<?php if($p['kind']==='carousel'):?><?php foreach($p['points'] as $i=>$point):?><fieldset class="starter-edit-fields" data-edit-page="<?=$i+1?>"><legend>Paso <?=$i+1?> · Página <?=$i+2?></legend><label>Titular<input name="point[<?=$i?>]" value="<?=h($point)?>" maxlength="52" required></label><label>Texto<textarea name="detail[<?=$i?>]" rows="3" maxlength="180" required><?=h($p['details'][$i]??'')?></textarea></label></fieldset><?php endforeach;?><?php endif;?>
<fieldset class="starter-edit-fields"><legend>2. Texto para la red social</legend><label>Descripción, llamada a la acción y hashtags<textarea name="social_caption" rows="5" maxlength="2200" required><?=h($p['caption'])?></textarea></label></fieldset>
<button type="button" class="cw-secondary" data-starter-preview>Actualizar vista previa</button><p data-starter-feedback role="status" aria-live="polite" hidden></p>
<?php if($brands):?><fieldset class="starter-edit-fields"><legend>3. ¿Dónde quieres utilizarla?</legend><label>Marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$selectedBrand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><label>Red de destino<select name="network"><?php foreach($networks as $n):?><option value="<?=h($n)?>" <?=$target===$n?'selected':''?>><?=h(studio_network($n)['name'])?></option><?php endforeach;?></select></label><label>Destino<select name="campaign_piece" data-starter-campaign><option value="">Publicación independiente</option><?php foreach($campaignChoices as $choice):?><option value="<?=h($choice['key'])?>" data-brand="<?=$choice['brand']?>" data-networks="<?=h($choice['networks'])?>" <?=$campaignChoice===$choice['key']?'selected':''?>><?=h($choice['label'])?></option><?php endforeach;?></select></label><small data-starter-campaign-note>Elige una pieza compatible de una campaña existente o crea una publicación independiente.</small><button class="cw-primary" type="submit" data-starter-use>Usar plantilla y abrir editor</button><small>Se guarda un borrador editable. Podrás revisar el diseño y programar o publicar después. No se publica nada ahora.</small><a href="seasonal-campaigns.php" target="_blank" rel="noopener">Planificar una nueva campaña (otra pestaña)</a></fieldset><?php else:?><fieldset class="starter-edit-fields"><legend>3. Usa tu diseño</legend><p class="starter-note">Puedes probar todos los textos sin marca. Para guardar una publicación o vincularla a una campaña, crea o selecciona una marca. Esta vista previa todavía no es un borrador guardado.</p><a class="cw-primary" href="index.php?view=brands" target="_blank" rel="noopener">Crear o configurar mi marca (otra pestaña)</a><a href="seasonal-campaigns.php" target="_blank" rel="noopener">Planificar una campaña sin marca (otra pestaña)</a></fieldset><?php endif;?>
</form>
<?php elseif($editable&&$brands):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><label>Personalizar para una marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$selectedBrand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><label>Red de destino<select name="network"><?php foreach($networks as $n):?><option value="<?=h($n)?>" <?=$target===$n?'selected':''?>><?=h(studio_network($n)['name'])?></option><?php endforeach;?></select></label><button class="cw-primary"><?=$p['kind']==='reel'?'Preparar proyecto de vídeo':'Abrir editor'?></button><small><?=$p['kind']==='reel'?'Configura el vídeo en el asistente.':'Crea un borrador editable con los colores de la marca, sin publicar.'?></small></form><div class="starter-flow"><strong>Después de editar</strong><p>Guardar → Preparar publicación → Programar o publicar. Si la red no está conectada, podrás descargar los archivos y publicar manualmente.</p><small><?=h(studio_proposal_route($target,studio_proposal_kind($p['kind'],$p['platform'])))?></small></div>
<?php elseif($editable):?><p>Este vídeo es una muestra. Para modificar sus textos y escenas, abre un proyecto de vídeo vinculado a una marca; la muestra original no se modifica.</p><a class="cw-primary" href="index.php?view=brands">Configurar marca para editar vídeo</a><?php endif;?>
<p><a href="proposals.php">Más ideas multicanal →</a></p></section></div></main></body></html>