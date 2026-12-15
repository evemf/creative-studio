<?php
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SocialConnections.php';
require_once __DIR__.'/../src/InstagramConnection.php';
require_once __DIR__.'/../src/LinkedIn.php';
session_boot();social_oauth_headers();$db=db();$ctx=auth_require_role($db,'admin');$tenant=(int)$ctx['tenant'];$c=studio_config();$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare("SELECT c.brand_id,c.platform,c.credential,b.name FROM social_connections c JOIN brands b ON b.id=c.brand_id AND b.tenant_id=c.tenant_id WHERE c.tenant_id=? AND c.platform IN ('instagram','facebook','tiktok','linkedin')");$q->execute([$tenant]);$rows=$q->fetchAll();$results=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!social_csrf_ok($csrf,$_POST['csrf']??null)){http_response_code(403);exit;}
 foreach($rows as $r){
  $key=$r['brand_id'].':'.$r['platform'];if(($_POST['account']??'')!=='all'&&$key!==($_POST['account']??''))continue;
  try{
   $a=tt_open($r['credential'],$c);$result=social_verify_saved($r['platform'],$a,$c);
   $results[$key]=$result['detail'];
  }catch(Throwable){$results[$key]='No se pudo validar la conexión. Reconecta o contacta con soporte.';}
 }
}
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Diagnóstico de conexiones</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><script src="studio.js?v=24" defer></script><main><?=auth_banner($db)?><a href="connections.php">Conexiones</a><h1>Diagnóstico de conexiones</h1><p>Comprueba el acceso de cada cuenta sin publicar nada. No certifica permisos de publicación.</p>
<section><h2>Disponibilidad de las integraciones</h2><p>La configuración de la aplicación, la autorización de una cuenta y una publicación real son comprobaciones independientes.</p>
<?php foreach(social_provider_catalog($c) as $network=>$provider):$providerStatus=social_provider_status($c,$network);$count=count(array_filter($rows,static fn($r)=>$r['platform']===$network));?>
<article><h3><?=h($provider['name'])?></h3><p><?=h($providerStatus['ready']?'Aplicación configurada':'Configuración pendiente')?> · <?=$count?> cuenta(s) guardada(s)</p>
<?php if(!empty($ctx['user']['platform_admin'])):?><p><?=h($providerStatus['ready']?'OAuth disponible para iniciar la conexión':'Falta: '.implode(', ',$providerStatus['missing']))?></p><p>Callback: <code><?=h($providerStatus['callback'])?></code></p><?php endif;?>
<p><?=h($provider['review'])?></p></article><?php endforeach;?></section><?php if($rows):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="account" value="all">Comprobar todas las conexiones</button></form><?php endif;?><?php foreach($rows as $r):$key=$r['brand_id'].':'.$r['platform'];?><article><h2><?=h($r['name'].' · '.(social_provider_catalog($c)[$r['platform']]['name']))?></h2><p><?=h($results[$key]??'Autorización guardada, sin comprobar')?></p><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="account" value="<?=h($key)?>">Comprobar identidad</button></form></article><?php endforeach;?><?php if(!$rows):?><p>No hay cuentas conectadas.</p><?php endif;?><a href="social-help.php">Resolver incidencias</a></main></html>
