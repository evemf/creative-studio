<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/CreativeFeedback.php';
$db=test_db_fresh();$a=test_tenant($db,'Feedback A');$b=test_tenant($db,'Feedback B');
$s=$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,'Marca','')");
$s->execute([$a]);$brand=(int)$db->lastInsertId();$s->execute([$a]);$otherBrand=(int)$db->lastInsertId();$s->execute([$b]);$external=(int)$db->lastInsertId();
$db->prepare("INSERT INTO production_orders(tenant_id,brand_id,user_id,request,language,plan,status) VALUES(?,?,1,'feedback','es','{}','review')")->execute([$a,$brand]);$order=(int)$db->lastInsertId();
$s=$db->prepare("INSERT INTO production_items(order_id,tenant_id,brand_id,position,kind,spec,status) VALUES(?,?,?,?,'story_video','{}','review')");
$ids=[];for($i=0;$i<5;$i++){$s->execute([$order,$a,$brand,$i]);$ids[]=(int)$db->lastInsertId();}
foreach($ids as $id)learning_feedback_save($db,$a,$brand,1,$id,'positive');
check(learning_feedback_summary($db,$a,$brand)['story_video']['samples']===5,'five distinct pieces');
check(learning_feedback_context($db,$a,$brand)['formats']['story_video']['score']===0.7778,'smoothed preference enters context');
learning_feedback_save($db,$a,$brand,1,$ids[0],'positive');learning_feedback_save($db,$a,$brand,2,$ids[0],'positive');
check(learning_feedback_summary($db,$a,$brand)['story_video']['samples']===5,'repeat and second editor do not inflate sample count');
learning_feedback_save($db,$a,$brand,2,$ids[0],'negative');
check(learning_feedback_context($db,$a,$brand)['formats']===[],'tied piece and insufficient evidence excluded');
learning_feedback_save($db,$a,$brand,2,$ids[0],'remove');
check(learning_feedback_summary($db,$a,$brand)['story_video']['samples']===5,'withdraw rating');
expect(InvalidArgumentException::class,fn()=>learning_feedback_save($db,$a,$otherBrand,1,$ids[0],'negative'),'other brand cannot rate');
expect(InvalidArgumentException::class,fn()=>learning_feedback_save($db,$b,$external,1,$ids[0],'negative'),'other tenant cannot rate');
check(learning_feedback_summary($db,$b,$external)===[],'no cross tenant signal');
$db->exec("UPDATE creative_feedback SET updated_at=UTC_TIMESTAMP()-INTERVAL 181 DAY");
check(learning_feedback_summary($db,$a,$brand)===[],'old observations expire');
echo "Creative feedback integration OK (".test_checks()." checks)\n";
