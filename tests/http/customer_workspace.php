<?php
declare(strict_types=1);
// No external calls. Uses the disposable *_test database through HttpEnv.
require __DIR__.'/lib.php';
$db=test_db_fresh();$env=new HttpEnv($db);
$mark='private-'.bin2hex(random_bytes(6));
$a=test_tenant($db,'A');$b=test_tenant($db,'B');
$pwA=http_user($db,$a,'workspace-a@example.test');$pwB=http_user($db,$b,'workspace-b@example.test');
$pwV=http_user($db,$a,'workspace-viewer@example.test','viewer');
$insert=static function(string $sql,array $args)use($db):int{$db->prepare($sql)->execute($args);return (int)$db->lastInsertId();};
$brandA=$insert('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)',[$a,'Brand '.$mark,'Original context']);
$brandB=$insert('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)',[$b,'Brand B','Other context']);
$uid=(int)$db->query("SELECT id FROM users WHERE tenant_id=".(int)$a." AND role='owner'")->fetchColumn();
$order=$insert("INSERT INTO production_orders(tenant_id,brand_id,user_id,request,language,plan,status) VALUES(?,?,?,?,'es','{}','producing')",[$a,$brandA,$uid,'Order '.$mark]);
$insert("INSERT INTO production_items(order_id,tenant_id,brand_id,position,kind,spec,status) VALUES(?,?,?,0,'image','{}','pending')",[$order,$a,$brandA]);
$insert("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status,scheduled_at) VALUES(?,?,?,'feed','instagram','scheduled','2031-01-01 10:00:00')",[$a,$brandA,'Post '.$mark]);
$brief=$insert('INSERT INTO design_briefs(tenant_id,brand_id,user_id,brief) VALUES(?,?,?,?)',[$a,$brandA,$uid,json_encode(['headline'=>'Design '.$mark])]);
$insert('INSERT INTO design_proposals(brief_id,tenant_id,position,concept,document,meta) VALUES(?,?,?,?,?,?)',[$brief,$a,0,'test',json_encode(['pages'=>[['layers'=>[['type'=>'rect','name'=>'slot:photo']]]]]),json_encode(['name'=>'Proposal '.$mark])]);
require_once __DIR__.'/../../src/WorkspaceScope.php';
$internal=$insert('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)',[$a,AUTO_CATALOGUE_NAME,AUTO_CATALOGUE_CONTEXT]);
$internalOrder=$insert("INSERT INTO production_orders(tenant_id,brand_id,user_id,request,language,plan,status) VALUES(?,?,?,?,'es','{}','producing')",[$a,$internal,$uid,'INTERNAL-CATALOGUE-ONLY']);
$insert("INSERT INTO production_items(order_id,tenant_id,brand_id,position,kind,spec,status) VALUES(?,?,?,0,'image','{}','pending')",[$internalOrder,$a,$internal]);
$clientA=new HttpClient($env);$clientA->login('workspace-a@example.test',$pwA);
$work=$clientA->get('contents.php?view=production');
check($work['status']===200&&str_contains($work['body'],'Order '.$mark)&&str_contains($work['body'],'assistant.php?order='.$order),'in-progress work is reachable in My content');
check(!str_contains($work['body'],'INTERNAL-CATALOGUE-ONLY'),'internal production excluded');
$creator=$clientA->get('assistant.php')['body'];
check(str_contains($creator,'Usar una propuesta')&&!str_contains($creator,'Preparar campaña completa')&&!str_contains($creator,'id="gallery-title"'),'creation has one purpose and links to proposals rather than duplicating gallery');
foreach(['home.php','contents.php','proposals.php'] as $path){
 $r=$clientA->get($path);check($r['status']===200,"owner reads $path");check(str_contains($r['body'],$mark),"owner sees own records in $path");check(!str_contains($r['body'],'INTERNAL-CATALOGUE-ONLY')&&!str_contains($r['body'],AUTO_CATALOGUE_NAME),"catalogue excluded from $path");check(str_contains($r['body'],'data-workspace-mode="client"'),"visible client mode in $path");
}
$r=$clientA->get('contents.php?state=scheduled&q='.rawurlencode($mark));check($r['status']===200&&str_contains($r['body'],'Post '.$mark)&&str_contains($r['body'],'data-scheduled')&&str_contains($r['body'],'01/01/2031 11:00'),'scheduled publication listed with local date');
check(str_contains($r['body'],'data-state="scheduled"')&&str_contains($r['body'],'calendar.php?view=day&amp;date=2031-01-01'),'scheduled status and calendar action, not published');
check(!str_contains($clientA->get('contents.php?state=published&q='.rawurlencode($mark))['body'],'Post '.$mark),'scheduled not shown as published');
$r=$clientA->get('contents.php?type=pending&q='.rawurlencode($mark));check($r['status']===200&&str_contains($r['body'],'Aún sin imagen ni vídeo'),'gallery labels missing media');
$r=$clientA->get('proposals.php?origin=mine&templates=1');check(str_contains($r['body'],'Imagen pendiente'),'proposal labels unfinished image slot');
$clientA->get('brand.php?brand='.$brandA);
$r=$clientA->post('brand.php',['business'=>'1','brand'=>$brandA,'business_name'=>'Updated '.$mark,'business_context'=>'Business tone']);
check($r['status']===302&&str_contains($r['headers'],'brand.php?brand='.$brandA),'owner updates own brand (post/redirect/get)');
check(str_contains($clientA->get('brand.php?brand='.$brandA.'&section=business')['body'],'Negocio, idioma e intereses guardados.'),'saved confirmation shown after redirect');
$context=static function()use($db,$brandA):string{$q=$db->prepare('SELECT context FROM brands WHERE id=?');$q->execute([$brandA]);return (string)$q->fetchColumn();};
check($context()==='Business tone','business context persists');
$clientB=new HttpClient($env);$clientB->login('workspace-b@example.test',$pwB);
foreach(['home.php','contents.php','proposals.php','contents.php?q='.rawurlencode($mark),'contents.php?brand='.$brandA,'proposals.php?brand='.$brandA] as $path){
 $r=$clientB->get($path);check($r['status']<500,"no server error $path");
 // B's own search term is echoed back in the search field; only A's records would be a leak.
 $body=str_replace('value="'.$mark.'"','',$r['body']);check(!str_contains($body,$mark),"tenant isolation $path");
}
$clientB->get('brand.php?brand='.$brandB);
$clientB->post('brand.php',['business'=>'1','brand'=>$brandA,'business_name'=>'Foreign edit','business_context'=>'Forbidden']);
check($context()==='Business tone','foreign brand update blocked');
$viewer=new HttpClient($env);$viewer->login('workspace-viewer@example.test',$pwV);$viewer->get('brand.php?brand='.$brandA);
$viewer->post('brand.php',['business'=>'1','brand'=>$brandA,'business_name'=>'Viewer edit','business_context'=>'Forbidden']);
check($context()==='Business tone','viewer cannot modify business context');
$env->stop();echo 'PASS customer workspace ('.test_checks()." checks)\n";
