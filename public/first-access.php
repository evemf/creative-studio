<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ClientOnboarding.php';
session_boot();$db=db();$pending=$_SESSION['initial_access']??null;
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
if(!is_array($pending)||($pending['expires']??0)<time()){unset($_SESSION['initial_access']);header('Location: index.php');exit;}
$q=$db->prepare('SELECT u.id,u.tenant_id,u.password,u.email,u.must_change_password,t.name FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=? AND u.active=1 AND t.active=1 AND u.temporary_password_expires_at>UTC_TIMESTAMP()');$q->execute([(int)$pending['id']]);$u=$q->fetch();
if(!$u||!$u['must_change_password']||!hash_equals(hash('sha256',$u['password']),(string)$pending['version'])){unset($_SESSION['initial_access']);header('Location: index.php');exit;}
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit;}
 $new=$_POST['password']??null;
 if(!is_string($new)||!client_password_valid($new)||$new!==($_POST['confirm']??null))$msg=client_password_rule().' Confirma la misma contraseña.';
 elseif(password_verify($new,$u['password']))$msg='Elige una contraseña distinta de la temporal.';
 else{
  $hash=password_hash($new,PASSWORD_DEFAULT);$db->beginTransaction();
  try{$q=$db->prepare('UPDATE users SET password=?,must_change_password=0,temporary_password_expires_at=NULL WHERE id=? AND password=? AND must_change_password=1 AND active=1 AND temporary_password_expires_at>UTC_TIMESTAMP()');$q->execute([$hash,$u['id'],$u['password']]);if($q->rowCount()!==1)throw new RuntimeException('Acceso caducado o actualizado');
  $db->prepare('DELETE FROM password_resets WHERE user_id=?')->execute([$u['id']]);audit($db,(int)$u['id'],(int)$u['tenant_id'],'auth.first_password_changed');$db->commit();
  session_regenerate_id(true);$_SESSION=['uid'=>(int)$u['id'],'password_version'=>hash('sha256',$hash),'csrf'=>bin2hex(random_bytes(32))];auth_forget();header('Location: brand.php');exit;
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$msg='No se pudo completar el acceso. Vuelve a iniciar sesión.';}
 }
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Configura tu acceso · Eveliax Studio</title><link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="login.css?v=1"></head><body class="auth-page"><main class="auth-shell"><div class="auth-card"><header class="auth-header"><img src="studio-eveliax.webp" class="auth-logo" alt="Eveliax Creative Studio"><h1>Tu primera contraseña</h1><p>Bienvenido/a a <?=h($u['name'])?>. Crea una contraseña propia para continuar.</p></header><?php if($msg):?><p role="alert" class="auth-alert"><?=h($msg)?></p><?php endif;?><form class="auth-form" method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><label for="new-password">Nueva contraseña</label><input id="new-password" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="password-rule"><small id="password-rule"><?=h(client_password_rule())?></small><label for="confirm-password">Repite la contraseña</label><input id="confirm-password" name="confirm" type="password" required autocomplete="new-password"><button class="auth-submit">Guardar y configurar mi marca</button></form><a class="auth-back" href="index.php">Volver al acceso</a></div><footer class="auth-footer">Eveliax Creative Studio</footer></main></body></html>
