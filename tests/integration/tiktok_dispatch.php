<?php
declare(strict_types=1);
// No external calls. Database fixtures and an explicitly injected TikTok transport.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/TikTok.php';
require_once TEST_ROOT.'/src/Assets.php';
$db=test_db_fresh();$tenant=test_tenant($db,'TikTok A');
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$tenant,'Brand','test']);$brand=(int)$db->lastInsertId();
$c=['allow_publish'=>true,'oauth_encryption_key'=>base64_encode(random_bytes(32)),'public_url'=>'https://example.invalid','media_signing_key'=>bin2hex(random_bytes(32))];
$db->prepare("INSERT INTO social_connections(tenant_id,brand_id,platform,credential) VALUES(?,?,'tiktok',?)")->execute([$tenant,$brand,tt_seal(['access_token'=>'fixture-token','expires_at'=>time()+3600],$c)]);
if(!is_dir(asset_root()))mkdir(asset_root(),0700,true);
$filename=bin2hex(random_bytes(24));$im=imagecreatetruecolor(108,192);imagejpeg($im,asset_root().'/'.$filename);imagedestroy($im);
$make=function(string $caption)use($db,$tenant,$brand,$filename){
 $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,format,platform,status,scheduled_at,updated_at) VALUES(?,?,?,'feed','tiktok','scheduled',UTC_TIMESTAMP()-INTERVAL 1 MINUTE,UTC_TIMESTAMP()-INTERVAL 2 MINUTE)")->execute([$tenant,$brand,$caption]);$id=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,?,?,1)')->execute([$id,$tenant,$filename,'image/jpeg',filesize(asset_root().'/'.$filename)]);
 $db->prepare('INSERT INTO tiktok_dispatch(publication_id,options) VALUES(?,?)')->execute([$id,json_encode(['privacy_level'=>'SELF_ONLY','consent'=>1])]);return $id;
};
$status=function(int $id)use($db){$q=$db->prepare('SELECT status FROM publications WHERE id=?');$q->execute([$id]);return $q->fetchColumn();};
$age=function(int $id)use($db){$db->prepare('UPDATE publications SET updated_at=UTC_TIMESTAMP()-INTERVAL 2 MINUTE WHERE id=?')->execute([$id]);};
$id=$make('First photo');$calls=[];$pollFails=false;$initFails=false;
$http=function(string $path,array $data,?string $token=null)use(&$calls,&$pollFails,&$initFails){
 $calls[]=$path;check($token==='fixture-token','uses the correct brand token');
 if(str_contains($path,'creator_info'))return ['data'=>['privacy_level_options'=>['SELF_ONLY']]];
 if(str_contains($path,'content/init')){
  check($data['media_type']==='PHOTO'&&count($data['source_info']['photo_images'])===1,'native photo request');
  check(str_contains($data['source_info']['photo_images'][0],'variant=tt-photo'),'signed JPEG variant');
  if($initFails)throw new RuntimeException('simulated ambiguous send');
  return ['data'=>['publish_id'=>'fixture-publish']];
 }
 if(str_contains($path,'status/fetch')){
  if($pollFails)throw new RuntimeException('simulated poll failure');
  return ['data'=>['status'=>'PUBLISH_COMPLETE','publicaly_available_post_id'=>['fixture-post']]];
 }
 throw new RuntimeException('unexpected API route');
};
tt_dispatch($db,$c,$http);check($status($id)==='processing','scheduled photo accepted, not falsely marked published');
$second=$make('Second photo');$db->prepare('UPDATE publications SET updated_at=UTC_TIMESTAMP()-INTERVAL 3 MINUTE WHERE id=?')->execute([$id]);
$pollFails=true;tt_dispatch($db,$c,$http);check($status($id)==='processing','poll failure preserves existing publish id');
tt_dispatch($db,$c,$http);check($status($second)==='processing','poll failure does not starve next scheduled publication');
$pollFails=false;$age($id);tt_dispatch($db,$c,$http);check($status($id)==='published','remote confirmation marks published');
$q=$db->prepare('SELECT remote_id FROM publication_receipts WHERE publication_id=?');$q->execute([$id]);check($q->fetchColumn()==='fixture-post','real confirmation ID persisted');
$age($second);tt_dispatch($db,$c,$http);check($status($second)==='published','second publication completes');
$third=$make('Uncertain photo');$initFails=true;tt_dispatch($db,$c,$http);check($status($third)==='uncertain','ambiguous send is not retried automatically');
$n=count($calls);tt_dispatch($db,$c,$http);check(count($calls)===$n,'no duplicate send for uncertain publication');
echo "TikTok dispatch OK (".test_checks()." checks)\n";
