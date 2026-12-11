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
  $key=$r['brand_id'].':'.$r['platform'];if($key!==($_POST['account']??''))continue;
  try{
   $a=tt_open($r['credential'],$c);$network=$r['platform'];$id=social_connection_identity($network,$a);
   if($id==='')throw new RuntimeException('No hay identidad registrada.');
   if(!empty($a['expires_at'])&&$a['expires_at']<=time()){$results[$key]=$network==='tiktok'&&!empty($a['refresh_token'])?'Token vencido; renovación pendiente del publicador.':'Autorización caducada. Reconecta la cuenta.';continue;}
   if($network==='tiktok'){$v=tt_user_info($a['access_token']);$remote=$v['open_id']??'';}
   elseif($network==='linkedin'){$v=li_http('userinfo',null,$a['token'])['data'];$remote=$v['sub']??'';}
   elseif(($a['provider']??'')==='instagram_login'){$v=ig_direct_http('me',['fields'=>'user_id,username'],$a['token'],$a['version']);$remote=$v['user_id']??$v['id']??'';}
   else{if(!preg_match('/^\d+$/D',$id))throw new RuntimeException('Identidad inválida');$c['meta_graph_version']=$a['version']??meta_version($c);$v=meta_get($c,$id,['fields'=>'id'],$a['token']);$remote=$v['id']??'';}
   $results[$key]=(string)$remote===$id?'Identidad accesible ahora. El permiso de publicar requiere validación aparte.':'Identidad no confirmada. Reconecta la cuenta.';
  }catch(Throwable){$results[$key]='No se pudo validar la conexión. Reconecta o contacta con soporte.';}
 }
}
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Diagnóstico de conexiones</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><script src="studio.js?v=24" defer></script><main><?=auth_banner($db)?><a href="connections.php">Conexiones</a><h1>Diagnóstico de conexiones</h1><p>Comprueba el acceso de cada cuenta sin publicar nada. No certifica permisos de publicación.</p><?php foreach($rows as $r):$key=$r['brand_id'].':'.$r['platform'];?><article><h2><?=h($r['name'].' · '.(social_provider_catalog($c)[$r['platform']]['name']))?></h2><p><?=h($results[$key]??'Autorización guardada, sin comprobar')?></p><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="account" value="<?=h($key)?>">Comprobar identidad</button></form></article><?php endforeach;?><?php if(!$rows):?><p>No hay cuentas conectadas.</p><?php endif;?><a href="social-help.php">Resolver incidencias</a></main></html>
