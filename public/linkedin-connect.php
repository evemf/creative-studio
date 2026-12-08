<?php
require __DIR__.'/../src/core.php';require __DIR__.'/../src/LinkedIn.php';session_boot();auth_require_role(db(),'admin');$db=db();$c=studio_config();$s=auth_tenant_statement($db);$tenant=(int)$s->fetchColumn();if(!$tenant){http_response_code(403);exit;}
$redirect=rtrim($c['public_url'],'/').'/linkedin-connect.php';
try {
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(empty($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??'')))throw new InvalidArgumentException('Sesión inválida');
  $brand=(int)($_POST['brand']??0);$s=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$s->execute([$tenant,$brand]);if(!$s->fetchColumn())throw new InvalidArgumentException('Marca inválida');
  if(($_POST['action']??'')==='disconnect'){$db->prepare("DELETE FROM social_connections WHERE tenant_id=? AND brand_id=? AND platform='linkedin'")->execute([$tenant,$brand]);header('Location: connections.php');exit;}
  li_ready($c);$state=bin2hex(random_bytes(32));$_SESSION['li_flow']=['state'=>$state,'tenant'=>$tenant,'brand'=>$brand,'expires'=>time()+600];header('Location: https://www.linkedin.com/oauth/v2/authorization?'.http_build_query(['response_type'=>'code','client_id'=>$c['linkedin_client_id'],'redirect_uri'=>$redirect,'state'=>$state,'scope'=>'openid profile w_member_social']));exit;
 }
 $f=$_SESSION['li_flow']??[];unset($_SESSION['li_flow']);if(($f['tenant']??0)!==$tenant||($f['expires']??0)<time()||!hash_equals($f['state']??'!',(string)($_GET['state']??''))||empty($_GET['code']))throw new InvalidArgumentException('Autorización cancelada o caducada');li_ready($c);
 $v=li_http('token',['grant_type'=>'authorization_code','code'=>$_GET['code'],'redirect_uri'=>$redirect,'client_id'=>$c['linkedin_client_id'],'client_secret'=>$c['linkedin_client_secret']])['data'];if(empty($v['access_token'])||empty($v['expires_in']))throw new RuntimeException('Token no recibido');if(isset($v['scope'])&&!in_array('w_member_social',preg_split('/[ ,]+/',$v['scope']),true))throw new InvalidArgumentException('Falta permiso de publicación');
 $p=li_http('userinfo',null,$v['access_token'])['data'];if(empty($p['sub']))throw new RuntimeException('Perfil no recibido');$a=['sub'=>$p['sub'],'name'=>$p['name']??'LinkedIn','token'=>$v['access_token'],'expires_at'=>time()+(int)$v['expires_in']];
 $db->prepare("INSERT INTO social_connections(tenant_id,brand_id,platform,credential) SELECT tenant_id,id,'linkedin',? FROM brands WHERE id=? AND tenant_id=? ON DUPLICATE KEY UPDATE credential=VALUES(credential)")->execute([tt_seal($a,$c),$f['brand'],$tenant]);header('Location: connections.php');exit;
}catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'LinkedIn no confirmó la conexión. Revisa permisos, credenciales y URL de retorno.';}
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="studio.css?v=5"><link rel="stylesheet" href="identity.css?v=10"><main><?= auth_banner($db) ?><h1>Conexión LinkedIn</h1><p><?=h($error)?></p><a href="connections.php">Volver</a></main></html>
