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
$oldAsset=(int)$db->lastInsertId();
expect(InvalidArgumentException::class,fn()=>publication_reuse($db,$b,$id,$actor),'cannot reuse another tenant publication');
$db->prepare("UPDATE publications SET content_language='ca' WHERE id=?")->execute([$id]);
$doc=['format'=>'portrait','pages'=>[['background'=>'#ffffff','layers'=>[['type'=>'image','asset'=>$oldAsset,'x'=>0,'y'=>0,'w'=>1080,'h'=>1350]]]]];
$db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$id,$a,json_encode($doc)]);
$GLOBALS['__brand_access']=[$brand=>'viewer'];
expect(InvalidArgumentException::class,fn()=>publication_reuse($db,$a,$id,$actor),'read-only brand grant cannot reuse');
$GLOBALS['__brand_access']=[];
expect(InvalidArgumentException::class,fn()=>publication_reuse($db,$a,$id,$actor),'ungranted brand cannot reuse');
unset($GLOBALS['__brand_access']);
$new=publication_reuse($db,$a,$id,$actor);
$q=$db->prepare('SELECT * FROM publications WHERE id=?');$q->execute([$new]);$p=$q->fetch();
check($p['status']==='draft'&&$p['scheduled_at']===null&&$p['published_at']===null&&$p['caption']==='Hola #Catalunya'&&$p['content_language']==='ca','new draft with copy and no publication dates');
$q->execute([$id]);check($q->fetch()['status']==='published','original remains published');
$assets=asset_list($db,$a,$new);check(count($assets)===1&&$assets[0]['filename']!==$f,'independent asset file');
check(hash_file('sha256',$root.'/'.$f)===hash_file('sha256',$root.'/'.$assets[0]['filename']),'asset bytes preserved');
$q=$db->prepare('SELECT document FROM studio_documents WHERE publication_id=?');$q->execute([$new]);$copied=json_decode($q->fetchColumn(),true);
check((int)$copied['pages'][0]['layers'][0]['asset']===(int)$assets[0]['id'],'new design references its own copied asset');
$q->execute([$id]);check((int)json_decode($q->fetchColumn(),true)['pages'][0]['layers'][0]['asset']===$oldAsset,'original design reference preserved');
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
