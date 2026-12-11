<?php
// Shared editorial gallery. The creation landing and the full collection use the same source and cards.
require_once __DIR__.'/../../src/AssistantGallery.php';
require_once __DIR__.'/../../src/StarterProposals.php';
require_once __DIR__.'/../../src/AutoProposals.php';
$galleryBrand=(int)($_GET['brand']??0);
if($galleryBrand&&!in_array($galleryBrand,array_map('intval',array_column($brandOptions,'id')),true))$galleryBrand=0;
$galleryKind=is_string($_GET['format']??null)?$_GET['format']:'all';
if(!in_array($galleryKind,['all','post','reel','story','carousel'],true))$galleryKind='all';
$galleryPlatform=is_string($_GET['platform']??null)?$_GET['platform']:'all';
if(!in_array($galleryPlatform,['all','instagram','facebook','tiktok','linkedin'],true))$galleryPlatform='all';
$galleryRoute=$galleryFull?'proposals.php':'assistant.php';
$galleryLink=static fn(array $extra=[])=>$galleryRoute.'?'.http_build_query(array_merge(['brand'=>$galleryBrand,'format'=>$galleryKind,'platform'=>$galleryPlatform,'templates'=>($_GET['templates']??'')==='1'?1:0],$extra)).'#gallery-title';
$gallery=[];$galleryError=false;
$galleryTemplates=($_GET['templates']??'')==='1';
try{
 $s=$db->prepare("SELECT p.id,p.brief_id,p.revision,JSON_LENGTH(p.document,'$.pages') page_count,JSON_SEARCH(p.document,'one','slot:%',NULL,'$.pages[*].layers[*].name') pending_slot,JSON_UNQUOTE(JSON_EXTRACT(p.meta,'$.name')) design_name,JSON_UNQUOTE(JSON_EXTRACT(p.meta,'$.quality.score')) quality_score,JSON_UNQUOTE(JSON_EXTRACT(p.meta,'$.quality.errors')) quality_errors,p.updated_at,p.publication_id,JSON_SEARCH(p.document,'one','image:%',NULL,'$.pages[*].layers[*].name') media_layer,pub.platform pub_platform,d.brand_id,d.brief,b.name brand_name,pub.status pub_status FROM design_proposals p JOIN design_briefs d ON d.id=p.brief_id AND d.tenant_id=p.tenant_id JOIN brands b ON b.id=d.brand_id AND b.tenant_id=d.tenant_id LEFT JOIN publications pub ON pub.id=p.publication_id AND pub.tenant_id=p.tenant_id AND pub.brand_id=d.brand_id WHERE p.tenant_id=? AND (?=0 OR d.brand_id=?) AND (p.publication_id IS NULL OR pub.status='draft') ORDER BY p.updated_at DESC,p.id DESC");
 $s->execute([$tenant,$galleryBrand,$galleryBrand]);
 foreach($s->fetchAll() as $r){
  $brief=json_decode($r['brief'],true)?:[];
  $pages=(int)$r['page_count'];if($pages<1)continue;$pending=$r['pending_slot']!==null?1:0;
  $kind=$pages>1?'carousel':(($brief['format']??'')==='story'?'story':'post');
  $gallery[]=['source'=>'design','has_media'=>$r['media_layer']!==null&&!$pending,'platform'=>$r['pub_platform']??$brief['platform']??'instagram','id'=>(int)$r['id'],'kind'=>$kind,'title'=>(string)($brief['headline']??'Diseño'),'caption'=>(string)($brief['body']??''),'editorial_body'=>(string)($brief['body']??'')."\n".implode("\n",(array)($brief['points']??[])),'design_name'=>(string)($r['design_name']??'Diseño'),'brief_id'=>(int)$r['brief_id'],'quality_score'=>(int)($r['quality_score']??0),'quality_errors'=>(int)($r['quality_errors']??0),'brand'=>$r['brand_name'],'brand_id'=>(int)$r['brand_id'],'updated'=>$r['updated_at'],'preview'=>'graphic-preview.php?proposal='.(int)$r['id'].'&page=0&w=360&r='.(int)$r['revision'],'mime'=>'image/png','pages'=>$pages,'revision'=>(int)$r['revision'],'pending'=>$pending,'publication'=>(int)$r['publication_id'],'edit'=>'graphic-create.php?brief='.(int)$r['brief_id'],'status'=>$pending?'Imagen pendiente':'Propuesta'];
 }
 $s=$db->prepare("SELECT i.id,i.order_id,i.kind,i.spec,i.status,i.updated_at,i.publication_id,i.brand_id,r.id resource_id,r.mime,b.name brand_name,p.status pub_status,p.platform pub_platform FROM production_items i JOIN production_orders o ON o.id=i.order_id AND o.tenant_id=i.tenant_id AND o.brand_id=i.brand_id JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id JOIN brands b ON b.id=i.brand_id AND b.tenant_id=i.tenant_id LEFT JOIN publications p ON p.id=i.publication_id AND p.tenant_id=i.tenant_id AND p.brand_id=i.brand_id WHERE i.tenant_id=? AND (?=0 OR i.brand_id=?) AND i.status IN ('review','approved') AND r.mime IN ('image/jpeg','image/png','video/mp4') AND (i.publication_id IS NULL OR p.status='draft') ORDER BY i.updated_at DESC,i.id DESC");
 $s->execute([$tenant,$galleryBrand,$galleryBrand]);
 foreach($s->fetchAll() as $r){$spec=json_decode($r['spec'],true)?:[];$kind=in_array($r['kind'],['story_image','story_video'],true)?'story':($r['mime']==='video/mp4'?'reel':'post');$gallery[]=['source'=>'item','platform'=>$r['pub_platform']??$spec['platform']??'instagram','id'=>(int)$r['id'],'kind'=>$kind,'title'=>(string)($spec['title']??$spec['subject']??'Contenido generado'),'caption'=>(string)($spec['subject']??''),'brand'=>$r['brand_name'],'brand_id'=>(int)$r['brand_id'],'updated'=>$r['updated_at'],'preview'=>'resources.php?file='.(int)$r['resource_id'],'mime'=>$r['mime'],'pages'=>1,'pending'=>0,'publication'=>(int)$r['publication_id'],'edit'=>'assistant.php?order='.(int)$r['order_id'].'#order','status'=>$r['status']==='review'?'Para revisar':'Aprobado'];}
 // Group designs after filtering so a template cannot hide an image-backed variant.
}catch(PDOException $e){error_log('Assistant gallery unavailable');$galleryError=true;}

