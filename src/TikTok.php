<?php
declare(strict_types=1);
function tt_http(string $path,array $data,?string $token=null):array {
 if(!function_exists('curl_init'))throw new RuntimeException('cURL requerido');
 $ch=curl_init('https://open.tiktokapis.com'.$path);$headers=['Content-Type: '.($token===null?'application/x-www-form-urlencoded':'application/json')];if($token!==null)$headers[]='Authorization: Bearer '.$token;
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$token===null?http_build_query($data):json_encode($data,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false]);$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);$r=json_decode((string)$raw,true);if($status<200||$status>=300||!is_array($r)||(!empty($r['error'])&&($r['error']['code']??null)!=='ok'))throw new RuntimeException('TikTok: solicitud no confirmada');return $r;
}
function tt_key(array $c):string {$k=base64_decode($c['oauth_encryption_key']??'',true);if(!is_string($k)||strlen($k)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES)throw new RuntimeException('Configura clave OAuth');return $k;}
function tt_seal(array $v,array $c):string {$n=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return base64_encode($n.sodium_crypto_secretbox(json_encode($v,JSON_THROW_ON_ERROR),$n,tt_key($c)));}
function tt_open(string $v,array $c):array {$b=base64_decode($v,true);if(!$b||strlen($b)<40)throw new RuntimeException('Credencial inválida');$n=substr($b,0,24);$p=sodium_crypto_secretbox_open(substr($b,24),$n,tt_key($c));if($p===false)throw new RuntimeException('Credencial inválida');return json_decode($p,true,512,JSON_THROW_ON_ERROR);}
function tt_token(PDO $db,array $c,int $tenant,int $brand,?callable $transport=null):array {
 $http=$transport??'tt_http';
 $db->beginTransaction();try{$s=$db->prepare('SELECT * FROM social_connections WHERE tenant_id=? AND brand_id=? AND platform=\'tiktok\' FOR UPDATE');$s->execute([$tenant,$brand]);$r=$s->fetch();if(!$r)throw new RuntimeException('Conecta TikTok');$v=tt_open($r['credential'],$c);if(($v['expires_at']??0)<time()+120){$new=$http('/v2/oauth/token/',['client_key'=>$c['tiktok_client_key'],'client_secret'=>$c['tiktok_client_secret'],'grant_type'=>'refresh_token','refresh_token'=>$v['refresh_token']]);$v=array_merge($v,$new,['expires_at'=>time()+(int)$new['expires_in']]);$db->prepare('UPDATE social_connections SET credential=? WHERE tenant_id=? AND brand_id=? AND platform=\'tiktok\'')->execute([tt_seal($v,$c),$tenant,$brand]);}$db->commit();return $v;}catch(Throwable $e){$db->rollBack();throw $e;}
}
function tt_payload(array $p,array $assets,array $options,string $url):array {if(count($assets)!==1||$assets[0]['mime']!=='video/mp4'||!in_array($options['privacy_level']??'', ['PUBLIC_TO_EVERYONE','MUTUAL_FOLLOW_FRIENDS','FOLLOWER_OF_CREATOR','SELF_ONLY'],true)||empty($options['consent']))throw new InvalidArgumentException('TikTok requiere vídeo y consentimiento');return ['post_info'=>['title'=>$p['caption'],'privacy_level'=>$options['privacy_level'],'disable_comment'=>!empty($options['disable_comment']),'disable_duet'=>!empty($options['disable_duet']),'disable_stitch'=>!empty($options['disable_stitch']),'brand_content_toggle'=>!empty($options['brand_content_toggle']),'brand_organic_toggle'=>!empty($options['brand_organic_toggle'])],'source_info'=>['source'=>'PULL_FROM_URL','video_url'=>$url]];}
/** Studio currently admits ten attachments; TikTok accepts up to 35 photos. */
function tt_media_kind(array $assets):string {
 if(count($assets)===1&&($assets[0]['mime']??'')==='video/mp4')return 'video';
 if(!$assets||count($assets)>35)throw new InvalidArgumentException('TikTok requiere un vídeo o entre 1 y 35 fotos.');
 foreach($assets as $a)if(!in_array($a['mime']??'', ['image/jpeg','image/png'],true))throw new InvalidArgumentException('TikTok no admite mezclar vídeos y fotos.');
 return 'photo';
}
/** Bounded conversion for the signed media delivery route; originals remain unchanged. */
function tt_photo_dimensions(array $a):array {
 if(!in_array($a['mime']??'', ['image/jpeg','image/png'],true)||!preg_match('/^[a-f0-9]{48}$/D',$a['filename']??''))throw new InvalidArgumentException('Foto TikTok inválida.');
 $path=asset_root().'/'.$a['filename'];$size=is_file($path)?filesize($path):false;
 $d=$size&&$size<=20*1024*1024?@getimagesize($path):false;
 if(!$d||($d['mime']??'')!==$a['mime']||$d[0]<1||$d[1]<1||$d[0]*$d[1]>10000000||!function_exists('imagejpeg'))throw new InvalidArgumentException('Foto TikTok no válida: máximo 20 MB, 10 megapíxeles de origen y conversión GD disponible.');
 $scale=min(1,($d[0]>$d[1]?1920:1080)/$d[0],($d[0]>$d[1]?1080:1920)/$d[1]);
 return [$path,$d[0],$d[1],max(1,(int)floor($d[0]*$scale)),max(1,(int)floor($d[1]*$scale))];
}
function tt_photo_jpeg(array $a):string {
 [$path,$w,$h,$tw,$th]=tt_photo_dimensions($a);
 $src=$a['mime']==='image/png'?@imagecreatefrompng($path):@imagecreatefromjpeg($path);
 if(!$src)throw new RuntimeException('No se pudo leer la foto.');
 $dst=imagecreatetruecolor($tw,$th);
 try{imagefill($dst,0,0,imagecolorallocate($dst,255,255,255));imagealphablending($dst,true);imagecopyresampled($dst,$src,0,0,0,0,$tw,$th,$w,$h);ob_start();try{if(!imagejpeg($dst,null,92))throw new RuntimeException('No se pudo exportar la foto.');$jpeg=ob_get_contents();}finally{ob_end_clean();}if(!is_string($jpeg)||$jpeg===''||strlen($jpeg)>20*1024*1024)throw new RuntimeException('Exportación de foto inválida.');return $jpeg;}finally{imagedestroy($src);imagedestroy($dst);}
}
function tt_photo_url(array $a,array $c):string {
 tt_photo_dimensions($a);
 $base=rtrim((string)($c['public_url']??''),'/');$key=(string)($c['media_signing_key']??'');
 if(!preg_match('~^https://[^/]+(?:/[^?#]*)?$~D',$base)||strlen($key)<32)throw new InvalidArgumentException('Configura URL HTTPS y clave de medios.');
 $id=(int)$a['id'];$exp=time()+3600;
 return $base.'/delivery.php?id='.$id.'&exp='.$exp.'&variant=tt-photo&sig='.hash_hmac('sha256',"$id:$exp:tt-photo",$key);
}
function tt_photo_payload(array $p,array $assets,array $o,array $urls):array {
 if(tt_media_kind($assets)!=='photo'||count($urls)!==count($assets)||empty($o['consent'])||!in_array($o['privacy_level']??'', ['PUBLIC_TO_EVERYONE','MUTUAL_FOLLOW_FRIENDS','FOLLOWER_OF_CREATOR','SELF_ONLY'],true))throw new InvalidArgumentException('TikTok requiere fotos, privacidad y consentimiento.');
 foreach($urls as $url)if(!is_string($url)||!str_starts_with($url,'https://'))throw new InvalidArgumentException('URL de foto HTTPS inválida.');
 $cover=filter_var($o['photo_cover_index']??0,FILTER_VALIDATE_INT);if($cover===false||$cover<0||$cover>=count($assets))throw new InvalidArgumentException('Portada de TikTok inválida.');
 $title=trim((string)($o['photo_title']??''));$description=(string)($p['caption']??'');
 if(strlen(mb_convert_encoding($title,'UTF-16LE','UTF-8'))>180||strlen(mb_convert_encoding($description,'UTF-16LE','UTF-8'))>8000)throw new InvalidArgumentException('Título o descripción de TikTok demasiado largos.');
 if(!empty($o['brand_content_toggle'])&&$o['privacy_level']==='SELF_ONLY')throw new InvalidArgumentException('El contenido de terceros remunerado no admite privacidad Solo yo.');
 return ['media_type'=>'PHOTO','post_mode'=>'DIRECT_POST','is_aigc'=>!empty($o['is_aigc']),'post_info'=>['title'=>$title,'description'=>$description,'privacy_level'=>$o['privacy_level'],'disable_comment'=>!empty($o['disable_comment']),'auto_add_music'=>!empty($o['auto_add_music']),'brand_content_toggle'=>!empty($o['brand_content_toggle']),'brand_organic_toggle'=>!empty($o['brand_organic_toggle'])],'source_info'=>['source'=>'PULL_FROM_URL','photo_cover_index'=>$cover,'photo_images'=>array_values($urls)]];
}
function tt_publish_request(array $p,array $assets,array $options,array $c):array {
 if(tt_media_kind($assets)==='video')return ['endpoint'=>'/v2/post/publish/video/init/','payload'=>tt_payload($p,$assets,$options,instagram_asset_url($assets[0],$c))];
 return ['endpoint'=>'/v2/post/publish/content/init/','payload'=>tt_photo_payload($p,$assets,$options,array_map(static fn($a)=>tt_photo_url($a,$c),$assets))];
}
function tt_dispatch(PDO $db,array $c,?callable $transport=null):void {
 if(empty($c['allow_publish']))return;
 require_once __DIR__.'/Assets.php';require_once __DIR__.'/Agents/Instagram.php';
 $http=$transport??'tt_http';
 $db->exec("UPDATE publications SET status='uncertain' WHERE platform='tiktok' AND status='sending' AND updated_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE");
 $p=$db->query("SELECT p.*,d.options,d.publish_id FROM publications p JOIN tiktok_dispatch d ON d.publication_id=p.id JOIN tenants t ON t.id=p.tenant_id AND t.active=1 JOIN brands b ON b.id=p.brand_id AND b.tenant_id=p.tenant_id WHERE p.platform='tiktok' AND ((p.status='scheduled' AND p.scheduled_at<=UTC_TIMESTAMP()) OR (p.status='processing' AND d.publish_id IS NOT NULL AND p.updated_at<=UTC_TIMESTAMP()-INTERVAL 30 SECOND)) ORDER BY p.updated_at,p.id LIMIT 1")->fetch();if(!$p)return;
 try{if($p['status']==='scheduled'){require_once __DIR__.'/SocialPublishing.php';require_once __DIR__.'/LicenseRegistry.php';studio_license_assert_publication(studio_publication_sources($db,(int)$p['tenant_id'],(int)$p['id']));social_assert_auto($p);}$v=tt_token($db,$c,(int)$p['tenant_id'],(int)$p['brand_id'],$http);if($p['status']==='processing'){$r=$http('/v2/post/publish/status/fetch/',['publish_id'=>$p['publish_id']],$v['access_token'])['data'];if(($r['status']??'')==='PUBLISH_COMPLETE'){$db->beginTransaction();$claim=$db->prepare("UPDATE publications SET status='published', published_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND brand_id=? AND status='processing'");$claim->execute([$p['id'],$p['tenant_id'],$p['brand_id']]);if($claim->rowCount()===1)$db->prepare('INSERT INTO publication_receipts(publication_id,remote_id) VALUES(?,?)')->execute([$p['id'],(string)($r['publicaly_available_post_id'][0]??$p['publish_id'])]);$db->commit();}elseif(($r['status']??'')==='FAILED')$db->prepare("UPDATE publications SET status='blocked' WHERE id=? AND tenant_id=? AND status='processing'")->execute([$p['id'],$p['tenant_id']]);else $db->prepare("UPDATE publications SET updated_at=CURRENT_TIMESTAMP WHERE id=? AND tenant_id=? AND status='processing'")->execute([$p['id'],$p['tenant_id']]);return;}
 $a=asset_list($db,(int)$p['tenant_id'],(int)$p['id']);$o=json_decode($p['options'],true);$info=$http('/v2/post/publish/creator_info/query/',[],$v['access_token'])['data'];if(!in_array($o['privacy_level'],$info['privacy_level_options']??[],true))throw new InvalidArgumentException('Privacidad no disponible');foreach(['comment','duet','stitch'] as $k)if(!empty($info[$k.'_disabled']))$o['disable_'.$k]=1;$request=tt_publish_request($p,$a,$o,$c);$s=$db->prepare("UPDATE publications SET status='sending' WHERE id=? AND status='scheduled'");$s->execute([$p['id']]);if(!$s->rowCount())return;$r=$http($request['endpoint'],$request['payload'],$v['access_token']);$id=$r['data']['publish_id']??'';if(!$id)throw new RuntimeException('Sin confirmación');$db->beginTransaction();$db->prepare('UPDATE tiktok_dispatch SET publish_id=? WHERE publication_id=?')->execute([$id,$p['id']]);$db->prepare("UPDATE publications SET status='processing' WHERE id=? AND status='sending'")->execute([$p['id']]);$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($p['status']==='processing'){
 // Read-only polling failures must not resend a post or starve other due items.
 $db->prepare("UPDATE publications SET updated_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND brand_id=? AND status='processing'")->execute([$p['id'],$p['tenant_id'],$p['brand_id']]);
 }else{$db->prepare("UPDATE publications SET status=CASE WHEN status='sending' THEN 'uncertain' ELSE 'blocked' END WHERE id=? AND tenant_id=? AND brand_id=? AND status IN ('scheduled','sending')")->execute([$p['id'],$p['tenant_id'],$p['brand_id']]);}}
}

/** Read-only identity request; never uses publication endpoints. */
function tt_user_info(string $token):array{
 if($token===''||preg_match('/[\r\n]/',$token))throw new InvalidArgumentException('Credencial TikTok inválida');
 $ch=curl_init('https://open.tiktokapis.com/v2/user/info/?fields=open_id,display_name');
 curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20]);
 $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);$r=json_decode((string)$raw,true);
 if($status!==200||!is_array($r)||($r['error']['code']??'ok')!=='ok'||empty($r['data']['user']['open_id']))throw new RuntimeException('TikTok no confirmó la identidad.');
 return $r['data']['user'];
}
