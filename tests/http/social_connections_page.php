<?php
declare(strict_types=1);
// Client-facing social connections: plain language, no platform OAuth setup, read-only check, isolation.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/TikTok.php';
$db=test_db_fresh();$a=test_tenant($db,'A');$b=test_tenant($db,'B');
$pw=http_user($db,$a,'social-a@test.invalid');$pwB=http_user($db,$b,'social-b@test.invalid');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$a,'Taller Cerámica','Contexto']);$brand=(int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$b,'Otra marca','Contexto']);$brandB=(int)$db->lastInsertId();
$env=new HttpEnv($db);$cfg=require $env->configFile;
// Expired Instagram authorization: the check must say so without calling the provider.
$db->prepare('INSERT INTO social_connections(tenant_id,brand_id,platform,credential) VALUES(?,?,?,?)')->execute([$a,$brand,'instagram',tt_seal(['id'=>'1789','token'=>'expired-token','expires_at'=>time()-60,'username'=>'tallerceramica'],$cfg)]);
$c=new HttpClient($env);$c->login('social-a@test.invalid',$pw);$d=new HttpClient($env);$d->login('social-b@test.invalid',$pwB);
$page=$c->get('connections.php');$plain=preg_replace('/\s+/',' ',strip_tags($page['body']));
check($page['status']===200&&str_contains($plain,'Redes sociales')&&str_contains($plain,'1 de 4 conectadas'),'brand summary');
check(!preg_match('/OAuth|localhost|Registra exactamente|config\.php/i',$plain),'no platform setup or technical wording for clients');
check(preg_match('/data-network="instagram" data-state="warn"/',$page['body'])===1&&str_contains($plain,'Necesita volver a conectarse'),'expired connection flagged');
check(substr_count($page['body'],'data-network=')===4&&str_contains($plain,'Comprobar conexión'),'four networks and a check action for the connected one');
$r=$c->post('connections.php',['action'=>'verify','brand'=>$brand,'platform'=>'instagram']);check($r['status']===302,'verify redirects');
$plain=preg_replace('/\s+/',' ',strip_tags($c->get('connections.php')['body']));check(str_contains($plain,'Acceso caducado: vuelve a conectar'),'check result shown in plain words');
check(str_contains($c->post('connections.php',['action'=>'verify','brand'=>$brand,'platform'=>'instagram'])['body'],'Espera un minuto'),'checks are rate limited');
check(str_contains($c->post('connections.php',['action'=>'verify','brand'=>$brand,'platform'=>'tiktok'])['body'],'Esta red no está conectada.'),'unconnected network cannot be checked');
check(str_contains($d->post('connections.php',['action'=>'verify','brand'=>$brand,'platform'=>'instagram'])['body'],'Esta red no está conectada.'),'other tenant cannot check this brand');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='social.verified'")->fetchColumn()===1,'check audited once');
$bad=clone $c;$bad->csrf=str_repeat('0',64);check(str_contains($bad->post('connections.php',['action'=>'verify','brand'=>$brand,'platform'=>'instagram'])['body'],'Sesión inválida'),'CSRF enforced');
check(!str_contains($d->get('connections.php')['body'],'Taller Cerámica'),'brands isolated per tenant');
$r=$c->post('connections.php',['action'=>'disconnect','brand'=>$brand,'platform'=>'instagram']);
check($r['status']===302&&(int)$db->query('SELECT COUNT(*) FROM social_connections')->fetchColumn()===0,'disconnect');
echo "Social connections page OK (".test_checks()." checks)\n";
