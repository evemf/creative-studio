<?php
// Included only after platform administrator authorization in admin.php.
require_once __DIR__.'/../../src/MetaAdsConnection.php';
$adStatus=meta_ads_provider_status($sc);
$providers=social_provider_catalog($sc);$statuses=[];$accounts=[];
foreach($providers as $network=>$provider){$statuses[$network]=social_provider_status($sc,$network);$accounts[$network]=[];}
$q=$db->query("SELECT s.brand_id,s.platform,s.credential,b.name brand_name,t.name tenant_name FROM social_connections s JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id JOIN tenants t ON t.id=s.tenant_id AND t.active=1 ORDER BY t.name,b.name,s.platform");
foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
 $net=$row['platform'];if(!isset($accounts[$net]))continue;
 try{$a=tt_open($row['credential'],$sc);$state=social_saved_state($net,$a);$name=(string)($a['name']??$a['username']??'Cuenta guardada');}
 catch(Throwable){$state='invalid';$name='Autorización no legible';}
 $accounts[$net][]=['brand_id'=>(int)$row['brand_id'],'brand'=>$row['brand_name'],'tenant'=>$row['tenant_name'],'name'=>$name,'state'=>$state];
}
$ready=count(array_filter($statuses,static fn($r)=>$r['ready']));$saved=0;foreach($accounts as $rows)$saved+=count($rows);
$envMap=['public_url (HTTPS público)'=>'STUDIO_PUBLIC_URL','oauth_encryption_key'=>'STUDIO_OAUTH_ENCRYPTION_KEY'];
?>
<section class="panel social-hub">
 <div class="social-hub-head"><div><p class="social-eyebrow">ADMINISTRACIÓN · REDES SOCIALES</p><h2>Centro de conexiones</h2><p>Configura las aplicaciones una vez. Cada marca autoriza sus propias cuentas sin compartir claves.</p></div><a class="button secondary" href="connections.php">Mis conexiones</a></div>
 <div class="social-overview"><div><small>Aplicaciones configuradas</small><strong><?=$ready?> / <?=count($providers)?></strong></div><div><small>Cuentas guardadas</small><strong><?=$saved?></strong></div><div><small>Publicador global</small><strong><?=empty($sc['allow_publish'])?'Desactivado':'Habilitado'?></strong></div></div>
 <p class="social-environment"><strong>Entorno actual</strong> <code><?=h($sc['public_url']??'Sin URL')?></code> · <?=empty($sc['allow_publish'])?'No se realizan envíos desde este entorno.':'Los envíos requieren cuenta, permisos y autorización.'?></p>
 <div class="social-provider-grid">
 <?php foreach($providers as $network=>$provider):$status=$statuses[$network];$rows=$accounts[$network];?>
 <article class="social-provider">
  <header><img src="visual/platform-<?=h($network)?>.svg" width="38" height="38" alt=""><div><h3><?=h($provider['name'])?></h3><small><?=h($provider['flow'])?></small></div><span class="social-status <?=$status['ready']?'is-ready':''?>"><?=$status['ready']?'Configurado':'Falta configuración'?></span></header>
  <div class="social-step"><strong>1. Aplicación</strong><p><?=$status['ready']?'Credenciales y URL presentes.':'Completa las variables privadas de este entorno.'?></p>
   <?php if(!$status['ready']):?><details><summary>Ver configuración pendiente (<?=count($status['missing'])?>)</summary><ul><?php foreach($status['missing'] as $missing):?><li><code><?=h($envMap[$missing]??(preg_match('/^[a-z_]+$/D',$missing)?'STUDIO_'.strtoupper($missing):$missing))?></code></li><?php endforeach;?></ul></details><?php endif;?>
   <label>URL de retorno<input readonly value="<?=h($status['callback'])?>" aria-label="URL de retorno <?=h($provider['name'])?>"></label>
   <a href="<?=h($provider['portal'])?>" target="_blank" rel="noopener noreferrer">Abrir portal de desarrolladores ↗</a>
  </div>
  <div class="social-step"><strong>2. Cuentas vinculadas <span class="social-count"><?=count($rows)?></span></strong>
   <?php if(!$rows):?><p>Aún no hay cuentas guardadas para esta red.</p><?php else:?>
    <div class="social-account-list"><?php foreach($rows as $account):?><div class="social-account"><div><strong><?=h($account['name'])?></strong><small><?=h($account['tenant'].' · '.$account['brand'])?></small><small><?=h(match($account['state']){'saved'=>'Guardada · acceso por comprobar','expired'=>'Caducada',default=>'Autorización inválida'})?></small></div>
     <form method="post" action="admin.php?tab=integrations"><?=$token?><input type="hidden" name="action" value="social_probe"><input type="hidden" name="network" value="<?=h($network)?>"><input type="hidden" name="brand" value="<?=$account['brand_id']?>"><button type="submit" class="secondary">Verificar acceso</button></form></div><?php endforeach;?></div>
   <?php endif;?>
  </div>
  <div class="social-step"><strong>3. Publicación y permisos</strong><p><?=h($provider['review'])?></p><small>Revisión externa y permiso de publicación no certificados. Verificar acceso no publica contenido.</small></div>
 </article><?php endforeach;?>
 <article class="social-provider"><header><img src="visual/platform-facebook.svg" width="38" height="38" alt=""><div><h3>Meta Ads</h3><small>Marketing API · solo lectura</small></div><span class="social-status <?=$adStatus['ready']?'is-ready':''?>"><?=$adStatus['ready']?'Configurado':'Falta configuración'?></span></header>
 <div class="social-step"><strong>1. Configuración de inicio de sesión</strong><p>En Meta for Developers crea una configuración de Facebook Login for Business para token de usuario con ads_read, sin ads_management. Solicita acceso avanzado cuando corresponda.</p>
 <?php if($adStatus['missing']):?><ul><?php foreach($adStatus['missing'] as $missing):?><li><code><?=h($envMap[$missing]??(preg_match('/^[a-z_]+$/D',$missing)?'STUDIO_'.strtoupper($missing):$missing))?></code></li><?php endforeach;?></ul><?php endif;?>
 <label>URL de retorno<input readonly value="<?=h($adStatus['callback'])?>" aria-label="URL de retorno Meta Ads"></label><a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener noreferrer">Abrir Meta for Developers</a></div>
 <div class="social-step"><strong>2. Autorización del cliente</strong><p>En Redes sociales, selecciona una marca, conecta la cuenta publicitaria y confirma su identidad. Las credenciales se guardan cifradas por marca.</p></div>
 <div class="social-step"><strong>3. Alcance actual</strong><p>Estadísticas de campañas y simulación de creatividades. No se crean campañas remotas ni se autorizan gastos. Los anuncios se activan desde Ads Manager.</p></div></article>
 </div>
 <p class="social-footnote">Las cuentas guardadas son las autorizaciones de la base de datos de este entorno; no se muestran tokens. Los permisos externos, el dominio y la publicación efectiva requieren validación independiente.</p>
</section>
