<?php
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/CreativeProject.php';
require_once TEST_ROOT.'/src/PublicationVideo.php';
$db=test_db_fresh();$a=test_tenant($db,'A');$b=test_tenant($db,'B');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$a,'Brand','']);$brand=(int)$db->lastInsertId();
$db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,status) VALUES(?,?,?,'instagram','draft')")->execute([$a,$brand,'Hola']);$p=(int)$db->lastInsertId();
$j=publication_video_open($db,$a,$p);check($j>0,'created');check(publication_video_open($db,$a,$p)===$j,'idempotent');expect(InvalidArgumentException::class,fn()=>publication_video_open($db,$b,$p),'tenant isolation');$db->prepare("UPDATE publications SET status='scheduled' WHERE id=?")->execute([$p]);expect(InvalidArgumentException::class,fn()=>publication_video_open($db,$a,$p),'scheduled immutable');echo test_checks()." checks\n";
