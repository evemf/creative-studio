<?php
declare(strict_types=1);
require_once __DIR__.'/MetaMedia.php';
require_once __DIR__.'/Instagram.php';
require_once __DIR__.'/../Assets.php';
require_once __DIR__.'/../MetaConnection.php';
require_once __DIR__.'/../LinkedIn.php';
require_once __DIR__.'/../LicenseRegistry.php';
function facebook_request(array $post,array $account): array {
 if($post['platform']!=='facebook'||!preg_match('/^\d+$/D',$account['page_id']??'')||!preg_match('/^v\d+\.\d+$/D',$account['version']??'')||empty($account['token']))throw new InvalidArgumentException('Cuenta o formato no configurado');
 return ['url'=>'https://graph.facebook.com/'.$account['version'].'/'.$account['page_id'].'/feed','body'=>http_build_query(['message'=>$post['caption']]+social_facebook_link($post)),'token'=>$account['token']];
}
function send_facebook(array $request): string {
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/x-www-form-urlencoded\r\nAuthorization: Bearer ".$request['token']."\r\n",'content'=>$request['body'],'timeout'=>20,'follow_location'=>0,'ignore_errors'=>true]]);
 $raw=@file_get_contents($request['url'],false,$ctx);$r=is_string($raw)?json_decode($raw,true):null;
 if(!is_array($r)||!is_string($r['id']??null)||$r['id']==='')throw new RuntimeException('Resultado no confirmado; revisar en Facebook antes de repetir');return $r['id'];
}
function publish_due(PDO $db,array $config,?callable $send=null): void {
 if(empty($config['allow_publish']))return;
 $db->exec("UPDATE publications SET status='uncertain' WHERE status='sending' AND updated_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE");
 $p=$db->query("SELECT p.* FROM publications p JOIN tenants t ON t.id=p.tenant_id AND t.active=1 JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.platform<>'tiktok' AND p.status='scheduled' AND p.scheduled_at<=UTC_TIMESTAMP() ORDER BY p.scheduled_at,p.id LIMIT 1")->fetch();if(!$p)return;
 // Recheck local readiness at dispatch, including files and platform copy rules.
 require_once __DIR__.'/../PublishReadiness.php';
 if(!in_array($p['platform'],['facebook','instagram','linkedin'],true)){$db->prepare("UPDATE publications SET status='blocked' WHERE id=? AND status='scheduled'")->execute([$p['id']]);return;}
 try{studio_license_assert_publication(studio_publication_sources($db,(int)$p['tenant_id'],(int)$p['id']));social_assert_auto($p);$assets=asset_list($db,(int)$p['tenant_id'],(int)$p['id']);if(review_blockers($db,$config,$p,$assets))throw new InvalidArgumentException('La publicación ya no supera las comprobaciones locales');$linkedin=$p['platform']==='linkedin';$instagram=$p['platform']==='instagram';if($linkedin){$account=li_account($db,$config,(int)$p['tenant_id'],(int)$p['brand_id']);$plan=$assets?li_media_plan($p,$account,$assets,$config):li_payload($p,$account,[]);}else{$account=meta_account($db,$config,(int)$p['tenant_id'],(int)$p['brand_id'],$p['platform']);$request=$instagram?['token'=>$account['token']??'']:facebook_request($p,$account);$plan=$instagram?instagram_plan($p,$account,$assets,fn($a)=>instagram_asset_url($a,$config)):facebook_media_plan($p,$account,$assets);if($assets&&!function_exists('curl_init'))throw new InvalidArgumentException('cURL requerido');}}catch(Throwable $e){$db->prepare("UPDATE publications SET status='blocked' WHERE id=? AND status='scheduled'")->execute([$p['id']]);return;}
 $s=$db->prepare("UPDATE publications SET status='sending' WHERE id=? AND tenant_id=? AND status='scheduled' AND scheduled_at=? AND scheduled_at<=UTC_TIMESTAMP() AND updated_at=? AND caption=?");$s->execute([$p['id'],$p['tenant_id'],$p['scheduled_at'],$p['updated_at'],$p['caption']]);if($s->rowCount()!==1)return;
 try{$id=$linkedin?($assets?li_publish_media($plan,$account):li_publish($plan,$account)):($instagram?instagram_execute($plan,$request['token'],'meta_transport',fn($id,$token)=>instagram_wait($id,$token,$account['version'],$account)):($assets?execute_meta_plan($plan,$request['token'],'meta_transport'):($send??'send_facebook')($request)));$db->beginTransaction();$db->prepare("INSERT INTO publication_receipts(publication_id,remote_id) VALUES (?,?)")->execute([$p['id'],$id]);$db->prepare("UPDATE publications SET status='published', published_at=UTC_TIMESTAMP() WHERE id=? AND status='sending'")->execute([$p['id']]);$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();$db->prepare("UPDATE publications SET status='uncertain' WHERE id=? AND status='sending'")->execute([$p['id']]);}
}
