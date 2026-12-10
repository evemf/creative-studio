<?php
require __DIR__.'/bootstrap.php';require_once __DIR__.'/../../src/ContentSeries.php';
$db=test_db_fresh();$t=test_tenant($db,'Series');$other=test_tenant($db,'Other');$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$t,'Brand','Context']);$b=(int)$db->lastInsertId();$x=['title'=>'Formación','brief'=>'Enseñar IA','language'=>'ca','style'=>'motion','platforms'=>['instagram'],'frequency'=>'daily','next_date'=>'2027-01-01'];
expect(InvalidArgumentException::class,fn()=>ContentSeries::create($db,$other,$b,$x),'foreign brand rejected');$id=ContentSeries::create($db,$t,$b,$x);$job=ContentSeries::enqueue($db,[],$id,'2027-01-01');check($job>0,'job created');check((int)$db->query('SELECT COUNT(*) FROM content_series_pieces')->fetchColumn()===7,'seven independent jobs');check(ContentSeries::enqueue($db,[],$id,'2027-01-01')===null,'no duplicate');
// The preceding batch is still queued: retain the schedule and defer.
check(ContentSeries::enqueue($db,[],$id,'2027-01-08')===null,'busy previous batch deferred');
$row=$db->query('SELECT * FROM content_series WHERE id='.$id)->fetch();
check($row['next_date']==='2027-01-08' && $row['retry_after']!==null,'date retained and persistent backoff');
check((int)$db->query('SELECT COUNT(*) FROM content_series_pieces')->fetchColumn()===7,'no new pieces while busy');
$db->exec("UPDATE jobs SET status='review' WHERE tenant_id=".$t);
check(ContentSeries::enqueue($db,[],$id,'2027-01-08')===null,'cooldown respected even after production finished');
$db->exec('UPDATE content_series SET retry_after=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id='.$id);
check(ContentSeries::enqueue($db,[],$id,'2027-01-08')>0,'review does not block next batch');
check((int)$db->query('SELECT COUNT(*) FROM content_series_pieces')->fetchColumn()===14,'exactly two batches');
$db->prepare('UPDATE content_series SET active=0 WHERE id=?')->execute([$id]);check(ContentSeries::enqueue($db,[],$id,'2027-01-15')===null,'paused');
// Missing paid entitlement rolls back every inserted job and records a durable retry.
$failed=ContentSeries::create($db,$t,$b,$x);
expect(EntitlementExceeded::class,fn()=>ContentSeries::enqueue($db,['billing_enforce'=>true],$failed,'2027-01-01'),'quota denial');
$row=$db->query('SELECT * FROM content_series WHERE id='.$failed)->fetch();
check((int)$row['retry_count']===1 && $row['retry_after']!==null && $row['next_date']==='2027-01-01','failed admission persists retry without changing schedule');
check((int)$db->query('SELECT COUNT(*) FROM content_series_pieces WHERE series_id='.$failed)->fetchColumn()===0,'no partial batch');
check(ContentSeries::enqueue($db,[],$failed,'2027-01-01')===null,'failure cooldown persists');
ContentSeries::update($db,$t,$failed,$x);
check(ContentSeries::enqueue($db,[],$failed,'2027-01-01')>0,'explicit edit clears cooldown');
echo 'Content series integration OK ('.test_checks()." checks)\n";
