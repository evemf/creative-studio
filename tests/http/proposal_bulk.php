<?php
declare(strict_types=1);
// Multi-selection actions on proposals: isolation, roles, CSRF, discard/restore, save and drafts.
require __DIR__.'/lib.php';
$db=test_db_fresh();$a=test_tenant($db,'A');$b=test_tenant($db,'B');
$pw=http_user($db,$a,'bulk-a@test.invalid');$pwB=http_user($db,$b,'bulk-b@test.invalid');$pwV=http_user($db,$a,'bulk-viewer@test.invalid','viewer');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$a,'Marca A','Contexto']);$brand=(int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$b,'Marca B','Contexto']);
$actor=(int)$db->query("SELECT id FROM users WHERE tenant_id=$a AND role='owner'")->fetchColumn();
$env=new HttpEnv($db);$c=new HttpClient($env);$c->login('bulk-a@test.invalid',$pw);$d=new HttpClient($env);$d->login('bulk-b@test.invalid',$pwB);$v=new HttpClient($env);$v->login('bulk-viewer@test.invalid',$pwV);
$db->prepare("INSERT INTO production_orders(tenant_id,brand_id,user_id,request,language,plan,status) VALUES(?,?,?,'test','es','{}','review')")->execute([$a,$brand,$actor]);$order=(int)$db->lastInsertId();
$items=[];foreach(['Primera idea de cerámica','Segunda idea de cerámica'] as $n=>$title){
 $name=bin2hex(random_bytes(24));$path=$env->dir.'/assets/'.$name;$im=imagecreatetruecolor(400,500);imagefill($im,0,0,0x855533+$n*40);imagejpeg($im,$path);imagedestroy($im);
 $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,source_license) VALUES(?,?,?,'o.jpg','image/jpeg',?,'CC0')")->execute([$a,$brand,$name,filesize($path)]);$rid=(int)$db->lastInsertId();
 $spec=json_encode(['title'=>$title,'social_caption'=>'Texto de prueba para la propuesta '.$n.' del taller.','platform'=>'instagram','content_language'=>'es'],JSON_UNESCAPED_UNICODE);
 $db->prepare("INSERT INTO production_items(order_id,tenant_id,brand_id,position,kind,spec,status,result_resource_id,result_sha256) VALUES(?,?,?,?,'post',?,'review',?,?)")->execute([$order,$a,$brand,$n,$spec,$rid,hash_file('sha256',$path)]);$items[]='item:'.$db->lastInsertId();}
