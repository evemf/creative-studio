<?php
declare(strict_types=1);
// Global catalogue production lives in the superadmin page, not in the client proposals page.
require __DIR__.'/lib.php';
$db=test_db_fresh();$a=test_tenant($db,'A');$p=test_tenant($db,'Plataforma');
$pw=http_user($db,$a,'client@test.invalid');$pwAdmin=http_user($db,$p,'root@test.invalid','owner',true);
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$a,'Marca A','Contexto']);$brand=(int)$db->lastInsertId();
$env=new HttpEnv($db);$client=new HttpClient($env);$client->login('client@test.invalid',$pw);$admin=new HttpClient($env);$admin->login('root@test.invalid',$pwAdmin);

$r=$client->get('proposals.php?brand='.$brand);
check($r['status']===200,'proposals page loads: '.$r['status'].' '.substr($env->log(),-1500));
check(!str_contains($r['body'],'catalogue-production')&&!str_contains($r['body'],'refresh_catalogue'),'no catalogue administration on proposals page');
check(str_contains($r['body'],'class="proposals-views"')&&str_contains($r['body'],'saved-proposals.php?brand='.$brand),'views replace header buttons');
check(!str_contains($r['body'],'Guía de configuración'),'setup guide not in creative header');
check($client->get('proposals.php?brand='.$brand.'&q=%3Cscript%3E')['status']===200,'search accepts arbitrary text');
check(!str_contains($client->get('proposals.php?q=%3Cscript%3Ex')['body'],'<script>x'),'search value escaped');

$carousel=$client->get('starter.php?id=11&network=linkedin&brand='.$brand);
check($carousel['status']===200&&substr_count($carousel['body'],'data-slide')===4,'carousel preview has four pages');
check($client->get('starter-preview.php?id=11&page=1')['body']!==$client->get('starter-preview.php?id=11&page=2')['body'],'distinct carousel pages');
check($client->get('starter-preview.php?id=11&page=9')['status']===404,'out-of-range page rejected');
$library=$client->get('resources.php?view=shared&brand='.$brand);check($library['status']===200&&str_contains($library['body'],'Biblioteca compartida'),'client can browse shared library');
check($client->get('shared-library-media.php?id=999999&part=image')['status']===404,'unknown shared resource rejected');
check($client->get('catalogue-admin.php')['status']>=300,'client cannot open catalogue administration');
$before=(int)$db->query('SELECT COUNT(*) FROM auto_proposal_batches')->fetchColumn();
$client->post('catalogue-admin.php',['action'=>'catalogue']);
check((int)$db->query('SELECT COUNT(*) FROM auto_proposal_batches')->fetchColumn()===$before,'client POST enqueues nothing');

$r=$admin->get('catalogue-admin.php');check($r['status']===200&&str_contains($r['body'],'Catálogo global'),'superadmin page loads');
check(str_contains($r['body'],'catalogue-admin.php')&&str_contains($r['body'],'aria-current="page"'),'listed in platform navigation');
$r=$admin->post('catalogue-admin.php',['action'=>'catalogue']);check($r['status']===302,'initial collection requested');
$batches=$db->query('SELECT b.tenant_id,b.shared,b.mode,br.name FROM auto_proposal_batches b JOIN brands br ON br.id=b.brand_id')->fetchAll();
check(count($batches)===4,'one batch per channel');
foreach($batches as $b)check((int)$b['tenant_id']===$p&&(int)$b['shared']===1&&$b['mode']==='neural'&&$b['name']!=='Marca A','batch in internal catalogue workspace, never a client brand');
$admin->post('catalogue-admin.php',['action'=>'catalogue']);
check((int)$db->query('SELECT COUNT(*) FROM auto_proposal_batches')->fetchColumn()===4,'idempotent per day');
$r=$admin->post('catalogue-admin.php',['action'=>'refresh_catalogue']);
check($r['status']===302,'refresh request handled');
$r=$admin->get('catalogue-admin.php');check(str_contains($r['body'],'role="status"'),'refresh outcome shown');
$r=$admin->post('catalogue-admin.php',['action'=>'retry_catalogue_validation','item'=>'999999']);check($r['status']===302,'unknown item handled');
check(str_contains($admin->get('catalogue-admin.php')['body'],'Muestra no disponible'),'foreign item rejected with reason');
$admin->csrf=str_repeat('0',64);$n=(int)$db->query('SELECT COUNT(*) FROM auto_proposal_batches')->fetchColumn();
$admin->post('catalogue-admin.php',['action'=>'refresh_catalogue']);
check((int)$db->query('SELECT COUNT(*) FROM auto_proposal_batches')->fetchColumn()===$n,'CSRF enforced');
$anon=new HttpClient($env);$v=$anon->get('version.php');$j=json_decode($v['body'],true);
check($v['status']===200&&is_array($j)&&array_keys($j)===['version','commit','branch','built_at','source']&&str_contains($v['headers'],'no-store'),'public build identity, five fields only');
check(!preg_match('/password|secret|token|\/app|\/home|PHP\//i',$v['body']),'no sensitive data in build identity');
check(str_contains($admin->get('admin.php')['body'],'Versión desplegada'),'admin overview shows deployed version');
echo "Catalogue administration separated from proposals OK (".test_checks()." checks)\n";
