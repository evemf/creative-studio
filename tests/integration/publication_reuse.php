<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/publications.php';
require_once TEST_ROOT.'/src/Assets.php';
$db=test_db_fresh();$a=test_tenant($db,'A');$b=test_tenant($db,'B');
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,'Marca','')")->execute([$a]);$brand=(int)$db->lastInsertId();
$db->prepare("INSERT INTO users(tenant_id,email,password) VALUES(?,'reuse@example.test','unused')")->execute([$a]);$actor=(int)$db->lastInsertId();
$db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status,published_at,scheduled_at,social_options) VALUES(?,?,'Hola #Catalunya','instagram','feed','published',UTC_TIMESTAMP(),UTC_TIMESTAMP(),'{}')")->execute([$a,$brand]);$id=(int)$db->lastInsertId();
$root=asset_root();if(!is_dir($root))mkdir($root,0700,true);
$f=bin2hex(random_bytes(24));$im=imagecreatetruecolor(64,64);imagejpeg($im,$root.'/'.$f,90);
$db->prepare("INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,'image/jpeg',?,1)")->execute([$id,$a,$f,filesize($root.'/'.$f)]);
expect(InvalidArgumentException::class,fn()=>publication_reuse($db,$b,$id,$actor),'cannot reuse another tenant publication');
$new=publication_reuse($db,$a,$id,$actor);
$q=$db->prepare('SELECT * FROM publications WHERE id=?');$q->execute([$new]);$p=$q->fetch();
check($p['status']==='draft'&&$p['scheduled_at']===null&&$p['published_at']===null&&$p['caption']==='Hola #Catalunya','new draft with copy and no publication dates');
$q->execute([$id]);check($q->fetch()['status']==='published','original remains published');
$assets=asset_list($db,$a,$new);check(count($assets)===1&&$assets[0]['filename']!==$f,'independent asset file');
check(hash_file('sha256',$root.'/'.$f)===hash_file('sha256',$root.'/'.$assets[0]['filename']),'asset bytes preserved');
expect(InvalidArgumentException::class,fn()=>publication_reuse($db,$a,$new,$actor),'cannot reuse an unpublished draft');
unlink($root.'/'.$f);
$before=(int)$db->query('SELECT COUNT(*) FROM publications')->fetchColumn();
expect(InvalidArgumentException::class,fn()=>publication_reuse($db,$a,$id,$actor),'missing file blocks partial copy');
check((int)$db->query('SELECT COUNT(*) FROM publications')->fetchColumn()===$before,'rollback preserves publication count');
echo 'Publication reuse OK ('.test_checks()." checks)\n";


// The asset FK only references publication id: defend against inconsistent tenant
// metadata even if an old migration or import wrote a malformed row.
$db->prepare("INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,'image/jpeg',1,99)")->execute([$id,$b,str_repeat('b',48)]);
check(asset_list($db,$b,$id)===[],'malformed cross-tenant attachment cannot be read');
check(count(asset_list($db,$a,$id))===1,'only publication owner assets visible');
echo "Publication attachment isolation OK\n";