// Finished vector design (no placeholder slot, reviewed without errors) is a real proposal; one with errors stays an idea.
$design=function(string $name,int $score,int $errors)use($db,$a,$brand,$actor):int{$db->prepare('INSERT INTO design_briefs(tenant_id,brand_id,user_id,brief) VALUES(?,?,?,?)')->execute([$a,$brand,$actor,json_encode(['headline'=>$name,'platform'=>'instagram','format'=>'portrait','content_language'=>'es'])]);$bid=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO design_proposals(brief_id,tenant_id,position,concept,document,meta) VALUES(?,?,0,?,?,?)')->execute([$bid,$a,'swiss_grid',json_encode(['format'=>'portrait','pages'=>[['background'=>'#fff','layers'=>[['type'=>'text','name'=>'headline','text'=>$name,'x'=>80,'y'=>80,'w'=>900,'h'=>200,'size'=>80,'color'=>'#111','font'=>'modern']]]]]),json_encode(['name'=>$name,'quality'=>['score'=>$score,'errors'=>$errors]])]);return (int)$db->lastInsertId();};
$ready=$design('Diseño vectorial terminado',86,0);$broken=$design('Diseño con avisos',90,2);
$page=$c->get('proposals.php?brand='.$brand);
check(str_contains($page['body'],'value="design:'.$ready.'"')&&!str_contains($page['body'],'value="design:'.$broken.'"'),'finished vector design shown as a proposal, flawed one kept out');
check(str_contains($c->get('proposals.php?brand='.$brand.'&origin=mine&templates=1')['body'],'Diseño con avisos'),'flawed design stays in ideas and templates');
check(!str_contains($c->get('proposals.php?templates=1')['body'],'Diseño con avisos'),'and never appears in the global catalogue');
$db->exec('DELETE FROM design_proposals');$db->exec('DELETE FROM design_briefs');
$page=$c->get('proposals.php?brand='.$brand);
check($page['status']===200&&substr_count($page['body'],'data-select value="item:')===2&&str_contains($page['body'],'data-bulkbar'),'cards selectable with a bulk bar');
check(str_contains($page['body'],'data-generate-more')&&str_contains($page['body'],'Propuestas globales')&&str_contains($page['body'],'Mis marcas')&&str_contains($page['body'],'Ideas de marca')&&str_contains($page['body'],'Plantillas globales'),'generation action and four collections');
$post=fn(HttpClient $h,array $f)=>$h->post('proposal-bulk.php',$f);
check($post($d,['action'=>'discard','items'=>[$items[0]]])['status']===200&&!str_contains($post($d,['action'=>'discard','items'=>[$items[0]]])['body'],'"ok":1'),'foreign tenant cannot act on proposals');
check((int)$db->query('SELECT COUNT(*) FROM proposal_dismissals')->fetchColumn()===0,'nothing stored for foreign attempt');
check($post($v,['action'=>'discard','items'=>[$items[0]]])['status']===403,'viewer cannot act');
$c2=clone $c;$c2->csrf=str_repeat('0',64);check($post($c2,['action'=>'discard','items'=>[$items[0]]])['status']===403,'CSRF enforced');
check($post($c,['action'=>'discard','items'=>array_fill(0,30,$items[0])])['status']===200,'duplicates collapse');
$many=[];for($i=0;$i<25;$i++)$many[]='item:'.(900000+$i);check($post($c,['action'=>'discard','items'=>$many])['status']===422,'bounded selection');
$db->exec('DELETE FROM proposal_dismissals');
$r=json_decode($post($c,['action'=>'discard','items'=>[$items[0]]])['body'],true);check($r['ok']===1,'discard');
$page=$c->get('proposals.php?brand='.$brand);check(substr_count($page['body'],'data-select value="item:')===1&&!str_contains($page['body'],'value="'.$items[0].'"'),'discarded hidden from available');
$page=$c->get('proposals.php?brand='.$brand.'&state=discarded');check(str_contains($page['body'],'value="'.$items[0].'"')&&str_contains($page['body'],'data-bulk="restore"'),'discarded view offers restore');
$r=json_decode($post($c,['action'=>'restore','items'=>[$items[0]]])['body'],true);check($r['ok']===1&&(int)$db->query('SELECT COUNT(*) FROM proposal_dismissals')->fetchColumn()===0,'restore');
$r=json_decode($post($c,['action'=>'save','items'=>$items,'network'=>'instagram'])['body'],true);check($r['ok']===2&&(int)$db->query("SELECT COUNT(*) FROM saved_proposals WHERE tenant_id=$a")->fetchColumn()===2,'save both');
check(substr_count($c->get('proposals.php?brand='.$brand.'&state=saved')['body'],'data-select value="item:')===2,'saved state lists them');
$r=json_decode($post($c,['action'=>'draft','items'=>$items,'network'=>'instagram'])['body'],true);
check($r['ok']===2&&!empty($r['results'][0]['publication']),'drafts prepared: '.json_encode($r,JSON_UNESCAPED_UNICODE));
check((int)$db->query("SELECT COUNT(*) FROM publications WHERE tenant_id=$a AND status='draft'")->fetchColumn()===2&&(int)$db->query("SELECT COUNT(*) FROM publications WHERE status<>'draft'")->fetchColumn()===0,'only drafts, nothing published');
check($db->query("SELECT COUNT(*) FROM production_items WHERE status='approved'")->fetchColumn()==0,'preparing is not approving');
check($post($c,['action'=>'publish','items'=>$items])['status']===422,'unknown action rejected');
echo "Proposal bulk actions OK (".test_checks()." checks)\n";
