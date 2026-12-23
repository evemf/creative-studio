<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/MetaAdsConnection.php';
session_boot();social_oauth_headers();header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$db=db();$ctx=auth_require_role($db,'admin');$tenant=(int)$ctx['tenant'];$uid=(int)$ctx['user']['id'];$c=studio_config();$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$error='';$candidates=[];$brand=0;
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!social_csrf_ok($csrf,$_POST['csrf']??null))throw new InvalidArgumentException('Sesión no válida.');
  $brand=(int)($_POST['brand']??0);meta_ads_brand($db,$tenant,$brand);
  $action=$_POST['action']??'start';
  if($action==='verify'){
   $last=(int)($_SESSION['meta_ads_probe_at'][$brand]??0);if($last>time()-60)throw new InvalidArgumentException('Espera un minuto antes de repetir la comprobación.');
   $_SESSION['meta_ads_probe_at'][$brand]=time();
   $a=meta_ads_saved($db,$c,$tenant,$brand)??[];$r=meta_ads_verify($c,$a);
   $_SESSION['meta_ads_probe'][$brand]=['at'=>time(),'tenant'=>$tenant,'account'=>$a['account_id']??'','result'=>$r];
   audit($db,$uid,$tenant,'meta_ads.verified','brand:'.$brand,['state'=>$r['state']]);header('Location: connections.php#brand-'.$brand);exit;
  }
  if($action==='disconnect'){unset($_SESSION['meta_ads_probe'][$brand]);meta_ads_save($db,$c,$tenant,$brand,$uid,null);header('Location: connections.php#brand-'.$brand);exit;}
  if($action==='confirm'){
   $f=$_SESSION['meta_ads_candidate']??[];unset($_SESSION['meta_ads_candidate']);if(!social_flow_matches($f,$tenant,$uid,$brand))throw new InvalidArgumentException('Autorización caducada.');
   $id=$_POST['account']??null;if(!is_string($id)||!preg_match('/^act_\d{1,30}$/D',$id))throw new InvalidArgumentException('Cuenta no válida.');
   $a=tt_open($f['credential'],$c)['accounts'][$id]??null;if(!is_array($a))throw new InvalidArgumentException('Cuenta no autorizada.');
   meta_ads_save($db,$c,$tenant,$brand,$uid,$a);unset($_SESSION['meta_ads_probe'][$brand]);header('Location: connections.php#brand-'.$brand);exit;
  }
  if($action!=='start')throw new InvalidArgumentException('Acción no válida.');
  $state=bin2hex(random_bytes(32));$url=meta_ads_authorize($c,$state);unset($_SESSION['meta_ads_candidate']);
  $_SESSION['meta_ads_flow']=['tenant'=>$tenant,'uid'=>$uid,'brand'=>$brand,'state'=>$state,'expires'=>time()+600];
  header('Location: '.$url);exit;
 }
 $flow=$_SESSION['meta_ads_flow']??[];unset($_SESSION['meta_ads_flow']);
 if(!social_flow_matches($flow,$tenant,$uid)||!is_string($_GET['state']??null)||!hash_equals($flow['state']??'!',$_GET['state'])||!is_string($_GET['code']??null)||$_GET['code']==='')throw new InvalidArgumentException('Autorización cancelada o caducada.');
 $brand=(int)$flow['brand'];meta_ads_brand($db,$tenant,$brand);
 $candidates=meta_ads_candidates($c,$_GET['code']);$_SESSION['meta_ads_candidate']=['tenant'=>$tenant,'uid'=>$uid,'brand'=>$brand,'expires'=>time()+600,'credential'=>tt_seal(['accounts'=>$candidates],$c)];
}catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'Meta no confirmó el acceso publicitario. Revisa los permisos o contacta con soporte.';}
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Conectar Meta Ads</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="social-workspace.css?v=3"><main class="social-workspace"><?=auth_banner($db)?><header class="social-head"><a href="connections.php">← Conexiones</a><h1>Selecciona la cuenta publicitaria</h1><p>Solo lectura de campañas y estadísticas. No permite crear anuncios ni gastar dinero.</p></header><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><div class="social-grid"><?php foreach($candidates as $a):?><article class="social-channel"><h2><?=h($a['name'])?></h2><p><?=h($a['account_id'])?> · <?=h($a['currency'])?></p><p><?=($a['account_status']===1?'Cuenta activa según Meta':'Estado de cuenta: requiere revisión en Meta')?></p><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="account" value="<?=h($a['account_id'])?>"><button name="action" value="confirm">Conectar esta cuenta</button></form></article><?php endforeach;?></div></main></html>
