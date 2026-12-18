<?php
declare(strict_types=1);
// Superadmin credential diagnosis page: superadmin only, CSRF, no key in HTML, decryption error explained.
require __DIR__.'/lib.php';
require_once TEST_ROOT.'/src/Services.php';
$db=test_db_fresh();$a=test_tenant($db,'A');$p=test_tenant($db,'Plataforma');
$pw=http_user($db,$a,'owner-a@test.invalid');$pwAdmin=http_user($db,$p,'root@test.invalid','owner',true);
$env=new HttpEnv($db);$admin=new HttpClient($env);$admin->login('root@test.invalid',$pwAdmin);$client=new HttpClient($env);$client->login('owner-a@test.invalid',$pw);
// A credential sealed by another instance (different oauth_encryption_key): no provider call is possible or made.
$foreign=['oauth_encryption_key'=>base64_encode(random_bytes(32))];$secret='rpa_'.bin2hex(random_bytes(23));
$db->prepare("INSERT INTO service_credentials(service,sealed,hint,updated_by) VALUES('runpod',?,?,1)")->execute([secret_seal($secret,$foreign),'…'.substr($secret,-4)]);
$page=$admin->get('admin.php?tab=services');
check($page['status']===200&&str_contains($page['body'],'Diagnóstico de credenciales')&&str_contains($page['body'],'NO descifra'),'inventory flags the undecryptable credential before any check');
check(str_contains($page['body'],'value="credential_diagnose"'),'diagnose action offered');
check(str_contains($page['body'],'Qué falta / evidencia')&&str_contains($page['body'],'STUDIO_RUNPOD_API_KEY'),'readiness and exact Coolify variable visible');
$r=$admin->post('admin.php',['action'=>'credential_diagnose']);check($r['status']===302,'diagnose redirects');
$page=$admin->get('admin.php?tab=services');$plain=preg_replace('/\s+/',' ',strip_tags($page['body']));
check(str_contains($plain,'No se puede descifrar')&&str_contains($plain,'Base de datos')&&str_contains($plain,'en uso'),'verdict, environment and effective source shown');
check(!str_contains($page['body'],$secret)&&!str_contains($page['body'],substr($secret,4,16)),'key never rendered');
check(str_contains($admin->post('admin.php',['action'=>'credential_diagnose'])['body'],'Espera unos segundos'),'repeated diagnosis throttled');
check((int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='credential.diagnose'")->fetchColumn()===1,'diagnosis audited');
check(!str_contains((string)$db->query("SELECT detail FROM audit_log WHERE action='credential.diagnose'")->fetchColumn(),$secret),'audit has no key');
$bad=clone $admin;$bad->csrf=str_repeat('0',64);check($bad->post('admin.php',['action'=>'credential_diagnose'])['status']===403,'CSRF enforced');
$r=$client->get('admin.php?tab=services');check($r['status']!==200||!str_contains($r['body'],'Diagnóstico de credenciales'),'clients cannot open it');
check($client->post('admin.php',['action'=>'credential_diagnose'])['status']!==302||(int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='credential.diagnose'")->fetchColumn()===1,'clients cannot run it');
check((int)$db->query('SELECT COUNT(*) FROM spend_grants')->fetchColumn()===0,'no spend grant touched');
echo "Credential diagnosis page OK (".test_checks()." checks)\n";
