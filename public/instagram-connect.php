<?php
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/InstagramConnection.php';
session_boot();$db=db();$ctx=auth_require_role($db,'admin');$tenant=(int)$ctx['tenant'];$uid=(int)$ctx['user']['id'];$c=studio_config();$redirect=rtrim($c['public_url'],'/').'/instagram-connect.php';$error='';$candidates=[];
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hash_equals($_SESSION['csrf']??'!',(string)($_POST['csrf']??'')))throw new InvalidArgumentException('Sesión inválida.');
  $brand=(int)($_POST['brand']??0);$q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  if(($_POST['action']??'')==='confirm'){
   $f=$_SESSION['ig_candidate']??[];unset($_SESSION['ig_candidate']);
   if(($f['tenant']??0)!==$tenant||($f['brand']??0)!==$brand||($f['uid']??0)!==$uid||($f['expires']??0)<time())throw new InvalidArgumentException('Autorización caducada.');
   $account=ig_select_candidate($f['accounts']??[],(string)($_POST['account_id']??''));
   if(($account['provider']??'')==='instagram_unified')$account=ig_unified_confirm($c,$account);
   $db->prepare("INSERT INTO social_connections(tenant_id,brand_id,platform,credential) VALUES(?,?,'instagram',?) ON DUPLICATE KEY UPDATE credential=VALUES(credential)")->execute([$tenant,$brand,tt_seal($account,$c)]);
   audit($db,$uid,$tenant,'social.instagram_connected','brand:'.$brand,['provider'=>$account['provider']]);header('Location: connections.php#brand-'.$brand);exit;
  }
  $unified=ig_unified_enabled($c);if($unified)ig_unified_ready($c);else ig_direct_ready($c);$state=bin2hex(random_bytes(32));$_SESSION['ig_flow']=['state'=>$state,'tenant'=>$tenant,'brand'=>$brand,'uid'=>$uid,'unified'=>$unified,'expires'=>time()+600];unset($_SESSION['ig_candidate']);
  header('Location: '.($unified?ig_unified_authorize($c,$redirect,$state):ig_direct_authorize($c,$redirect,$state)));exit;
 }
 $f=$_SESSION['ig_flow']??[];unset($_SESSION['ig_flow']);
 if(($f['tenant']??0)!==$tenant||($f['uid']??0)!==$uid||($f['expires']??0)<time()||!hash_equals($f['state']??'!',(string)($_GET['state']??''))||empty($_GET['code']))throw new InvalidArgumentException('Autorización cancelada o caducada.');
 $brand=$f['brand'];$q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');if(!empty($f['unified'])){ig_unified_ready($c);$candidates=ig_unified_exchange($c,$redirect,(string)$_GET['code']);}else{ig_direct_ready($c);$candidates=[ig_direct_exchange($c,$redirect,(string)$_GET['code'])];}$_SESSION['ig_candidate']=['tenant'=>$tenant,'brand'=>$brand,'uid'=>$uid,'expires'=>time()+600,'accounts'=>$candidates];
}catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'Instagram no confirmó la conexión. Comprueba los permisos, la configuración de Meta y la URL de retorno.';}
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Conectar Instagram</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><main><?=auth_banner($db)?><h1>Conectar solo Instagram</h1><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><?php foreach($candidates as $candidate):?><article><h2>@<?=h($candidate['username'])?></h2><p>Confirma la cuenta profesional. No se conectará Facebook ni se modificará ninguna otra red.</p><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="account_id" value="<?=h($candidate['id'])?>"><button name="action" value="confirm">Confirmar cuenta de Instagram</button></form></article><?php endforeach;?><a href="connections.php">Volver a conexiones</a></main></html>
