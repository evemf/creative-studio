<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/DirectProduction.php';
$db=test_db_fresh();$tenant=test_tenant($db,'Motion');$other=test_tenant($db,'Other');
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,'Motion','')")->execute([$tenant]);$brand=(int)$db->lastInsertId();
$db->prepare("INSERT INTO production_orders(tenant_id,brand_id,user_id,request,language,plan,status) VALUES(?,?,1,'video','es','{}','failed')")->execute([$tenant,$brand]);$order=(int)$db->lastInsertId();
$db->prepare("INSERT INTO neural_jobs(tenant_id,brand_id,user_id,idem_key,kind,workflow,preset,prompt,seed,status) VALUES(?,?,1,?,'video','wan22_ti2v','draft','motion',1,'uncertain')")->execute([$tenant,$brand,str_repeat('a',40)]);$neural=(int)$db->lastInsertId();
$db->prepare("INSERT INTO production_items(order_id,tenant_id,brand_id,position,kind,spec,status,neural_job_id) VALUES(?,?,?,0,'story_video','{}','failed',?)")->execute([$order,$tenant,$brand,$neural]);$item=(int)$db->lastInsertId();
expect(InvalidArgumentException::class,fn()=>production_retry($db,$tenant,$item),'uncertain neural request cannot be retried');
expect(InvalidArgumentException::class,fn()=>production_retry($db,$tenant,$item,['camera'=>1]),'cannot detach uncertain request by changing motion');
expect(InvalidArgumentException::class,fn()=>production_retry($db,$other,$item),'other tenant cannot retry');
check((int)$db->query("SELECT neural_job_id FROM production_items WHERE id=$item")->fetchColumn()===$neural,'original remote job retained');
$db->exec("UPDATE neural_jobs SET status='failed' WHERE id=$neural");
production_retry($db,$tenant,$item);
check($db->query("SELECT status FROM production_items WHERE id=$item")->fetchColumn()==='pending'&&$db->query("SELECT neural_job_id FROM production_items WHERE id=$item")->fetchColumn()===null,'known terminal failure can be explicitly retried');
echo "Production retry safety OK (".test_checks()." checks)\n";