// Initial ideas are available even if no brand exists; never schedule them as finished content.
try{$shared=shared_proposal_entries($db);}catch(PDOException $e){$shared=[];}
// Shared starter library = real generated files (photos, illustrations, mockups, reels); the vector catalogue is only a template fallback.
$starter=starter_entries($db,$tenant);
$starterReal=assistant_gallery_ideas(array_values(array_filter($starter,static fn($e)=>!empty($e['library']))),'all',PHP_INT_MAX);
$starterTpl=array_values(array_filter($starter,static fn($e)=>empty($e['library'])));
if($galleryBrand&&$starterReal){require_once __DIR__.'/../../src/StarterLibrary.php';$q=$db->prepare('SELECT context FROM brands WHERE id=? AND tenant_id=?');$q->execute([$galleryBrand,$tenant]);$starterReal=starter_library_rank_for_brand($starterReal,(string)$q->fetchColumn());}
$actual=array_values(array_filter($gallery,static fn($e)=>$e['source']==='item'||!empty($e['has_media'])));
$templates=array_values(array_filter($gallery,static fn($e)=>$e['source']==='design'&&empty($e['has_media'])));
$actual=array_merge($shared,assistant_gallery_ideas($actual,'all',PHP_INT_MAX),$starterReal);
$gallery=$galleryTemplates?array_merge($actual,assistant_gallery_ideas($templates,'all',PHP_INT_MAX),$starterTpl):$actual;
if($galleryBrand)$gallery=array_values(array_filter($gallery,static fn($e)=>$e['brand_id']===0||$e['brand_id']===$galleryBrand));
if($galleryPlatform!=='all')$gallery=array_values(array_filter($gallery,fn($e)=>($e['platform']??'instagram')===$galleryPlatform));
$galleryLabels=['all'=>'Todas','post'=>'Posts','reel'=>'Reels','story'=>'Stories','carousel'=>'Carruseles'];
$gallerySingular=['post'=>'Post','reel'=>'Reel','story'=>'Story','carousel'=>'Carrusel'];
$counts=array_fill_keys(array_keys($galleryLabels),0);
foreach($gallery as $entry){$counts['all']++;$counts[$entry['kind']]++;}
$filtered=$galleryKind==='all'?$gallery:array_values(array_filter($gallery,static fn($e)=>$e['kind']===$galleryKind));
$total=count($filtered);$perPage=$galleryFull?24:12;
$pageCount=max(1,(int)ceil($total/$perPage));$galleryPage=$galleryFull?max(1,min($pageCount,(int)($_GET['page']??1))):1;
$visible=$galleryFull?array_slice($filtered,($galleryPage-1)*$perPage,$perPage):($galleryKind==='all'?assistant_gallery_mixed($filtered,$perPage):array_slice($filtered,0,$perPage));
?>
<section class="landing-gallery" aria-labelledby="gallery-title">
<div class="landing-section-head"><div><p class="landing-eyebrow">IDEAS DE CONTENIDO</p><h2 id="gallery-title"><?= $galleryFull?'Explora tus propuestas':'Propuestas para tu marca' ?></h2><p>Fotografías, ilustraciones, mockups y reels con archivos reales, incluida la biblioteca inicial generada con IA y revisada.  Los conceptos gráficos sin material audiovisual están separados.</p></div><?php if(!$galleryFull):?><a class="cw-secondary" href="proposals.php?<?=h(http_build_query(['brand'=>$galleryBrand,'format'=>$galleryKind]))?>">Ver todas las ideas →</a><?php endif;?></div>
<div class="landing-gallery-toolbar"><div class="landing-filters" aria-label="Tipo de recurso"><a href="<?=h($galleryLink(['templates'=>0,'page'=>1]))?>" <?=!$galleryTemplates?'aria-current="page"':''?>>Contenido visual real</a><a href="<?=h($galleryLink(['templates'=>1,'page'=>1]))?>" <?=$galleryTemplates?'aria-current="page"':''?>>Incluir plantillas y conceptos</a></div><div class="landing-filters" aria-label="Red social"><?php foreach(['all'=>'Todas las redes','instagram'=>'Instagram','facebook'=>'Facebook','tiktok'=>'TikTok','linkedin'=>'LinkedIn'] as $pk=>$pl):?><a href="<?=h($galleryLink(['platform'=>$pk]))?>" <?=$galleryPlatform===$pk?'aria-current="page"':''?>><?=h($pl)?></a><?php endforeach;?></div><div class="landing-filters" aria-label="Filtrar por formato"><?php foreach($galleryLabels as $k=>$label):?><a href="<?=h($galleryLink(['format'=>$k]))?>" <?=$galleryKind===$k?'aria-current="page"':''?>><?=h($label)?> <small><?=$counts[$k]?></small></a><?php endforeach;?></div>
<?php if(count($brandOptions)>1):?><form method="get" class="landing-brand-filter" action="<?=h($galleryRoute)?>"><input type="hidden" name="format" value="<?=h($galleryKind)?>"><input type="hidden" name="platform" value="<?=h($galleryPlatform)?>"><label>Marca<select name="brand"><option value="0">Todas</option><?php foreach($brandOptions as $brand):?><option value="<?=(int)$brand['id']?>" <?=(int)$brand['id']===$galleryBrand?'selected':''?>><?=h($brand['name'])?></option><?php endforeach;?></select></label><button>Filtrar</button></form><?php endif;?></div>
<?php if($galleryError):?><p class="assistant-error" role="alert">No se pudo consultar la colección completa. Comprueba las migraciones.</p><?php endif;?>
<?php if(!$visible):?><div class="landing-empty"><div><h3><?= $galleryKind==='all'?'Tu próxima publicación empieza aquí':'Aún no hay propuestas de este formato' ?></h3><p>Todavía no hay archivos audiovisuales listos para este filtro. La galería se alimenta con generaciones completadas y muestras revisadas, no con fondos de relleno.</p></div><a class="cw-secondary" href="<?=h($galleryLink(['templates'=>1,'page'=>1]))?>">Ver conceptos mientras tanto</a><?php if($galleryCanEdit):?><a class="cw-primary" href="assistant.php?<?=h(http_build_query(['brand'=>$galleryBrand,'start'=>$galleryKind==='all'?'':$galleryKind]))?>#creative-composer">Crear contenido →</a><?php endif;?></div><?php else:?>
<div class="landing-grid"><?php foreach($visible as $g):?>
<article class="landing-card" data-format="<?=h($g['kind'])?>">
<div class="landing-preview"><?php if($g['mime']==='video/mp4'):?><video controls playsinline preload="none" <?php if(!empty($g['poster'])):?>poster="<?=h($g['poster'])?>"<?php elseif($g['source']==='starter'):?>poster="starter-preview.php?id=<?=h((string)$g['id'])?>"<?php endif;?> src="<?=h($g['preview'])?>"></video><?php else:?><img loading="lazy" decoding="async" src="<?=h($g['preview'])?>" alt="<?=h($g['title'])?>"><?php endif;?>
<span class="landing-format"><?=h($gallerySingular[$g['kind']])?><?=$g['pages']>1?' · '.$g['pages'].' páginas':''?></span></div>
<div class="landing-body"><small class="landing-meta"><?=h(ucfirst($g['platform']??'instagram'))?> · <?=h($g['brand'])?> · <?=h($g['status'])?></small><h3><?=h(mb_strimwidth($g['title'],0,110,'…'))?></h3>
<?php if(in_array($g['source'],['design','starter','shared_neural'],true)&&trim($g['caption'])!==''):?><p class="landing-description"><?=h(mb_strimwidth($g['caption'],0,120,'…'))?></p><?php endif;?>
<?php if($g['pending']):?><p class="landing-pending">Completa las imágenes antes de publicar.</p><?php elseif(!empty($g['quality_errors'])):?><p class="landing-pending">El diseño necesita revisión antes de publicar.</p><?php endif;?>
<?php if(in_array($g['source'],['starter','shared_neural'],true)):?><div class="landing-actions"><a class="cw-primary" href="<?=h($g['edit'])?>">Explorar idea</a></div><?php elseif($galleryCanEdit):?><div class="landing-actions"><form method="post" action="assistant.php" class="landing-card-form"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="action" value="gallery"><input type="hidden" name="source" value="<?=h($g['source'])?>"><input type="hidden" name="id" value="<?=$g['id']?>"><button class="cw-primary" name="op" value="publish" <?=($g['pending']||!empty($g['quality_errors']))?'disabled':''?>>Publicar</button><button class="cw-secondary" name="op" value="schedule" <?=($g['pending']||!empty($g['quality_errors']))?'disabled':''?>>Programar</button><button class="cw-secondary" name="op" value="edit">Editar</button></form></div><?php endif;?>
<?php if($g['source']==='design'&&$galleryCanEdit):?><a class="landing-design-link" href="graphic-create.php?brief=<?=$g['brief_id']?>"><span><strong><?=$g['variant_count']?> <?=$g['variant_count']===1?'diseño':'diseños'?> para esta idea</strong><small>La misma publicación, otros estilos visuales</small></span><span aria-hidden="true">→</span></a><?php endif;?>
</div></article><?php endforeach;?></div><?php endif;?>
<?php if($galleryFull&&$pageCount>1):?><nav class="landing-pagination" aria-label="Paginación"><?php if($galleryPage>1):?><a href="<?=h($galleryLink(['page'=>$galleryPage-1]))?>">← Anterior</a><?php endif;?><span>Página <?=$galleryPage?> de <?=$pageCount?></span><?php if($galleryPage<$pageCount):?><a href="<?=h($galleryLink(['page'=>$galleryPage+1]))?>">Siguiente →</a><?php endif;?></nav><?php endif;?>
</section>
