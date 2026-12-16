<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/QuickDesignVideo.php';
$db=test_db_fresh();$a=test_tenant($db,'Quick A');$b=test_tenant($db,'Quick B');
$db->prepare("INSERT INTO users(tenant_id,email,password,role) VALUES(?,?,?,'editor')")->execute([$a,'quick-a@test','x']);$actor=(int)$db->lastInsertId();
$db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)")->execute([$a,'Quick brand','Test']);$brand=(int)$db->lastInsertId();
$db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) VALUES(?,?,?,'instagram','story','draft')")->execute([$a,$brand,'Story con música']);$post=(int)$db->lastInsertId();
$doc=studio_document(['format'=>'story','pages'=>[['background'=>'#eeeeee','layers'=>[['type'=>'rect','x'=>100,'y'=>100,'w'=>600,'h'=>400,'color'=>'#225588']]],['background'=>'#222222','layers'=>[]]]]);$json=json_encode($doc,JSON_THROW_ON_ERROR);
$db->prepare('INSERT INTO studio_documents(publication_id,tenant_id,document,revision) VALUES(?,?,?,1)')->execute([$post,$a,$json]);
expect(InvalidArgumentException::class,fn()=>quick_design_video($db,$b,$actor,$post,1),'tenant isolation');
expect(InvalidArgumentException::class,fn()=>quick_design_video($db,$a,$actor,$post,0),'stale revision');
check((int)$db->query('SELECT COUNT(*) FROM brand_resources')->fetchColumn()===0,'rejected snapshots do not create assets');
$q=$db->prepare('SELECT document,revision FROM studio_documents WHERE publication_id=? AND tenant_id=?');$q->execute([$post,$a]);$before=$q->fetch();
$job=quick_design_video($db,$a,$actor,$post,1);
$q=$db->prepare('SELECT document FROM creative_projects WHERE job_id=? AND tenant_id=?');$q->execute([$job,$a]);$v=json_decode($q->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
check($v['aspect']==='9:16'&&count($v['scenes'])===2,'two editable scenes in vertical format');
check($v['scenes'][0]['duration']===5&&$v['scenes'][1]['duration']===5,'default durations');
$q=$db->prepare('SELECT document,revision FROM studio_documents WHERE publication_id=? AND tenant_id=?');$q->execute([$post,$a]);$d=$q->fetch();
check((int)$d['revision']===1&&$d['document']===$before['document']&&$d['revision']===$before['revision'],'original layered document unchanged');
check(studio_document(json_decode($d['document'],true,512,JSON_THROW_ON_ERROR))===$doc,'original design round trips with identical normalized layers');
check(count(asset_list($db,$a,$post))===0,'no original attachments created or replaced');
foreach($v['scenes'] as $s){$q=$db->prepare("SELECT filename,mime FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?");$q->execute([$a,$brand,$s['asset']]);$r=$q->fetch();$img=getimagesize(asset_root().'/'.$r['filename']);check($r['mime']==='image/jpeg'&&$img[0]===720&&$img[1]===1280,'valid rendered page');}
echo "Quick design video integration OK\n";
