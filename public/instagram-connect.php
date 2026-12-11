<?php
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/InstagramConnection.php';
session_boot();$db=db();$ctx=auth_require_role($db,'admin');$tenant=(int)$ctx['tenant'];$uid=(int)$ctx['user']['id'];$c=studio_config();$redirect=rtrim($c['public_url'],'/').'/instagram-connect.php';$error='';$candidate=null;
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hash_equals($_SESSION['csrf']??'!',(string)($_POST['csrf']??'')))throw new InvalidArgumentException('Sesión inválida.');
  $brand=(int)($_POST['brand']??0);$q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  if(($_POST['action']??'')==='confirm'){
   $f=$_SESSION['ig_candidate']??[];unset($_SESSION['ig_candidate']);
   if(($f['tenant']??0)!==$tenant||($f['brand']??0)!==$brand||($f['uid']??0)!==$uid||($f['expires']??0)<time())throw new InvalidArgumentException('Autorización caducada.');
   $db->prepare("INSERT INTO social_connections(tenant_id,brand_id,platform,credential) VALUES(?,?,'instagram',?) ON DUPLICATE KEY UPDATE credential=VALUES(credential)")->execute([$tenant,$brand,tt_seal($f['account'],$c)]);
   audit($db,$uid,$tenant,'social.instagram_connected','brand:'.$brand,['provider'=>'instagram_login']);header('Location: connections.php#brand-'.$brand);exit;
  }
  ig_direct_ready($c);$state=bin2hex(random_bytes(32));$_SESSION['ig_flow']=['state'=>$state,'tenant'=>$tenant,'brand'=>$brand,'uid'=>$uid,'expires'=>time()+600];unset($_SESSION['ig_candidate']);
  header('Location: '.ig_direct_authorize($c,$redirect,$state));exit;
 }
 $f=$_SESSION['ig_flow']??[];unset($_SESSION['ig_flow']);
 if(($f['tenant']??0)!==$tenant||($f['uid']??0)!==$uid||($f['expires']??0)<time()||!hash_equals($f['state']??'!',(string)($_GET['state']??''))||empty($_GET['code']))throw new InvalidArgumentException('Autorización cancelada o caducada.');
 ig_direct_ready($c);$brand=$f['brand'];$candidate=ig_direct_exchange($c,$redirect,(string)$_GET['code']);$_SESSION['ig_candidate']=['tenant'=>$tenant,'brand'=>$brand,'uid'=>$uid,'expires'=>time()+600,'account'=>$candidate];
}catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'Instagram no confirmó la conexión. Comprueba los permisos, el ID específico de Instagram y la URL de retorno.';}
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Conectar Instagram</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><main><?=auth_banner($db)?><h1>Conectar solo Instagram</h1><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><?php if($candidate):?><article><h2>@<?=h($candidate['username'])?></h2><p>Confirma la cuenta profesional. No se conectará Facebook ni se modificará ninguna otra red.</p><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="brand" value="<?=$brand?>"><button name="action" value="confirm">Confirmar cuenta de Instagram</button></form></article><?php endif;?><a href="connections.php">Volver a conexiones</a></main></html>
