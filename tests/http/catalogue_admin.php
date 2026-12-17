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
// Since 32c6fb0 the raw global library is operator-only; clients reuse it through global proposals.
$library=$client->get('resources.php?view=shared&brand='.$brand);check($library['status']===403,'client cannot browse the raw global library');
check($admin->get('resources.php?view=shared')['status']===200,'superadmin browses the global library');
check($client->get('shared-library-media.php?id=999999&part=image')['status']!==200,'client cannot read global library media');
check($admin->get('shared-library-media.php?id=999999&part=image')['status']===404,'unknown shared resource rejected');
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
// A genuine accepted shared file must be served, not just listed in the database.
$batch=$db->query('SELECT * FROM auto_proposal_batches WHERE shared=1 ORDER BY id LIMIT 1')->fetch();
$internal=(int)$batch['brand_id'];$operator=(int)$batch['user_id'];
$db->prepare("INSERT INTO production_orders(tenant_id,brand_id,user_id,request,language,plan) VALUES(?,?,?,'Fixture','es','{}')")->execute([$p,$internal,$operator]);$order=(int)$db->lastInsertId();
$db->prepare('UPDATE auto_proposal_batches SET order_id=? WHERE id=?')->execute([$order,$batch['id']]);
$file=bin2hex(random_bytes(24));$path=$env->dir.'/assets/'.$file;
$im=imagecreatetruecolor(32,32);imagejpeg($im,$path);imagedestroy($im);$sha=hash_file('sha256',$path);
$db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_license) VALUES(?,?,?,'Fixture.jpg','image/jpeg',?,?,'MIT')")->execute([$p,$internal,$file,filesize($path),json_encode(['generated'=>true])]);$resource=(int)$db->lastInsertId();
$db->prepare("INSERT INTO production_items(order_id,tenant_id,brand_id,position,kind,spec,status,result_resource_id,result_sha256,qa) VALUES(?,?,?,1,'post_image',?,'review',?,?,?)")->execute([$order,$p,$internal,json_encode(['title'=>'Shared media fixture']),$resource,$sha,json_encode(['catalogue_admission'=>['state'=>'accepted']])]);$item=(int)$db->lastInsertId();
$db->prepare('INSERT INTO shared_proposal_media(item_id,batch_id,approved_by,sha256) VALUES(?,?,?,?)')->execute([$item,$batch['id'],$operator,$sha]);
$url='shared-library-media.php?id='.$item.'&part=composition';
$actual=$admin->get($url);check($actual['status']===200&&hash('sha256',$actual['body'])===$sha,'shared file endpoint delivers verified JPEG bytes');
check($client->get($url)['status']!==200,'client cannot fetch the operator media file');
check(str_contains($admin->get('resources.php?view=shared')['body'],'Shared media fixture'),'available shared media listed');
unlink($path);
check($admin->get($url)['status']===404,'missing shared file rejected');
check(!str_contains($admin->get('resources.php?view=shared')['body'],'Shared media fixture'),'missing composition not listed');
check((int)$db->query('SELECT COUNT(*) FROM shared_proposal_media WHERE item_id='.(int)$item)->fetchColumn()===1,'missing file does not delete database record');
$anon=new HttpClient($env);
check($anon->get($url)['status']===403,'anonymous media access rejected');$v=$anon->get('version.php');$j=json_decode($v['body'],true);
check($v['status']===200&&is_array($j)&&array_keys($j)===['version','commit','branch','built_at','source']&&str_contains($v['headers'],'no-store'),'public build identity, five fields only');
check(!preg_match('/password|secret|token|\/app|\/home|PHP\//i',$v['body']),'no sensitive data in build identity');
check(str_contains($admin->get('admin.php')['body'],'Versión desplegada'),'admin overview shows deployed version');
echo "Catalogue administration separated from proposals OK (".test_checks()." checks)\n";
