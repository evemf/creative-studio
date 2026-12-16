<?php
require __DIR__.'/../src/core.php';require_once __DIR__.'/../src/InstagramConnection.php';
require_once __DIR__.'/../src/SocialConnections.php';
session_boot();social_oauth_headers();$db=db();$ctx=auth_require_role($db,'admin');$tenant=(int)$ctx['tenant'];$uid=(int)$ctx['user']['id'];$c=studio_config();$redirect=rtrim($c['public_url'],'/').'/instagram-connect.php';$error='';$candidates=[];
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!social_csrf_ok($_SESSION['csrf']??null,$_POST['csrf']??null))throw new InvalidArgumentException('Sesión inválida.');
  $brand=(int)($_POST['brand']??0);$q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  if(($_POST['action']??'')==='confirm'){
   $f=$_SESSION['ig_candidate']??[];unset($_SESSION['ig_candidate']);
   if(($f['tenant']??0)!==$tenant||($f['brand']??0)!==$brand||($f['uid']??0)!==$uid||($f['expires']??0)<time())throw new InvalidArgumentException('Autorización caducada.');
   $account=ig_select_candidate(tt_open($f['credential'],$c)['accounts']??[],(string)($_POST['account_id']??''));
   if(($account['provider']??'')==='instagram_unified')$account=ig_unified_confirm($c,$account);
   social_save_connections($db,$c,$tenant,$brand,$uid,['instagram'=>$account]);header('Location: connections.php#brand-'.$brand);exit;
  }
  social_require_provider($c,'instagram');$unified=ig_unified_enabled($c);if($unified)ig_unified_ready($c);else ig_direct_ready($c);$state=bin2hex(random_bytes(32));$_SESSION['ig_flow']=['state'=>$state,'tenant'=>$tenant,'brand'=>$brand,'uid'=>$uid,'unified'=>$unified,'expires'=>time()+600];unset($_SESSION['ig_candidate']);
  header('Location: '.($unified?ig_unified_authorize($c,$redirect,$state):ig_direct_authorize($c,$redirect,$state)));exit;
 }
 $f=$_SESSION['ig_flow']??[];unset($_SESSION['ig_flow']);
 if(($f['tenant']??0)!==$tenant||($f['uid']??0)!==$uid||($f['expires']??0)<time()||!hash_equals($f['state']??'!',(string)($_GET['state']??''))||empty($_GET['code']))throw new InvalidArgumentException('Autorización cancelada o caducada.');
 $brand=(int)$f['brand'];$q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');if(!empty($f['unified'])){ig_unified_ready($c);$candidates=ig_unified_exchange($c,$redirect,(string)$_GET['code']);}else{ig_direct_ready($c);$candidates=[ig_direct_exchange($c,$redirect,(string)$_GET['code'])];}$_SESSION['ig_candidate']=['tenant'=>$tenant,'brand'=>$brand,'uid'=>$uid,'expires'=>time()+600,'credential'=>tt_seal(['accounts'=>$candidates],$c)];
}catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'Instagram no confirmó la conexión. Intenta conectar de nuevo o contacta con soporte.';}
// nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- every value on this line is escaped with h()/infra_h() (htmlspecialchars ENT_QUOTES), cast to int, or built by auth_banner()/platform_navigation() which escape internally; Semgrep does not model these wrappers.
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Conectar Instagram</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=10"><main><?=auth_banner($db)?><h1>Conectar solo Instagram</h1><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><?php foreach($candidates as $candidate):?><article><h2>@<?=h($candidate['username'])?></h2><p>Confirma la cuenta profesional. No se conectará Facebook ni se modificará ninguna otra red.</p><form method="post" action="instagram-connect.php"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="brand" value="<?=(int)$brand?>"><input type="hidden" name="account_id" value="<?=h($candidate['id'])?>"><button name="action" value="confirm">Confirmar cuenta de Instagram</button></form></article><?php endforeach;?><a href="connections.php">Volver a conexiones</a></main></html>
