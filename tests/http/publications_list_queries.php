<?php
declare(strict_types=1);
// The publications list loads assets and manual-publication evidence in batches: the number of SQL
// statements does not grow with the rows shown, and each row still gets its own assets and label.
require __DIR__.'/lib.php';
$db=test_db_fresh();$env=new HttpEnv($db);
$t=test_tenant($db,'Lista');$o=test_tenant($db,'Otra');$pw=http_user($db,$t,'list@example.test');
$ins=static function(string $sql,array $a)use($db):int{$db->prepare($sql)->execute($a);return (int)$db->lastInsertId();};
$brand=$ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)',[$t,'Marca','x']);$other=$ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)',[$o,'Ajena','x']);
$seed=function(int $n)use($ins,$t,$brand):array{$ids=[];for($i=0;$i<$n;$i++){$id=$ins("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status) VALUES(?,?,?,'feed','instagram',?)",[$t,$brand,"Post $i",$i%2?'published':'draft']);
 foreach([1,0] as $pos)$ins('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,?)',[$id,$t,bin2hex(random_bytes(24)),$pos?'video/mp4':'image/png',10,$pos]);$ids[]=$id;}return $ids;};
$questions=static fn():int=>(int)$db->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
$c=new HttpClient($env);$c->login('list@example.test',$pw);
$count=function()use($c,$questions):array{$c->get('publications.php?scope=all');$q0=$questions();$r=$c->get('publications.php?scope=all');return [$questions()-$q0-1,$r];};
$ids=$seed(2);[$few]=$count();
$ids=array_merge($ids,$seed(10));
// Manual evidence for one published post, a record whose detail is not an object for another, and a foreign tenant's record with a colliding target.
$db->prepare("INSERT INTO audit_log(tenant_id,actor_user_id,action,target,detail) VALUES(?,NULL,'publication.manual_record',?,?)")->execute([$t,'publication:'.$ids[1],json_encode(['url'=>'https://instagram.com/p/x'])]);
$db->prepare("INSERT INTO audit_log(tenant_id,actor_user_id,action,target,detail) VALUES(?,NULL,'publication.manual_record',?,?)")->execute([$t,'publication:'.$ids[3],json_encode('texto')]);
$db->prepare("INSERT INTO audit_log(tenant_id,actor_user_id,action,target,detail) VALUES(?,NULL,'publication.manual_record',?,?)")->execute([$o,'publication:'.$ids[5],json_encode(['url'=>'x'])]);
[$many,$r]=$count();
check($r['status']===200,'list opens');
check($many<=$few+1,"query count does not grow with the rows shown ($few with 2 posts, $many with 12)");
$article=static function(string $html,int $id):string{return preg_match('~<article id="post-'.$id.'".*?</article>~s',$html,$m)?$m[0]:'';};
$a=$article($r['body'],$ids[0]);check(preg_match('~image/png · 0.*video/mp4 · 1~s',$a)===1,'each row lists its own assets in position order');
check(str_contains($article($r['body'],$ids[1]),'confirmación manual'),'manual publication label shown');
check(!str_contains($article($r['body'],$ids[3]),'confirmación manual'),'manual record without detail object does not count');
check(!str_contains($article($r['body'],$ids[5]),'confirmación manual'),'another tenant\'s record does not count');
$env->stop();
echo "Publications list batching OK (".test_checks()." checks)\n";
