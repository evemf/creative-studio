<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
session_boot();$db=db();$ctx=auth_require_platform_admin($db);
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('Sesión caducada');}
 $id=filter_var($_POST['tenant']??null,FILTER_VALIDATE_INT);
 if($id===false||$id<0){http_response_code(400);exit('Espacio inválido');}
 if($id>0){$q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1');$q->execute([$id]);if(!$q->fetchColumn()){http_response_code(404);exit('Espacio no disponible');}}
 if(($_POST['destination']??'')==='platform')$id=0;
 auth_switch_tenant($db,$id===(int)$ctx['user']['tenant_id']?0:$id);
 // Drop forms issued for the previous tenant; IDs and access remain tenant-scoped.
 $_SESSION['csrf']=bin2hex(random_bytes(32));
 $destination=match($_POST['destination']??''){'library'=>'resources.php','proposals'=>'proposals.php?origin=mine','contents'=>'contents.php','platform'=>'admin.php',default=>'home.php'};
 header('Location: '.$destination);exit;
}
$rows=$db->query('SELECT t.id,t.name,t.active,(SELECT COUNT(*) FROM brands b WHERE b.tenant_id=t.id) brands,(SELECT COUNT(*) FROM users u WHERE u.tenant_id=t.id AND u.active=1) users FROM tenants t ORDER BY t.name,t.id')->fetchAll();
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Espacios de trabajo · Eveliax Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><link rel="stylesheet" href="publishing-hub.css"><script src="studio.js?v=27" defer></script></head><body><main class="ph-shell"><?=auth_banner($db)?><header class="ph-heading"><div><small>MI AGENCIA</small><h1>Espacios de trabajo</h1><p>Elige tu negocio o el cliente para el que vas a trabajar. No necesitas iniciar sesión como otra persona.</p></div><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="tenant" value="0"><button name="destination" value="platform">Volver a superadministración</button></form></header><div class="ph-grid"><?php foreach($rows as $r):$own=(int)$r['id']===(int)$ctx['user']['tenant_id'];$active=(int)$r['id']===(int)$ctx['tenant'];?><section class="ph-panel"><small><?=$own?'MI ESPACIO':'CLIENTE'?><?=$active?' · ACTIVO':''?></small><h2><?=h($r['name'])?></h2><p><?=(int)$r['brands']?> marcas · <?=(int)$r['users']?> usuarios</p><?php if($r['active']):?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button name="tenant" value="<?=$own?0:(int)$r['id']?>"><?=$active?'Abrir espacio':($own?'Volver a mi espacio':'Gestionar cliente')?></button></form><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="tenant" value="<?=$own?0:(int)$r['id']?>"><button name="destination" value="library" class="secondary">Biblioteca privada</button><button name="destination" value="proposals" class="secondary">Propuestas de marca</button><button name="destination" value="contents" class="secondary">Contenidos del cliente</button></form><?php else:?><p>Cliente suspendido</p><?php endif;?></section><?php endforeach;?></div><p>Para gestionar clientes, usuarios y servicios, vuelve primero a superadministración.</p></main></body></html>
