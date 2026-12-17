<?php
declare(strict_types=1);
// Regression: requesting a brand collection from the proposals page answered «Colección no válida»
// because the first request carries an empty batches list. The collection must be queued with the
// brand's own visual subject (never a random stock topic) and then be trackable.
require __DIR__.'/lib.php';
$db=test_db_fresh();$env=new HttpEnv($db);
$t=test_tenant($db,'EveliaX');$pw=http_user($db,$t,'eve@example.test');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t,'EveliaX','Estudi creatiu de desenvolupament web, programació, automatització i intel·ligència artificial per a autònoms.']);$brand=(int)$db->lastInsertId();
$c=new HttpClient($env);$c->login('eve@example.test',$pw);
$page=$c->get('proposals.php?brand='.$brand);check($page['status']===200,'proposals page opens');
preg_match('/data-favorite-csrf="([^"]+)"/',$page['body'],$m);$csrf=$m[1]??$c->csrf;
$post=fn(array $extra)=>$c->request('POST','proposal-more.php',$extra+['csrf'=>$csrf,'brand'=>(string)$brand,'network'=>'all','batch'=>'0','batches'=>'','collection'=>'1','language'=>'ca','mode'=>'auto','kind'=>'all']);
$r=$post([]);$j=json_decode($r['body'],true);
check($r['status']===200&&!str_contains($r['body'],'no v'),'first collection request is accepted ('.$r['status'].' '.$r['body'].')');
check(count($j['batches']??[])>=1&&count($j['batches'])<=4,'collection queued as up to four batches');
$topics=$db->query('SELECT DISTINCT topic FROM auto_proposal_batches WHERE brand_id='.$brand)->fetchAll(PDO::FETCH_COLUMN);
check($topics===['technology'],'visual subject follows the brand description, not a random stock topic: '.implode(',',$topics));
check($db->query('SELECT COUNT(*) FROM auto_proposal_batches WHERE brand_id='.$brand." AND content_language='ca'")->fetchColumn()==count($j['batches']),'requested Catalan is stored on every batch');
$r=$post(['batch'=>(string)$j['batch'],'batches'=>implode(',',$j['batches'])]);
check($r['status']===200&&str_contains($r['body'],'lotes terminados'),'collection progress is trackable');
$r=$post(['batches'=>',,']);check($r['status']===200,'stray separators are ignored, not reported as an invalid collection');
$r=$post(['batches'=>'1,2,3,4,5']);check($r['status']===422,'more than four batches is still refused');
$env->stop();
echo "HTTP brand collection OK ({$GLOBALS['__checks']} checks)\n";
