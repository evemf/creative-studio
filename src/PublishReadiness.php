<?php
declare(strict_types=1);
require_once __DIR__.'/Agents/Publisher.php';
require_once __DIR__.'/LicenseRegistry.php';
/** Local preflight only; never posts or calls external providers. */
function review_blockers(PDO $db,array $c,array $p,array $assets):array {
 $r=[];if(empty($c['allow_publish']))$r[]='La publicación por API está desactivada por administración.';
 if(!function_exists('curl_init'))$r[]='El servidor necesita PHP cURL.';
 try{foreach($assets as $a){if(!preg_match('/^[a-f0-9]{48}$/D',$a['filename']??'')||!is_file(asset_root().'/'.$a['filename']))throw new InvalidArgumentException('Falta un archivo adjunto.');}studio_license_assert_sources(studio_publication_sources($db,(int)$p['tenant_id'],(int)$p['id']));social_assert_auto($p);
  if($p['platform']==='tiktok'){
   if(count($assets)!==1||$assets[0]['mime']!=='video/mp4')throw new InvalidArgumentException('TikTok necesita un vídeo MP4.');
   tt_key($c);if(empty($c['tiktok_client_key'])||empty($c['tiktok_client_secret']))throw new InvalidArgumentException('Configura TikTok.');
   $s=$db->prepare("SELECT credential FROM social_connections WHERE tenant_id=? AND brand_id=? AND platform='tiktok'");$s->execute([$p['tenant_id'],$p['brand_id']]);$v=$s->fetchColumn();if(!$v)throw new InvalidArgumentException('Conecta TikTok.');
   $token=tt_open($v,$c);if(empty($token['access_token'])||(($token['expires_at']??0)<=time()&&empty($token['refresh_token'])))throw new InvalidArgumentException('Reconecta TikTok.');
   instagram_asset_url($assets[0],$c);
  }elseif($p['platform']==='linkedin'){$a=li_account($db,$c,(int)$p['tenant_id'],(int)$p['brand_id']);if($assets)li_image_plan($p,$a,$assets,$c);else li_payload($p,$a,[]);}
  elseif(in_array($p['platform'],['instagram','facebook'],true)){
   $a=meta_account($db,$c,(int)$p['tenant_id'],(int)$p['brand_id'],$p['platform']);
   if($p['platform']==='instagram')instagram_plan($p,$a,$assets,fn($asset)=>instagram_asset_url($asset,$c));
   else facebook_media_plan($p,$a,$assets);
  }else throw new InvalidArgumentException('Red no compatible.');
 }catch(InvalidArgumentException $e){$r[]=$e->getMessage();}catch(Throwable){$r[]='No se pudo validar la configuración local. Revisa las conexiones.';}
 return $r;
}
