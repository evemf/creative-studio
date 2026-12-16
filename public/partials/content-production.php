<?php
// Tenant-owned in-progress work. No generation, approvals or provider calls here.
$filterBrand=$brand;$p=max(1,min(1000,(int)($_GET['page']??1)));$limit=24;$offset=($p-1)*$limit;
$sql="SELECT o.id,o.request,o.status,o.updated_at,b.name brand_name,
 (SELECT COUNT(*) FROM production_items i WHERE i.order_id=o.id AND i.tenant_id=o.tenant_id AND i.brand_id=o.brand_id) pieces,
 (SELECT COUNT(*) FROM production_items i WHERE i.order_id=o.id AND i.tenant_id=o.tenant_id AND i.brand_id=o.brand_id AND i.status IN ('review','approved','published')) ready
 FROM production_orders o JOIN brands b ON b.id=o.brand_id AND b.tenant_id=o.tenant_id
 WHERE o.tenant_id=? AND ".workspace_public_brand_sql('b')." AND ".workspace_manual_order_sql('o')."
 AND EXISTS (SELECT 1 FROM production_items i WHERE i.order_id=o.id AND i.tenant_id=o.tenant_id AND i.brand_id=o.brand_id AND COALESCE(i.publication_id,0)=0 AND i.status<>'cancelled')";
$args=[$tenant];if($filterBrand){$sql.=' AND o.brand_id=?';$args[]=$filterBrand;}
$work=[];$workError=false;
try{$s=$db->prepare($sql.' ORDER BY o.updated_at DESC,o.id DESC LIMIT ? OFFSET ?');studio_execute_paged($s,$args,25,$offset);$work=$s->fetchAll();}catch(PDOException $e){error_log('Content production list unavailable');$workError=true;}
$more=count($work)>$limit;$work=array_slice($work,0,$limit);
$labels=['planned'=>'En preparación','producing'=>'Generando','review'=>'Para revisar','approved'=>'Para preparar publicación','failed'=>'Requiere atención','authorization'=>'Requiere autorización','blocked'=>'Requiere atención','cancelled'=>'Cancelado','published'=>'Publicado'];
?><section class="content-work">
<p>Creaciones que todavía no se han convertido en publicaciones. Abre una para revisar sus archivos y continuar sin empezar de nuevo.</p>
<form method="get" class="content-filters"><input type="hidden" name="view" value="production"><label>Marca<select name="brand"><option value="0">Todas las marcas</option><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$filterBrand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Filtrar</button></form>
<?php if($workError):?><p role="alert">No se han podido consultar tus creaciones.</p><?php elseif(!$work):?><div class="content-empty"><h2>No hay creaciones en preparación</h2><p>Cuando generes contenido podrás continuar aquí.</p><a href="assistant.php">Crear contenido</a></div><?php else:?><div class="content-work-list"><?php foreach($work as $o):?><article class="content-work-row"><div><small><?=h($o['brand_name'])?> · #<?=(int)$o['id']?></small><h2><?=h(mb_strimwidth((string)$o['request'],0,150,'…'))?></h2><span class="content-work-status"><?=h($labels[$o['status']]??'En preparación')?> · <?=(int)$o['ready']?> de <?=(int)$o['pieces']?> piezas revisables</span><progress max="<?=max(1,(int)$o['pieces'])?>" value="<?=(int)$o['ready']?>" aria-label="Piezas revisables"></progress></div><a class="button" href="assistant.php?order=<?=(int)$o['id']?>#order">Continuar</a></article><?php endforeach;?></div><?php endif;?>
<nav class="content-work-pages" aria-label="Páginas"><?php if($p>1):?><a href="contents.php?view=production&amp;brand=<?=(int)$filterBrand?>&amp;page=<?=(int)$p-1?>">Anterior</a><?php endif;?><span>Página <?=(int)$p?></span><?php if($more):?><a href="contents.php?view=production&amp;brand=<?=(int)$filterBrand?>&amp;page=<?=(int)$p+1?>">Siguiente</a><?php endif;?></nav></section><?php /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- every value on this line is escaped with h()/infra_h() (htmlspecialchars ENT_QUOTES), cast to int, or built by auth_banner()/platform_navigation() which escape internally; Semgrep does not model these wrappers. */ ?>
